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

use ComputerType;
use Config;
use GlpiPlugin\Grcmanager\Config\Block\BackupProfilesBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Services\Backup\BackupProfileRules as Rules;
use Html;
use Session;

/**
 * Issue #1646 : profils de sauvegarde attendus par type d'actif (politique de sauvegarde, mesure
 * A.8.13) et écarts entre l'attendu et ce que la couverture des sauvegardes observe.
 *
 * - Les profils sont des réglages du plugin (onglet Parc de la configuration), valables pour toutes
 *   les entités, comme l'ancienneté admise par défaut.
 * - Les écarts sont calculés sur les actifs concernés de la couverture des sauvegardes, dans les
 *   entités de la session. Ils s'ajoutent à l'état principal sans le modifier : l'état, le taux de
 *   couverture et l'indicateur de risque ne changent pas.
 *
 * Droits : ceux de la couverture des sauvegardes (droit de la rubrique Sécurité du parc et lecture
 * des ordinateurs) ; modification de la rubrique pour enregistrer les profils.
 */
final class BackupProfiles
{
    public const CONFIG_KEY = 'backup_profiles';

    /** Mesure dont la fiche montre les profils. */
    public const CONTROL = 'A.8.13';

    /** Actifs en écart listés au plus sur la page. */
    public const MAX_ROWS = 300;

