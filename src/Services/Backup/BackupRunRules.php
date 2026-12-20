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
 * Issue #1637 : historique des exécutions de sauvegarde, logique pure sans base de données.
 *
 * Chaque import (CSV, dossier surveillé, connecteur Veeam) garde, en plus de la dernière
 * photographie par machine, une ligne par exécution datée : date (fin, ou seule date connue), début
 * si connu, durée, résultat, taille si l'outil la donne, outil et travail. L'historique ne change ni
 * l'état d'un actif ni l'indicateur de risque : ils restent calculés sur la photographie.
 *
 * Une exécution est identifiée par l'entité, l'outil, la machine (ordinateur GLPI, sinon nom et
 * adresse), le travail et la date : rejouer le même export n'ajoute rien.
 *
 * @phpstan-type RunRow array{host: string, ip: string, computers_id: int, job: string, run_date: string,
 *     started_at: ?string, duration_seconds: ?int, result: string, size_bytes: ?int}
 */
final class BackupRunRules
{
    /** Conservation de l'historique, en jours. */
    public const DEFAULT_HISTORY_DAYS = 365;
    public const MIN_HISTORY_DAYS = 30;
    public const MAX_HISTORY_DAYS = 3660;

    /** Durée admise d'une exécution (au-delà, valeur ignorée). */
    public const MAX_DURATION_SECONDS = 31 * 86400;

    /** Taille admise (16 Eo : au-delà, valeur ignorée). */
    public const MAX_SIZE_BYTES = PHP_INT_MAX;

    /** Exécutions montrées au plus pour un actif. */
    public const MAX_SHOWN = 200;

    /**
     * Colonnes de l'historique (en plus de celles de BackupCoverageRules::FIELDS), en-têtes
     * normalisés. Proxmox Backup Server donne « size » (octets, facultatif) pour chaque instantané de
     * « snapshot list » (colonne size de https://pbs.proxmox.com/docs/backup-client.html, champ
     * size: Option<u64> de SnapshotListItem dans pbs-api-types/src/datastore.rs,
     * https://git.proxmox.com/?p=proxmox.git;a=blob;f=pbs-api-types/src/datastore.rs) ; les journaux de
     * travaux donnent un début, une fin et souvent une durée.
     *
     * @var array<string, list<string>>
     */
    public const FIELDS = [
        'started'  => ['starttime', 'start', 'started', 'begin', 'datededebut', 'heurededebut', 'debut'],
        'duration' => [
            'duration', 'durationseconds', 'durationsec', 'elapsed', 'elapsedtime', 'runtime', 'duree',
            'dureesecondes',
        ],
        'size'     => [
            'size', 'sizebytes', 'backupsize', 'transferred', 'transferredsize', 'transferredbytes',
            'transferreddata', 'datasize', 'processedsize', 'totalsize', 'bytes', 'taille', 'volume',
        ],
    ];

    public static function normalizeHistoryDays(mixed $days): int
    {
        return is_numeric($days)
            ? max(self::MIN_HISTORY_DAYS, min(self::MAX_HISTORY_DAYS, (int) $days))
            : self::DEFAULT_HISTORY_DAYS;
    }

    /**
     * Date limite de conservation : les exécutions plus anciennes sont purgées.
     */
    public static function cutoff(string $now, int $days): string
    {
        $time = strtotime($now);

        return date('Y-m-d H:i:s', ($time === false ? time() : $time) - self::normalizeHistoryDays($days) * 86400);
    }

    /**
     * Durée lue dans un export, en secondes : nombre de secondes, « H:MM:SS », « H:MM », durée
     * ISO 8601 (« PT1H2M3S ») ou unités (« 1 h 5 min », « 90 s »). Null si absente ou illisible.
     */
    public static function parseDuration(string $value): ?int
    {
        $value = mb_strtolower(trim($value));
        if ($value === '') {
            return null;
        }
        $seconds = null;
        if (preg_match('/^\d{1,9}$/', $value) === 1) {
            $seconds = (int) $value;
        } elseif (preg_match('/^(\d{1,4}):([0-5]\d)(?::([0-5]\d))?$/', $value, $m) === 1) {
            $seconds = (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) ($m[3] ?? 0);
        } elseif (
            !in_array($value, ['p', 'pt'], true)
            && preg_match('/^p(?:(\d+)d)?t?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)(?:\.\d+)?s)?$/', $value, $m) === 1
        ) {
            $seconds = (int) ($m[1] ?? 0) * 86400 + (int) ($m[2] ?? 0) * 3600 + (int) ($m[3] ?? 0) * 60
                + (int) ($m[4] ?? 0);
        } elseif (preg_match_all('/(\d+)\s*(j|d|h|min|mn|m|sec|s)\b/u', $value, $all, PREG_SET_ORDER) > 0) {
            $seconds = 0;
            $units = [
                'j' => 86400, 'd' => 86400, 'h' => 3600, 'min' => 60, 'mn' => 60, 'm' => 60, 'sec' => 1, 's' => 1,
            ];
            foreach ($all as $part) {
                $seconds += (int) $part[1] * $units[$part[2]];
            }
        }

        return $seconds !== null && $seconds <= self::MAX_DURATION_SECONDS ? $seconds : null;
    }

