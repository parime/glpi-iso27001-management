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

use Appliance;
use GlpiPlugin\Grcmanager\CodeSecurity;
use GlpiPlugin\Grcmanager\Feature\IacScanFeature;
use GlpiPlugin\Grcmanager\IacScan;
use GlpiPlugin\Grcmanager\Install\IacScanTables;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\IacScanParser;

/**
 * Issue #1447 : import des rapports d'analyse d'infrastructure as code (exemples de la documentation
 * officielle, tests/fixtures/iac/) pour des applications fictives d'une entité de test (seule entité
 * active) et d'une entité cachée. Aucune assertion sur un libellé traduit.
 */
final class IacScanTest extends GrcmanagerIntegrationTestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/iac/';

    private int $entity;

    private int $hiddenEntity;

    private string $suffix;

    /** @var array<string, int> */
    private array $apps = [];

    /** @var array<string, mixed> */
    private array $savedSession;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        CodeSecurity::reset();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
        ];
        $this->suffix = (string) random_int(1000, 9999);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo IaC ' . $this->suffix);
        $this->hiddenEntity = $this->createTestEntity(0, 'PhpUnitDemo IaC cachee ' . $this->suffix);
        $_SESSION['glpiactiveentities'] = [$this->entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$this->entity]);
        $_SESSION['glpiactive_entity'] = $this->entity;
        foreach (['portal' => $this->entity, 'hidden' => $this->hiddenEntity] as $key => $entity) {
            $id = (int) (new Appliance())->add(['name' => 'iac-' . $key . $this->suffix, 'entities_id' => $entity]);
            $this->assertGreaterThan(0, $id);
            $this->apps[$key] = $id;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSession as $key => $value) {
            $_SESSION[$key] = $value;
        }
        foreach ($this->files as $file) {
            @unlink($file);
        }
        CodeSecurity::reset();
        parent::tearDown();
    }

    /** Copie temporaire d'un rapport, éventuellement modifié. */
    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'grc-iac-');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function iacAlerts(): array
    {
        return array_values(array_filter(
            CodeSecurity::pageData()['alerts'],
            static fn (array $alert): bool => $alert['category'] === IacScan::CATEGORY
        ));
    }

    public function testEachToolIsImportedAndClassed(): void
    {
        $app = $this->apps['portal'];
        $expected = [
            'checkov.sarif'     => [IacScanParser::TOOL_CHECKOV, 2],
            'kics.json'         => [IacScanParser::TOOL_KICS, 2],
            'trivy-config.json' => [IacScanParser::TOOL_TRIVY, 4],
        ];
        foreach ($expected as $fixture => [$tool, $count]) {
            $result = IacScan::importFile($app, self::FIXTURES . $fixture, $fixture);
            $this->assertSame('', $result['error'], $fixture);
            $this->assertSame($tool, $result['tool']);
            $this->assertSame($count, $result['findings']);
            $this->assertSame($count, $result['new']);
            $this->assertSame(0, $result['fixed']);
        }
        $alerts = $this->iacAlerts();
        $this->assertCount(8, $alerts);
        foreach ($alerts as $alert) {
            $this->assertSame($app, (int) $alert['appliances_id']);
            $this->assertTrue($alert['iac_new']);
            $this->assertContains($alert['severity'], ['critical', 'high', 'medium', 'low']);
        }
        // Classés : gravité d'abord (aucun secret ici).
        $this->assertSame('high', $alerts[0]['severity']);
        // Le rapport de Trivy date de 2021 : ses constats dépassent leur échéance.
        $trivy = array_values(array_filter(
            $alerts,
            static fn (array $a): bool => $a['provider'] === IacScanParser::TOOL_TRIVY
        ));
        $this->assertTrue($trivy[0]['overdue']);
        $this->assertTrue(CodeSecurity::pageData()['readings']);

        $history = CodeSecurity::pageData()['iac']['history'];
        $this->assertCount(3, $history);
        $this->assertArrayHasKey($app, CodeSecurity::pageData()['iac']['applications']);
        $this->assertArrayNotHasKey($this->apps['hidden'], CodeSecurity::pageData()['iac']['applications']);
    }

    public function testReimportWithoutDuplicateThenFixedAndReopened(): void
    {
        $app = $this->apps['portal'];
        $kics = (string) file_get_contents(self::FIXTURES . 'kics.json');
        $this->assertSame(2, IacScan::importFile($app, $this->file($kics), 'kics.json')['new']);

        // Même fichier : refusé, rien ne change.
        $again = IacScan::importFile($app, $this->file($kics), 'kics-copie.json');
        $this->assertSame('duplicate', $again['error']);
        $this->assertSame(1, countElementsInTable(IacScanTables::IMPORTS, ['appliances_id' => $app]));
        $this->assertSame(2, countElementsInTable(IacScanTables::FINDINGS, ['appliances_id' => $app]));

        // Rapport suivant : un constat corrigé (retiré), l'autre toujours présent.
        $data = json_decode($kics, true);
        $removed = $data['queries'][0]['files'][1];
        $data['queries'][0]['files'] = [$data['queries'][0]['files'][0]];
        $data['end'] = '2024-03-01T10:00:00Z';
        $result = IacScan::importFile($app, $this->file((string) json_encode($data)), 'kics-2.json');
        $this->assertSame('', $result['error']);
        $this->assertSame(0, $result['new']);
        $this->assertSame(1, $result['still']);
        $this->assertSame(1, $result['fixed']);
        $fixed = ['appliances_id' => $app, 'status' => 'fixed'];
        $this->assertSame(1, countElementsInTable(IacScanTables::FINDINGS, $fixed));
        $alerts = $this->iacAlerts();
        $this->assertCount(1, $alerts);
        $this->assertFalse($alerts[0]['iac_new']);
        $this->assertCount(1, CodeSecurity::pageData()['iac']['fixed']);

        // Un rapport plus ancien que le dernier est refusé.
        $data['end'] = '2024-02-20T10:00:00Z';
        $data['scan_id'] = 'older';
        $older = IacScan::importFile($app, $this->file((string) json_encode($data)), 'old.json');
        $this->assertSame('older', $older['error']);

        // Le constat revient : réapparu, une seule ligne en base.
        $data['queries'][0]['files'][] = $removed;
        $data['end'] = '2024-04-01T10:00:00Z';
        $result = IacScan::importFile($app, $this->file((string) json_encode($data)), 'kics-3.json');
        $this->assertSame(1, $result['reopened']);
        $this->assertSame(1, $result['still']);
        $this->assertSame(2, countElementsInTable(IacScanTables::FINDINGS, ['appliances_id' => $app]));
        $this->assertSame(0, countElementsInTable(IacScanTables::FINDINGS, $fixed));

        // Un autre outil ne touche pas aux constats de KICS.
        IacScan::importFile($app, self::FIXTURES . 'checkov.sarif', 'checkov.sarif');
        $this->assertSame(4, count($this->iacAlerts()));
    }

    public function testRightsEntitiesTabEvidenceAndDeletion(): void
    {
        $app = $this->apps['portal'];
        $hidden = $this->apps['hidden'];
        // Application d'une entité non active : refusée.
        $kics = self::FIXTURES . 'kics.json';
        $this->assertSame('application', IacScan::importFile($hidden, $kics, 'kics.json')['error']);
        $this->assertSame('application', IacScan::importFile(0, self::FIXTURES . 'kics.json', 'kics.json')['error']);
        $other = IacScan::importFile($app, $this->file('{"a": 1}'), 'x.json');
        $this->assertSame(IacScanParser::ERROR_FORMAT, $other['error']);
        $this->assertSame(0, countElementsInTable(IacScanTables::IMPORTS, ['appliances_id' => [$app, $hidden]]));

        $this->assertSame('', IacScan::importFile($app, self::FIXTURES . 'trivy-config.json', 'trivy.json')['error']);

        // Onglet de l'application.
        $appliance = new Appliance();
        $this->assertTrue($appliance->getFromDB($app));
        ob_start();
        CodeSecurity::displayTabContentForItem($appliance);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-cs-iac', $html);
        $this->assertStringContainsString('AWS-0132', $html);
        $this->assertStringContainsString('module.bucket', $html);

        // Page : formulaire d'import et historique.
        ob_start();
        CodeSecurity::showPage();
        $page = (string) ob_get_clean();
        $this->assertStringContainsString('grc-cs-iac-form', $page);
        $this->assertStringContainsString('grc-cs-iac-history', $page);
        $this->assertStringNotContainsString('iac-hidden' . $this->suffix, $page);

        // Preuve sur A.8.9, A.8.27 et A.8.32.
        foreach (['A.8.9', 'A.8.27', 'A.8.32'] as $code) {
            $evidence = IacScanFeature::controlEvidence($code);
            $this->assertNotNull($evidence, $code);
            $this->assertSame(1, $evidence['applications']);
            $this->assertSame(4, $evidence['summary']['open']);
        }
        $this->assertNull(IacScanFeature::controlEvidence('A.5.1'));

        // Sans le droit de modifier : ni import, ni effacement.
        $plugin = $_SESSION['glpiactiveprofile'][SectionRights::ASSET] ?? 0;
        $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = READ;
        try {
            $this->assertFalse(IacScan::canManage());
            $this->assertSame('rights', IacScan::importFile($app, self::FIXTURES . 'kics.json', 'kics.json')['error']);
            $this->assertFalse(IacScan::deleteResults($app, IacScanParser::TOOL_TRIVY));
        } finally {
            $_SESSION['glpiactiveprofile'][SectionRights::ASSET] = $plugin;
        }
        // Sans lecture des applications : rien n'est visible.
        $right = $_SESSION['glpiactiveprofile']['appliance'];
        $_SESSION['glpiactiveprofile']['appliance'] = 0;
        try {
            $this->assertFalse(IacScan::canView());
            $this->assertNull(IacScanFeature::controlEvidence('A.8.9'));
        } finally {
            $_SESSION['glpiactiveprofile']['appliance'] = $right;
        }

        // Effacement des résultats d'un outil.
        $this->assertFalse(IacScan::deleteResults($app, IacScanParser::TOOL_KICS));
        $this->assertTrue(IacScan::deleteResults($app, IacScanParser::TOOL_TRIVY));
        $this->assertSame(0, countElementsInTable(IacScanTables::FINDINGS, ['appliances_id' => $app]));
        $this->assertSame(0, countElementsInTable(IacScanTables::IMPORTS, ['appliances_id' => $app]));
        CodeSecurity::reset();
        $this->assertNull(IacScanFeature::controlEvidence('A.8.9'));
    }
}
