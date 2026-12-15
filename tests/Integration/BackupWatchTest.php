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

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\RedirectException;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\Config\Block\BackupWatchBlock;
use GlpiPlugin\Grcmanager\Config\BackupWatchSettings;
use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;

/**
 * Issue #1452 : import planifié des exports de sauvegarde depuis un dossier surveillé. Droits du
 * réglage, chemin et entité refusés, import dans l'entité réglée quelle que soit l'entité de la
 * session, colonne computers_id prioritaire (et ignorée si l'ordinateur est hors de l'entité),
 * fichier rejeté, provenance (origine et nom du fichier) gardée et affichée. Données fictives.
 */
final class BackupWatchTest extends GrcmanagerIntegrationTestCase
{
    use ValidLoginSession;

    private int $entity;

    private int $other;

    private string $suffix;

    private string $folder = '';

    /** @var array<string, int> */
    private array $pc = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var array<string, mixed> */
    private array $savedProfile = [];

    protected function setUp(): void
    {
        parent::setUp();
        BackupCoverage::reset();
        $this->savedProfile = $_SESSION['glpiactiveprofile'];
        $this->openValidLoginSession();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $_POST = [];
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Sauvegardes dossier ' . $this->suffix);
        $this->other = $this->createTestEntity(0, 'PhpUnitDemo Autre entite ' . $this->suffix);
        $this->activate($this->entity);

        $serverType = (int) (new \ComputerType())->import(['name' => 'Server']);
        $computer = fn (string $name, int $entity): int => (int) (new \Computer())->add([
            'name' => $this->host($name), 'entities_id' => $entity, 'computertypes_id' => $serverType,
        ]);
        $this->pc = [
            'by_id'   => $computer('srv-id', $this->entity),
            'by_name' => $computer('srv-nom', $this->entity),
            'other'   => $computer('srv-autre', $this->other),
        ];
    }

    protected function tearDown(): void
    {
        if ($this->folder !== '') {
            $this->removeTree($this->folder);
        }
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        $this->restoreLoginSession();
        $_SESSION['glpiactiveprofile'] = $this->savedProfile;
        $_POST = [];
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        BackupCoverage::reset();
        parent::tearDown();
    }

    private function activate(int $entity): void
    {
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = (string) $entity;
        $_SESSION['glpiactive_entity'] = $entity;
        BackupCoverage::reset();
    }

