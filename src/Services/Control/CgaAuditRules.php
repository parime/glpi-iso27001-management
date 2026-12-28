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

namespace GlpiPlugin\Grcmanager\Services\Control;

use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;

/**
 * Issue #1908 : preuves tirées de l'audit de configuration du plugin Configuration GLPI Auto (CGA,
 * clé « configurationglpiauto », parime/Configuration-glpi-auto). Règles pures, sans GLPI ; la
 * lecture des tables de CGA, en lecture seule, est dans \GlpiPlugin\Grcmanager\CgaAuditEvidence.
 *
 * Données lues (CGA 1.30.0 et suivantes) : la table des photos d'audit, une ligne par jour au plus,
 * avec la date, la note de durcissement et le statut de chaque contrôle (ok, warning, critical,
 * na). CGA n'y garde ni le détail des constats, ni le nombre d'écarts avec le Blueprint : le détail
 * se lit sur sa page d'audit.
 *
 * Une photo plus vieille que la durée de validité réglée n'est plus une preuve (règle de date de
 * l'issue #145) : elle reste affichée pour information, sans compter et sans proposer d'écart.
 */
final class CgaAuditRules
{
    public const PLUGIN_KEY = 'configurationglpiauto';

    /** Tables de CGA lues par GRC, jamais écrites. */
    public const RUNS_TABLE = 'glpi_plugin_configurationglpiauto_auditruns';
    public const HISTORY_TABLE = 'glpi_plugin_configurationglpiauto_history';

    /** Droits exigés par la page d'audit de CGA (front/audit.php) : les deux, en lecture. */
    public const CGA_RIGHT = 'plugin_configurationglpiauto_config';
    public const CORE_RIGHT = 'config';

    /** Statuts enregistrés par CGA (HardeningScore). */
    public const STATUS_OK = 'ok';
    public const STATUS_WARNING = 'warning';
    public const STATUS_CRITICAL = 'critical';
    public const STATUS_NOT_APPLICABLE = 'na';

    /** Ordre d'affichage : ce qui demande une action d'abord. */
    private const ORDER = [
        self::STATUS_CRITICAL       => 0,
        self::STATUS_WARNING        => 1,
        self::STATUS_OK             => 2,
        self::STATUS_NOT_APPLICABLE => 3,
    ];

    /** Dérive par rapport au dernier Blueprint appliqué. */
    public const DRIFT_CHECK = 'blueprint_drift';

    public const DEFAULT_MAX_AGE_DAYS = 30;
    public const MAX_AGE_LIMIT = 365;

    /** Audits de suite en échec critique avant de proposer un écart : un échec passager n'en est pas un. */
    public const GAP_MIN_RUNS = 2;

    /** Photos relues pour dater le début d'un échec. */
    public const HISTORY_RUNS = 100;

    /**
     * Correspondance par défaut : contrôle de CGA => mesures de l'Annexe A. Les contrôles sans
     * mesure évidente sont proposés dans les réglages, sans rattachement.
     */
    public const DEFAULT_MAPPING = [
        'default_credentials_still_active' => ['A.5.17', 'A.8.2', 'A.8.5'],
        'weak_password_policy'             => ['A.5.17', 'A.8.5'],
        'privileged_accounts_without_2fa'  => ['A.8.2', 'A.8.5'],
        'privileged_accounts_review'       => ['A.5.18', 'A.8.2'],
        'session_security'                 => ['A.8.5'],
        'failed_logins'                    => ['A.8.5', 'A.8.15'],
        'blueprint_drift'                  => ['A.8.9', 'A.8.32'],
        'software_versions'                => ['A.8.8', 'A.8.9'],
        'end_of_life'                      => ['A.8.8'],
        'antivirus'                        => ['A.8.7'],
        'non_production_instance'          => ['A.8.31'],
        'ghost_assets'                     => ['A.5.9'],
        'incomplete_assets'                => ['A.5.9'],
        'network_consistency'              => [],
        'notifications_disabled'           => [],
        'mail_collectors'                  => [],
    ];

