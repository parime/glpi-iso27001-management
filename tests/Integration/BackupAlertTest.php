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

use CronTask;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\BackupAlert;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BackupProfiles;
use GlpiPlugin\Grcmanager\Config\Block\BackupAlertBlock;
use GlpiPlugin\Grcmanager\Install\BackupAlertTables;
use GlpiPlugin\Grcmanager\NotificationTargetBackupAlert;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Backup\BackupProfileRules;

/**
 * Issue #1637 : alerte quand une sauvegarde attendue n'arrive pas, sur des serveurs fictifs d'une
 * entité de test, d'un type d'ordinateur propre au test (le profil ne vise qu'eux). Les assertions
 * portent sur des codes, des identifiants HTML et des nombres, jamais sur des textes traduits.
 */
final class BackupAlertTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    private string $suffix;

    /** @var array<string, int> */
    private array $pc = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var list<array<string, mixed>> */
    private array $savedProfiles;

    private bool $savedEnabled;

    protected function setUp(): void
    {
        parent::setUp();
        BackupCoverage::reset();
        $this->savedProfiles = BackupProfiles::getProfiles();
        $this->savedEnabled = BackupAlert::isEnabled();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Alerte sauvegarde ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->entity;
        $_SESSION['glpiactive_entity'] = $this->entity;

        // Type propre au test : le profil ne vise que ces serveurs, pas ceux des autres entités.
        $type = (int) (new \ComputerType())->add(['name' => 'PhpUnitDemo Server ' . $this->suffix]);
        $this->assertGreaterThan(0, $type);
        foreach (['fresh' => 'srv-frais', 'late' => 'srv-retard', 'never' => 'srv-jamais'] as $key => $name) {
            $this->pc[$key] = (int) (new \Computer())->add([
                'name'             => $this->host($name),
                'entities_id'      => $this->entity,
                'computertypes_id' => $type,
            ]);
            $this->assertGreaterThan(0, $this->pc[$key]);
        }
        BackupProfiles::setProfiles([[
            'name' => 'PhpUnitDemo Serveurs ' . $this->suffix, 'target' => BackupProfileRules::TARGET_SERVER,
            'computertypes_id' => $type, 'max_age_hours' => 24,
        ]]);
        $this->importBackups(30);
    }

    protected function tearDown(): void
    {
        global $DB;

        $DB->delete(BackupAlertTables::ALERTS, ['entities_id' => $this->entity]);
        $DB->delete(BackupAlertTables::STATES, ['entities_id' => $this->entity]);
        BackupProfiles::setProfiles($this->savedProfiles);
        BackupAlert::setEnabled($this->savedEnabled);
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        BackupCoverage::reset();
        parent::tearDown();
    }

    private function host(string $name): string
    {
        return 'phpunitdemo-' . $name . '-' . $this->suffix;
    }

    /** Serveur « frais » sauvegardé il y a 4 h, serveur « en retard » il y a $lateHours h, « jamais » absent. */
    private function importBackups(int $lateHours): void
    {
        $result = BackupCoverage::import(
            'acronis',
            "host;last success;status\n"
                . $this->host('srv-frais') . ';' . date('Y-m-d H:i:s', time() - 4 * 3600) . ";Success\n"
                . $this->host('srv-retard') . ';' . date('Y-m-d H:i:s', time() - $lateHours * 3600) . ";Success\n"
        );
        $this->assertSame(2, $result['matched']);
        BackupCoverage::reset();
    }

    /**
     * @return list<BackupAlert>
     */
    private function alerts(): array
    {
        global $DB;

        $alerts = [];
        $where = ['entities_id' => $this->entity];
        foreach ($DB->request(['FROM' => BackupAlertTables::ALERTS, 'WHERE' => $where, 'ORDER' => ['id']]) as $row) {
            $alert = new BackupAlert();
            $alert->getFromDB((int) $row['id']);
            $alerts[] = $alert;
        }

        return $alerts;
    }

    public function testLateBackupsAreReportedOnceThenAgainAfterResolution(): void
    {
        BackupAlert::runAlerts();
        $alerts = $this->alerts();
        $this->assertCount(1, $alerts, 'Une alerte pour l\'entité.');
        $assets = $alerts[0]->assets();
        $this->assertSame(
            [$this->pc['never'], $this->pc['late']],
            array_column($assets, 'id'),
            'Le serveur sans sauvegarde et le serveur en retard, pas le serveur à jour.'
        );
        $this->assertSame(
            [BackupProfileRules::GAP_NO_BACKUP, BackupProfileRules::GAP_FREQUENCY],
            array_column($assets, 'gap')
        );
        $this->assertSame(2, (int) $alerts[0]->fields['total']);

        // Contenu de la notification : balises remplies, hôtes cités.
        $target = \NotificationTarget::getInstance($alerts[0], BackupAlert::EVENT);
        $this->assertInstanceOf(NotificationTargetBackupAlert::class, $target);
        $target->addDataForTemplate(BackupAlert::EVENT);
        $this->assertStringContainsString($this->host('srv-retard'), $target->data['##backupalert.assets##']);
        $this->assertStringContainsString($this->host('srv-jamais'), $target->data['##backupalert.assets##']);
        $this->assertSame('2', $target->data['##backupalert.count##']);
        $this->assertStringContainsString('backupcoverage.php', $target->data['##backupalert.url##']);

        // Deuxième passage : aucun doublon.
        BackupAlert::runAlerts();
        $this->assertCount(1, $this->alerts(), 'Même retard, même dernière réussite : pas de nouvelle alerte.');

        // Le serveur en retard est sauvegardé à temps : retard résolu, rien n'est envoyé.
        $this->importBackups(2);
        BackupAlert::runAlerts();
        $this->assertCount(1, $this->alerts());

        // Il reprend du retard : signalé de nouveau, seul.
        $this->importBackups(40);
        BackupAlert::runAlerts();
        $alerts = $this->alerts();
        $this->assertCount(2, $alerts);
        $this->assertSame([$this->pc['late']], array_column($alerts[1]->assets(), 'id'));
    }

    public function testNothingIsReportedWithoutAProfile(): void
    {
        BackupProfiles::setProfiles([]);
        $this->assertSame(0, BackupAlert::runAlerts());
        $this->assertSame([], $this->alerts());
    }

    public function testTheSwitchDrivesTheAutomaticAction(): void
    {
        BackupAlert::setEnabled(false);
        $task = new CronTask();
        $this->assertTrue($task->getFromDBByCrit(['itemtype' => BackupAlert::class, 'name' => BackupAlert::CRON_NAME]));
        $this->assertSame(CronTask::STATE_DISABLE, (int) $task->fields['state']);
        $this->assertSame(0, BackupAlert::cronBackupalert($task), 'Désactivée : rien n\'est calculé.');
        $this->assertSame([], $this->alerts());

        $render = static fn (): string => TemplateRenderer::getInstance()->render(
            BackupAlertBlock::template(),
            BackupAlertBlock::data() + ['csrf_token' => '', 'can_edit_config' => true]
        );
        $html = $render();
        $this->assertStringContainsString('id="grc-backup-alert-config"', $html);
        $this->assertStringContainsString('data-backup-alert-state="off"', $html);
        $this->assertStringContainsString('name="save_backup_alert"', $html);

        BackupAlert::setEnabled(true);
        $task->getFromDB($task->getID());
        $this->assertSame(CronTask::STATE_WAITING, (int) $task->fields['state']);
        $this->assertStringContainsString('data-backup-alert-state="on"', $render());

        // Lecture seule de la rubrique : état affiché, sans formulaire ; sans la rubrique : bloc caché.
        $right = $_SESSION['glpiactiveprofile'][SectionRights::ASSET];
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        try {
            $this->assertTrue(BackupAlertBlock::canView());
            $this->assertStringNotContainsString('name="save_backup_alert"', $render());
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = 0;
            $this->assertFalse(BackupAlertBlock::canView());
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $right;
        }
    }
}
