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

namespace GlpiPlugin\Grcmanager\Services\Backup;

/**
 * Issue #1646 : logique pure des profils de sauvegarde attendus (politique de sauvegarde, mesure
 * A.8.13), sans base de données.
 *
 * Un profil vise une famille d'actifs (serveurs, postes, matériels réseau ou tous), éventuellement
 * un type d'ordinateur de GLPI et les seuls actifs critiques. Il décrit l'attendu :
 * - vérifié par GLPI : fréquence des sauvegardes (âge maximal de la dernière réussite) et
 *   fréquence des tests de restauration ;
 * - déclaratif (affiché comme tel, jamais vérifié) : rétention, nombre de copies, copie hors site
 *   ou immuable, chiffrement.
 *
 * Les écarts au profil s'ajoutent à l'état principal de l'actif sans le modifier : l'état, le taux
 * de couverture et l'indicateur de risque restent calculés sur le RPO (BackupCoverageRules).
 *
 * Compatibilité #1618 (dernière copie hors ligne) : la copie hors site reste déclarative ici ; le
 * jour où l'actif aura une date de dernière copie hors ligne, gaps() pourra la vérifier par une
 * clé « last_offline_copy » des observations, sans changer la forme des profils.
 */
final class BackupProfileRules
{
    /** Familles d'actifs visées. */
    public const TARGET_ALL = 'all';
    public const TARGET_SERVER = 'server';
    public const TARGET_WORKSTATION = 'workstation';
    public const TARGET_NETWORK = 'network';
    public const TARGETS = [self::TARGET_SERVER, self::TARGET_WORKSTATION, self::TARGET_NETWORK, self::TARGET_ALL];

    /** Écarts vérifiés. */
    public const GAP_NO_BACKUP = 'no_backup';
    public const GAP_FREQUENCY = 'frequency';
    public const GAP_RESTORE_NEVER = 'restore_never';
    public const GAP_RESTORE_OLD = 'restore_old';
    public const GAP_RESTORE_FAILED = 'restore_failed';

    /** Bornes. */
    public const MAX_PROFILES = 30;
    public const MAX_NAME = 100;
    public const DEFAULT_MAX_AGE_HOURS = 24;
    public const MAX_AGE_HOURS = BackupCoverageRules::MAX_AGE_HOURS;
    public const MAX_RESTORE_MONTHS = BackupCoverageRules::MAX_RESTORE_MONTHS;
    public const MAX_RETENTION_DAYS = 3650;
    public const MAX_COPIES = 9;

    /**
     * Profils relus d'une valeur stockée ou soumise : champs bornés, lignes sans nom ignorées
     * (ligne vide du formulaire) ou supprimées (case « delete »), identifiants stables et uniques.
     *
     * @return list<array{id: int, name: string, target: string, computertypes_id: int, critical_only: bool,
     *     max_age_hours: int, restore_months: int, retention_days: int, copies: int, offsite: bool,
     *     encrypted: bool}>
     */
    public static function normalizeProfiles(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $profiles = [];
        $used = [];
        $pending = [];
        foreach ($raw as $entry) {
            if (!is_array($entry) || !empty($entry['delete'])) {
                continue;
            }
            $name = trim(is_scalar($entry['name'] ?? null) ? (string) $entry['name'] : '');
            if ($name === '') {
                continue;
            }
            $target = is_string($entry['target'] ?? null) && in_array($entry['target'], self::TARGETS, true)
                ? $entry['target'] : self::TARGET_ALL;
            $profile = [
                'id'               => self::bounded($entry['id'] ?? 0, 0, PHP_INT_MAX, 0),
                'name'             => mb_substr($name, 0, self::MAX_NAME),
                'target'           => $target,
                // Un type d'ordinateur n'a pas de sens pour les matériels réseau.
                'computertypes_id' => $target === self::TARGET_NETWORK
                    ? 0 : self::bounded($entry['computertypes_id'] ?? 0, 0, PHP_INT_MAX, 0),
                'critical_only'    => !empty($entry['critical_only']),
                'max_age_hours'    => self::bounded(
                    $entry['max_age_hours'] ?? null,
                    1,
                    self::MAX_AGE_HOURS,
                    self::DEFAULT_MAX_AGE_HOURS
                ),
                'restore_months'   => self::bounded($entry['restore_months'] ?? 0, 0, self::MAX_RESTORE_MONTHS, 0),
                'retention_days'   => self::bounded($entry['retention_days'] ?? 0, 0, self::MAX_RETENTION_DAYS, 0),
                'copies'           => self::bounded($entry['copies'] ?? 0, 0, self::MAX_COPIES, 0),
                'offsite'          => !empty($entry['offsite']),
                'encrypted'        => !empty($entry['encrypted']),
            ];
            if ($profile['id'] > 0 && !isset($used[$profile['id']])) {
                $used[$profile['id']] = true;
            } else {
                $pending[count($profiles)] = true;
            }
            $profiles[] = $profile;
            if (count($profiles) >= self::MAX_PROFILES) {
                break;
            }
        }
        // Nouveaux profils (ou identifiant en double) : identifiant suivant le plus grand connu.
        $next = $used === [] ? 1 : max(array_keys($used)) + 1;
        foreach (array_keys($pending) as $index) {
            $profiles[$index]['id'] = $next++;
        }

        return $profiles;
    }