    /**
     * @return list<array{id: int, name: string, target: string, computertypes_id: int, critical_only: bool,
     *     max_age_hours: int, restore_months: int, retention_days: int, copies: int, offsite: bool,
     *     encrypted: bool}>
     */
    public static function getProfiles(): array
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::CONFIG_KEY]);

        return Rules::normalizeProfiles(json_decode((string) ($values[self::CONFIG_KEY] ?? ''), true));
    }

    /**
     * @param array<mixed> $profiles
     * @return list<array<string, mixed>> profils enregistrés
     */
    public static function setProfiles(array $profiles): array
    {
        $profiles = Rules::normalizeProfiles(array_values($profiles));
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::CONFIG_KEY => json_encode($profiles)]);

        return $profiles;
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * @return array<string, string>
     */
    public static function targetLabels(): array
    {
        return [
            Rules::TARGET_SERVER      => __('Servers', 'grcmanager'),
            Rules::TARGET_WORKSTATION => __('Workstations (computers that are not servers)', 'grcmanager'),
            Rules::TARGET_NETWORK     => __('Network devices', 'grcmanager'),
            Rules::TARGET_ALL         => __('All assets concerned', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function gapInfos(): array
    {
        return [
            Rules::GAP_NO_BACKUP      => [
                'label' => __('No successful backup', 'grcmanager'), 'color' => 'danger',
                'icon'  => 'ti ti-database-off',
            ],
            Rules::GAP_FREQUENCY      => [
                'label' => __('Backups less frequent than the profile', 'grcmanager'), 'color' => 'danger',
                'icon'  => 'ti ti-clock-x',
            ],
            Rules::GAP_RESTORE_NEVER  => [
                'label' => __('Restore never tested', 'grcmanager'), 'color' => 'warning',
                'icon'  => 'ti ti-help-circle',
            ],
            Rules::GAP_RESTORE_OLD    => [
                'label' => __('Restore test older than the profile', 'grcmanager'), 'color' => 'warning',
                'icon'  => 'ti ti-history',
            ],
            Rules::GAP_RESTORE_FAILED => [
                'label' => __('Restore test failed', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti ti-rotate-2',
            ],
        ];
    }

    /**
     * Types d'ordinateurs de GLPI proposés dans le formulaire (id => nom).
     *
     * @return array<int, string>
     */
    public static function computerTypes(): array
    {
        global $DB;

        $types = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => ComputerType::getTable(),
                'ORDER'  => ['name'],
                'LIMIT'  => 500,
            ]) as $row
        ) {
            $types[(int) $row['id']] = (string) $row['name'];
        }

        return $types;
    }

    /**
     * Profil décrit en clair : à qui il s'applique, ce que GLPI vérifie, ce qui est déclaré.
     *
     * @param array<string, mixed> $profile
     * @param array<int, string> $types
     * @return array<string, mixed>
     */
    public static function describe(array $profile, array $types): array
    {
        $target = self::targetLabels()[$profile['target']] ?? '';
        if ((int) $profile['computertypes_id'] > 0) {
            $target .= ' · ' . sprintf(
                __('type %s', 'grcmanager'),
                $types[(int) $profile['computertypes_id']] ?? '#' . (int) $profile['computertypes_id']
            );
        }
        if ($profile['critical_only']) {
            $target .= ' · ' . __('critical only', 'grcmanager');
        }
        $checked = [sprintf(
            __('Successful backup at least every %s', 'grcmanager'),
            BackupCoverage::formatHours((int) $profile['max_age_hours'])
        )];
        if ((int) $profile['restore_months'] > 0) {
            $checked[] = sprintf(
                _n(
                    'Restore test every %d month',
                    'Restore test every %d months',
                    (int) $profile['restore_months'],
                    'grcmanager'
                ),
                (int) $profile['restore_months']
            );
        }
        $declared = [];
        if ((int) $profile['retention_days'] > 0) {
            $declared[] = sprintf(
                _n('Retention %d day', 'Retention %d days', (int) $profile['retention_days'], 'grcmanager'),
                (int) $profile['retention_days']
            );
        }
        if ((int) $profile['copies'] > 0) {
            $declared[] = sprintf(
                _n('%d copy', '%d copies', (int) $profile['copies'], 'grcmanager'),
                (int) $profile['copies']
            );
        }
        if ($profile['offsite']) {
            $declared[] = __('Offsite, offline or immutable copy', 'grcmanager');
        }
        if ($profile['encrypted']) {
            $declared[] = __('Encrypted backups', 'grcmanager');
        }

        return [
            'id'       => (int) $profile['id'],
            'name'     => (string) $profile['name'],
            'target'   => $target,
            'checked'  => $checked,
            'declared' => $declared,
        ];
    }

    // ------------------------------------------------------------------ Écarts.

    /**
     * Ajoute à chaque actif de la couverture son profil et ses écarts (profile_id, profile_name,
     * profile_max_age_hours, profile_restore_months, profile_gaps). Ne touche pas à l'état principal.
     *
     * @param list<array<string, mixed>> $rows lignes de BackupCoverage (actifs concernés)
     * @param list<array<string, mixed>>|null $profiles null = profils enregistrés
     * @return list<array<string, mixed>>
     */
    public static function annotate(array $rows, ?array $profiles = null, ?string $now = null): array
    {
        $profiles ??= self::getProfiles();
        $now ??= Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        foreach ($rows as &$row) {
            $profile = $profiles === [] ? null : Rules::match($profiles, $row);
            $row['profile_id'] = (int) ($profile['id'] ?? 0);
            $row['profile_name'] = (string) ($profile['name'] ?? '');
            $row['profile_max_age_hours'] = (int) ($profile['max_age_hours'] ?? 0);
            $row['profile_restore_months'] = (int) ($profile['restore_months'] ?? 0);
            $restoreDate = (string) ($row['restore_date'] ?? '');
            $row['profile_gaps'] = $profile === null ? [] : Rules::gaps(
                [
                    'max_age_hours'  => (int) $profile['max_age_hours'],
                    'restore_months' => (int) $profile['restore_months'],
                ],
                [
                    'age_hours'      => $row['age_hours'] !== null ? (int) $row['age_hours'] : null,
                    'restore_date'   => $restoreDate !== '' ? $restoreDate : null,
                    'restore_failed' => (bool) ($row['restore_failed'] ?? false),
                ],
                $now
            );
        }
        unset($row);

        return $rows;
    }

    /**
     * Données du cadre « Profils de sauvegarde attendus » de la page de couverture.
     *
     * @param list<array<string, mixed>> $rows actifs concernés annotés (annotate())
     * @return array<string, mixed>
     */
    public static function pageData(array $rows): array
    {
        $profiles = self::getProfiles();
        $types = $profiles === [] ? [] : self::computerTypes();
        $gaps = array_values(array_filter($rows, static fn (array $row): bool => $row['profile_gaps'] !== []));
        usort(
            $gaps,
            static fn (array $a, array $b): int => [!$a['critical'], $a['name']] <=> [!$b['critical'], $b['name']]
        );
        $listed = [];
        foreach (array_slice($gaps, 0, self::MAX_ROWS) as $row) {
            $listed[] = [
                'name'       => (string) $row['name'],
                'url'        => (string) $row['url'],
                'critical'   => (bool) $row['critical'],
                'profile'    => (string) $row['profile_name'],
                'gaps'       => $row['profile_gaps'],
                'expected'   => BackupCoverage::formatHours((int) $row['profile_max_age_hours']),
                'age_label'  => $row['age_hours'] !== null ? BackupCoverage::formatHours((int) $row['age_hours']) : '',
            ];
        }

        return [
            'profiles'     => array_map(static fn (array $p): array => self::describe($p, $types), $profiles),
            'summary'      => Rules::summary($rows),
            'gap_infos'    => self::gapInfos(),
            'gaps'         => $listed,
            'total_gaps'   => count($gaps),
            'settings_url' => ConfigTabs::anchorUrl(BackupProfilesBlock::ANCHOR),
        ];
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * Preuve de la mesure A.8.13 : profils définis (vérifiés et déclarés) et écarts des actifs
     * concernés dans les entités de la session. Null pour une autre mesure ou sans les droits.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CONTROL || !BackupCoverage::canView()) {
            return null;
        }
        $page = self::pageData(self::annotate(BackupCoverage::concernedRows()));

        return [
            'profiles'     => $page['profiles'],
            'summary'      => $page['summary'],
            'note'         => sprintf(
                __('Computed on %s', 'grcmanager'),
                (string) Html::convDateTime(Session::getCurrentTime() ?? date('Y-m-d H:i:s'))
            ),
            'url'          => BackupCoverage::getSearchURL() . '#grc-backup-profiles',
            'settings_url' => $page['settings_url'],
        ];
    }
}
