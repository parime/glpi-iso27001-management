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

namespace GlpiPlugin\Grcmanager\Services\Cve;

/**
 * Issue #1493 : calculs du rapport PDF « Vulnérabilités du parc » pour la direction (preuve A.8.8).
 * Règles pures, sans base ni session : elles reçoivent les lignes déjà filtrées par les droits et
 * les entités de la page (vulnérabilités, statut des versions installées, suivi des corrections).
 * Idées reprises du plugin softwaredeck (GPL-3.0) : rien n'est copié.
 */
final class ParkExecutiveReportRules
{
    /** Pourcentage « à jour » à partir duquel le parc est en vert. */
    public const GOOD_THRESHOLD = 90;

    /** Pourcentage « à jour » à partir duquel le parc est en orange (rouge en dessous). */
    public const WARNING_THRESHOLD = 70;

    public const LEVEL_GOOD = 'good';
    public const LEVEL_WARNING = 'warning';
    public const LEVEL_BAD = 'bad';
    public const LEVEL_NONE = 'none';

    /** État du parc quand une vulnérabilité exploitée (CISA KEV) touche au moins un poste. */
    public const STATE_EXPLOITED = 'exploited';

    public const REASON_KEV = 'kev';
    public const REASON_OVERDUE = 'overdue';
    public const REASON_CRITICAL = 'critical';
    public const REASON_PRIORITY = 'priority';
    public const REASON_VERSION = 'version';
    public const REASON_OTHER = 'other';

    /** Nombre de lignes de « Que faire d'abord ? » et des vulnérabilités les plus graves. */
    public const TOP = 10;

    /**
     * Part des installations des logiciels surveillés dont la version est à jour. Les versions de
     * statut inconnu ne comptent ni pour ni contre (aucune référence pour les comparer).
     *
     * @param list<array{status: string, machines: int}> $versionRows
     * @return array{percent: ?int, current: int, outdated: int, unknown: int, level: string}
     */
    public static function upToDate(array $versionRows): array
    {
        $current = 0;
        $outdated = 0;
        $unknown = 0;
        foreach ($versionRows as $row) {
            $machines = max(0, (int) $row['machines']);
            match ($row['status']) {
                VersionCurrencyRules::STATUS_CURRENT => $current += $machines,
                VersionCurrencyRules::STATUS_TO_UPDATE, VersionCurrencyRules::STATUS_ACTION => $outdated += $machines,
                default => $unknown += $machines,
            };
        }
        $known = $current + $outdated;
        $percent = $known === 0 ? null : (int) floor($current * 100 / $known);

        return [
            'percent'  => $percent,
            'current'  => $current,
            'outdated' => $outdated,
            'unknown'  => $unknown,
            'level'    => self::level($percent),
        ];
    }

    /**
     * Couleur d'un pourcentage selon les seuils (vert, orange, rouge), « none » sans valeur.
     */
    public static function level(?int $percent): string
    {
        return match (true) {
            $percent === null                    => self::LEVEL_NONE,
            $percent >= self::GOOD_THRESHOLD    => self::LEVEL_GOOD,
            $percent >= self::WARNING_THRESHOLD => self::LEVEL_WARNING,
            default                             => self::LEVEL_BAD,
        };
    }

    /**
     * État du parc résumé en une phrase : une vulnérabilité exploitée l'emporte sur le pourcentage.
     *
     * @param list<array{is_kev: bool}> $vulnerabilities
     */
    public static function state(?int $percent, array $vulnerabilities): string
    {
        foreach ($vulnerabilities as $row) {
            if ($row['is_kev']) {
                return self::STATE_EXPLOITED;
            }
        }

        return self::level($percent);
    }

    /**
     * Les vulnérabilités les plus graves : les exploitées d'abord (échéance CISA la plus proche en
     * tête), puis CVSS, EPSS et nombre de postes.
     *
     * @param list<array{cve_id: string, is_kev: bool, kev_due: string, cvss: ?float, epss: ?float,
     *     machines: int}> $rows
     * @return list<array<string, mixed>>
     */
    public static function topVulnerabilities(array $rows, int $limit = self::TOP): array
    {
        usort($rows, static function (array $a, array $b): int {
            return self::severityKey($b, $a) <=> self::severityKey($a, $b);
        });

        return array_slice($rows, 0, max(0, $limit));
    }

