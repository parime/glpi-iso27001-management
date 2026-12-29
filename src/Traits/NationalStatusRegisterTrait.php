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

namespace GlpiPlugin\Grcmanager\Traits;

use Document_Item;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Recyf\RecyfRules;
use Session;

/**
 * Registre national dont les états se saisissent aussi dans le tableau (BSI C5 #1872, Cyber Essentials
 * #1884) : droits qui suivent l'activation du référentiel, suivi d'une fiche, saisie en lot, carte du
 * tableau de bord et évaluation par référentiel. Complète NationalRegisterTrait et
 * NationalCodeRegisterTrait ; la classe donne ses lignes (lineFor()).
 */
trait NationalStatusRegisterTrait
{
    abstract public static function isFrameworkEnabled(): bool;

    /** Adresse du réglage des entités dans la configuration du plugin. */
    abstract public static function configUrl(): string;

    /**
     * Ligne affichée d'une fiche : code, titre et repères propres au référentiel, puis trackingLine().
     *
     * @param array<string, mixed> $row
     * @param array<int, int> $documents voir documentCounts()
     * @return array<string, mixed>
     */
    abstract protected static function lineFor(array $row, string $today, array $documents = []): array;

    /**
     * Mesures de l'Annexe A reliées à une fiche (indicatif).
     *
     * @return list<string>
     */
    abstract protected static function annexACodesOf(string $code): array;

    // ------------------------------------------------------------------
    // Droits : référentiel activé, et catalogue fixe (ni création ni suppression)
    // ------------------------------------------------------------------

    public static function canView(): bool
    {
        return self::isFrameworkEnabled() && (bool) parent::canView();
    }