    /**
     * Taille lue dans un export, en octets : nombre d'octets, ou nombre suivi d'une unité (« 12,5 GB »,
     * « 800 Mo », « 1.2 TiB »). Unités décimales (kB, MB, GB, TB, Ko, Mo, Go, To) en puissances de
     * 1000, binaires (KiB, MiB, GiB, TiB) en puissances de 1024. Null si absente ou illisible.
     */
    public static function parseSize(string $value): ?int
    {
        $value = str_replace(["\u{00a0}", ' '], '', mb_strtolower(trim($value)));
        if (preg_match('/^(\d+(?:[.,]\d+)?)([kmgtp]?)(i?)(b|o|bytes|octets)?$/', $value, $m) !== 1) {
            return null;
        }
        if ($m[2] === '' && $m[3] !== '') {
            return null;
        }
        $number = (float) str_replace(',', '.', $m[1]);
        $power = (int) strpos(' kmgtp', $m[2] === '' ? ' ' : $m[2]);
        $bytes = $number * (($m[3] === 'i' ? 1024 : 1000) ** $power);

        return $bytes >= 0 && $bytes < (float) self::MAX_SIZE_BYTES ? (int) round($bytes) : null;
    }

    /**
     * Exécutions d'une ligne d'export : la tentative datée (avec son résultat), et la dernière réussite
     * si elle est datée autrement (état de synthèse : « dernière réussite » et dernier résultat en
     * échec donnent deux exécutions). Début, durée et taille vont à la tentative.
     *
     * @return list<RunRow>
     */
    public static function fromRow(
        string $host,
        string $ip,
        int $computerId,
        string $job,
        ?string $attempt,
        ?string $lastSuccess,
        string $result,
        ?string $started,
        ?int $duration,
        ?int $size
    ): array {
        $runs = [];
        $base = ['host' => $host, 'ip' => $ip, 'computers_id' => $computerId, 'job' => $job];
        if ($attempt !== null) {
            if ($duration === null && $started !== null) {
                $from = strtotime($started);
                $to = strtotime($attempt);
                $diff = $from !== false && $to !== false ? $to - $from : -1;
                $duration = $diff >= 0 && $diff <= self::MAX_DURATION_SECONDS ? $diff : null;
            }
            $runs[] = $base + [
                'run_date'         => $attempt,
                'started_at'       => $started !== null && $started !== $attempt ? $started : null,
                'duration_seconds' => $duration,
                'result'           => $result,
                'size_bytes'       => $size,
            ];
        }
        if ($lastSuccess !== null && $lastSuccess !== $attempt) {
            $runs[] = $base + [
                'run_date'         => $lastSuccess,
                'started_at'       => null,
                'duration_seconds' => null,
                'result'           => BackupCoverageRules::RESULT_SUCCESS,
                'size_bytes'       => $attempt === null ? $size : null,
            ];
        }

        return $runs;
    }

    /**
     * Identifiant d'une exécution (dédoublonnage quand le même export est rejoué) : entité, outil,
     * machine, travail et date. Le résultat n'en fait pas partie : la première lecture est gardée.
     *
     * @param RunRow $run
     */
    public static function key(int $entity, string $source, array $run): string
    {
        $machine = $run['computers_id'] > 0
            ? '#' . $run['computers_id']
            : mb_strtolower($run['host']) . '|' . $run['ip'];

        return hash('sha256', implode("\n", [
            (string) $entity, $source, $machine, mb_strtolower($run['job']), $run['run_date'],
        ]));
    }
}
