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

use GlpiPlugin\Grcmanager\Config\Block\FrameworksEuropeBlock;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkAssessmentRules;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkCatalogMeasures;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkFamilyRules;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Nis2ImplementingCatalogDefaults;
use PHPUnit\Framework\TestCase;

/**
 * Issue #617 : référentiel du règlement d'exécution (UE) 2024/2690 (NIS2, fournisseurs de services
 * numériques) : points de l'annexe, correspondances vérifiées point par point, taux de conformité.
 */
final class Nis2ImplementingCatalogTest extends TestCase
{
    public function testTheAnnexHasItsThirteenThemesAndFortyNinePoints(): void
    {
        self::assertSame(
            ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13'],
            array_map('strval', array_keys(Nis2ImplementingCatalogDefaults::THEMES))
        );
        self::assertCount(49, Nis2ImplementingCatalogDefaults::REQUIREMENTS);
        // Thèmes sans sous-titre dans l'annexe : un seul point, numéroté comme le thème.
        self::assertArrayHasKey('7', Nis2ImplementingCatalogDefaults::REQUIREMENTS);
        self::assertArrayHasKey('9', Nis2ImplementingCatalogDefaults::REQUIREMENTS);
        self::assertArrayHasKey('6.10', Nis2ImplementingCatalogDefaults::REQUIREMENTS);
        self::assertArrayHasKey('11.7', Nis2ImplementingCatalogDefaults::REQUIREMENTS);
        self::assertArrayHasKey('13.3', Nis2ImplementingCatalogDefaults::REQUIREMENTS);
    }

    public function testEveryPointHasItsTitleSummaryAndTheme(): void
    {
        foreach (Nis2ImplementingCatalogDefaults::REQUIREMENTS as $code => $requirement) {
            $code = (string) $code;
            // Le point appartient au thème dont il porte le numéro.
            self::assertSame(explode('.', $code)[0], $requirement['theme'], $code);
            self::assertArrayHasKey($requirement['theme'], Nis2ImplementingCatalogDefaults::THEMES, $code);
            foreach (['title_fr', 'title_en', 'fr', 'en'] as $field) {
                self::assertNotSame('', trim($requirement[$field]), "$code $field");
                self::assertStringNotContainsString("\u{2014}", $requirement[$field], "$code $field");
            }
            foreach ($requirement['modules'] as $module) {
                self::assertContains($module, Nis2ImplementingCatalogDefaults::MODULES, "$code -> $module");
            }
        }
    }

    public function testEveryAnnexAMappingCitesAPointOfTheSameRequirement(): void
    {
        foreach (Nis2ImplementingCatalogDefaults::REQUIREMENTS as $code => $requirement) {
            $code = (string) $code;
            self::assertNotSame([], $requirement['annex_a'], $code);
            foreach ($requirement['annex_a'] as $annexACode => $point) {
                self::assertArrayHasKey($annexACode, ControlCatalogDefaults::CONTROLS, "$code -> $annexACode");
                // « 1.1.1 », « 2.1.2(e) », « 5.2 » ou « 7.1 » : un point précis, sous l'exigence citée.
                self::assertMatchesRegularExpression('/^\d+(\.\d+)*(\([a-z]+\))?$/', $point, "$code -> $point");
                $base = (string) preg_replace('/\(.*$/', '', $point);
                self::assertTrue(
                    $base === $code || str_starts_with($base, $code . '.'),
                    "$code -> $annexACode justifiée par le point $point, hors de cette exigence"
                );
            }
        }
    }