    public static function canUpdate(): bool
    {
        return self::isFrameworkEnabled() && (bool) parent::canUpdate();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(): bool
    {
        return false;
    }

    public static function canPurge(): bool
    {
        return false;
    }

    // ------------------------------------------------------------------
    // Saisie en lot
    // ------------------------------------------------------------------

    /**
     * États choisis dans le tableau du registre. Chaque fiche est contrôlée (droit de modifier et
     * entité) ; les états inconnus ou inchangés sont ignorés.
     *
     * @param array<mixed> $statuses id de la fiche => état
     * @param array<mixed> $before id de la fiche => état affiché : une ligne non touchée n'écrase pas la
     *                             saisie faite entre-temps par une autre personne
     * @return int nombre de fiches modifiées
     */
    public static function saveStatuses(array $statuses, array $before = []): int
    {
        $updated = 0;
        foreach ($statuses as $id => $status) {
            $item = new self();
            if (
                !in_array($status, AcnRules::STATUSES, true)
                || ($before[$id] ?? null) === $status
                || !$item->can((int) $id, UPDATE)
                || $item->fields['implementation_status'] === $status
            ) {
                continue;
            }
            $updated += $item->update(['id' => (int) $id, 'implementation_status' => $status]) ? 1 : 0;
        }

        return $updated;
    }

    // ------------------------------------------------------------------
    // Lignes du registre
    // ------------------------------------------------------------------

    /**
     * Nombre de documents joints à chaque fiche.
     *
     * @return array<int, int>
     */
    protected static function documentCounts(): array
    {
        global $DB;

        $counts = [];
        foreach (
            $DB->request([
                'SELECT' => ['items_id'],
                'FROM'   => Document_Item::getTable(),
                'WHERE'  => ['itemtype' => self::class],
            ]) as $row
        ) {
            $counts[(int) $row['items_id']] = ($counts[(int) $row['items_id']] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Suivi d'une fiche, commun à tous les référentiels.
     *
     * @param array<string, mixed> $row
     * @param array<int, int> $documents voir documentCounts()
     * @return array<string, mixed>
     */
    protected static function trackingLine(array $row, string $today, array $documents): array
    {
        $usersId = (int) $row['users_id'];
        $applicability = AcnRules::normalizeApplicability($row['applicability']);
        $status = AcnRules::normalizeStatus($row['implementation_status']);

        return [
            'id'                  => (int) $row['id'],
            'url'                 => self::getFormURLWithID((int) $row['id']),
            'applicability'       => $applicability,
            'applicability_label' => Control::getApplicabilities()[$applicability],
            'applicable'          => AcnRules::isApplicable($row),
            'justification'       => (string) ($row['justification'] ?? ''),
            'status'              => $status,
            'status_label'        => Control::getImplementationStatuses()[$status],
            'owner'               => $usersId > 0 ? getUserName($usersId) : '',
            'due_date'            => (string) ($row['due_date'] ?? ''),
            'overdue'             => AcnRules::isOverdue($row, $today),
            'documents'           => $documents[(int) $row['id']] ?? 0,
        ];
    }

    /**
     * Mesures de l'Annexe A liées (indicatif), dans la SoA suivie par l'entité ; aucune si ISO 27001 est
     * désactivé ou sans le droit de lire les mesures.
     *
     * @param list<string> $codes
     * @return list<array{code: string, title: string, url: string}>
     */
    protected static function annexAReferences(int $entityId, array $codes): array
    {
        if (!FrameworkConfig::isEnabled(FrameworkSelection::ISO27001) || !Control::canView()) {
            return [];
        }
        $controlIds = EntityPerimeter::controlIdsByCode($entityId);

        return array_map(static fn (string $code): array => [
            'code'  => $code,
            'title' => Control::getControlTitle($code),
            'url'   => isset($controlIds[$code]) ? Control::getFormURLWithID($controlIds[$code]) : '',
        ], $codes);
    }

    // ------------------------------------------------------------------
    // Cartes et évaluation
    // ------------------------------------------------------------------

    /** Registre de l'entité active (ou premier accessible) ; null sans droit ni registre. */
    protected static function currentRegister(): ?int
    {
        return self::canView() ? self::selectedRegister(self::availableRegisters(), null) : null;
    }

    /**
     * Accès au registre et à son réglage, pour la carte de la page Référentiels.
     *
     * @return array{register_url: string, has_register: bool, config_url: string, can_configure: bool}
     */
    protected static function cardAccess(): array
    {
        return [
            'register_url'  => self::getSearchURL(),
            'has_register'  => self::availableRegisters() !== [],
            'config_url'    => self::configUrl(),
            'can_configure' => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE),
        ];
    }

    /**
     * Carte du tableau de bord : taux de mise en œuvre du registre de l'entité active. Refuse
     * d'elle-même toute donnée sans droit ou référentiel désactivé.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function dashboardCard(array $params = []): array
    {
        $card = ['number' => 0, 'label' => $params['label'] ?? '', 'icon' => self::getIcon()];
        $entityId = self::currentRegister();
        if ($entityId === null) {
            return $card;
        }
        $summary = RecyfRules::summary(self::registerRows($entityId), date('Y-m-d'));

        return ['number' => (int) round($summary['rate'] ?? 0), 'url' => self::getSearchURL()] + $card;
    }

    /**
     * Cadre de la fiche d'une mesure de l'Annexe A : fiches reliées et leur état. Null sans droit, sans
     * registre ou sans fiche reliée.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $annexACode): ?array
    {
        $entityId = self::currentRegister();
        $lines = [];
        foreach ($entityId === null ? [] : self::registerRows($entityId) as $row) {
            if (in_array($annexACode, self::annexACodesOf((string) $row['code']), true)) {
                $lines[] = self::lineFor($row, date('Y-m-d'));
            }
        }

        return $lines === [] ? null : ['lines' => $lines, 'url' => self::getSearchURL()];
    }

    /**
     * Mesures de l'évaluation par référentiel : les fiches du registre accessible, avec leur état de
     * preuve. Null sans droit, sans registre ou référentiel désactivé.
     *
     * @param callable(int): string $evidenceOf état de preuve d'une fiche
     * @return list<array<string, mixed>>|null
     */
    public static function assessmentMeasures(callable $evidenceOf): ?array
    {
        $entityId = self::currentRegister();
        if ($entityId === null) {
            return null;
        }
        $measures = [];
        foreach (self::registerRows($entityId) as $row) {
            $line = self::lineFor($row, date('Y-m-d'));
            $measures[] = [
                'code'                  => $line['code'],
                'id'                    => $line['id'],
                'title'                 => $line['title'],
                'url'                   => $line['url'],
                'status_label'          => $line['status_label'],
                'applicable'            => $line['applicable'],
                'implementation_status' => $line['status'],
                'evidence'              => $evidenceOf($line['id']),
            ];
        }

        return $measures;
    }
}
