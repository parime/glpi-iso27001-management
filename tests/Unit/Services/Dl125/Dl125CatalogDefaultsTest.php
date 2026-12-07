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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Dl125;

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Dl125\Dl125CatalogDefaults as Catalog;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1255 : catalogue NIS2 Portugal (DL n.º 125/2025 et Regulamento n.º 756/2026), proposé par un
 * contributeur : 34 exigences en cinq thèmes.
 */
final class Dl125CatalogDefaultsTest extends TestCase
{
    public function testCatalogHasTheCountsOfTheContributedFile(): void
    {
        self::assertCount(34, Catalog::codes());
        self::assertSame(range(1, 5), array_keys(Catalog::THEMES));
        // Entités essentielles et importantes : tout sauf l'annexe IV (6 exigences).
        self::assertCount(28, Catalog::codesFor(Catalog::CATEGORY_ESSENTIAL));
        self::assertCount(28, Catalog::codesFor(Catalog::CATEGORY_IMPORTANT));
        // Entités publiques pertinentes : enregistrement, actifs exposés, incidents, supervision et
        // annexe IV ; le groupe A applique aussi les mesures du groupe B.
        self::assertCount(13, Catalog::codesFor(Catalog::CATEGORY_PUBLIC_B));
        self::assertCount(16, Catalog::codesFor(Catalog::CATEGORY_PUBLIC_A));
        self::assertSame([], Catalog::codesFor(''));
        self::assertSame([1, 2, 3, 5], Catalog::themesFor(Catalog::CATEGORY_ESSENTIAL));
        self::assertSame([1, 3, 4, 5], Catalog::themesFor(Catalog::CATEGORY_PUBLIC_B));
    }

    public function testEveryRequirementIsComplete(): void
    {
        $previousTheme = 0;
        foreach (Catalog::MEASURES as $code => $measure) {
            $code = (string) $code;
            self::assertMatchesRegularExpression('/^DL125-ART\d{2}-[0-9A-Z-]+$/', $code);
            self::assertLessThanOrEqual(32, strlen($code), 'Colonne code de la table.');
            self::assertArrayHasKey($measure['theme'], Catalog::THEMES, $code);
            self::assertGreaterThanOrEqual($previousTheme, $measure['theme'], "$code : ordre des thèmes.");
            $previousTheme = $measure['theme'];
            foreach (['pt', 'en', 'fr'] as $language) {
                self::assertNotSame('', trim($measure[$language]), "$code $language");
                self::assertNotSame('', trim($measure['summary'][$language]), "$code résumé $language");
                self::assertStringNotContainsString("\u{2014}", $measure[$language] . $measure['summary'][$language]);
            }
            self::assertMatchesRegularExpression('/^Arts?\. /', $measure['source'], $code);
            self::assertNotEmpty($measure['entities'], $code);
            foreach ($measure['entities'] as $category) {
                self::assertContains($category, Catalog::CATEGORIES_ENTITY, $code);
            }
            foreach ($measure['qnrcs'] as $reference) {
                self::assertMatchesRegularExpression('/^[A-Z]{2}\.[A-Z]{2}-\d+$/', $reference, $code);
            }
            self::assertNotEmpty($measure['annex_a'], $code);
            foreach ($measure['annex_a'] as $annexA) {
                self::assertArrayHasKey($annexA, ControlCatalogDefaults::CONTROLS, "$code -> $annexA");
            }
            foreach ($measure['nis2'] as $key) {
                self::assertArrayHasKey($key, Nis2CatalogDefaults::REQUIREMENTS, $code);
            }
        }
    }

    public function testScopeFollowsTheCitedArticles(): void
    {
        // Annexe IV du règlement : entités publiques pertinentes seulement.
        self::assertFalse(Catalog::inScope('DL125-ART33-GB-TEC', Catalog::CATEGORY_ESSENTIAL));
        self::assertTrue(Catalog::inScope('DL125-ART33-GB-TEC', Catalog::CATEGORY_PUBLIC_B));
        self::assertTrue(Catalog::inScope('DL125-ART33-GB-TEC', Catalog::CATEGORY_PUBLIC_A));
        self::assertTrue(Catalog::inScope('DL125-ART33-GA-TEC', Catalog::CATEGORY_PUBLIC_A));
        self::assertFalse(Catalog::inScope('DL125-ART33-GA-TEC', Catalog::CATEGORY_PUBLIC_B));
        // Article 27 du RJC : entités essentielles et importantes.
        self::assertTrue(Catalog::inScope('DL125-ART27-1A', Catalog::CATEGORY_IMPORTANT));
        self::assertFalse(Catalog::inScope('DL125-ART27-1A', Catalog::CATEGORY_PUBLIC_A));
        // Article 40 du RJC : toutes les entités notifient leurs incidents importants.
        foreach (Catalog::CATEGORIES_ENTITY as $category) {
            self::assertTrue(Catalog::inScope('DL125-ART40-1', $category), $category);
        }
        self::assertFalse(Catalog::inScope('unknown', Catalog::CATEGORY_ESSENTIAL));
        self::assertFalse(Catalog::inScope('DL125-ART40-1', 'bogus'));
    }

    public function testReferencesAndMappings(): void
    {
        self::assertSame(1, Catalog::themeOf('DL125-ART08-1'));
        self::assertSame(0, Catalog::themeOf('unknown'));
        self::assertSame(['GR.FR-1', 'GR.PP-1'], Catalog::qnrcs('DL125-ART25-1A'));
        self::assertSame(['A.8.24'], Catalog::annexAFor('DL125-ART27-1G'));
        self::assertStringContainsString('756/2026', Catalog::source('DL125-ART30-1'));
        self::assertArrayHasKey('21.2.j', Catalog::nis2For('DL125-ART27-1I', 'en'));
        self::assertSame([], Catalog::nis2For('unknown'));
        self::assertSame([], Catalog::annexAFor('unknown'));
        self::assertStringStartsWith('https://diariodarepublica.pt/', Catalog::SOURCE_LAW);
        self::assertStringStartsWith('https://diariodarepublica.pt/', Catalog::SOURCE_REGULATION);
    }

    public function testTextsFollowTheLanguageWithEnglishFallback(): void
    {
        $code = 'DL125-ART42-1';
        self::assertSame(Catalog::MEASURES[$code]['pt'], Catalog::title($code, 'pt'));
        self::assertSame(Catalog::MEASURES[$code]['fr'], Catalog::title($code, 'fr'));
        self::assertSame(Catalog::MEASURES[$code]['en'], Catalog::title($code, 'de'));
        self::assertSame(Catalog::MEASURES[$code]['summary']['pt'], Catalog::summary($code, 'pt'));
        self::assertSame(Catalog::THEMES[3]['en'], Catalog::themeTitle(3, 'it'));
        self::assertSame('', Catalog::title('unknown'));
        self::assertSame('', Catalog::summary('unknown'));
    }
}
