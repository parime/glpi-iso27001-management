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

namespace GlpiPlugin\Grcmanager\Services\Monitoring;

/**
 * Issue #945 : disponibilité d'un hôte mesurée par l'outil de supervision, indépendante du pilote.
 *
 * Un pilote qui déclare MonitoringDriver::CAPABILITY_HOST_AVAILABILITY renvoie, dans la clé
 * « availability » de sa lecture, une ligne par hôte mesuré (AvailabilityRow) ; il peut s'appuyer
 * sur les calculs ci-dessous à partir de séries horaires :
 * - état (0 = injoignable, 1 = joignable), par exemple le ping ICMP : part du temps joignable sur
 *   les heures mesurées (les heures sans valeur ne comptent pas : l'outil ne mesurait pas) ;
 * - présence (une valeur arrive seulement quand l'hôte répond), par exemple le ping de l'agent :
 *   part des valeurs attendues réellement reçues, une heure sans valeur comptant comme un arrêt.
 *
 * Sans mesure, la disponibilité d'un actif reste déduite des problèmes de gravité haute
 * (ZabbixRules::availability()), et l'interface dit laquelle des deux est affichée.
 *
 * @phpstan-type HourBucket array{clock: int, num: int, min: float, max: float}
 * @phpstan-type AvailabilityRow array{hostid: string, rate: float, method: string, seconds: int,
 *     estimated_seconds: int}
 */
final class AvailabilityRules
{
    /** Mesure par ping ICMP (état 0 ou 1). */
    public const METHOD_ICMP = 'icmp';
    /** Mesure par le ping de l'agent (présence). */
    public const METHOD_AGENT = 'agent';
    /** Mesure fournie directement en pourcentage par l'outil. */
    public const METHOD_TOOL = 'tool';

    /** Origine de la disponibilité affichée pour un actif. */
    public const SOURCE_MEASURED = 'measured';
    public const SOURCE_PROBLEMS = 'problems';

    public const HOUR = 3600;

    /**
     * Fin de la dernière heure complète : les séries horaires (tendances) ne couvrent pas l'heure en cours.
     */
    public static function lastFullHour(int $now): int
    {
        return intdiv(max(0, $now), self::HOUR) * self::HOUR;
    }

    /**
     * Disponibilité d'un élément d'état 0/1 à partir de ses heures (minimum, maximum, nombre de
     * valeurs). Une heure toute à 1 compte entièrement, toute à 0 pas du tout ; une heure mêlée
     * prend la part de 1 lue dans l'historique ($fractions, par début d'heure), sinon la moitié
     * (comptée comme estimée). Seule la partie de chaque heure dans [from, to[ compte.
     *
     * @param list<HourBucket> $buckets
     * @param array<int, float> $fractions début d'heure => part du temps joignable (0 à 1)
     * @return array{rate: ?float, seconds: int, estimated_seconds: int}
     */
    public static function fromStateBuckets(array $buckets, array $fractions, int $from, int $to): array
    {
        $up = 0.0;
        $measured = 0;
        $estimated = 0;
        foreach ($buckets as $bucket) {
            if ($bucket['num'] <= 0) {
                continue;
            }
            $weight = self::overlap($bucket['clock'], $from, $to);
            if ($weight <= 0) {
                continue;
            }
            if ($bucket['min'] >= 1) {
                $share = 1.0;
            } elseif ($bucket['max'] <= 0) {
                $share = 0.0;
            } elseif (isset($fractions[$bucket['clock']])) {
                $share = max(0.0, min(1.0, $fractions[$bucket['clock']]));
            } else {
                $share = 0.5;
                $estimated += $weight;
            }
            $up += $share * $weight;
            $measured += $weight;
        }

        return [
            'rate'              => $measured > 0 ? round(100 * $up / $measured, 2) : null,
            'seconds'           => $measured,
            'estimated_seconds' => $estimated,
        ];
    }

