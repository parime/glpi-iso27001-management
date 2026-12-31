<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager;

use Computer;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables as Tables;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Scanner\FindingDecisionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as Reports;
use GlpiPlugin\Grcmanager\Services\Waiver\WaiverRules;
use Html;
use Session;

/**
 * Issue #2012 : suites données à un constat de la page des rapports de scanners et des tests
 * d'intrusion, toujours sur un clic.
 *
 * - Risque accepté : crée une dérogation « demandée » (motif, demandeur, date de révision) dans l'entité
 *   du constat. Le circuit des dérogations fait le reste : approbation par une autre personne, rappel
 *   avant la fin, ticket de réévaluation. Un constat accepté reste ouvert et compté ; à l'échéance il
 *   est de nouveau à traiter.
 * - Faux positif : motif, auteur et date sur le constat ; il sort des constats ouverts, reste compté à
 *   part et peut être rouvert.
 * - Non-conformité (action corrective), une seule par constat tant qu'elle existe.
 *
 * Droits : ceux de la page (ScannerImport::canManage(), constat d'une entité de la session), plus le
 * droit de créer une dérogation ou une non-conformité dans l'entité du constat. Le nom et l'adresse
 * d'une dérogation ou d'une non-conformité ne sont donnés qu'à qui peut la lire.
 */