    /**
     * « Que faire d'abord ? » : un logiciel par ligne, le plus urgent d'abord (vulnérabilité exploitée,
     * délai de correction dépassé, CVSS, postes). Les versions « action requise » sans vulnérabilité
     * listée complètent la liste.
     *
     * @param list<array<string, mixed>> $rows Vulnérabilités de la page (annotées par le suivi).
     * @param list<array<string, mixed>> $versionRows Statut des versions installées.
     * @return list<array{canonical_id: int, product: string, machines: int, cves: int, kev: int,
     *     overdue: int, max_cvss: ?float, kev_due: string, tickets_id: int, versions: list<string>, reason: string}>
     */
    public static function actionPlan(array $rows, array $versionRows, int $limit = self::TOP): array
    {
        $plan = [];
        foreach ($rows as $row) {
            $id = (int) $row['canonical_id'];
            $plan[$id] ??= self::emptyAction($id, (string) $row['product']);
            $item = &$plan[$id];
            $item['cves']++;
            $item['machines'] = max($item['machines'], (int) $row['machines']);
            $cvss = $row['cvss'] ?? null;
            if ($cvss !== null && ($item['max_cvss'] === null || $cvss > $item['max_cvss'])) {
                $item['max_cvss'] = (float) $cvss;
            }
            if (!empty($row['is_kev'])) {
                $item['kev']++;
                $due = (string) ($row['kev_due'] ?? '');
                if ($due !== '' && ($item['kev_due'] === '' || strcmp($due, $item['kev_due']) < 0)) {
                    $item['kev_due'] = $due;
                }
            }
            if (($row['remediation']['status'] ?? '') === RemediationRules::STATUS_OVERDUE) {
                $item['overdue']++;
            }
            if (!empty($row['priority'])) {
                $item['priority'] = true;
            }
            if ($item['tickets_id'] === 0) {
                // Issue #1963 : à défaut, le premier ticket de la CVE par entité.
                $item['tickets_id'] = (int) ($row['tickets_id'] ?? 0)
                    ?: (int) ($row['entity_tickets'][0]['id'] ?? 0);
            }
            unset($item);
        }
        foreach ($versionRows as $row) {
            if ($row['status'] !== VersionCurrencyRules::STATUS_ACTION) {
                continue;
            }
            $id = (int) $row['canonical_id'];
            $isNew = !isset($plan[$id]);
            $plan[$id] ??= self::emptyAction($id, (string) $row['product']);
            $plan[$id]['versions'][] = (string) $row['version'];
            if ($isNew || $plan[$id]['cves'] === 0) {
                $plan[$id]['machines'] += (int) $row['machines'];
            }
        }
        foreach ($plan as $id => $item) {
            $plan[$id]['reason'] = match (true) {
                $item['kev'] > 0                                         => self::REASON_KEV,
                $item['overdue'] > 0                                     => self::REASON_OVERDUE,
                $item['max_cvss'] !== null && $item['max_cvss'] >= 9.0 => self::REASON_CRITICAL,
                $item['priority']                                        => self::REASON_PRIORITY,
                $item['cves'] === 0                                      => self::REASON_VERSION,
                default                                                  => self::REASON_OTHER,
            };
            unset($plan[$id]['priority']);
        }
        $plan = array_values($plan);
        usort($plan, static function (array $a, array $b): int {
            return [$b['kev'], $b['overdue'], $b['max_cvss'] ?? -1.0, $b['cves'], $b['machines'], $a['product']]
                <=> [$a['kev'], $a['overdue'], $a['max_cvss'] ?? -1.0, $a['cves'], $a['machines'], $b['product']];
        });

        return array_slice($plan, 0, max(0, $limit));
    }