    public static function isCheckKey(string $key): bool
    {
        return preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) === 1;
    }

    /**
     * Réglages enregistrés, bornés et nettoyés. « mapping » ne garde que les contrôles modifiés par
     * l'administrateur ; les autres suivent la correspondance par défaut.
     *
     * @param mixed $stored Tableau décodé du réglage.
     * @return array{enabled: bool, max_age_days: int, mapping: array<string, list<string>>}
     */
    public static function settings(mixed $stored): array
    {
        $stored = is_array($stored) ? $stored : [];

        return [
            'enabled'      => !array_key_exists('enabled', $stored) || (bool) $stored['enabled'],
            'max_age_days' => self::maxAge($stored['max_age_days'] ?? null),
            'mapping'      => self::cleanMapping($stored['mapping'] ?? []),
        ];
    }

    public static function maxAge(mixed $days): int
    {
        return is_numeric($days) && (int) $days > 0
            ? min(self::MAX_AGE_LIMIT, (int) $days)
            : self::DEFAULT_MAX_AGE_DAYS;
    }

    /**
     * Ne garde que des clés de contrôle bien formées et de vraies mesures de l'Annexe A, sans
     * doublon, dans l'ordre du catalogue.
     *
     * @return array<string, list<string>>
     */
    public static function cleanMapping(mixed $mapping): array
    {
        $clean = [];
        foreach (is_array($mapping) ? $mapping : [] as $key => $codes) {
            if (!self::isCheckKey((string) $key)) {
                continue;
            }
            $codes = array_filter(is_array($codes) ? $codes : [], 'is_string');
            $clean[(string) $key] = array_values(array_intersect(
                array_map(strval(...), array_keys(ControlCatalogDefaults::CONTROLS)),
                $codes
            ));
        }

        return $clean;
    }

    /**
     * Correspondance appliquée : celle par défaut, remplacée contrôle par contrôle par celle réglée.
     *
     * @param array<string, list<string>> $custom
     * @return array<string, list<string>>
     */
    public static function mapping(array $custom): array
    {
        return array_merge(self::DEFAULT_MAPPING, $custom);
    }

    /**
     * Ce qui diffère de la correspondance par défaut, seul enregistré : une correspondance ajoutée
     * par une prochaine version du plugin s'applique ainsi aux contrôles jamais modifiés.
     *
     * @param array<string, list<string>> $mapping
     * @return array<string, list<string>>
     */
    public static function customMapping(array $mapping): array
    {
        return array_filter(
            $mapping,
            static fn (array $codes, string $key): bool => ($codes !== (self::DEFAULT_MAPPING[$key] ?? [])),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Contrôles de CGA rattachés à une mesure.
     *
     * @param array<string, list<string>> $mapping
     * @return list<string>
     */
    public static function checksFor(string $code, array $mapping): array
    {
        return array_map(strval(...), array_keys(array_filter(
            $mapping,
            static fn (array $codes): bool => in_array($code, $codes, true)
        )));
    }

    /**
     * Photo d'audit lue en base, ou null si elle n'est pas exploitable (date absente, statuts
     * illisibles). Un statut inconnu est écarté : il ne vaut jamais « réussi ».
     *
     * @param array<string, mixed> $row
     * @return array{date: string, score: ?int, statuses: array<string, string>}|null
     */
    public static function run(array $row): ?array
    {
        $date = (string) ($row['date_creation'] ?? '');
        $decoded = json_decode((string) ($row['statuses'] ?? ''), true);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date) !== 1 || !is_array($decoded)) {
            return null;
        }
        $statuses = [];
        foreach ($decoded as $key => $status) {
            if (self::isCheckKey((string) $key) && is_string($status) && isset(self::ORDER[$status])) {
                $statuses[(string) $key] = $status;
            }
        }
        $score = $row['score'] ?? null;

        return [
            'date'     => $date,
            'score'    => is_numeric($score) ? max(0, min(100, (int) $score)) : null,
            'statuses' => $statuses,
        ];
    }

    /** Dernier jour où l'audit de cette date compte comme preuve (inclus, comme l'issue #145). */
    public static function validUntil(string $date, int $maxAgeDays): string
    {
        return date('Y-m-d', (int) strtotime(substr($date, 0, 10) . ' +' . $maxAgeDays . ' days'));
    }

    public static function isExpired(string $date, int $maxAgeDays, string $today): bool
    {
        return EvidenceValidity::status(self::validUntil($date, $maxAgeDays), $today, 0)
            === EvidenceValidity::STATUS_EXPIRED;
    }

    /**
     * Depuis quand un contrôle a son statut actuel : date du plus ancien audit de la série en cours,
     * et nombre d'audits de cette série.
     *
     * @param list<array{date: string, score: ?int, statuses: array<string, string>}> $runs
     *     Du plus récent au plus ancien.
     * @return array{since: string, runs: int}
     */
    public static function streak(string $key, array $runs): array
    {
        $status = $runs[0]['statuses'][$key] ?? null;
        $since = '';
        $count = 0;
        foreach ($runs as $run) {
            if ($status === null || ($run['statuses'][$key] ?? null) !== $status) {
                break;
            }
            $since = $run['date'];
            $count++;
        }

        return ['since' => $since, 'runs' => $count];
    }

    /**
     * Écart à proposer : contrôle critique au dernier audit, encore valable, et à celui d'avant.
     *
     * @param list<array{date: string, score: ?int, statuses: array<string, string>}> $runs
     */
    public static function gapDue(string $key, array $runs, int $maxAgeDays, string $today): bool
    {
        return isset($runs[0])
            && ($runs[0]['statuses'][$key] ?? '') === self::STATUS_CRITICAL
            && !self::isExpired($runs[0]['date'], $maxAgeDays, $today)
            && self::streak($key, $runs)['runs'] >= self::GAP_MIN_RUNS;
    }

    /**
     * Preuve d'une mesure, ou null si aucun contrôle du dernier audit ne la concerne.
     *
     * @param list<array{date: string, score: ?int, statuses: array<string, string>}> $runs
     *     Du plus récent au plus ancien.
     * @param array<string, list<string>> $mapping Correspondance appliquée (mapping()).
     * @param bool $blueprintApplied Un Blueprint a déjà été appliqué : sinon CGA note la dérive
     *     « ok » faute de référence, ce qui ne prouve rien.
     * @return array{date: string, valid_until: string, expired: bool, assessed: bool, score: ?int,
     *     score_color: string, checks: list<array{key: string, status: string, since: string, runs: int,
     *     gap_due: bool, no_blueprint: bool}>}|null
     */
    public static function evidence(
        string $code,
        array $runs,
        array $mapping,
        int $maxAgeDays,
        string $today,
        bool $blueprintApplied
    ): ?array {
        if ($runs === []) {
            return null;
        }
        $last = $runs[0];
        $checks = [];
        foreach (self::checksFor($code, $mapping) as $key) {
            $status = $last['statuses'][$key] ?? null;
            if ($status === null) {
                continue;
            }
            $noBlueprint = $key === self::DRIFT_CHECK && !$blueprintApplied;
            $checks[] = [
                'key'          => $key,
                'status'       => $noBlueprint ? self::STATUS_NOT_APPLICABLE : $status,
                'gap_due'      => !$noBlueprint && self::gapDue($key, $runs, $maxAgeDays, $today),
                'no_blueprint' => $noBlueprint,
            ] + self::streak($key, $runs);
        }
        if ($checks === []) {
            return null;
        }
        usort($checks, static fn (array $a, array $b): int => self::ORDER[$a['status']] <=> self::ORDER[$b['status']]);

        return [
            'date'        => $last['date'],
            'valid_until' => self::validUntil($last['date'], $maxAgeDays),
            'expired'     => self::isExpired($last['date'], $maxAgeDays, $today),
            'assessed'    => array_filter(
                $checks,
                static fn (array $check): bool => $check['status'] !== self::STATUS_NOT_APPLICABLE
            ) !== [],
            'score'       => $last['score'],
            'score_color' => self::scoreColor($last['score']),
            'checks'      => $checks,
        ];
    }

    /** Mêmes seuils que la page d'audit de CGA : 80 et 50. */
    public static function scoreColor(?int $score): string
    {
        return match (true) {
            $score === null => 'secondary',
            $score >= 80    => 'success',
            $score >= 50    => 'warning',
            default         => 'danger',
        };
    }
}
