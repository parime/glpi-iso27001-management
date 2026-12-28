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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Standard;

use GlpiPlugin\Grcmanager\Services\Clause\IsmsClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Readiness\CertificationReadinessRules;
use GlpiPlugin\Grcmanager\Services\Risk\InfrastructureRiskCatalog;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;
use GlpiPlugin\Grcmanager\Services\Standard\IntegrityQuestionnaire;
use GlpiPlugin\Grcmanager\Services\Standard\Iso37001Catalog;
use GlpiPlugin\Grcmanager\Services\Standard\RequirementAssessmentRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\Sapin2Catalog;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use PHPUnit\Framework\TestCase;

/** Issue #1881 : catalogues ISO 37001 et Sapin II, risques types de corruption, questionnaire d'intégrité. */
final class AntiBriberyCatalogTest extends TestCase
{
    public function testIso37001HasTheVerifiedNumbers(): void
    {
        $codes = array_map('strval', array_keys(Iso37001Catalog::requirements()));
        self::assertCount(47, $codes);
        self::assertSame([4, 5, 6, 7, 8, 9, 10], array_keys(Rules::grouped($codes)));
        // Propres à l'édition 2025 ou à la lutte contre la corruption.
        foreach (['4.5', '5.1.3', '5.3.3', '6.3', '7.3.3', '8.2', '8.10', '9.4', '10.2'] as $own) {
            self::assertContains($own, $codes);
        }
        self::assertStringStartsWith('https://www.din.de/', Iso37001Catalog::sourceUrl());
    }

    public function testSapin2HasTheEightMeasuresInTheOrderOfTheLaw(): void
    {
        $requirements = Sapin2Catalog::requirements();
        self::assertSame(
            ['17.1', '17.2', '17.3', '17.4', '17.5', '17.6', '17.7', '17.8'],
            array_map('strval', array_keys($requirements))
        );
        self::assertSame('II, 3°', Sapin2Catalog::label('17.3'));
        self::assertSame('Risk', $requirements['17.3']['module']);
        self::assertSame(500, Sapin2Catalog::MIN_EMPLOYEES);
        self::assertSame(100, Sapin2Catalog::TURNOVER_MILLIONS);
        $iso = Iso37001Catalog::requirements();
        foreach (array_keys($requirements) as $code) {
            self::assertNotSame([], Sapin2Catalog::iso37001((string) $code));
            foreach (Sapin2Catalog::iso37001((string) $code) as $clause) {
                self::assertArrayHasKey($clause, $iso, (string) $code);
            }
        }
        self::assertSame([], Sapin2Catalog::iso37001('17.9'));
    }

    public function testReferencesToIso27001Exist(): void
    {
        foreach (Iso37001Catalog::requirements() + Sapin2Catalog::requirements() as $code => $row) {
            foreach ($row['annex_a'] as $control) {
                self::assertArrayHasKey($control, ControlCatalogDefaults::CONTROLS, (string) $code);
            }
            foreach ($row['isms'] as $clause) {
                self::assertTrue(isset(IsmsClauseCatalog::SUBCLAUSES[$clause]), $code . ' : ' . $clause);
            }
            self::assertSame([], $row['gdpr']);
        }
    }

    public function testTheLawIsNotACertifiableStandardAndNothingIsActiveByDefault(): void
    {
        self::assertContains(StandardRules::ISO37001, CertificationReadinessRules::CERTIFIABLE);
        self::assertNotContains(StandardRules::SAPIN2, CertificationReadinessRules::CERTIFIABLE);
        self::assertSame([StandardRules::ISO27001], StandardRules::DEFAULT);
    }

    public function testBriberyRisksHaveTheirOwnGroup(): void
    {
        $keys = InfrastructureRiskCatalog::keysOf(InfrastructureRiskCatalog::GROUP_BRIBERY);
        self::assertCount(5, $keys);
        foreach ($keys as $key) {
            self::assertStringStartsWith('bribery_', $key);
            self::assertSame([], InfrastructureRiskCatalog::iso27090($key));
        }
        self::assertNotContains('spof_power', $keys);
    }

    public function testIntegrityQuestionsAreValidForAWeightedQuestionnaire(): void
    {
        self::assertSame(IntegrityQuestionnaire::MARKER, array_key_first(IntegrityQuestionnaire::QUESTIONS));
        foreach (IntegrityQuestionnaire::QUESTIONS as $code => [$expected, $weight]) {
            self::assertSame($code, WeightedQuestionnaire::cleanCode($code));
            self::assertContains($expected, WeightedQuestionnaire::EXPECTED_ANSWERS);
            self::assertSame($weight, WeightedQuestionnaire::normalizeWeight($weight));
        }
    }
}
