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
use GlpiPlugin\Grcmanager\Pdf\RiskRegisterReport;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;

/**
 * Issue #1234 : le PDF du registre montre le risque résiduel, la cible, l'appétence applicable, la
 * position et les acceptations formelles ; sans taxonomie ni acceptation, les cases restent vides.
 * Aucun texte attendu dans une langue donnée : seules les clés, les fixtures et les classes CSS sont
 * comparées.
 */
final class RiskRegisterReportTest extends GrcmanagerIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        $DB->delete(RiskAppetite::getTable(), ['id' => ['>', 0]]);
        RiskAppetite::clearCache();
        $_SESSION['glpi_currenttime'] ??= date('Y-m-d H:i:s');
    }

    protected function tearDown(): void
    {
        RiskAppetite::clearCache();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function risk(string $title, array $extra = []): array
    {
        $risk = new Risk();
        $id   = (int) $risk->add($extra + [
            'title' => $title, 'category' => 'technical', 'probability' => 'certain', 'impact' => 'critical',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($risk->getFromDB($id));

        return $risk->fields;
    }

    /**
     * @param list<array<string, string>> $lines
     * @return array<string, string>
     */
    private function line(array $lines, string $title): array
    {
        foreach ($lines as $line) {
            if ($line['title'] === $title) {
                return $line;
            }
        }
        $this->fail('Missing line ' . $title);
    }

    public function testRiskWithoutResidualTaxonomyNorAcceptanceKeepsEmptyCells(): void
    {
        $this->risk('PHPUNIT-PDF-1234-1');
        $register = RiskRegisterReport::build();
        $line     = $this->line($register['risks'], 'PHPUNIT-PDF-1234-1');

        $this->assertSame('critical', $line['risk_level_key']);
        $this->assertNotSame('', $line['risk_level']);
        foreach (
            [
                'subcategory', 'residual_probability', 'residual_impact', 'residual_level', 'residual_level_key',
                'target_level', 'appetite', 'tolerance', 'position', 'position_key',
            ] as $key
        ) {
            $this->assertSame('', $line[$key], $key);
        }
        foreach ($register['accepted'] as $acceptance) {
            $this->assertNotSame('PHPUNIT-PDF-1234-1', $acceptance['title']);
        }
    }

    public function testResidualTargetAppetiteAndFormalAcceptanceAreShown(): void
    {
        RiskAppetite::save(['technical' => [
            'appetite_level' => 'low', 'tolerance_level' => 'critical', 'statement' => 'PHPUNIT-PDF-1234-S',
        ]]);
        $owner  = $this->createTestUser('Paul', 'Fictif');
        $fields = $this->risk('PHPUNIT-PDF-1234-2', [
            'users_id' => $owner, 'residual_probability' => 'rare', 'residual_impact' => 'high',
            'target_level' => 'low',
        ]);
        // Acceptation signée par la personne connectée (2), autre que le propriétaire, avec expiration.
        $risk = new Risk();
        $this->assertTrue($risk->update([
            'id' => $fields['id'], 'treatment' => 'accept', 'justification' => 'PHPUNIT-PDF-1234-J',
            'sign_acceptance' => 1,
        ]));
        $this->assertTrue($risk->getFromDB((int) $fields['id']));
        $fields = $risk->fields;
        $this->assertSame(2, (int) $fields['users_id_acceptance']);
        $this->assertNotSame('', (string) $fields['residual_level']);

        $register = RiskRegisterReport::build();
        $line     = $this->line($register['risks'], 'PHPUNIT-PDF-1234-2');
        $this->assertSame((string) $fields['residual_level'], $line['residual_level_key']);
        $this->assertNotSame('', $line['residual_probability']);
        $this->assertNotSame('', $line['residual_impact']);
        $this->assertSame('low', $line['target_level_key']);
        $this->assertNotSame('', $line['target_level']);
        $this->assertNotSame('', $line['appetite']);
        $this->assertNotSame('', $line['tolerance']);
        // Position enregistrée par Risk::applyAppetite(), reprise telle quelle.
        $this->assertSame((string) $fields['appetite_position'], $line['position_key']);
        $this->assertNotSame(RiskAppetiteRules::UNDEFINED, $line['position_key']);
        $this->assertSame(RiskAppetite::getPositions()[$line['position_key']], $line['position']);

        $acceptance = $this->line($register['accepted'], 'PHPUNIT-PDF-1234-2');
        $this->assertSame(getUserName(2), $acceptance['accepted_by']);
        $this->assertNotSame('', $acceptance['accepted_on']);
        $this->assertSame('PHPUNIT-PDF-1234-J', $acceptance['justification']);
        $this->assertNotSame('', $acceptance['expiry']);
        $this->assertNotSame('', $acceptance['state']);
        $this->assertSame($line['residual_level_key'], $acceptance['level_key']);
    }

    public function testTemplateShowsBothSectionsAndTheLegend(): void
    {
        $this->risk('PHPUNIT-PDF-1234-3', [
            'users_id' => $this->createTestUser('Lina', 'Fictive'), 'treatment' => 'accept',
            'residual_probability' => 'rare', 'residual_impact' => 'low',
        ]);
        $register = RiskRegisterReport::build();
        $html     = TemplateRenderer::getInstance()->render('@grcmanager/pdf/risk_register_report.html.twig', [
            'report_title'       => 'PHPUNIT-PDF-1234-T',
            'generated_at_label' => '',
            'risks'              => $register['risks'],
            'accepted'           => $register['accepted'],
            'levels'             => Risk::getRiskLevels(),
            'positions'          => RiskAppetite::getPositions(),
            'by_level'           => ['data' => []],
            'matrix_size'        => '',
            'open_count'         => ['label' => '', 'number' => 0],
            'total_count'        => count($register['risks']),
        ]);

        // Le risque figure dans le tableau détaillé puis dans la section des acceptations.
        $this->assertSame(2, substr_count($html, 'PHPUNIT-PDF-1234-3'));
        foreach (array_keys(Risk::getRiskLevels()) as $level) {
            $this->assertStringContainsString('grcmanager-pdf-level-' . $level . '"', $html);
        }
        // Colonnes : risque initial, puis résiduel, puis cible.
        $initial  = strpos($html, 'colspan="3"');
        $residual = strrpos($html, 'colspan="3"');
        $this->assertNotFalse($initial);
        $this->assertGreaterThan($initial, $residual);
    }

    public function testJustificationIsARegisterColumn(): void
    {
        $fields = [];
        foreach ((new Risk())->rawSearchOptions() as $option) {
            if (isset($option['id'], $option['field']) && $option['id'] === 25) {
                $fields[] = $option['field'];
            }
        }
        $this->assertSame(['justification'], $fields);
    }
}
