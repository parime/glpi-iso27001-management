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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BackupProfiles;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\Config\Block\BackupProfilesBlock;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupProfileRules as Rules;

/**
 * Issue #1646 : profils de sauvegarde attendus et écarts, sur des serveurs, un export et un test de
 * restauration fictifs d'une entité de test (seule entité active). Les assertions portent sur des
 * codes, des identifiants HTML et des nombres, jamais sur des textes traduits.
 */
final class BackupProfilesTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    private string $suffix;

    /** @var array<string, int> */
    private array $pc = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var list<array<string, mixed>> */
    private array $savedProfiles;

    protected function setUp(): void
    {
        parent::setUp();
        BackupCoverage::reset();
        $this->savedProfiles = BackupProfiles::getProfiles();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo Profils sauvegarde ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = (string) $this->entity;
        $_SESSION['glpiactive_entity'] = $this->entity;

        $serverType = (int) (new \ComputerType())->import(['name' => 'Server']);
        $computer = fn (string $name): int => (int) (new \Computer())->add([
            'name'             => $this->host($name),
            'entities_id'      => $this->entity,
            'computertypes_id' => $serverType,
        ]);
        $this->pc = ['fresh' => $computer('srv-frais'), 'late' => $computer('srv-retard')];
        foreach ($this->pc as $id) {
            $this->assertGreaterThan(0, $id);
        }

        global $DB;
        // Processus métier (RPO et RTO larges) dont le test de restauration désigne le serveur « frais ».
        $DB->insert(BusinessProcess::getTable(), [
            'entities_id' => $this->entity, 'name' => 'PhpUnitDemo Compta ' . $this->suffix,
            'rpo_hours' => 72, 'rto_hours' => 24,
        ]);
        $process = (int) $DB->insertId();
        foreach ($this->pc as $id) {
            $DB->insert(BusinessProcessItem::getTable(), [
                'plugin_grcmanager_businessprocesses_id' => $process,
                'itemtype' => \Computer::class, 'items_id' => $id,
            ]);
        }
        $DB->insert(BusinessProcessRecovery::getTable(), [
            'plugin_grcmanager_businessprocesses_id' => $process,
            'test_date' => date('Y-m-d', strtotime('-1 month')), 'measured_minutes' => 30,
            'itemtype' => \Computer::class, 'items_id' => $this->pc['fresh'],
        ]);

        // Serveur « frais » sauvegardé il y a 4 h, serveur « en retard » il y a 30 h.
        $result = BackupCoverage::import(
            'acronis',
            "host;last success;status\n"
                . $this->host('srv-frais') . ';' . date('Y-m-d H:i:s', time() - 4 * 3600) . ";Success\n"
                . $this->host('srv-retard') . ';' . date('Y-m-d H:i:s', time() - 30 * 3600) . ";Success\n"
        );
        $this->assertSame(2, $result['matched']);
    }

    protected function tearDown(): void
    {
        BackupProfiles::setProfiles($this->savedProfiles);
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

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        foreach (BackupCoverage::pageData()['rows'] as $row) {
            if ($row['id'] === $id && $row['itemtype'] === \Computer::class) {
                return $row;
            }
        }
        $this->fail('Actif absent de la page.');
    }

    public function testProfileGapsLeaveTheMainStatusUnchanged(): void
    {
        BackupProfiles::setProfiles([]);
        $this->assertSame(0, $this->row($this->pc['late'])['profile_id'], 'Sans profil, aucun écart.');
        $this->assertSame([], BackupCoverage::pageData()['profiles']['profiles']);

        $saved = BackupProfiles::setProfiles([
            ['name' => 'PhpUnitDemo Tous', 'target' => 'all', 'max_age_hours' => 168],
            [
                'name' => 'PhpUnitDemo Serveurs', 'target' => 'server', 'max_age_hours' => 24,
                'restore_months' => 6, 'retention_days' => 30, 'copies' => 3, 'offsite' => 1, 'encrypted' => 1,
            ],
        ]);
        $this->assertSame([1, 2], array_column($saved, 'id'));
        $this->assertSame($saved, BackupProfiles::getProfiles());

        $fresh = $this->row($this->pc['fresh']);
        $this->assertSame(2, $fresh['profile_id'], 'Le profil des serveurs, plus précis, s\'applique.');
        $this->assertSame([], $fresh['profile_gaps']);

        $late = $this->row($this->pc['late']);
        $this->assertSame(2, $late['profile_id']);
        $this->assertSame([Rules::GAP_FREQUENCY, Rules::GAP_RESTORE_NEVER], $late['profile_gaps']);
        // L'état principal reste calculé sur le RPO (72 h du processus) : 30 h, sauvegarde récente.
        $this->assertSame(BackupCoverageRules::STATUS_OK, $late['status']);
        $this->assertSame(BackupCoverageRules::STATUS_OK, BackupProfiles::annotate([$late])[0]['status']);

        $page = BackupCoverage::pageData();
        $this->assertSame(100, $page['summary']['concerned']['rate'], 'Taux de couverture inchangé.');
        $profiles = $page['profiles'];
        $this->assertSame(
            ['with_profile' => 2, 'compliant' => 1, 'gaps' => 1, 'without_profile' => 0],
            $profiles['summary']
        );
        $this->assertCount(1, $profiles['gaps']);
        $this->assertSame($this->host('srv-retard'), $profiles['gaps'][0]['name']);
        $this->assertCount(2, $profiles['profiles'][1]['checked'], 'Fréquence et test de restauration vérifiés.');
        $this->assertCount(4, $profiles['profiles'][1]['declared'], 'Rétention, copies, hors site, chiffrement.');

        $html = TemplateRenderer::getInstance()->render('@grcmanager/backup_coverage.html.twig', $page);
        $this->assertStringContainsString('id="grc-backup-profiles"', $html);
        $this->assertStringContainsString('id="grc-backup-profile-gaps"', $html);
        $this->assertStringContainsString('data-backup-profile-row="2"', $html);
        $this->assertStringContainsString('PhpUnitDemo Serveurs', $html);

        // Preuve de la mesure A.8.13 seulement.
        $evidence = BackupProfiles::evidence('A.8.13');
        $this->assertNotNull($evidence);
        $this->assertCount(2, $evidence['profiles']);
        $this->assertSame(1, $evidence['summary']['gaps']);
        $this->assertNull(BackupProfiles::evidence('A.5.30'));
        $rendered = TemplateRenderer::getInstance()->render(
            '@grcmanager/_backup_profiles_evidence.html.twig',
            ['evidence' => $evidence]
        );
        $this->assertStringContainsString('data-backup-profiles-list', $rendered);
    }

    public function testRightsOfTheAssetSection(): void
    {
        BackupProfiles::setProfiles([['name' => 'PhpUnitDemo Serveurs', 'target' => 'server']]);
        $render = static fn (): string => TemplateRenderer::getInstance()->render(
            BackupProfilesBlock::template(),
            BackupProfilesBlock::data() + ['csrf_token' => '', 'can_edit_config' => true]
        );

        $this->assertTrue(BackupProfilesBlock::canView());
        $this->assertStringContainsString('name="save_backup_profiles"', $render());

        // Lecture seule de la rubrique : profils affichés, sans formulaire.
        $right = $_SESSION['glpiactiveprofile'][SectionRights::ASSET];
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        try {
            $this->assertTrue(BackupProfilesBlock::canView());
            $html = $render();
            $this->assertStringNotContainsString('name="save_backup_profiles"', $html);
            $this->assertStringContainsString('data-backup-profiles-list', $html);
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $right;
        }

        // Sans la rubrique, ou sans la lecture des ordinateurs : rien.
        foreach ([SectionRights::ASSET, 'computer'] as $name) {
            $right = $_SESSION['glpiactiveprofile'][$name];
            $_SESSION['glpiactiveprofile'][$name] = 0;
            BackupCoverage::reset();
            try {
                $this->assertFalse(BackupProfilesBlock::canView());
                $this->assertNull(BackupProfiles::evidence('A.8.13'));
                $this->assertSame([], BackupCoverage::pageData()['profiles']['gaps']);
            } finally {
                $_SESSION['glpiactiveprofile'][$name] = $right;
            }
        }
    }
}