    /**
     * Versions installées qui demandent une action ou une mise à jour, les plus urgentes d'abord.
     *
     * @param list<array<string, mixed>> $versionRows
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function softwareToAct(array $versionRows, int $limit = 50): array
    {
        $order = [VersionCurrencyRules::STATUS_ACTION => 0, VersionCurrencyRules::STATUS_TO_UPDATE => 1];
        $rows = array_values(array_filter(
            $versionRows,
            static fn (array $row): bool => isset($order[$row['status']])
        ));
        usort($rows, static fn (array $a, array $b): int
            => [$order[$a['status']], $b['machines'], $a['product'], $a['version']]
            <=> [$order[$b['status']], $a['machines'], $b['product'], $b['version']]);

        return ['rows' => array_slice($rows, 0, max(0, $limit)), 'total' => count($rows)];
    }

    /**
     * Historique mensuel du suivi des corrections : vulnérabilités détectées et corrigées dans le
     * mois, et encore ouvertes à la fin du mois (ou à ce jour pour le mois en cours).
     *
     * @param iterable<array{date_first_seen: string, date_fixed: ?string, entities: list<int>,
     *     date_closed?: ?string}> $records
     * @param list<int> $activeEntities Entités visibles ; vide : tout le parc.
     * @return list<array{month: string, detected: int, fixed: int, open: int}>
     */
    public static function history(iterable $records, array $activeEntities, string $today, int $months = 6): array
    {
        $start = new \DateTimeImmutable(substr($today, 0, 7) . '-01');
        $history = [];
        for ($i = max(1, $months) - 1; $i >= 0; $i--) {
            $first = $start->modify("-$i month");
            $month = $first->format('Y-m');
            $end = $i === 0 ? $today : $first->format('Y-m-t');
            $history[$month] = ['month' => $month, 'detected' => 0, 'fixed' => 0, 'open' => 0, 'end' => $end];
        }
        foreach ($records as $record) {
            // Close : la source ne vise plus la version installée, ni ouverte ni corrigée.
            if (($record['date_closed'] ?? null) !== null) {
                continue;
            }
            if ($activeEntities !== [] && array_intersect($record['entities'], $activeEntities) === []) {
                continue;
            }
            $seen = substr($record['date_first_seen'], 0, 10);
            $fixed = $record['date_fixed'] === null ? null : substr($record['date_fixed'], 0, 10);
            foreach ($history as $month => $line) {
                if (str_starts_with($seen, $month)) {
                    $history[$month]['detected']++;
                }
                if ($fixed !== null && str_starts_with($fixed, $month)) {
                    $history[$month]['fixed']++;
                }
                $openAtEnd = $fixed === null || strcmp($fixed, $line['end']) > 0;
                if ($seen !== '' && strcmp($seen, $line['end']) <= 0 && $openAtEnd) {
                    $history[$month]['open']++;
                }
            }
        }

        return array_values(array_map(static function (array $line): array {
            unset($line['end']);

            return $line;
        }, $history));
    }

    /**
     * @return array{canonical_id: int, product: string, machines: int, cves: int, kev: int, overdue: int,
     *     max_cvss: ?float, kev_due: string, tickets_id: int, versions: list<string>, priority: bool, reason: string}
     */
    private static function emptyAction(int $canonicalId, string $product): array
    {
        return [
            'canonical_id' => $canonicalId,
            'product'      => $product,
            'machines'     => 0,
            'cves'         => 0,
            'kev'          => 0,
            'overdue'      => 0,
            'max_cvss'     => null,
            'kev_due'      => '',
            'tickets_id'   => 0,
            'versions'     => [],
            'priority'     => false,
            'reason'       => self::REASON_OTHER,
        ];
    }

    /**
     * Clé de tri des vulnérabilités les plus graves, du point de vue de $row face à $other : les
     * valeurs décroissantes sont lues dans $row, les croissantes (échéance, identifiant) dans $other.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $other
     * @return list<mixed>
     */
    private static function severityKey(array $row, array $other): array
    {
        return [
            $row['is_kev'],
            self::dueKey($other),
            $row['cvss'] ?? -1.0,
            $row['epss'] ?? -1.0,
            $row['machines'],
            $other['cve_id'],
        ];
    }

    /**
     * Clé de tri d'une échéance CISA : la plus proche d'abord, sans échéance en dernier.
     *
     * @param array{kev_due: string} $row
     */
    private static function dueKey(array $row): string
    {
        return $row['kev_due'] === '' ? '9999-12-31' : $row['kev_due'];
    }
}