    public function testNis2ArticlesComeFromTheThemeHeadings(): void
    {
        foreach (Nis2ImplementingCatalogDefaults::REQUIREMENTS as $code => $requirement) {
            self::assertNotSame([], $requirement['nis2'], (string) $code);
            foreach ($requirement['nis2'] as $nis2) {
                self::assertArrayHasKey($nis2, Nis2CatalogDefaults::REQUIREMENTS, "$code -> $nis2");
                // Seuls les points de l'article 21 §2 cités par l'intitulé du thème.
                $theme = Nis2ImplementingCatalogDefaults::THEMES[$requirement['theme']];
                self::assertContains($nis2, $theme['nis2'], "$code -> $nis2");
            }
        }
        // Thème 11 (points i et j) : j) seulement pour l'authentification à plusieurs facteurs.
        self::assertSame(['21.2.j'], Nis2ImplementingCatalogDefaults::REQUIREMENTS['11.7']['nis2']);
        self::assertSame(['21.2.i'], Nis2ImplementingCatalogDefaults::REQUIREMENTS['11.1']['nis2']);
        // Thème 13 (points c, e, i) : un par sous-thème, comme ses points 13.1.1, 13.2.1 et 13.3.1.
        self::assertSame(['21.2.c'], Nis2ImplementingCatalogDefaults::REQUIREMENTS['13.1']['nis2']);
        self::assertSame(['21.2.e'], Nis2ImplementingCatalogDefaults::REQUIREMENTS['13.2']['nis2']);
        self::assertSame(['21.2.i'], Nis2ImplementingCatalogDefaults::REQUIREMENTS['13.3']['nis2']);
        // Chacun des dix points de l'article 21 §2 est couvert par l'annexe.
        $covered = array_keys(Nis2ImplementingCatalogDefaults::byNis2Requirement());
        sort($covered);
        self::assertSame(
            ['21.2.a', '21.2.b', '21.2.c', '21.2.d', '21.2.e', '21.2.f', '21.2.g', '21.2.h', '21.2.i', '21.2.j'],
            $covered
        );
    }

    public function testReverseMappingToAnnexA(): void
    {
        self::assertSame(
            ['11.3', '11.4', '11.6', '11.7'],
            Nis2ImplementingCatalogDefaults::requirementsForControl('A.8.5')
        );
        self::assertSame(['6.7', '9'], Nis2ImplementingCatalogDefaults::requirementsForControl('A.8.24'));
        self::assertSame([], Nis2ImplementingCatalogDefaults::requirementsForControl('A.5.31'));
        self::assertSame(['A.5.1'], Nis2ImplementingCatalogDefaults::annexA('1.1'));
    }

    public function testOptionalFrameworkInTheEuropeanFamily(): void
    {
        self::assertContains(FrameworkSelection::NIS2_2690, FrameworkSelection::OPTIONAL);
        self::assertArrayHasKey(FrameworkSelection::NIS2_2690, FrameworkSelection::FRAMEWORKS);
        self::assertContains(
            FrameworkSelection::NIS2_2690,
            FrameworkFamilyRules::keys(FrameworksEuropeBlock::members())
        );
        // Référentiel à part entière, pas une déclinaison nationale soumise à NIS2.
        self::assertArrayNotHasKey(
            FrameworkSelection::NIS2_2690,
            FrameworkFamilyRules::parents(FrameworksEuropeBlock::members())
        );
    }

    public function testAssessmentRateOnFictitiousControls(): void
    {
        $measures = FrameworkCatalogMeasures::measures(FrameworkSelection::NIS2_2690, 'en');
        self::assertCount(49, $measures);
        self::assertSame('1.1', $measures[0]['code']);
        self::assertSame('Policy on the security of network and information systems', $measures[0]['title']);
        self::assertSame(['A.5.1'], $measures[0]['annex_a']);

        // Données fictives : toutes les mesures de l'Annexe A mises en œuvre, sauf A.8.5 (non commencée).
        $assessed = [];
        foreach ($measures as $measure) {
            $controls = [];
            foreach ($measure['annex_a'] as $annexACode) {
                $controls[] = [
                    'applicability'         => 'yes',
                    'implementation_status' => $annexACode === 'A.8.5' ? 'not_started' : 'implemented',
                    'evidence'              => FrameworkAssessmentRules::EVIDENCE_NONE,
                ];
            }
            $state = FrameworkAssessmentRules::fromMappedControls($controls);
            $assessed[] = [
                'code'                  => $measure['code'],
                'applicable'            => $state['applicable'],
                'implementation_status' => $state['implementation_status'],
                'evidence'              => null,
            ];
        }
        $result = FrameworkAssessmentRules::assessMeasures($assessed);

        // 45 points mis en œuvre, 11.3, 11.4 et 11.6 en cours (A.8.5 et une autre mesure), 11.7 non commencé.
        self::assertSame(49, $result['applicable']);
        self::assertSame(45, $result['done']);
        self::assertSame(94.9, $result['implementation_rate']);
        self::assertSame(['11.3', '11.4', '11.6', '11.7'], array_column($result['gaps'], 'code'));
    }
}