    private function host(string $name): string
    {
        return 'phpunitdemo-' . $name . '-' . $this->suffix;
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

    /**
     * @param array<string, mixed> $post
     */
    private static function submit(array $post): bool
    {
        $_POST = ['save_backup_watch' => 1] + $post;
        try {
            BackupWatchBlock::handle();
        } catch (RedirectException) {
            return true;
        }

        return false;
    }

    private function configure(): string
    {
        $relative = '_plugins/grcmanager/phpunit-1452-' . $this->suffix;
        $saved = BackupWatchSettings::save($relative, false, $this->entity, 'acronis');
        $this->assertTrue($saved['saved'], $saved['error']);
        $dir = BackupWatchSettings::directory();
        $this->assertNotNull($dir);
        $this->folder = $dir;

        return $dir;
    }

    public function testNothingHappensWithoutTheSaveButton(): void
    {
        $_POST = ['backup_watch_dir' => '../../etc'];
        $this->assertFalse(BackupWatchBlock::handle());
    }

    public function testEachRequiredRightIsChecked(): void
    {
        $before = BackupWatchSettings::relativeDir();
        $profile = $_SESSION['glpiactiveprofile'];
        foreach ([BackupCoverage::RIGHTNAME => READ, 'computer' => 0, 'config' => READ] as $right => $value) {
            $_SESSION['glpiactiveprofile'] = $profile;
            $_SESSION['glpiactiveprofile'][$right] = $value;
            try {
                self::submit([
                    'backup_watch_dir'         => BackupWatchSettings::DEFAULT_RELATIVE,
                    'backup_watch_entities_id' => $this->entity,
                ]);
                $this->fail('enregistré sans le droit ' . $right);
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        $_SESSION['glpiactiveprofile'] = $profile;
        $this->assertSame($before, BackupWatchSettings::relativeDir());
    }

    public function testPathAndEntityAreChecked(): void
    {
        $before = BackupWatchSettings::relativeDir();
        foreach (['../../etc', '/etc/passwd', 'a/../../b'] as $dir) {
            $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
            $this->assertTrue(self::submit(['backup_watch_dir' => $dir, 'backup_watch_entities_id' => $this->entity]));
            $this->assertCount(1, $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? [], $dir);
        }
        $this->assertSame($before, BackupWatchSettings::relativeDir());

        // Entité hors de la session, ou absente : refusée.
        $this->assertSame('entity', BackupWatchSettings::save('', false, $this->other, 'other')['error']);
        $this->assertSame('entity', BackupWatchSettings::save('', false, 999999999, 'other')['error']);
        $this->assertSame('entity', BackupWatchSettings::save('', false, -1, 'other')['error']);
        $this->assertSame('empty', BackupWatchSettings::save('', true, $this->entity, 'other')['error']);
    }

    public function testAValidSettingIsSavedAndAudited(): void
    {
        $this->assertTrue(BackupWatchSettings::save('', false, $this->entity, 'other')['saved']);
        $changes = countElementsInTable(AuditLog::getTable(), ['action' => 'config_change', 'itemtype' => 'Config']);
        $relative = '_plugins/grcmanager/phpunit-1452-' . $this->suffix;
        $this->assertTrue(self::submit([
            'backup_watch_dir'         => $relative,
            'backup_watch_enabled'     => 1,
            'backup_watch_entities_id' => $this->entity,
            'backup_watch_source'      => 'commvault',
        ]));
        $this->folder = (string) BackupWatchSettings::directory();
        $this->assertSame([], $_SESSION['MESSAGE_AFTER_REDIRECT'][ERROR] ?? []);
        $this->assertTrue(BackupWatchSettings::isEnabled());
        $this->assertSame($this->entity, BackupWatchSettings::entityId());
        $this->assertSame('commvault', BackupWatchSettings::source());
        $this->assertGreaterThan(
            $changes,
            countElementsInTable(AuditLog::getTable(), ['action' => 'config_change', 'itemtype' => 'Config'])
        );
        $data = BackupWatchBlock::data()['backup_watch'];
        $this->assertTrue($data['found']);
        $this->assertTrue($data['can_edit']);

        $task = new \CronTask();
        $this->assertTrue((bool) $task->getFromDBbyName(BackupCoverage::class, BackupCoverage::CRON_NAME));
        $this->assertSame(\CronTask::STATE_WAITING, (int) $task->fields['state']);
        BackupWatchSettings::syncCronState(false);
        $task->getFromDB($task->getID());
        $this->assertSame(\CronTask::STATE_DISABLE, (int) $task->fields['state']);
    }

    public function testFolderImportUsesTheConfiguredEntityAndTheComputerId(): void
    {
        $dir = $this->configure();
        $recent = date('Y-m-d H:i:s', time() - 3600);
        file_put_contents(
            $dir . '/export-sauvegardes.csv',
            "host;computers_id;last success;status\n"
            // Nom inconnu, mais identifiant GLPI valide : rapproché par l'identifiant.
            . 'nom-inconnu-' . $this->suffix . ';' . $this->pc['by_id'] . ';' . $recent . ";Success\n"
            // Ordinateur d'une autre entité : identifiant ignoré, rapproché par le nom.
            . $this->host('srv-nom') . '.exemple.test;' . $this->pc['other'] . ';' . $recent . ";Success\n"
            // Identifiant inexistant et nom inconnu : non rapproché.
            . '192.0.2.10;999999999;' . $recent . ";Success\n"
        );
        file_put_contents($dir . '/vide.csv', "host;last success\n");
        file_put_contents($dir . '/notes.xml', "<ignored/>\n");

        // L'import ne dépend pas de l'entité de la session (tâche automatique).
        $this->activate($this->other);
        $run = BackupCoverage::importFolder();
        $this->assertSame('', $run['error']);
        $this->assertSame(2, $run['files']);
        $this->assertSame(3, $run['hosts']);
        $this->assertSame(1, $run['rejected']);
        $this->assertFileExists($dir . '/notes.xml', 'Other files are left alone.');
        $this->assertCount(1, glob($dir . '/' . ConfigScanFolder::IMPORTED . '/*-export-sauvegardes.csv') ?: []);
        $this->assertCount(1, glob($dir . '/' . ConfigScanFolder::REJECTED . '/*-vide.csv') ?: []);
        $this->assertSame(3, BackupWatchSettings::lastRun()['hosts']);
        $this->assertSame(0, countElementsInTable(BackupCoverageTables::HOSTS, ['entities_id' => $this->other]));

        $rows = (new \DbUtils())->getAllDataFromTable(BackupCoverageTables::HOSTS, ['entities_id' => $this->entity]);
        $this->assertCount(3, $rows);
        $ids = [];
        foreach ($rows as $row) {
            $this->assertSame('folder', $row['origin']);
            $this->assertSame('acronis', $row['source']);
            $this->assertSame('export-sauvegardes.csv', $row['file_name']);
            $this->assertSame(0, (int) $row['users_id_import']);
            $ids[] = (int) $row['computers_id'];
        }
        sort($ids);
        $this->assertSame([0, 0, $this->pc['by_id']], $ids, 'Only the computer of the entity is kept.');

        $this->activate($this->entity);
        $data = BackupCoverage::pageData();
        $status = [];
        foreach ($data['rows'] as $row) {
            $status[$row['id']] = $row['status'];
        }
        $this->assertSame(Rules::STATUS_OK, $status[$this->pc['by_id']] ?? null);
        $this->assertSame(Rules::STATUS_OK, $status[$this->pc['by_name']] ?? null);
        $this->assertContains('192.0.2.10', array_column($data['unmatched'], 'host'));
        $source = $data['sources'][0];
        $this->assertSame('folder', $source['origin']);
        $this->assertSame('export-sauvegardes.csv', $source['file_name']);
        $note = BackupCoverage::evidenceSources()[0]['note'];
        $this->assertStringContainsString('export-sauvegardes.csv', $note);

        // Second passage : rien de nouveau.
        $this->assertSame(0, BackupCoverage::importFolder()['files']);
    }

    public function testFolderImportWaitsForAValidEntity(): void
    {
        $this->configure();
        \Config::setConfigurationValues(BackupWatchSettings::CONTEXT, [BackupWatchSettings::ENTITY_KEY => '']);
        $this->assertSame('entity', BackupCoverage::importFolder()['error']);
        $this->assertNotSame('', BackupWatchSettings::folderErrorMessage('entity'));
        $task = new \CronTask();
        $this->assertTrue((bool) $task->getFromDBbyName(BackupCoverage::class, BackupCoverage::CRON_NAME));
        \Config::setConfigurationValues(BackupWatchSettings::CONTEXT, [BackupWatchSettings::ENABLED_KEY => '0']);
        $this->assertSame(0, BackupCoverage::cronBackupcoverageimport($task), 'Nothing runs while disabled.');
    }
}
