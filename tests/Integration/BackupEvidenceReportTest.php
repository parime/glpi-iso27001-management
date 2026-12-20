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

use Document;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BackupEvidenceReport;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessCategory;
use GlpiPlugin\Grcmanager\BusinessProcessItem;
use GlpiPlugin\Grcmanager\BusinessProcessRecovery;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupEvidenceReportRules as Rules;

/**
 * Issue #1645 : rapport de preuve des sauvegardes par groupe de processus, sur des serveurs, des
 * processus, une catégorie, un export de sauvegarde et un test de reprise fictifs d'une entité de
 * test (seule entité active). Assertions sur des codes, des identifiants HTML, des nombres et les
 * noms fictifs des actifs, jamais sur des textes traduits.
 */
final class BackupEvidenceReportTest extends GrcmanagerIntegrationTestCase
{
    private string $suffix;

    private int $category;

    /** @var array<string, int> */
    private array $process = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var array<string, mixed> */
    private array $savedSettings;

    /** @var list<int> */
    private array $documents = [];

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;

        BackupCoverage::reset();
        $this->savedSession = $_SESSION;
        $this->savedSettings = BackupCoverage::getSettings();
        BackupCoverage::setSettings(['scope' => BackupCoverageRules::SCOPE_ALL] + $this->savedSettings);
        $this->suffix = (string) random_int(1000, 9999);
        $entity = $this->createTestEntity(0, 'PhpUnitDemo Rapport sauvegardes ' . $this->suffix);
        $other = $this->createTestEntity(0, 'PhpUnitDemo Rapport autre ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = (string) $entity;
        $_SESSION['glpiactive_entity'] = $entity;

        $DB->insert(BusinessProcessCategory::getTable(), ['name' => 'PhpUnitDemo Finance ' . $this->suffix]);
        $this->category = (int) $DB->insertId();

        $computer = fn (string $name, int $entitiesId): int => (int) (new \Computer())->add([
            'name' => $this->host($name), 'entities_id' => $entitiesId,
        ]);
        $pc = [
            'paie'   => $computer('srv-paie', $entity),
            'crm'    => $computer('srv-crm', $entity),
            'seul'   => $computer('srv-seul', $entity),
            'autre'  => $computer('srv-autre', $other),
        ];
        $add = function (string $key, string $name, int $entitiesId, int $category, array $assets) use ($DB): void {
            $DB->insert(BusinessProcess::getTable(), [
                'entities_id' => $entitiesId, 'name' => $name . ' ' . $this->suffix,
                'rpo_hours' => 24, 'rto_hours' => 8, BusinessProcessCategory::PROCESS_FIELD => $category,
            ]);
            $this->process[$key] = (int) $DB->insertId();
            foreach ($assets as $id) {
                $DB->insert(BusinessProcessItem::getTable(), [
                    'plugin_grcmanager_businessprocesses_id' => $this->process[$key],
                    'itemtype' => \Computer::class, 'items_id' => $id,
                ]);
            }
        };
        $add('paie', 'PhpUnitDemo Paie', $entity, $this->category, [$pc['paie']]);
        $add('crm', 'PhpUnitDemo CRM', $entity, 0, [$pc['crm']]);
        $add('autre', 'PhpUnitDemo Autre entite', $other, $this->category, [$pc['autre']]);

        // Test de reprise du processus « Paie » sur son serveur, avec une preuve jointe.
        $recovery = new BusinessProcessRecovery();
        $testsId = (int) $recovery->add([
            'plugin_grcmanager_businessprocesses_id' => $this->process['paie'],
            'test_date' => date('Y-m-d', strtotime('-1 month')), 'measured_minutes' => 60,
            'measured_rpo_minutes' => 0, 'exercise_type' => 'technical_restore',
            'asset' => 'Computer:' . $pc['paie'],
        ]);
        $this->assertGreaterThan(0, $testsId);
        $this->assertTrue($recovery->getFromDB($testsId));
        $path = (string) tempnam(sys_get_temp_dir(), 'grc');
        file_put_contents($path, "restore DEMO finished\n");
        $this->files[] = $path;
        $documentsId = $recovery->attachEvidence($path, 'phpunitdemo-restauration-' . $this->suffix . '.txt');
        $this->assertGreaterThan(0, $documentsId);
        $this->documents[] = $documentsId;

        // Serveur de la paie sauvegardé il y a 4 h (adresse et travail fictifs), CRM jamais.
        $result = BackupCoverage::import(
            'acronis',
            "host;ip;job;last success;status\n"
                . $this->host('srv-paie') . ';10.99.' . $this->suffix[0] . '.7;PhpUnitDemo-Job-' . $this->suffix . ';'
                . date('Y-m-d H:i:s', time() - 4 * 3600) . ";Success\n"
        );
        $this->assertSame(1, $result['matched']);
    }

