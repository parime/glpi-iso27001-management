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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Backup;

use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupRunRules as Runs;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1637 : historique des exécutions de sauvegarde, règles pures (exports fictifs).
 * Assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class BackupRunRulesTest extends TestCase
{
    public function testHistoryDaysAreBounded(): void
    {
        self::assertSame(Runs::DEFAULT_HISTORY_DAYS, Runs::normalizeHistoryDays(null));
        self::assertSame(Runs::DEFAULT_HISTORY_DAYS, Runs::normalizeHistoryDays('abc'));
        self::assertSame(Runs::MIN_HISTORY_DAYS, Runs::normalizeHistoryDays('3'));
        self::assertSame(Runs::MAX_HISTORY_DAYS, Runs::normalizeHistoryDays(999999));
        self::assertSame(90, Runs::normalizeHistoryDays('90'));
        self::assertSame('2026-03-17 12:00:00', Runs::cutoff('2026-06-15 12:00:00', 90));
    }

    public function testDurationsInUsualFormats(): void
    {
        self::assertSame(754, Runs::parseDuration('754'));
        self::assertSame(754, Runs::parseDuration('0:12:34'));
        self::assertSame(3900, Runs::parseDuration('1:05'));
        self::assertSame(3723, Runs::parseDuration('PT1H2M3S'));
        self::assertSame(90000, Runs::parseDuration('P1DT1H'));
        self::assertSame(3900, Runs::parseDuration('1 h 5 min'));
        self::assertSame(90, Runs::parseDuration('90 s'));
        self::assertNull(Runs::parseDuration(''));
        self::assertNull(Runs::parseDuration('PT'));
        self::assertNull(Runs::parseDuration('bientot'));
        self::assertNull(Runs::parseDuration((string) (Runs::MAX_DURATION_SECONDS + 1)));
    }

    public function testSizesWithDecimalAndBinaryUnits(): void
    {
        self::assertSame(1234, Runs::parseSize('1234'));
        self::assertSame(12_500_000_000, Runs::parseSize('12,5 GB'));
        self::assertSame(800_000_000, Runs::parseSize('800 Mo'));
        self::assertSame(1024 ** 3, Runs::parseSize('1 GiB'));
        self::assertSame(2048, Runs::parseSize('2KiB'));
        self::assertSame(5, Runs::parseSize('5 octets'));
        self::assertNull(Runs::parseSize(''));
        self::assertNull(Runs::parseSize('beaucoup'));
        self::assertNull(Runs::parseSize('-3 GB'));
    }

    public function testRowGivesTheAttemptAndADistinctLastSuccess(): void
    {
        // Journal : une exécution datée, durée calculée du début à la fin.
        $runs = Runs::fromRow(
            'srv-a',
            '',
            0,
            'Nuit',
            '2026-06-15 02:30:00',
            '2026-06-15 02:30:00',
            Rules::RESULT_SUCCESS,
            '2026-06-15 02:00:00',
            null,
            42
        );
        self::assertCount(1, $runs);
        self::assertSame(1800, $runs[0]['duration_seconds']);
        self::assertSame('2026-06-15 02:00:00', $runs[0]['started_at']);
        self::assertSame(42, $runs[0]['size_bytes']);

        // État de synthèse : dernier essai en échec et réussite plus ancienne, deux exécutions.
        $runs = Runs::fromRow(
            'srv-a',
            '',
            0,
            '',
            '2026-06-15 02:00:00',
            '2026-06-13 02:00:00',
            Rules::RESULT_FAILED,
            null,
            null,
            null
        );
        self::assertSame([Rules::RESULT_FAILED, Rules::RESULT_SUCCESS], array_column($runs, 'result'));
        self::assertSame(['2026-06-15 02:00:00', '2026-06-13 02:00:00'], array_column($runs, 'run_date'));

        // Fin avant le début : pas de durée inventée.
        $runs = Runs::fromRow(
            'srv-a',
            '',
            0,
            '',
            '2026-06-15 01:00:00',
            null,
            Rules::RESULT_FAILED,
            '2026-06-15 02:00:00',
            null,
            null
        );
        self::assertNull($runs[0]['duration_seconds']);
        self::assertSame([], Runs::fromRow('srv-a', '', 0, '', null, null, Rules::RESULT_UNKNOWN, null, null, null));
    }

    public function testKeyIgnoresTheCaseOfTheHostAndTheResult(): void
    {
        $run = [
            'host' => 'SRV-A', 'ip' => '', 'computers_id' => 0, 'job' => 'Nuit', 'run_date' => '2026-06-15 02:00:00',
            'started_at' => null, 'duration_seconds' => null, 'result' => Rules::RESULT_SUCCESS, 'size_bytes' => null,
        ];
        $same = ['host' => 'srv-a', 'result' => Rules::RESULT_WARNING] + $run;
        self::assertSame(Runs::key(3, 'acronis', $run), Runs::key(3, 'acronis', $same));
        self::assertNotSame(Runs::key(3, 'acronis', $run), Runs::key(4, 'acronis', $run));
        self::assertNotSame(Runs::key(3, 'acronis', $run), Runs::key(3, 'commvault', $run));
        self::assertNotSame(
            Runs::key(3, 'acronis', $run),
            Runs::key(3, 'acronis', ['run_date' => '2026-06-16 02:00:00'] + $run)
        );
        self::assertSame(64, strlen(Runs::key(3, 'acronis', $run)));
    }

    public function testCsvJournalKeepsEveryRun(): void
    {
        $parsed = Rules::parseCsv(
            "Job;Host;Start time;End time;Result;Duration;Transferred\n"
            . "Nuit;srv-a;2026-06-13 01:00:00;2026-06-13 01:30:00;Success;;2 GB\n"
            . "Nuit;srv-a;2026-06-14 01:00:00;2026-06-14 01:10:00;Failed;0:10:00;\n"
            . "Nuit;srv-a;2026-06-15 01:00:00;2026-06-15 01:45:00;Warning;;3,5 GB\n",
            'UTC'
        );
        self::assertSame([], $parsed['errors']);
        self::assertCount(1, $parsed['rows'], 'La photographie reste une ligne par machine.');
        self::assertSame(Rules::RESULT_WARNING, $parsed['rows'][0]['last_result']);
        self::assertCount(3, $parsed['runs']);
        self::assertSame(
            [Rules::RESULT_SUCCESS, Rules::RESULT_FAILED, Rules::RESULT_WARNING],
            array_column($parsed['runs'], 'result')
        );
        self::assertSame([1800, 600, 2700], array_column($parsed['runs'], 'duration_seconds'));
        self::assertSame([2_000_000_000, null, 3_500_000_000], array_column($parsed['runs'], 'size_bytes'));
        self::assertSame('Nuit', $parsed['runs'][0]['job']);
    }

    public function testProxmoxSnapshotListGivesSize(): void
    {
        // « proxmox-backup-client snapshot list --output-format json » converti en CSV : backup-id,
        // backup-time (secondes depuis 1970) et size en octets (SnapshotListItem de pbs-api-types).
        $parsed = Rules::parseCsv("backup-type,backup-id,backup-time,size\nvm,101,1781485200,123456789\n", 'UTC');
        self::assertSame([], $parsed['errors']);
        self::assertCount(1, $parsed['runs']);
        self::assertSame('101', $parsed['runs'][0]['host']);
        self::assertSame(123456789, $parsed['runs'][0]['size_bytes']);
    }
}
