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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cra;

use GlpiPlugin\Grcmanager\Config\Block\FrameworksEuropeBlock;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkCatalogMeasures;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkFamilyRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Cra\CraCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1809 : catalogue des exigences de l'Annexe I du Cyber Resilience Act (règlement (UE)
 * 2024/2847). Numérotation de l'Annexe I : partie I, points 1 et 2 a) à m) ; partie II, points 1 à 8.
 * Aucun libellé traduit comparé.
 */
final class CraCatalogDefaultsTest extends TestCase
{
    public function testAnnexINumberingMatchesTheOfficialText(): void
    {
        $expected = ['I.1'];
        foreach (range('a', 'm') as $letter) {
            $expected[] = 'I.2.' . $letter;
        }
        foreach (range(1, 8) as $point) {
            $expected[] = 'II.' . $point;
        }
        self::assertSame($expected, CraCatalogDefaults::codes());
        self::assertCount(14, CraCatalogDefaults::codesOf(CraCatalogDefaults::PART_PRODUCT));
        self::assertCount(8, CraCatalogDefaults::codesOf(CraCatalogDefaults::PART_VULNERABILITIES));
        self::assertSame('2 c)', CraCatalogDefaults::point('I.2.c'));
        self::assertSame('1', CraCatalogDefaults::point('I.1'));
        self::assertSame('5', CraCatalogDefaults::point('II.5'));
    }

    public function testEveryRequirementIsBilingualAndMappedToAnnexA(): void
    {
        $links = [
            CraCatalogDefaults::LINK_SBOM, CraCatalogDefaults::LINK_VEX, CraCatalogDefaults::LINK_CONTACT,
            CraCatalogDefaults::LINK_SUPPORT,
        ];
        foreach (CraCatalogDefaults::REQUIREMENTS as $code => $requirement) {
            self::assertArrayHasKey($requirement['part'], CraCatalogDefaults::PARTS, $code);
            foreach (['title_fr', 'title_en', 'fr', 'en'] as $field) {
                self::assertNotSame('', trim($requirement[$field]), "$code $field");
                self::assertStringNotContainsString("\u{2014}", $requirement[$field], "$code $field : tiret cadratin");
            }
            self::assertNotEmpty($requirement['annex_a'], $code);
            foreach ($requirement['annex_a'] as $annexA) {
                self::assertArrayHasKey($annexA, ControlCatalogDefaults::CONTROLS, "$code -> $annexA");
            }
            foreach ($requirement['links'] as $link) {
                self::assertContains($link, $links, "$code -> $link");
            }
        }
    }

    public function testOnlyPartIPoint2MayBeNotApplicable(): void
    {
        foreach (CraCatalogDefaults::codes() as $code) {
            self::assertSame(
                str_starts_with($code, 'I.2.'),
                CraCatalogDefaults::canBeNotApplicable($code),
                $code
            );
        }
        self::assertFalse(CraCatalogDefaults::canBeNotApplicable('II.9'));
    }

    public function testSbomAndVexAreCitedByTheVulnerabilityHandlingRequirements(): void
    {
        self::assertContains(CraCatalogDefaults::LINK_SBOM, CraCatalogDefaults::linksOf('II.1'));
        self::assertContains(CraCatalogDefaults::LINK_VEX, CraCatalogDefaults::linksOf('II.2'));
        self::assertContains(CraCatalogDefaults::LINK_CONTACT, CraCatalogDefaults::linksOf('II.6'));
        self::assertSame([], CraCatalogDefaults::linksOf('II.9'));
    }

    public function testDeadlinesOfArticle71(): void
    {
        self::assertSame('2026-09-11', CraCatalogDefaults::REPORTING_FROM);
        self::assertSame('2027-12-11', CraCatalogDefaults::APPLIES_FROM);
        self::assertSame('2026-06-11', CraCatalogDefaults::NOTIFIED_BODIES_FROM);
        self::assertSame('https://eur-lex.europa.eu/eli/reg/2024/2847/oj', CraCatalogDefaults::SOURCE_URL);
    }

    public function testTitlesFollowTheLanguageWithEnglishFallback(): void
    {
        self::assertSame(CraCatalogDefaults::REQUIREMENTS['II.1']['title_fr'], CraCatalogDefaults::title('II.1', 'fr'));
        self::assertSame(CraCatalogDefaults::REQUIREMENTS['II.1']['title_en'], CraCatalogDefaults::title('II.1', 'de'));
        self::assertSame(CraCatalogDefaults::REQUIREMENTS['II.1']['en'], CraCatalogDefaults::summary('II.1', 'en'));
        self::assertSame('', CraCatalogDefaults::title('II.9'));
    }

    public function testOptionalFrameworkListedWithTheEuropeanRegulations(): void
    {
        self::assertArrayHasKey(FrameworkSelection::CRA, FrameworkSelection::FRAMEWORKS);
        self::assertContains(FrameworkSelection::CRA, FrameworkSelection::OPTIONAL, 'Désactivé par défaut.');
        self::assertContains(
            FrameworkSelection::CRA,
            FrameworkFamilyRules::keys(FrameworksEuropeBlock::members())
        );
        self::assertSame(CraCatalogDefaults::codes(), FrameworkCodes::codes(FrameworkSelection::CRA));
        $measures = FrameworkCatalogMeasures::measures(FrameworkSelection::CRA, 'en');
        self::assertCount(22, $measures);
        self::assertSame('II.1', $measures[14]['code']);
        self::assertSame(CraCatalogDefaults::annexAFor('II.1'), $measures[14]['annex_a']);
    }
}
