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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskAppetiteRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1444 : cotation résiduelle proposée d'après les mesures liées et les actions terminées.
 */
final class ResidualSuggestionRulesTest extends TestCase
{
    private const PROBABILITIES = ['rare', 'possible', 'probable', 'certain'];
    private const IMPACTS = ['low', 'medium', 'high', 'critical'];

    public function testControlEffectIsTheWeakestSignal(): void
    {
        self::assertSame(
            ['effect' => 1.0, 'limited_by' => Rules::LIMIT_STATUS, 'failing' => false],
            Rules::controlEffect('verified', null, null)
        );
        self::assertSame(
            ['effect' => 0.75, 'limited_by' => Rules::LIMIT_STATUS, 'failing' => false],
            Rules::controlEffect('implemented', 'effective', 5)
        );
        self::assertSame(
            ['effect' => 0.5, 'limited_by' => Rules::LIMIT_TEST, 'failing' => false],
            Rules::controlEffect('verified', 'partial', null)
        );
        self::assertSame(
            ['effect' => 0.6, 'limited_by' => Rules::LIMIT_MATURITY, 'failing' => false],
            Rules::controlEffect('verified', 'effective', 3)
        );
        self::assertSame(0.0, Rules::controlEffect('unknown', null, null)['effect']);
    }

    /** Issue #2012 : les tests automatiques limitent l'effet d'une mesure, sans jamais l'augmenter. */
    public function testAutomatedTestsOnlyLimitTheEffect(): void
    {
        self::assertSame(
            ['effect' => 0.5, 'limited_by' => Rules::LIMIT_AUTO_TEST, 'failing' => false],
            Rules::controlEffect('verified', 'effective', null, 0.5)
        );
        self::assertSame(
            ['effect' => 0.0, 'limited_by' => Rules::LIMIT_AUTO_TEST, 'failing' => false],
            Rules::controlEffect('verified', 'effective', null, 0.0)
        );
        self::assertSame(
            Rules::controlEffect('in_progress', null, null),
            Rules::controlEffect('in_progress', null, null, 1.0)
        );
    }

    public function testAFailedTestCancelsTheControlAndMarksItFailing(): void
    {
        $effect = Rules::controlEffect('implemented', 'ineffective', 4);
        self::assertSame(0.0, $effect['effect']);
        self::assertSame(Rules::LIMIT_TEST, $effect['limited_by']);
        self::assertTrue($effect['failing']);
    }

    public function testMaturityIsBounded(): void
    {
        self::assertSame(0.0, Rules::controlEffect('verified', null, -2)['effect']);
        self::assertSame(1.0, Rules::controlEffect('verified', null, 9)['effect']);
    }

    public function testCoverageAveragesControlsAndActions(): void
    {
        self::assertNull(Rules::coverage([], 0, 0));
        self::assertSame(0.5, Rules::coverage([1.0, 0.0], 0, 0));
        self::assertSame(0.75, Rules::coverage([], 4, 3));
        self::assertSame(0.625, Rules::coverage([1.0, 0.5], 2, 1));
        self::assertSame(1.0, Rules::coverage([1.0], 2, 5), 'actions terminées bornées au total');
    }

    public function testMaxStepsIsBounded(): void
    {
        self::assertSame(Rules::DEFAULT_MAX_STEPS, Rules::normalizeMaxSteps('abc'));
        self::assertSame(Rules::MIN_MAX_STEPS, Rules::normalizeMaxSteps(0));
        self::assertSame(Rules::MAX_MAX_STEPS, Rules::normalizeMaxSteps(12));
        self::assertSame(3, Rules::normalizeMaxSteps('3'));
    }

    public function testStepsRoundToTheNearest(): void
    {
        self::assertSame(0, Rules::steps(0.2, 2));
        self::assertSame(1, Rules::steps(0.25, 2));
        self::assertSame(1, Rules::steps(0.7, 2));
        self::assertSame(2, Rules::steps(0.75, 2));
        self::assertSame(2, Rules::steps(1.5, 2), 'couverture bornée à 1');
    }

    public function testSuggestLowersTheInitialProbability(): void
    {
        self::assertSame(
            ['probability' => 'possible', 'impact' => 'high', 'steps' => 2],
            Rules::suggest('certain', 'high', '', 1.0, 2, self::PROBABILITIES, self::IMPACTS)
        );
        // L'impact résiduel déjà évalué est conservé.
        self::assertSame(
            ['probability' => 'probable', 'impact' => 'medium', 'steps' => 1],
            Rules::suggest('certain', 'high', 'medium', 0.5, 2, self::PROBABILITIES, self::IMPACTS)
        );
        // Jamais sous le premier cran : la baisse réelle est donnée.
        self::assertSame(
            ['probability' => 'rare', 'impact' => 'low', 'steps' => 1],
            Rules::suggest('possible', 'low', '', 1.0, 4, self::PROBABILITIES, self::IMPACTS)
        );
        self::assertNull(Rules::suggest('', 'low', '', 1.0, 2, self::PROBABILITIES, self::IMPACTS));
        self::assertNull(Rules::suggest('rare', 'huge', '', 1.0, 2, self::PROBABILITIES, self::IMPACTS));
    }

    public function testJudgedAcceptable(): void
    {
        self::assertTrue(Rules::isJudgedAcceptable('accept', RiskAppetiteRules::ABOVE_APPETITE));
        self::assertTrue(Rules::isJudgedAcceptable('mitigate', RiskAppetiteRules::WITHIN));
        self::assertFalse(Rules::isJudgedAcceptable('mitigate', RiskAppetiteRules::ABOVE_TOLERANCE));
        self::assertFalse(Rules::isJudgedAcceptable('', RiskAppetiteRules::UNDEFINED));
    }

    public function testRetainedTestSkipsReturnedAndPendingEffectiveTests(): void
    {
        self::assertNull(Rules::retainedTestResult([]));
        self::assertSame('partial', Rules::retainedTestResult([
            ['result' => 'effective', 'review_status' => 'returned'],
            ['result' => 'effective', 'review_status' => 'pending'],
            ['result' => 'partial', 'review_status' => ''],
            ['result' => 'effective', 'review_status' => ''],
        ]));
        self::assertSame('ineffective', Rules::retainedTestResult([
            ['result' => 'ineffective', 'review_status' => 'pending'],
            ['result' => 'effective', 'review_status' => 'approved'],
        ]));
    }
}