    private static function bounded(mixed $value, int $min, int $max, int $default): int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    /**
     * Le profil vise-t-il cet actif ?
     *
     * @param array{target: string, computertypes_id: int, critical_only: bool} $profile
     * @param array{kind: string, is_server: bool, critical: bool, type_id?: int} $asset
     */
    public static function applies(array $profile, array $asset): bool
    {
        $network = ($asset['kind'] ?? '') === 'network';
        $family = match ($profile['target']) {
            self::TARGET_SERVER      => !$network && (bool) $asset['is_server'],
            self::TARGET_WORKSTATION => !$network && !(bool) $asset['is_server'],
            self::TARGET_NETWORK     => $network,
            default                  => true,
        };
        if (!$family || ($profile['critical_only'] && !(bool) $asset['critical'])) {
            return false;
        }

        return $profile['computertypes_id'] === 0
            || (!$network && (int) ($asset['type_id'] ?? 0) === $profile['computertypes_id']);
    }

    /**
     * Profil d'un actif : le plus précis de ceux qui le visent (type d'ordinateur, puis famille,
     * puis actifs critiques seulement) ; à précision égale, le premier de la liste. Null sans profil.
     *
     * @param list<array<string, mixed>> $profiles profils normalisés
     * @param array<string, mixed> $asset
     * @return array<string, mixed>|null
     */
    public static function match(array $profiles, array $asset): ?array
    {
        $best = null;
        $bestScore = -1;
        foreach ($profiles as $profile) {
            /** @var array{target: string, computertypes_id: int, critical_only: bool} $profile */
            /** @var array{kind: string, is_server: bool, critical: bool, type_id?: int} $asset */
            if (!self::applies($profile, $asset)) {
                continue;
            }
            $score = ($profile['computertypes_id'] > 0 ? 4 : 0)
                + ($profile['target'] !== self::TARGET_ALL ? 2 : 0)
                + ($profile['critical_only'] ? 1 : 0);
            if ($score > $bestScore) {
                $best = $profile;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Écarts vérifiables entre le profil et l'observé : âge de la dernière sauvegarde réussie, et
     * dernier test de restauration si le profil en attend un.
     *
     * @param array{max_age_hours: int, restore_months: int} $profile
     * @param array{age_hours: ?int, restore_date: ?string, restore_failed: bool} $observed
     * @return list<string> codes GAP_*
     */
    public static function gaps(array $profile, array $observed, string $now): array
    {
        $gaps = [];
        $age = $observed['age_hours'];
        if ($age === null) {
            $gaps[] = self::GAP_NO_BACKUP;
        } elseif ($age > $profile['max_age_hours']) {
            $gaps[] = self::GAP_FREQUENCY;
        }
        if ($profile['restore_months'] > 0) {
            $restore = BackupCoverageRules::restoreStatus(
                $observed['restore_date'],
                $observed['restore_failed'],
                $now,
                $profile['restore_months']
            );
            $gap = match ($restore) {
                BackupCoverageRules::RESTORE_NEVER  => self::GAP_RESTORE_NEVER,
                BackupCoverageRules::RESTORE_OLD    => self::GAP_RESTORE_OLD,
                BackupCoverageRules::RESTORE_FAILED => self::GAP_RESTORE_FAILED,
                default                             => null,
            };
            if ($gap !== null) {
                $gaps[] = $gap;
            }
        }

        return $gaps;
    }

    /**
     * Synthèse : actifs avec un profil, conformes, en écart, sans profil.
     *
     * @param list<array{profile_id: int, profile_gaps: list<string>}> $rows
     * @return array{with_profile: int, compliant: int, gaps: int, without_profile: int}
     */
    public static function summary(array $rows): array
    {
        $summary = ['with_profile' => 0, 'compliant' => 0, 'gaps' => 0, 'without_profile' => 0];
        foreach ($rows as $row) {
            if ($row['profile_id'] === 0) {
                $summary['without_profile']++;
                continue;
            }
            $summary['with_profile']++;
            $summary[$row['profile_gaps'] === [] ? 'compliant' : 'gaps']++;
        }

        return $summary;
    }
}
