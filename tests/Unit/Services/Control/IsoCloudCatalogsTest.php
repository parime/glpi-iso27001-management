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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Control;

use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkAssessmentRules;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkCatalogMeasures;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Iso27017CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27018CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27701CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1689 : catalogues ISO/IEC 27017 (cloud) et ISO/IEC 27018 (données personnelles dans le cloud
 * public), leur correspondance avec l'Annexe A et l'état déduit des mesures reliées. Aucun libellé
 * traduit comparé.
 */
final class IsoCloudCatalogsTest extends TestCase
{
    /**
     * @return array<string, array{string, class-string}>
     */
    public static function catalogs(): array
    {
        return [
            'ISO 27017' => [FrameworkSelection::ISO27017, Iso27017CatalogDefaults::class],
            'ISO 27018' => [FrameworkSelection::ISO27018, Iso27018CatalogDefaults::class],
        ];
    }

    #[DataProvider('catalogs')]
    public function testEveryObjectiveIsBilingualMappedAndGrouped(string $key, string $class): void
    {
        $groups = constant($class . '::GROUPS');
        $objectives = constant($class . '::OBJECTIVES');
        $modules = constant($class . '::MODULES');
        self::assertNotEmpty($objectives);
        foreach ($objectives as $code => $objective) {
            self::assertArrayHasKey($objective['group'], $groups, (string) $code);
            self::assertNotSame('', trim($objective['fr']), "$code fr");
            self::assertNotSame('', trim($objective['en']), "$code en");
            self::assertNotEmpty($objective['annex_a'], (string) $code);
            foreach ($objective['annex_a'] as $annexACode) {
                self::assertArrayHasKey($annexACode, ControlCatalogDefaults::CONTROLS, "$code -> $annexACode");
            }
            foreach ($objective['modules'] as $module) {
                self::assertContains($module, $modules, "$code -> $module");
            }
        }
        foreach (array_keys($groups) as $group) {
            self::assertContains($group, array_column($objectives, 'group'), "$key : groupe $group vide");
        }
        self::assertStringStartsWith('https://www.iso.org/standard/', constant($class . '::SOURCE_URL'));
    }

    #[DataProvider('catalogs')]
    public function testOptionalAndListedWithTheIsoFrameworks(string $key): void
    {
        self::assertArrayHasKey($key, FrameworkSelection::FRAMEWORKS);
        self::assertContains($key, FrameworkSelection::OPTIONAL, 'Désactivé par défaut.');
        // Installation existante : un référentiel optionnel jamais présenté reste désactivé.
        $disabled = FrameworkSelection::decode(null);
        self::assertContains($key, FrameworkSelection::enabled($disabled), 'Réglage absent : tout actif.');
        self::assertNotContains($key, FrameworkSelection::enabled(FrameworkSelection::decode(
            FrameworkSelection::encode([FrameworkSelection::ISO27001])
        )));
    }

    #[DataProvider('catalogs')]
    public function testCatalogMeasuresAndMappingCodes(string $key, string $class): void
    {
        $objectives = constant($class . '::OBJECTIVES');
        $measures = FrameworkCatalogMeasures::measures($key, 'en');
        self::assertSame(array_map('strval', array_keys($objectives)), array_column($measures, 'code'));
        foreach ($measures as $measure) {
            self::assertNotSame('', $measure['title'], $measure['code']);
            self::assertSame($objectives[$measure['code']]['annex_a'], $measure['annex_a']);
        }
        self::assertSame(array_column($measures, 'code'), FrameworkCodes::codes($key));
    }

    public function testReverseMapping(): void
    {
        self::assertSame(['CLD.5.38'], Iso27017CatalogDefaults::objectivesForControl('A.5.2'));
        self::assertContains('CLD.8.35', Iso27017CatalogDefaults::objectivesForControl('A.8.22'));
        self::assertContains('B', Iso27017CatalogDefaults::objectivesForControl('A.8.16'));
        self::assertContains('PII.9', Iso27018CatalogDefaults::objectivesForControl('A.5.24'));
        self::assertContains('PII.11', Iso27018CatalogDefaults::objectivesForControl('A.5.14'));
        self::assertSame([], Iso27018CatalogDefaults::objectivesForControl('A.7.4'));
        // La recherche commune garde le comportement d'ISO 27701.
        self::assertContains('A.1.2', Iso27701CatalogDefaults::objectivesForControl('A.5.34'));
        self::assertSame([], Iso27701CatalogDefaults::objectivesForControl('A.7.12'));
    }

    public function testStateIsDeducedFromTheMappedAnnexAControls(): void
    {
        $annexA = Iso27017CatalogDefaults::OBJECTIVES['CLD.8.35']['annex_a'];
        $controls = [];
        foreach ($annexA as $index => $code) {
            $controls[] = [
                'code'                  => $code,
                'applicability'         => 'yes',
                'implementation_status' => $index === 0 ? 'implemented' : 'in_progress',
                'evidence'              => FrameworkAssessmentRules::EVIDENCE_NONE,
            ];
        }
        $state = FrameworkAssessmentRules::fromMappedControls($controls);
        self::assertSame('in_progress', $state['implementation_status']);
        self::assertTrue($state['mapped']);

        foreach ($controls as $index => $control) {
            $controls[$index]['implementation_status'] = 'implemented';
            $controls[$index]['evidence'] = FrameworkAssessmentRules::EVIDENCE_PROVEN;
        }
        $state = FrameworkAssessmentRules::fromMappedControls($controls);
        self::assertSame('implemented', $state['implementation_status']);
        self::assertSame(FrameworkAssessmentRules::EVIDENCE_PROVEN, $state['evidence']);
    }
}
