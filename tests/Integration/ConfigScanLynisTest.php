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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use GlpiPlugin\Grcmanager\Config\Block\ConfigScanImportBlock;
use GlpiPlugin\Grcmanager\ConfigurationCompliance;
use GlpiPlugin\Grcmanager\Install\ConfigScanTables;
use GlpiPlugin\Grcmanager\Config\ConfigScanWatchSettings;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanParser;

/**
 * Issue #933 : import des résultats de Lynis (vrai rapport rendu anonyme, tests/fixtures/lynis/),
 * dossier surveillé sous GLPI_VAR_DIR, tâche automatique désactivée par défaut et carte du tableau de
 * bord. Aucun libellé traduit n'est comparé (la CI tourne en anglais et en français).
 */
final class ConfigScanLynisTest extends GrcmanagerIntegrationTestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/lynis/';

    private int $entity;

    private string $suffix;

    /** @var array<string, int> */
    private array $pc = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var list<string> */
    private array $files = [];

    private string $folder = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Lynis ' . $this->suffix);
        $hidden = $this->createTestEntity(0, 'PhpUnitDemo Lynis hidden ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->entity;
        $_SESSION['glpiactive_entity'] = $this->entity;

        $computer = fn (string $name, int $entity): int => (int) (new \Computer())->add([
            'name' => $name, 'entities_id' => $entity,
        ]);
        $this->pc = [
            'web'    => $computer($this->host('web'), $this->entity),
            'hidden' => $computer($this->host('hidden'), $hidden),
        ];
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        if ($this->folder !== '') {
            $this->removeTree($this->folder);
        }
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        parent::tearDown();
    }

    private function removeTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                $this->removeTree($path . DIRECTORY_SEPARATOR . $name);
            }
        }
        @rmdir($path);
    }

    private function host(string $key): string
    {
        return 'phpunitdemo-lynis-' . $key . '-' . $this->suffix;
    }

    /**
     * Vrai rapport Lynis, avec le nom d'hôte et l'horodatage du test.
     */
    private function report(string $host, string $date = '2026-12-07 01:24:35'): string
    {
        $content = (string) file_get_contents(self::FIXTURES . 'lynis-report.dat');

        return str_replace(
            ["\nhostname=db02\n", "\nreport_datetime_start=2026-12-07 01:24:35\n"],
            ["\nhostname=" . $host . "\n", "\nreport_datetime_start=" . $date . "\n"],
            $content
        );
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc933');
        $this->files[] = $path;
        file_put_contents($path, $content);

        return $path;
    }

    public function testRealLynisReportIsImportedOnceAndShownOnTheCard(): void
    {
        $before = ConfigurationCompliance::highFailComputers();
        $path = $this->file($this->report($this->host('web')));
        $stats = ConfigurationCompliance::importFile($path, 'lynis-report.dat');

        $this->assertSame('', $stats['error']);
        $this->assertSame(1, $stats['reports']);
        $this->assertSame(1, $stats['matched']);
        $row = ConfigurationCompliance::pageData()['rows'][0];
        $this->assertSame($this->pc['web'], $row['computers_id']);
        $this->assertSame(ConfigScanParser::SOURCE_LYNIS, $row['source']);
        $this->assertSame(87, $row['rate'], '203 tests without finding out of 232.');
        $this->assertSame(2, (int) $row['high_fail_count']);
        $this->assertSame('60.00', (string) $row['score']);
        $failures = ConfigurationCompliance::failures([$row['id']]);
        $this->assertCount(36, $failures);
        $this->assertSame(['warning', 'warning'], array_slice(array_column($failures, 'result'), 0, 2));
        $this->assertSame((int) $before + 1, ConfigurationCompliance::highFailComputers());

        $card = ConfigurationCompliance::highFailComputersCard();
        $this->assertSame((int) $before + 1, $card['number']);
        $this->assertStringContainsString('high=1', $card['url']);
        $highRows = ConfigurationCompliance::pageData(true)['rows'];
        $this->assertSame([$this->pc['web']], array_column($highRows, 'computers_id'));

        // Même fichier, et le journal de la même analyse : rien n'est doublé.
        $again = ConfigurationCompliance::importFile($this->file($this->report($this->host('web'))), 'copy.dat');
        $this->assertSame(1, $again['duplicates']);
        $log = str_replace(
            'Hostname:                  db02',
            'Hostname:                  ' . $this->host('web'),
            (string) file_get_contents(self::FIXTURES . 'lynis-log.txt')
        );
        $fromLog = ConfigurationCompliance::importFile($this->file($log), 'lynis.log');
        $this->assertSame(0, $fromLog['reports']);
        $this->assertSame(1, $fromLog['duplicates']);
    }

    public function testReadOnlyProfileWritesNothing(): void
    {
        $count = countElementsInTable(ConfigScanTables::REPORTS);
        $saved = $_SESSION['glpiactiveprofile'];
        // Import : droit de la rubrique « Sécurité du parc » ; réglage du bloc : droit commun.
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        $_SESSION['glpiactiveprofile']['plugin_grcmanager'] = READ;
        try {
            $this->assertSame('rights', ConfigurationCompliance::importFile(
                $this->file($this->report($this->host('web'))),
                'lynis-report.dat'
            )['error']);
            $this->assertFalse(ConfigScanImportBlock::canEdit());
            $this->assertTrue(ConfigScanImportBlock::canView());
            $this->assertFalse(ConfigScanImportBlock::data()['config_scan_watch']['can_edit']);
        } finally {
            $_SESSION['glpiactiveprofile'] = $saved;
        }
        $this->assertSame($count, countElementsInTable(ConfigScanTables::REPORTS));

        $right = $_SESSION['glpiactiveprofile']['computer'];
        $_SESSION['glpiactiveprofile']['computer'] = 0;
        try {
            $this->assertNull(ConfigurationCompliance::highFailComputers());
            $card = ConfigurationCompliance::highFailComputersCard();
            $this->assertSame(0, $card['number']);
            $this->assertSame('', $card['url']);
        } finally {
            $_SESSION['glpiactiveprofile']['computer'] = $right;
        }
    }

    public function testWatchedFolderImportsAndFilesAway(): void
    {
        $relative = '_plugins/grcmanager/phpunit-933-' . $this->suffix;
        $this->assertFalse(ConfigScanWatchSettings::save('../outside', false)['saved']);
        $this->assertFalse(ConfigScanWatchSettings::save('', true)['saved'], 'No automatic import without a folder.');
        $saved = ConfigScanWatchSettings::save($relative, false);
        $this->assertTrue($saved['saved']);
        $dir = ConfigScanWatchSettings::directory();
        $this->assertNotNull($dir);
        $this->folder = $dir;

        foreach (['web', 'hidden', 'unknown'] as $key) {
            file_put_contents(
                $dir . '/' . $key . '-lynis-report.dat',
                $this->report($this->host($key), '2026-12-08 09:00:00')
            );
        }
        file_put_contents($dir . '/notes.log', "not a scan\n");
        file_put_contents($dir . '/ignored.txt', "ignored\n");

        $run = ConfigurationCompliance::importFolder();

        $this->assertSame('', $run['error']);
        $this->assertSame(4, $run['files']);
        $this->assertSame(3, $run['reports']);
        $this->assertSame(1, $run['rejected']);
        $this->assertFileExists($dir . '/ignored.txt', 'Other files are left alone.');
        $this->assertCount(3, glob($dir . '/' . ConfigScanFolder::IMPORTED . '/*-lynis-report.dat') ?: []);
        $this->assertCount(1, glob($dir . '/' . ConfigScanFolder::REJECTED . '/*-notes.log') ?: []);
        $this->assertSame([], ConfigScanFolder::pending($dir));
        $this->assertSame(3, ConfigScanWatchSettings::lastRun()['reports']);

        // Sans session : rapproché de tout ordinateur du nom, entité racine sinon, sans auteur.
        $hidden = (new \DbUtils())->getAllDataFromTable(ConfigScanTables::REPORTS, [
            'computers_id' => $this->pc['hidden'],
        ]);
        $this->assertCount(1, $hidden);
        $this->assertSame(0, (int) current($hidden)['users_id']);
        $unknown = (new \DbUtils())->getAllDataFromTable(ConfigScanTables::REPORTS, [
            'hostname' => $this->host('unknown'),
        ]);
        $this->assertSame(0, (int) current($unknown)['entities_id']);

        // Second passage : rien de nouveau.
        $this->assertSame(0, ConfigurationCompliance::importFolder()['files']);
    }

    public function testAutomaticActionIsDisabledByDefault(): void
    {
        $task = new \CronTask();
        $this->assertTrue((bool) $task->getFromDBbyName(
            ConfigurationCompliance::class,
            ConfigurationCompliance::CRON_NAME
        ));
        ConfigScanWatchSettings::syncCronState(false);
        $task->getFromDB($task->getID());
        $this->assertSame(\CronTask::STATE_DISABLE, (int) $task->fields['state']);
        $this->assertSame(0, ConfigurationCompliance::cronConfigscanimport($task), 'Nothing runs while disabled.');
        $this->assertNotSame([], ConfigurationCompliance::cronInfo(ConfigurationCompliance::CRON_NAME));
    }
}
