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

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Iso20000CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Itsm\Iso20000GlpiEvidence;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/** Issue #1810 : catalogue ISO/IEC 20000-1 (numéros d'articles, résumés du projet, correspondances). */
final class Iso20000CatalogDefaultsTest extends TestCase
{
    public function testEveryRequirementIsBilingualAndBelongsToItsGroup(): void
    {
        foreach (Iso20000CatalogDefaults::requirements() as $code => $requirement) {
            self::assertArrayHasKey($requirement['group'], Iso20000CatalogDefaults::GROUPS, (string) $code);
            self::assertStringStartsWith($requirement['group'] . '.', $code . '.');
            self::assertNotSame('', trim($requirement['fr']), "$code fr");
            self::assertNotSame('', trim($requirement['en']), "$code en");
        }
    }

    public function testClausesFourToTenAndTheProcessesOfClauseEight(): void
    {
        $groups = array_map('strval', array_keys(Iso20000CatalogDefaults::GROUPS));
        self::assertSame(
            ['4', '5', '6', '7', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6', '8.7', '9', '10'],
            $groups
        );
        $used = array_unique(array_column(Iso20000CatalogDefaults::requirements(), 'group'));
        foreach ($groups as $group) {
            self::assertContains($group, array_map('strval', $used), "Groupe $group sans exigence");
        }
        foreach (['8.2.4', '8.3.3', '8.5.1', '8.5.3', '8.6.1', '8.6.2', '8.6.3', '8.7.3'] as $code) {
            self::assertArrayHasKey($code, Iso20000CatalogDefaults::requirements(), $code);
        }
    }

    public function testMappingsPointToKnownControlsModulesAndIndicators(): void
    {
        foreach (Iso20000CatalogDefaults::requirements() as $code => $requirement) {
            foreach ($requirement['annex_a'] as $annexACode) {
                self::assertArrayHasKey($annexACode, ControlCatalogDefaults::CONTROLS, "$code -> $annexACode");
            }
            foreach ($requirement['modules'] as $module) {
                self::assertContains($module, Iso20000CatalogDefaults::MODULES, "$code -> $module");
            }
            foreach ($requirement['evidence'] as $indicator) {
                self::assertContains($indicator, Iso20000GlpiEvidence::INDICATORS, "$code -> $indicator");
            }
        }
    }

    public function testEveryIndicatorBacksAnOperationOrReportingRequirement(): void
    {
        foreach (Iso20000GlpiEvidence::INDICATORS as $indicator) {
            $codes = Iso20000CatalogDefaults::requirementsForIndicator($indicator);
            self::assertNotSame([], $codes, $indicator);
            foreach ($codes as $code) {
                self::assertMatchesRegularExpression('/^(8\.|9\.4$)/', (string) $code, $indicator);
            }
        }
    }

    public function testTheDataFileHoldsEveryClauseOfTheCatalogue(): void
    {
        $codes = array_keys(Iso20000CatalogDefaults::requirements());
        self::assertCount(45, $codes);
        self::assertSame('4.1', (string) $codes[0]);
        self::assertSame('10.2', (string) end($codes));
        // Codes connus des tables de correspondance entre référentiels (catalogue lu par méthode).
        self::assertSame(array_map('strval', $codes), FrameworkCodes::codes(FrameworkSelection::ISO20000));
    }

    public function testReverseMapping(): void
    {
        self::assertSame(['8.5.1', '8.5.3'], Iso20000CatalogDefaults::requirementsForControl('A.8.32'));
        self::assertContains('8.6.3', Iso20000CatalogDefaults::requirementsForControl('A.5.27'));
        self::assertSame([], Iso20000CatalogDefaults::requirementsForControl('A.7.12'));
        self::assertSame(['8.6.1'], Iso20000CatalogDefaults::requirementsForIndicator('incidents'));
    }
}
