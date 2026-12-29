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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\CyberEssentials;

use GlpiPlugin\Grcmanager\Services\Control\AnssiHygieneCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\CisControlsCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\CyberEssentials\CeRules as Rules;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1884 : catalogue et règles Cyber Essentials v3.3. Les cinq thèmes sont ceux du document du
 * NCSC, dans son ordre.
 */
final class CeCatalogTest extends TestCase
{
    public function testFiveThemesInTheOfficialOrder(): void
    {
        self::assertSame(
            ['FW' => 7, 'SC' => 8, 'UM' => 4, 'AC' => 10, 'MP' => 3],
            array_count_values(array_map([Catalog::class, 'themeOf'], Catalog::codes()))
        );
        self::assertSame([1, 2, 3, 4, 5], array_column(Catalog::THEMES, 'number'));
        self::assertSame(array_keys(Catalog::THEMES), array_values(array_unique(
            array_map([Catalog::class, 'themeOf'], Catalog::codes())
        )));
        self::assertStringStartsWith('3. ', Catalog::themeTitle('UM', 'en'));
        self::assertSame('', Catalog::themeTitle('XX'));
    }

    public function testEveryRequirementIsBilingual(): void
    {
        foreach (Catalog::REQUIREMENTS as $code => $entry) {
            self::assertMatchesRegularExpression('/^[A-Z]{2}-\d{2}$/', $code);
            self::assertNotSame('', $entry['fr'], $code);
            self::assertNotSame('', $entry['en'], $code);
            self::assertNotSame($entry['fr'], $entry['en'], $code);
        }
        self::assertSame(Catalog::REQUIREMENTS['UM-04']['en'], Catalog::title('UM-04', 'en'));
        self::assertSame('', Catalog::title('XX-99'));
    }

    /** Valeurs chiffrées du document : 14 jours et CVSS 7, 10 essais en 5 minutes, 6, 8 et 12 caractères. */
    public function testFiguresOfTheOfficialTextAreKept(): void
    {
        foreach (
            [
                'UM-04' => ['CVSS 7', (string) Catalog::UPDATE_DAYS], 'SC-07' => ['10', '5'], 'SC-08' => ['6'],
                'AC-07' => ['10'], 'AC-08' => ['12', '8'],
            ] as $code => $figures
        ) {
            foreach (['fr', 'en'] as $language) {
                foreach ($figures as $figure) {
                    self::assertStringContainsString($figure, Catalog::title($code, $language), $code);
                }
            }
        }
    }

    public function testMappingsPointToExistingReferences(): void
    {
        $annexA = array_map('strval', array_keys(ControlCatalogDefaults::CONTROLS));
        $cis = array_map('strval', array_keys(CisControlsCatalogDefaults::SAFEGUARDS));
        $anssi = array_keys(AnssiHygieneCatalogDefaults::MEASURES);
        foreach (Catalog::codes() as $code) {
            self::assertNotSame([], Catalog::annexAFor($code), $code);
            self::assertSame([], array_diff(Catalog::annexAFor($code), $annexA), $code);
            self::assertSame([], array_diff(Catalog::cisFor($code), $cis), $code);
            self::assertSame([], array_diff(Catalog::anssiFor($code), $anssi), $code);
        }
        self::assertSame([], Catalog::annexAFor('XX-99'));
        self::assertSame([], Catalog::evidenceFor('XX-99'));
        self::assertSame(Catalog::codes(), FrameworkCodes::codes(FrameworkSelection::CYBER_ESSENTIALS));
    }

    public function testFrameworkIsOptional(): void
    {
        self::assertContains(FrameworkSelection::CYBER_ESSENTIALS, FrameworkSelection::OPTIONAL);
    }

    public function testRulesFilterSortAndCompleteTheRegister(): void
    {
        self::assertSame('subset', Rules::normalizeCategory('subset'));
        self::assertSame('', Rules::normalizeCategory('admin'));
        self::assertSame('', Rules::normalizeCategory(['whole']));

        $rows = [['code' => 'MP-01'], ['code' => 'XX-99'], ['code' => 'FW-02'], ['code' => 'FW-01']];
        foreach (Catalog::SCOPES as $scope) {
            self::assertSame(['FW-01', 'FW-02', 'MP-01'], array_column(Rules::inCatalog($rows, $scope), 'code'));
        }
        self::assertSame([], Rules::inCatalog($rows, ''));

        self::assertCount(count(Catalog::codes()) - 1, Rules::missingCodes(['FW-01']));
        self::assertSame([], Rules::missingCodes(Catalog::codes()));
        self::assertSame(3, Rules::registerEntity([7, 3, 0], [3 => 'whole', 0 => 'subset']));
        self::assertNull(Rules::registerEntity([7], [7 => 'bogus']));
    }

    public function testSummaryIgnoresRequirementsThatDoNotApply(): void
    {
        $summary = Rules::summary([
            ['applicability' => 'yes', 'implementation_status' => 'verified', 'users_id' => 2],
            ['applicability' => 'no', 'implementation_status' => 'not_started'],
        ], '2026-01-01');
        self::assertSame([2, 1, 1, 1], [
            $summary['total'], $summary['applicable'], $summary['not_applicable'], $summary['done'],
        ]);
    }
}
