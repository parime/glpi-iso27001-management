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
use PHPUnit\Framework\TestCase;

/**
 * Issue #838 : règles pures de la couverture des sauvegardes (exports fictifs).
 * Assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class BackupCoverageRulesTest extends TestCase
{
    private const NOW = '2026-06-15 12:00:00';

    /** Fuseau du serveur : les dates sans fuseau des exports sont lues telles quelles. */
    private static function tz(): string
    {
        return date_default_timezone_get();
    }

    public function testSettingsAreBoundedWithDefaults(): void
    {
        self::assertSame(
            [
                'scope' => Rules::SCOPE_CRITICAL_SERVERS, 'max_age_hours' => 48, 'restore_months' => 12,
                'history_days' => 365, 'offline_days' => Rules::DEFAULT_OFFLINE_DAYS,
            ],
            Rules::normalizeSettings(null)
        );
        self::assertSame(
            [
                'scope' => Rules::SCOPE_ALL, 'max_age_hours' => Rules::MAX_AGE_HOURS, 'restore_months' => 1,
                'history_days' => 30, 'offline_days' => Rules::MAX_OFFLINE_DAYS,
            ],
            Rules::normalizeSettings([
                'scope' => 'all', 'max_age_hours' => 999999, 'restore_months' => -4, 'history_days' => '2',
                'offline_days' => 99999,
            ])
        );
        self::assertSame(Rules::SCOPE_CRITICAL_SERVERS, Rules::normalizeSettings(['scope' => '<b>'])['scope']);
        // Issue #1618 : 0 désactive l'indicateur des copies hors ligne.
        self::assertSame(0, Rules::normalizeSettings(['offline_days' => '0'])['offline_days']);
        self::assertSame(0, Rules::normalizeSettings(['offline_days' => -5])['offline_days']);
        self::assertSame(30, Rules::normalizeSettings(['offline_days' => 'x'])['offline_days']);
    }

    public function testSourceIsNormalized(): void
    {
        self::assertSame('veeam', Rules::normalizeSource(' Veeam '));
        self::assertSame('other', Rules::normalizeSource('<script>'));
        self::assertSame('other', Rules::normalizeSource(['proxmox']));
    }

    public function testResultsInEnglishAndFrench(): void
    {
        foreach (['Success', 'Completed', 'Réussi', 'OK', 'Terminé'] as $value) {
            self::assertSame(Rules::RESULT_SUCCESS, Rules::normalizeResult($value), $value);
        }
        foreach (['Warning', 'Completed with warnings', 'Partiel', 'incomplete'] as $value) {
            self::assertSame(Rules::RESULT_WARNING, Rules::normalizeResult($value), $value);
        }
        foreach (['Failed', 'Error', 'Échec', 'KO', 'Unsuccessful', 'Missed'] as $value) {
            self::assertSame(Rules::RESULT_FAILED, Rules::normalizeResult($value), $value);
        }
        foreach (['', 'None', 'Running', null] as $value) {
            self::assertSame(Rules::RESULT_UNKNOWN, Rules::normalizeResult($value));
        }
    }

    public function testAllowedAgeTakesTheSmallestRpo(): void
    {
        self::assertSame(['hours' => 4, 'origin' => Rules::LIMIT_ASSET], Rules::allowedAge(4, [24, 0], 48));
        self::assertSame(['hours' => 12, 'origin' => Rules::LIMIT_PROCESS], Rules::allowedAge(24, [12, 72], 48));
        self::assertSame(['hours' => 24, 'origin' => Rules::LIMIT_PROCESS], Rules::allowedAge(0, [0, 24], 48));
        self::assertSame(['hours' => 48, 'origin' => Rules::LIMIT_DEFAULT], Rules::allowedAge(0, [0], 48));
    }

    public function testStatusComparesTheAgeWithTheLimit(): void
    {
        self::assertSame(Rules::STATUS_NONE, Rules::status(null, Rules::RESULT_UNKNOWN, self::NOW, 24));
        self::assertSame(Rules::STATUS_OK, Rules::status('2026-06-15 02:00:00', Rules::RESULT_SUCCESS, self::NOW, 24));
        self::assertSame(
            Rules::STATUS_FAILED,
            Rules::status('2026-06-15 02:00:00', Rules::RESULT_FAILED, self::NOW, 24)
        );
        self::assertSame(
            Rules::STATUS_TOO_OLD,
            Rules::status('2026-06-12 12:00:00', Rules::RESULT_FAILED, self::NOW, 24)
        );
        self::assertSame(10, Rules::ageHours('2026-06-15 02:00:00', self::NOW));
        self::assertNull(Rules::ageHours('pas une date', self::NOW));
    }

    public function testRestoreStatus(): void
    {
        self::assertSame(Rules::RESTORE_NEVER, Rules::restoreStatus(null, false, self::NOW, 12));
        self::assertSame(Rules::RESTORE_RECENT, Rules::restoreStatus('2026-01-10', false, self::NOW, 12));
        self::assertSame(Rules::RESTORE_FAILED, Rules::restoreStatus('2026-01-10', true, self::NOW, 12));
        self::assertSame(Rules::RESTORE_OLD, Rules::restoreStatus('2025-03-01', false, self::NOW, 12));
        self::assertSame(Rules::RESTORE_OLD, Rules::restoreStatus('2026-01-10', false, self::NOW, 3));
    }

    public function testSummaryCountsRecentBackupsEvenAfterAFailedAttempt(): void
    {
        $summary = Rules::summary([
            ['status' => Rules::STATUS_OK],
            ['status' => Rules::STATUS_FAILED],
            ['status' => Rules::STATUS_TOO_OLD],
            ['status' => Rules::STATUS_NONE],
        ]);

        self::assertSame(4, $summary['total']);
        self::assertSame(50, $summary['rate']);
        self::assertSame(2, $summary['uncovered']);
        self::assertNull(Rules::summary([])['rate']);
    }

    public function testConcernedAssets(): void
    {
        self::assertTrue(Rules::isConcerned(Rules::SCOPE_CRITICAL_SERVERS, false, true));
        self::assertFalse(Rules::isConcerned(Rules::SCOPE_CRITICAL_SERVERS, false, false));
        self::assertFalse(Rules::isConcerned(Rules::SCOPE_CRITICAL, false, true));
        self::assertTrue(Rules::isConcerned(Rules::SCOPE_ALL, false, false));
    }

    public function testParsesASummaryExportWithResultOfTheLastAttempt(): void
    {
        $parsed = Rules::parseCsv(
            "Name;Last backup;Status;Plan\n"
            . "srv-paie.exemple.test;2026-06-15 01:00:00;Succeeded;LotSrv\n"
            . "srv-fichiers;2026-06-14 01:00:00;Failed;LotSrv\n"
            . ";;;\n",
            self::tz()
        );

        self::assertSame([], $parsed['errors']);
        self::assertCount(2, $parsed['rows']);
        self::assertSame('srv-paie.exemple.test', $parsed['rows'][0]['host']);
        self::assertSame('2026-06-15 01:00:00', $parsed['rows'][0]['last_success']);
        self::assertSame(Rules::RESULT_SUCCESS, $parsed['rows'][0]['last_result']);
        self::assertSame('LotSrv', $parsed['rows'][0]['job']);
        self::assertSame(Rules::RESULT_FAILED, $parsed['rows'][1]['last_result']);
    }

    public function testParsesARunLogKeepingTheLastSuccessAndTheLastAttempt(): void
    {
        $parsed = Rules::parseCsv(
            "host,ip,job,end time,result\n"
            . "srv-web,192.0.2.10,Quotidien,2026-06-13 23:00:00,Success\n"
            . "srv-web,192.0.2.10,Quotidien,2026-06-14 23:00:00,Failed\n"
            . "srv-web,192.0.2.10,Quotidien,2026-06-12 23:00:00,Success\n"
            . "srv-web,pas-une-ip,Quotidien,2026-06-14 23:00:00,Success\n",
            self::tz()
        );

        self::assertSame([], $parsed['errors']);
        self::assertCount(2, $parsed['rows']);
        $row = $parsed['rows'][0];
        self::assertSame('2026-06-13 23:00:00', $row['last_success']);
        self::assertSame('2026-06-14 23:00:00', $row['last_attempt']);
        self::assertSame(Rules::RESULT_FAILED, $row['last_result']);
        self::assertSame('', $parsed['rows'][1]['ip']);
    }

    public function testRecognizesFrenchHeaders(): void
    {
        $parsed = Rules::parseCsv(
            "Hôte;Dernière sauvegarde réussie;Résultat;Tâche\n" . "srv-rh;15/06/2026 01:00;Réussi;Nuit\n",
            self::tz()
        );

        self::assertSame([], $parsed['errors']);
        self::assertSame('srv-rh', $parsed['rows'][0]['host']);
        self::assertSame('2026-06-15 01:00:00', $parsed['rows'][0]['last_success']);
        self::assertSame(Rules::RESULT_SUCCESS, $parsed['rows'][0]['last_result']);
        self::assertSame('Nuit', $parsed['rows'][0]['job']);
    }

    public function testParsesAProxmoxSnapshotList(): void
    {
        $parsed = Rules::parseCsv("backup-type,backup-id,backup-time\nvm,101,1781500000\nvm,101,1781400000\n");

        self::assertSame([], $parsed['errors']);
        self::assertCount(1, $parsed['rows']);
        self::assertSame('101', $parsed['rows'][0]['host']);
        self::assertNotNull($parsed['rows'][0]['last_success']);
    }

    public function testRefusesAFileWithoutHostOrDate(): void
    {
        self::assertSame(['missing_host'], Rules::parseCsv("date,status\n2026-06-01,ok\n")['errors']);
        self::assertSame(['missing_date'], Rules::parseCsv("host,status\nsrv,ok\n")['errors']);
        self::assertSame(['missing_host'], Rules::parseCsv('')['errors']);
    }

    public function testReadsTheOptionalGlpiComputerId(): void
    {
        $parsed = Rules::parseCsv(
            "host,ip,job,last_success,date,result,computers_id\n"
            . "vm-paie,192.0.2.21,Nuit,2026-06-15 01:00:00,2026-06-15 01:00:00,success,42\n"
            . "vm-paie-copie,,Nuit,2026-06-14 01:00:00,2026-06-15 02:00:00,failed,42\n"
            . ",,Nuit,2026-06-15 03:00:00,2026-06-15 03:00:00,warning,43\n"
            . "vm-sans-id,192.0.2.22,Nuit,2026-06-15 01:00:00,2026-06-15 01:00:00,success,abc\n",
            self::tz()
        );

        self::assertSame([], $parsed['errors']);
        self::assertCount(3, $parsed['rows'], 'Deux lignes du même ordinateur fusionnées.');
        $merged = $parsed['rows'][0];
        self::assertSame(42, $merged['computers_id']);
        self::assertSame('2026-06-15 01:00:00', $merged['last_success']);
        self::assertSame(Rules::RESULT_FAILED, $merged['last_result'], 'Résultat de la tentative la plus récente.');
        self::assertSame(43, $parsed['rows'][1]['computers_id'], 'Ligne gardée avec l\'identifiant seul.');
        self::assertSame(0, $parsed['rows'][2]['computers_id'], 'Identifiant illisible : rapprochement par le nom.');
    }

    public function testAFileWithOnlyTheComputerIdIsAccepted(): void
    {
        $parsed = Rules::parseCsv("computers_id;last success\n7;2026-06-15 01:00:00\n", self::tz());

        self::assertSame([], $parsed['errors']);
        self::assertSame(7, $parsed['rows'][0]['computers_id']);
        self::assertSame('', $parsed['rows'][0]['host']);
    }

    public function testComputerIdMustBeAPositiveInteger(): void
    {
        self::assertSame(12, Rules::computerId(' 12 '));
        foreach (['', '0', '-3', '1.5', '1e3', '012', '99999999999', 'abc'] as $value) {
            self::assertSame(0, Rules::computerId($value), $value);
        }
    }

    public function testKindReadsOfflineCopiesOnly(): void
    {
        $offline = ['Tape', 'bande', 'Offline', 'offline_copy', 'Hors ligne', 'hors-ligne', 'Copie sur bande'];
        foreach ($offline as $value) {
            self::assertSame(Rules::KIND_OFFLINE, Rules::normalizeKind($value), $value);
        }
        foreach (['', 'backup', 'Full', 'Incremental', 'Backup Copy', 'VM', ['tape'], null] as $value) {
            self::assertSame(Rules::KIND_BACKUP, Rules::normalizeKind($value));
        }
    }

    /**
     * Issue #1618 : une ligne offline_copy ne change jamais l'état ni la date de la sauvegarde
     * principale, et n'entre pas dans l'historique des exécutions.
     */
    public function testOfflineCopyRowsAreNeverMergedWithTheMainBackup(): void
    {
        $parsed = Rules::parseCsv(
            "host;last success;status;type\n"
                . "srv-paie;2026-06-10 01:00:00;Success;Full\n"
                . "srv-paie;2026-06-15 03:00:00;Success;Tape\n"
                . "srv-paie;2026-06-14 03:00:00;Failed;Tape\n"
                . "srv-rh;2026-06-15 01:00:00;Success;\n",
            self::tz()
        );

        self::assertSame([], $parsed['errors']);
        self::assertCount(3, $parsed['rows']);
        [$backup, $copy, $other] = $parsed['rows'];
        self::assertSame(Rules::KIND_BACKUP, $backup['kind']);
        self::assertSame('2026-06-10 01:00:00', $backup['last_success'], 'La copie ne rajeunit pas la sauvegarde.');
        self::assertSame(Rules::RESULT_SUCCESS, $backup['last_result'], 'L\'échec de la bande ne compte pas.');
        self::assertSame(Rules::KIND_OFFLINE, $copy['kind']);
        self::assertSame('2026-06-15 03:00:00', $copy['last_success']);
        self::assertSame(Rules::KIND_BACKUP, $other['kind'], 'Sans valeur : sauvegarde principale.');
        self::assertSame([Rules::KIND_BACKUP, Rules::KIND_OFFLINE], Rules::kinds($parsed['rows']));
        self::assertSame([Rules::KIND_OFFLINE], Rules::kinds([$copy]));
        self::assertSame([], Rules::kinds([]));
        self::assertSame(
            ['2026-06-10 01:00:00', '2026-06-15 01:00:00'],
            array_column($parsed['runs'], 'run_date'),
            'Historique : sauvegardes principales seulement.'
        );
    }

    public function testAFileWithoutKindKeepsTheFormerBehaviour(): void
    {
        $parsed = Rules::parseCsv("host,last backup\nsrv-web,2026-06-15 01:00:00\n", self::tz());

        self::assertSame(Rules::KIND_BACKUP, $parsed['rows'][0]['kind']);
        self::assertSame([Rules::KIND_BACKUP], Rules::kinds($parsed['rows']));
        self::assertCount(1, $parsed['runs']);
    }

    public function testOfflineStatus(): void
    {
        self::assertSame(Rules::OFFLINE_NONE, Rules::offlineStatus(null, self::NOW, 30));
        self::assertSame(Rules::OFFLINE_RECENT, Rules::offlineStatus('2026-05-17 12:00:00', self::NOW, 30));
        self::assertSame(Rules::OFFLINE_OLD, Rules::offlineStatus('2026-05-16 11:00:00', self::NOW, 30));
        self::assertSame(
            Rules::OFFLINE_RECENT,
            Rules::offlineStatus('2026-06-15 00:00:00', self::NOW, 0),
            'Au moins un jour.'
        );
    }

    public function testTrappedValuesAreKeptAsPlainText(): void
    {
        $parsed = Rules::parseCsv("host,last success\n\"<img src=x onerror=alert(1)>\",2026-06-15 01:00:00\n");

        self::assertSame('<img src=x onerror=alert(1)>', $parsed['rows'][0]['host']);
    }
}
