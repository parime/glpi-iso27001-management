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

namespace GlpiPlugin\Grcmanager\Services\Scanner;

use GlpiPlugin\Grcmanager\Services\Cve\RemediationRules;

/**
 * Issue #841 : suivi des constats d'un import à l'autre, délai de correction et dédoublonnage avec
 * les vulnérabilités déjà connues du parc. Fonctions pures, sans base ni session.
 */
final class ScannerTracking
{
    public const STATUS_NEW = 'new';
    public const STATUS_PERSISTENT = 'persistent';
    public const STATUS_FIXED = 'fixed';

    /** Constat écrit par un import : apparu (ou réapparu), persistant, ou rapport plus ancien. */
    public const STORE_NEW = 'new';
    public const STORE_PERSISTENT = 'persistent';
    public const STORE_OLDER = 'older';

    /**
     * État d'un constat : apparu à sa dernière analyse, persistant depuis sa première détection, ou
     * corrigé. « days » : jours depuis la première détection (ouvert) ou jusqu'à la correction.
     *
     * @param array<string, mixed> $row ligne de la table des constats
     * @return array{status: string, days: int}
     */
    public static function status(array $row, string $today): array
    {
        $first = substr((string) ($row['first_seen'] ?? ''), 0, 10);
        if ((int) ($row['is_resolved'] ?? 0) === 1) {
            $fixed = substr((string) ($row['date_resolved'] ?? ''), 0, 10);

            return [
                'status' => self::STATUS_FIXED,
                'days'   => $first !== '' && $fixed !== '' ? max(0, RemediationRules::daysBetween($first, $fixed)) : 0,
            ];
        }
        $days = $first !== '' ? max(0, RemediationRules::daysBetween($first, $today)) : 0;
        $status = (string) ($row['first_seen'] ?? '') === (string) ($row['last_seen'] ?? '')
            ? self::STATUS_NEW
            : self::STATUS_PERSISTENT;

        return ['status' => $status, 'days' => $days];
    }

    /**
     * Enregistrement attendu par RemediationRules::state() pour un constat : délai compté depuis la
     * première détection, niveau de la politique d'après le score (KEV prioritaire), fin à la date
     * de correction.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function remediationRecord(array $row, bool $isKev, bool $isCritical = false): array
    {
        $start = substr((string) ($row['first_seen'] ?? ''), 0, 10);
        $source = (string) ($row['score_source'] ?? '');
        $score = $source === ScannerReports::SCORE_UNKNOWN ? null : (float) ($row['severity'] ?? 0);
        $fixed = (int) ($row['is_resolved'] ?? 0) === 1 ? substr((string) ($row['date_resolved'] ?? ''), 0, 10) : '';

        return [
            'date_start'   => $start,
            'date_level'   => $start,
            'date_fixed'   => $fixed !== '' ? $fixed : null,
            'level'        => RemediationRules::level($score, $isKev),
            'is_critical'  => $isCritical,
            'previous_due' => null,
        ];
    }

    /**
     * Doublons d'un ensemble de constats ouverts : CVE déjà connues du parc pour le même ordinateur
     * (veille des logiciels, EDR), et même CVE sur le même ordinateur vue par un autre scanner.
     *
     * Un constat « déjà connu » a toutes ses CVE connues du parc pour cet ordinateur ; un constat
     * « en double » a toutes ses CVE déjà portées par un constat d'un autre scanner gardé avant lui
     * (les plus graves d'abord). Un constat sans CVE n'est jamais un doublon.
     *
     * @param list<array<string, mixed>>        $rows    constats (id, computers_id, scanner, severity, cve_list)
     * @param array<int, array<string, true>>   $known   ordinateur => CVE connues du parc
     * @return array<int, array{park: list<string>, scanners: list<string>, known: bool, duplicate: bool}>
     *     par identifiant de constat
     */
    public static function duplicates(array $rows, array $known): array
    {
        usort(
            $rows,
            static fn (array $a, array $b): int => [(float) $b['severity'], (int) $a['id']]
                <=> [(float) $a['severity'], (int) $b['id']]
        );
        $seen = [];
        $result = [];
        foreach ($rows as $row) {
            $computer = (int) $row['computers_id'];
            $cves = array_values(array_unique(array_map('strval', $row['cve_list'] ?? [])));
            $park = [];
            $scanners = [];
            $otherCves = [];
            foreach ($computer > 0 ? $cves : [] as $cve) {
                if (isset($known[$computer][$cve])) {
                    $park[] = $cve;
                }
                foreach (array_keys($seen[$computer][$cve] ?? []) as $scanner) {
                    if ($scanner !== (string) $row['scanner']) {
                        $scanners[$scanner] = true;
                        $otherCves[$cve] = true;
                    }
                }
            }
            $result[(int) $row['id']] = [
                'park'      => $park,
                'scanners'  => array_map('strval', array_keys($scanners)),
                'known'     => $cves !== [] && count($park) === count($cves),
                'duplicate' => $cves !== [] && count($otherCves) === count($cves),
            ];
            if ($computer > 0) {
                foreach ($cves as $cve) {
                    $seen[$computer][$cve][(string) $row['scanner']] = true;
                }
            }
        }

        return $result;
    }

    /**
     * Constats ouverts à compter pour un ordinateur, sans ceux déjà connus du parc ni les doublons
     * d'un autre scanner.
     *
     * @param list<array<string, mixed>>      $rows
     * @param array<int, array<string, true>> $known
     * @return array{findings: list<array<string, mixed>>, known: int, duplicates: int}
     */
    public static function uniqueOpen(array $rows, array $known): array
    {
        $flags = self::duplicates($rows, $known);
        $kept = [];
        $countKnown = 0;
        $countDuplicates = 0;
        foreach ($rows as $row) {
            $flag = $flags[(int) $row['id']] ?? null;
            if ($flag !== null && $flag['known']) {
                $countKnown++;
            } elseif ($flag !== null && $flag['duplicate']) {
                $countDuplicates++;
            } else {
                $kept[] = $row;
            }
        }

        return ['findings' => $kept, 'known' => $countKnown, 'duplicates' => $countDuplicates];
    }
}