final class FindingDecision
{
    /** Longueur gardée d'un motif. */
    public const MAX_REASON = 2000;

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function labels(): array
    {
        return [
            Rules::ACCEPTED       => [
                'label' => __('Risk accepted', 'grcmanager'), 'color' => 'info', 'icon' => 'ti-shield-check',
            ],
            Rules::REQUESTED      => [
                'label' => __('Risk acceptance awaiting approval', 'grcmanager'),
                'color' => 'warning', 'icon' => 'ti-hourglass',
            ],
            Rules::EXPIRED        => [
                'label' => __('Risk acceptance expired: to be handled', 'grcmanager'),
                'color' => 'danger', 'icon' => 'ti-calendar-x',
            ],
            Rules::REJECTED       => [
                'label' => __('Risk acceptance rejected: to be handled', 'grcmanager'),
                'color' => 'danger', 'icon' => 'ti-shield-x',
            ],
            Rules::FALSE_POSITIVE => [
                'label' => __('False positive', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti-flag-off',
            ],
        ];
    }

    /** Adresse d'un constat dans la page. */
    public static function findingUrl(int $findingId): string
    {
        return ScannerImport::getSearchURL() . '?status=all&finding=' . $findingId . '#grc-scanner-findings';
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Dérogations liées à des constats.
     *
     * @param list<array<string, mixed>> $rows constats
     * @return array<int, array<string, mixed>>
     */
    private static function waivers(array $rows): array
    {
        global $DB;

        $ids = array_values(array_unique(array_filter(array_map(
            static fn (array $row): int => (int) ($row['plugin_grcmanager_waivers_id'] ?? 0),
            $rows
        ))));
        $waivers = [];
        if ($ids === []) {
            return $waivers;
        }
        foreach ($DB->request(['FROM' => Waiver::getTable(), 'WHERE' => ['id' => $ids]]) as $row) {
            $waivers[(int) $row['id']] = $row;
        }

        return $waivers;
    }

    /**
     * Ajoute à chaque constat son état de décision (« decision ») et la fin de la dérogation approuvée
     * (« waiver_end »), dont dépend son délai de correction.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function withStates(array $rows, string $today): array
    {
        $waivers = self::waivers($rows);
        foreach ($rows as &$row) {
            $waiver = $waivers[(int) ($row['plugin_grcmanager_waivers_id'] ?? 0)] ?? null;
            $row['decision'] = Rules::state((int) ($row['is_false_positive'] ?? 0) === 1, $waiver, $today);
            $approved = $waiver !== null && (int) $waiver['is_deleted'] === 0
                && (string) $waiver['status'] === WaiverRules::STATUS_APPROVED;
            $row['waiver_end'] = $approved ? substr((string) $waiver['date_end'], 0, 10) : null;
        }
        unset($row);

        return $rows;
    }

    /**
     * Constats non corrigés qui portent une décision, par état.
     *
     * @return array<string, list<int>> état => constats
     */
    public static function idsByState(?string $today = null): array
    {
        $ids = array_fill_keys(Rules::COUNTED, []);
        $rows = ScannerImport::findings([
            'is_resolved' => 0,
            ['OR' => ['is_false_positive' => 1, 'plugin_grcmanager_waivers_id' => ['>', 0]]],
        ], null, Reports::MAX_FINDINGS);
        foreach (self::withStates($rows, $today ?? date('Y-m-d')) as $row) {
            if (isset($ids[$row['decision']])) {
                $ids[$row['decision']][] = (int) $row['id'];
            }
        }

        return $ids;
    }

    /**
     * Compteurs de la page et des preuves : libellé, nombre et lien vers les constats.
     *
     * @param array<string, list<int>> $idsByState
     * @return list<array{state: string, label: string, color: string, icon: string, count: int, url: string}>
     */
    public static function counters(array $idsByState): array
    {
        $labels = self::labels();
        $counters = [];
        foreach (Rules::COUNTED as $state) {
            $count = count($idsByState[$state] ?? []);
            if ($count > 0) {
                $counters[] = ['state' => $state, 'count' => $count] + $labels[$state] + [
                    'url' => ScannerImport::getSearchURL() . '?status=' . $state . '#grc-scanner-findings',
                ];
            }
        }

        return $counters;
    }

    /**
     * Variables d'affichage des constats : décision, dérogation, non-conformité, contre-tests et actions
     * possibles pour la personne connectée.
     *
     * @param list<array<string, mixed>> $rows constats annotés (ScannerImport::annotate())
     * @return list<array<string, mixed>>
     */
    public static function present(array $rows): array
    {
        $waivers = self::waivers($rows);
        $retests = PentestFindings::retests(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $labels = self::labels();
        $canManage = ScannerImport::canManage();
        $canWaive = $canManage && (bool) Waiver::canCreate();
        $canOpenNc = $canManage && (bool) Nonconformity::canCreate();
        foreach ($rows as &$row) {
            $state = (string) $row['decision'];
            $open = (int) $row['is_resolved'] === 0;
            $waiver = $waivers[(int) $row['plugin_grcmanager_waivers_id']] ?? null;
            $row['decision_view'] = $state === Rules::NONE ? null
                : $labels[$state] + self::decisionDetails($row, $state, $waiver);
            $nonconformity = new Nonconformity();
            $ncId = (int) $row['plugin_grcmanager_nonconformities_id'];
            $hasNc = $ncId > 0 && $nonconformity->getFromDB($ncId);
            $row['has_nc'] = $hasNc;
            $row['nc_url'] = $hasNc && $nonconformity->can($ncId, READ) ? Nonconformity::getFormURLWithID($ncId) : '';
            $row['retests'] = $retests[(int) $row['id']] ?? [];
            $row['can_open_nc'] = $canOpenNc && $open && !$hasNc && $state !== Rules::FALSE_POSITIVE;
            $row['can_decide'] = $canManage && $open && Rules::canDecide($state);
            $row['can_accept'] = $row['can_decide'] && $canWaive;
            $row['can_reopen'] = $canManage && $open && $state === Rules::FALSE_POSITIVE;
        }
        unset($row);

        return $rows;
    }

    /**
     * Motif, auteur, dates et lien d'une décision. Le contenu d'une dérogation n'est donné qu'à qui
     * peut la lire ; sa date de fin explique l'état du constat à tous.
     *
     * @param array<string, mixed>      $row
     * @param array<string, mixed>|null $waiver
     * @return array{reason: string, author: string, date: string, until: string, url: string}
     */
    private static function decisionDetails(array $row, string $state, ?array $waiver): array
    {
        if ($state === Rules::FALSE_POSITIVE || $waiver === null) {
            $author = (int) $row['users_id_falsepositive'];

            return [
                'reason' => (string) $row['false_positive_reason'],
                'author' => $author > 0 ? (string) getUserName($author) : '',
                'date'   => (string) Html::convDate(substr((string) $row['false_positive_date'], 0, 10)),
                'until'  => '',
                'url'    => '',
            ];
        }
        $item = new Waiver();
        $id = (int) $waiver['id'];
        $readable = $item->can($id, READ);
        $author = (int) $waiver['users_id_requester'];

        return [
            'reason' => $readable ? (string) $waiver['description'] : '',
            'author' => $readable && $author > 0 ? (string) getUserName($author) : '',
            'date'   => $readable ? (string) Html::convDate(substr((string) $waiver['date_begin'], 0, 10)) : '',
            'until'  => (string) Html::convDate(substr((string) $waiver['date_end'], 0, 10)),
            'url'    => $readable ? Waiver::getFormURLWithID($id) : '',
        ];
    }

    /**
     * Constats liés à une dérogation ou à une non-conformité, pour le lien retour de leur fiche :
     * seulement ceux que la personne peut lire.
     *
     * @return list<array{title: string, host: string, url: string}>
     */
    public static function linesFor(string $itemtype, int $itemsId): array
    {
        $field = match ($itemtype) {
            Waiver::class        => 'plugin_grcmanager_waivers_id',
            Nonconformity::class => 'plugin_grcmanager_nonconformities_id',
            default              => '',
        };
        if ($field === '' || $itemsId <= 0) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'title' => (string) $row['name'],
            'host'  => (string) $row['host'],
            'url'   => self::findingUrl((int) $row['id']),
        ], ScannerImport::findings([$field => $itemsId]));
    }

    // ------------------------------------------------------------------ Décisions.

    /**
     * Constat visible, ouvert et sans décision en cours, null sinon.
     *
     * @return array<string, mixed>|null
     */
    private static function decidable(int $findingId): ?array
    {
        $finding = ScannerImport::getFinding($findingId);
        if ($finding === null || !ScannerImport::canManage() || (int) $finding['is_resolved'] === 1) {
            return null;
        }
        $finding = self::withStates([$finding], date('Y-m-d'))[0];

        return Rules::canDecide($finding['decision']) ? $finding : null;
    }

    private static function reason(string $reason): string
    {
        return Reports::text($reason, self::MAX_REASON, true);
    }

    /**
     * Demande l'acceptation du risque d'un constat : crée la dérogation à approuver.
     *
     * @return int dérogation créée, 0 si refusé (droits, motif, date de révision, décision en cours)
     */
    public static function requestAcceptance(int $findingId, string $reason, string $reviewDate): int
    {
        $reason = self::reason($reason);
        $end = PentestFindings::date($reviewDate);
        if ($reason === '' || !Rules::isReviewDate($end, date('Y-m-d'))) {
            return 0;
        }

        return SourceLock::run(Tables::FINDINGS, $findingId, static function () use ($findingId, $reason, $end): ?int {
            global $DB;

            $finding = self::decidable($findingId);
            if ($finding === null) {
                return null;
            }
            $input = [
                'name'         => mb_substr(sprintf(
                    __('Risk accepted: %1$s on %2$s', 'grcmanager'),
                    (string) $finding['name'],
                    (string) $finding['host']
                ), 0, 255),
                'status'       => WaiverRules::STATUS_REQUESTED,
                'date_begin'   => date('Y-m-d'),
                'date_end'     => $end,
                'description'  => $reason,
                'users_id'     => (int) Session::getLoginUserID(),
                'entities_id'  => (int) $finding['entities_id'],
                'is_recursive' => 0,
            ];
            if ((int) $finding['computers_id'] > 0) {
                $input[Waiver::linkedFieldName(Computer::class)] = [(int) $finding['computers_id']];
            }
            $waiver = new Waiver();
            $waiverId = $waiver->can(-1, CREATE, $input) ? (int) $waiver->add($input) : 0;
            if ($waiverId <= 0) {
                return null;
            }
            $DB->update(Tables::FINDINGS, ['plugin_grcmanager_waivers_id' => $waiverId], ['id' => $findingId]);
            AuditLog::record('update', ScannerImport::class, $findingId, 0, 'success', [
                'decision' => Rules::REQUESTED, 'waiver' => $waiverId, 'until' => $end,
            ], (int) $finding['entities_id']);

            return $waiverId;
        }) ?? 0;
    }

    /**
     * Déclare un constat « faux positif », avec son motif.
     */
    public static function markFalsePositive(int $findingId, string $reason): bool
    {
        $reason = self::reason($reason);
        if ($reason === '') {
            return false;
        }

        return SourceLock::run(Tables::FINDINGS, $findingId, static function () use ($findingId, $reason): ?bool {
            global $DB;

            $finding = self::decidable($findingId);
            if ($finding === null) {
                return null;
            }
            $DB->update(Tables::FINDINGS, [
                'is_false_positive'      => 1,
                'false_positive_reason'  => $reason,
                'false_positive_date'    => date('Y-m-d H:i:s'),
                'users_id_falsepositive' => (int) Session::getLoginUserID(),
            ], ['id' => $findingId]);
            AuditLog::record('update', ScannerImport::class, $findingId, 0, 'success', [
                'decision' => Rules::FALSE_POSITIVE, 'reason' => $reason,
            ], (int) $finding['entities_id']);

            return true;
        }) ?? false;
    }

    /**
     * Rouvre un faux positif : il redevient un constat à traiter. Le motif retiré reste au journal d'audit.
     */
    public static function reopenFalsePositive(int $findingId): bool
    {
        global $DB;

        $finding = ScannerImport::getFinding($findingId);
        if ($finding === null || !ScannerImport::canManage() || (int) $finding['is_false_positive'] !== 1) {
            return false;
        }
        $DB->update(Tables::FINDINGS, [
            'is_false_positive'      => 0,
            'false_positive_reason'  => null,
            'false_positive_date'    => null,
            'users_id_falsepositive' => 0,
        ], ['id' => $findingId]);
        AuditLog::record('update', ScannerImport::class, $findingId, 0, 'success', [
            'decision' => 'reopened', 'reason' => (string) $finding['false_positive_reason'],
        ], (int) $finding['entities_id']);

        return true;
    }

    // ------------------------------------------------------------------ Non-conformité.

    /**
     * Non-conformité (action corrective) ouverte sur clic pour un constat à traiter : une seule tant
     * qu'elle existe.
     *
     * @return int non-conformité créée ou déjà ouverte, 0 si refusé
     */
    public static function openNonconformity(int $findingId): int
    {
        return SourceLock::run(Tables::FINDINGS, $findingId, static function () use ($findingId): ?int {
            global $DB;

            $finding = ScannerImport::getFinding($findingId);
            if (
                $finding === null || !ScannerImport::canManage() || !Nonconformity::canCreate()
                || (int) $finding['is_resolved'] === 1 || (int) $finding['is_false_positive'] === 1
            ) {
                return null;
            }
            $existingId = (int) $finding['plugin_grcmanager_nonconformities_id'];
            if ($existingId > 0 && (new Nonconformity())->getFromDB($existingId)) {
                return $existingId;
            }
            $input = [
                'title'                 => mb_substr(sprintf(
                    __('Security test finding: %1$s on %2$s', 'grcmanager'),
                    (string) $finding['name'],
                    (string) $finding['host']
                ), 0, 255),
                'description'           => self::nonconformityText($finding),
                'requirement_reference' => Reports::isApplication((string) $finding['scanner'])
                    ? PentestFindings::EVIDENCE_CONTROLS[0]
                    : ScannerImport::EVIDENCE_CONTROLS[0],
                'finding_type'          => 'nonconformity',
                'severity'              => Rules::nonconformitySeverity((string) $finding['level']),
                'status'                => 'open',
                'entities_id'           => (int) $finding['entities_id'],
                'users_id'              => (int) Session::getLoginUserID(),
            ];
            $nonconformity = new Nonconformity();
            $ncId = $nonconformity->can(-1, CREATE, $input) ? (int) $nonconformity->add($input) : 0;
            if ($ncId <= 0) {
                return null;
            }
            $DB->update(Tables::FINDINGS, ['plugin_grcmanager_nonconformities_id' => $ncId], ['id' => $findingId]);
            AuditLog::record('update', ScannerImport::class, $findingId, 0, 'success', [
                'nonconformity' => $ncId,
            ], (int) $finding['entities_id']);

            return $ncId;
        }) ?? 0;
    }

    /**
     * @param array<string, mixed> $finding
     */
    private static function nonconformityText(array $finding): string
    {
        $lines = [
            sprintf(
                __('%1$s, severity %2$s, first seen on %3$s.', 'grcmanager'),
                ScannerImport::scannerLabel((string) $finding['scanner']),
                ScannerImport::severityLabels()[$finding['level']]['label'] ?? (string) $finding['level'],
                Html::convDate(substr((string) $finding['first_seen'], 0, 10))
            ),
            trim((string) $finding['host'] . ' ' . (string) $finding['port'] . ' ' . (string) $finding['location']),
            implode(', ', $finding['cve_list']),
            (string) $finding['solution'],
        ];

        return implode("\n", array_filter($lines, static fn (string $line): bool => $line !== ''));
    }
}
