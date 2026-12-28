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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Tisax;

use GlpiPlugin\Grcmanager\Config\Block\FrameworksSectorBlock;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Iso27701CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Tisax\TisaxCatalogDefaults as Catalog;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1870 : catalogue TISAX / VDA ISA. Numéros et nombres de questions relevés dans la version
 * 2027.1 du questionnaire officiel.
 */
final class TisaxCatalogDefaultsTest extends TestCase
{
    public function testNumbersFollowTheOfficialQuestionnaire(): void
    {
        $counts = array_count_values(array_map([Catalog::class, 'chapterOf'], Catalog::codes()));
        $this->assertSame([
            1 => 14, 2 => 4, 3 => 3, 4 => 4, 5 => 15, 6 => 3, 7 => 2, '8.1' => 13, '8.2' => 7, 9 => 12,
        ], $counts);
        // Question remplacée dans le catalogue officiel.
        $this->assertNotContains('3.1.2', Catalog::codes());
        $modules = array_count_values(array_map([Catalog::class, 'moduleOf'], Catalog::codes()));
        $this->assertSame(['info' => 45, 'proto' => 20, 'data' => 12], $modules);
        $this->assertSame('', Catalog::moduleOf('10.1.1'));
    }

    public function testEveryQuestionIsLabelledAndMappedToExistingReferences(): void
    {
        foreach (Catalog::questions() as $code => $question) {
            $code = (string) $code;
            foreach (['fr', 'en'] as $language) {
                $this->assertNotSame('', $question[$language], $code);
                $this->assertStringNotContainsString("\u{2014}", $question[$language], $code);
                // Libellé court du projet, jamais la question du catalogue.
                $this->assertLessThan(90, mb_strlen($question[$language]), $code);
                $this->assertStringNotContainsString('?', $question[$language], $code);
            }
            $this->assertNotSame([], $question['annex_a'], $code);
            foreach ($question['annex_a'] as $control) {
                $this->assertArrayHasKey($control, ControlCatalogDefaults::CONTROLS, $code);
            }
            foreach ($question['iso27701'] as $objective) {
                $this->assertArrayHasKey($objective, Iso27701CatalogDefaults::OBJECTIVES, $code);
            }
            $this->assertSame([], array_diff($question['needs'], [Catalog::NEED_HIGH, Catalog::NEED_VERY_HIGH]));
            $isData = Catalog::moduleOf($code) === Catalog::MODULE_DATA;
            $this->assertSame($isData, $question['gdpr'] !== [], $code);
        }
    }

    public function testReverseMapping(): void
    {
        $this->assertSame(['5.2.9'], Catalog::questionsForControl('A.8.13'));
        $this->assertSame([], Catalog::questionsForControl('A.9.99'));
    }

    public function testOptionalSectorFrameworkWithKnownCodes(): void
    {
        $this->assertContains(FrameworkSelection::TISAX, FrameworkSelection::OPTIONAL);
        $this->assertContains(FrameworkSelection::TISAX, FrameworksSectorBlock::members());
        $this->assertStringContainsString(Catalog::VERSION, FrameworkSelection::FRAMEWORKS[FrameworkSelection::TISAX]);
        $this->assertSame(Catalog::codes(), FrameworkCodes::codes(FrameworkSelection::TISAX));
    }
}