    /**
     * Disponibilité d'un élément de présence (une valeur seulement quand l'hôte répond) : pour chaque
     * heure depuis la première valeur reçue, part des valeurs attendues réellement reçues ; le
     * nombre attendu par heure est le plus grand nombre observé (l'intervalle de collecte). Une heure
     * sans valeur compte comme un arrêt.
     *
     * @param list<HourBucket> $buckets
     * @return array{rate: ?float, seconds: int, estimated_seconds: int}
     */
    public static function fromPresenceBuckets(array $buckets, int $from, int $to): array
    {
        $byHour = [];
        $expected = 0;
        foreach ($buckets as $bucket) {
            if ($bucket['num'] > 0 && self::overlap($bucket['clock'], $from, $to) > 0) {
                $byHour[$bucket['clock']] = ($byHour[$bucket['clock']] ?? 0) + $bucket['num'];
                $expected = max($expected, $byHour[$bucket['clock']]);
            }
        }
        if ($byHour === [] || $to <= $from) {
            return ['rate' => null, 'seconds' => 0, 'estimated_seconds' => 0];
        }
        $start = max($from, min(array_keys($byHour)));
        $up = 0.0;
        $measured = 0;
        for ($hour = intdiv($start, self::HOUR) * self::HOUR; $hour < $to; $hour += self::HOUR) {
            $weight = self::overlap($hour, $start, $to);
            if ($weight <= 0) {
                continue;
            }
            $up += min(1.0, ($byHour[$hour] ?? 0) / $expected) * $weight;
            $measured += $weight;
        }

        return [
            'rate'              => $measured > 0 ? round(100 * $up / $measured, 2) : null,
            'seconds'           => $measured,
            'estimated_seconds' => 0,
        ];
    }

    /**
     * Part de 1 par heure, à partir des valeurs brutes d'un élément d'état (historique).
     *
     * @param list<array{clock: int, value: float}> $samples
     * @return array<int, float> début d'heure => part des valeurs à 1
     */
    public static function hourFractions(array $samples): array
    {
        $counts = [];
        foreach ($samples as $sample) {
            $hour = intdiv(max(0, $sample['clock']), self::HOUR) * self::HOUR;
            $counts[$hour] ??= [0, 0];
            $counts[$hour][1]++;
            if ($sample['value'] >= 1) {
                $counts[$hour][0]++;
            }
        }
        $fractions = [];
        foreach ($counts as $hour => [$up, $total]) {
            $fractions[$hour] = $total > 0 ? $up / $total : 0.0;
        }

        return $fractions;
    }

    /**
     * Ligne de lecture valide (pilote quelconque) : identifiant, taux entre 0 et 100, méthode connue
     * ou « tool », durées positives. null si la ligne est inutilisable.
     *
     * @param array<string, mixed> $row
     * @return AvailabilityRow|null
     */
    public static function normalizeRow(array $row): ?array
    {
        $hostId = trim((string) ($row['hostid'] ?? ''));
        $rate = $row['rate'] ?? null;
        if ($hostId === '' || !is_numeric($rate)) {
            return null;
        }
        $method = (string) ($row['method'] ?? '');

        return [
            'hostid'            => mb_substr($hostId, 0, 255),
            'rate'              => round(max(0.0, min(100.0, (float) $rate)), 2),
            'method'            => in_array($method, [self::METHOD_ICMP, self::METHOD_AGENT], true)
                ? $method : self::METHOD_TOOL,
            'seconds'           => max(0, (int) ($row['seconds'] ?? 0)),
            'estimated_seconds' => max(0, (int) ($row['estimated_seconds'] ?? 0)),
        ];
    }

    /**
     * Disponibilité d'un actif : la plus basse de ses hôtes mesurés, sinon celle déduite des
     * problèmes de gravité haute, sinon inconnue.
     *
     * @param list<array{host: string, rate: float, method: string}> $measured
     * @return array{rate: ?float, source: string, method: string}
     */
    public static function assetAvailability(array $measured, ?float $fromProblems): array
    {
        $lowest = null;
        foreach ($measured as $host) {
            if ($lowest === null || $host['rate'] < $lowest['rate']) {
                $lowest = $host;
            }
        }
        if ($lowest !== null) {
            return [
                'rate'   => (float) $lowest['rate'],
                'source' => self::SOURCE_MEASURED,
                'method' => $lowest['method'],
            ];
        }
        if ($fromProblems !== null) {
            return ['rate' => $fromProblems, 'source' => self::SOURCE_PROBLEMS, 'method' => ''];
        }

        return ['rate' => null, 'source' => '', 'method' => ''];
    }

    /** Secondes de l'heure qui commence à $hour comprises dans [from, to[. */
    private static function overlap(int $hour, int $from, int $to): int
    {
        return max(0, min($hour + self::HOUR, $to) - max($hour, $from));
    }
}