    protected function tearDown(): void
    {
        foreach ($this->documents as $documentsId) {
            $document = new Document();
            if ($document->getFromDB($documentsId)) {
                $document->delete(['id' => $documentsId], true);
            }
        }
        foreach ($this->files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        BackupCoverage::setSettings($this->savedSettings);
        $_SESSION = $this->savedSession;
        BackupCoverage::reset();
        parent::tearDown();
    }

    private function host(string $name): string
    {
        return 'phpunitdemo-' . $name . '-' . $this->suffix;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, array<string, mixed>> nom du processus => fiche
     */
    private static function sheets(array $data): array
    {
        $sheets = [];
        foreach ($data['groups'] as $group) {
            foreach ($group['processes'] as $process) {
                $sheets[$process['name']] = $process + ['group' => $group['id']];
            }
        }

        return $sheets;
    }

    public function testInternalVersionDetailsAssetsByCategory(): void
    {
        $data = BackupEvidenceReport::data(Rules::VARIANT_INTERNAL);
        $this->assertTrue($data['internal']);
        $this->assertSame([$this->category, 0], array_column($data['groups'], 'id'), 'Catégorie, puis aucune.');

        $sheets = self::sheets($data);
        $this->assertArrayNotHasKey('PhpUnitDemo Autre entite ' . $this->suffix, $sheets, 'Autre entité exclue.');
        $paie = $sheets['PhpUnitDemo Paie ' . $this->suffix];
        $this->assertSame($this->category, $paie['group']);
        $this->assertSame([$this->host('srv-paie')], array_column($paie['assets'], 'name'));
        $this->assertSame(BackupCoverageRules::STATUS_OK, $paie['assets'][0]['status']);
        $this->assertSame('PhpUnitDemo-Job-' . $this->suffix, $paie['assets'][0]['job']);
        $this->assertTrue($paie['assets'][0]['documented'], 'Le test de reprise de l\'actif a une preuve.');
        $this->assertNotNull($paie['test']);
        $this->assertTrue($paie['test']['documented']);
        $this->assertFalse($paie['test']['rto_exceeds']);
        $this->assertSame(['phpunitdemo-restauration-' . $this->suffix . '.txt'], $paie['test']['evidence']);
        $this->assertSame(100, $paie['summary']['backups']['rate']);

        $crm = $sheets['PhpUnitDemo CRM ' . $this->suffix];
        $this->assertSame(0, $crm['group']);
        $this->assertNull($crm['test']);
        $this->assertSame(BackupCoverageRules::STATUS_NONE, $crm['assets'][0]['status']);

        $this->assertSame(2, $data['summary']['backups']['total']);
        $this->assertSame(1, $data['summary']['backups']['uncovered']);
        $this->assertSame(
            ['total' => 2, 'tested' => 1, 'exceeded' => 0, 'evidence' => 1],
            $data['summary']['processes']
        );
        $this->assertNotNull($data['without_process']);
        $this->assertSame([$this->host('srv-seul')], array_column($data['without_process']['assets'], 'name'));

        $html = BackupEvidenceReport::render(Rules::VARIANT_INTERNAL);
        $this->assertStringContainsString('id="grc-backup-report-internal"', $html);
        $this->assertStringContainsString($this->host('srv-paie'), $html);
        $this->assertStringContainsString('PhpUnitDemo-Job-' . $this->suffix, $html);
        $this->assertStringStartsWith('%PDF', PdfRenderer::renderHtmlToPdf($html, 'landscape'));
    }

    public function testExternalVersionNamesNoAsset(): void
    {
        $data = BackupEvidenceReport::data(Rules::VARIANT_EXTERNAL);
        $this->assertFalse($data['internal']);
        foreach (self::sheets($data) as $sheet) {
            $this->assertSame([], $sheet['assets']);
            $this->assertSame([], $sheet['test']['evidence'] ?? []);
        }
        $this->assertSame([], $data['without_process']['assets']);
        // Mêmes chiffres que la version interne.
        $this->assertSame(BackupEvidenceReport::data(Rules::VARIANT_INTERNAL)['summary'], $data['summary']);

        $html = BackupEvidenceReport::render(Rules::VARIANT_EXTERNAL);
        $this->assertStringContainsString('id="grc-backup-report-external"', $html);
        $this->assertStringContainsString('PhpUnitDemo Paie ' . $this->suffix, $html, 'Processus nommés.');
        foreach (['srv-paie', 'srv-crm', 'srv-seul', 'srv-autre'] as $name) {
            $this->assertStringNotContainsString($this->host($name), $html);
        }
        $this->assertStringNotContainsString('phpunitdemo-srv', $html);
        $this->assertStringNotContainsString('10.99.', $html);
        $this->assertStringNotContainsString('PhpUnitDemo-Job', $html);
        $this->assertStringNotContainsString('phpunitdemo-restauration', $html);
        $this->assertStringNotContainsString('Acronis', $html);
        $this->assertStringStartsWith('%PDF', PdfRenderer::renderHtmlToPdf($html, 'landscape'));
    }

    public function testCategoryAndProcessFilters(): void
    {
        $byCategory = BackupEvidenceReport::data(Rules::VARIANT_INTERNAL, $this->category);
        $this->assertSame([$this->category], array_column($byCategory['groups'], 'id'));
        $this->assertNull($byCategory['without_process'], 'Actifs sans processus : rapport complet seulement.');

        $withoutCategory = BackupEvidenceReport::data(Rules::VARIANT_INTERNAL, 0);
        $this->assertSame([0], array_column($withoutCategory['groups'], 'id'));

        $one = BackupEvidenceReport::data(Rules::VARIANT_INTERNAL, Rules::ALL_CATEGORIES, [$this->process['crm']]);
        $this->assertSame(['PhpUnitDemo CRM ' . $this->suffix], array_keys(self::sheets($one)));

        // Processus d'une autre entité demandé explicitement : ignoré.
        $hidden = BackupEvidenceReport::data(Rules::VARIANT_INTERNAL, Rules::ALL_CATEGORIES, [$this->process['autre']]);
        $this->assertSame([], $hidden['groups']);

        $url = BackupEvidenceReport::url(Rules::VARIANT_EXTERNAL, $this->category, [$this->process['paie']]);
        $this->assertStringContainsString('report=pdf', $url);
        $this->assertStringContainsString('variant=external', $url);
    }

    public function testRightsOfTheAssetAndContinuitySections(): void
    {
        $page = BackupCoverage::pageData();
        $this->assertTrue($page['evidence_report']['can_generate']);
        $html = TemplateRenderer::getInstance()->render('@grcmanager/backup_coverage.html.twig', $page);
        $this->assertStringContainsString('id="grc-backup-evidence-form"', $html);
        $this->assertStringContainsString('value="' . $this->process['paie'] . '"', $html);
        $this->assertStringNotContainsString('value="' . $this->process['autre'] . '"', $html);

        foreach ([Installer::CONTINUITY_RIGHT, SectionRights::ASSET, 'computer'] as $name) {
            $right = $_SESSION['glpiactiveprofile'][$name] ?? 0;
            $_SESSION['glpiactiveprofile'][$name] = 0;
            BackupCoverage::reset();
            try {
                $this->assertFalse(BackupEvidenceReport::canGenerate(), $name);
                $this->assertSame([], BackupEvidenceReport::data(Rules::VARIANT_INTERNAL)['groups'], $name);
                $this->assertFalse(BackupEvidenceReport::formData()['can_generate'], $name);
            } finally {
                $_SESSION['glpiactiveprofile'][$name] = $right;
            }
        }
    }
}
