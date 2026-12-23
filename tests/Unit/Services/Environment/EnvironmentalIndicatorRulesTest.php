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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Environment;

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1506 (lot 3) : règles des indicateurs environnementaux (ISO 14001, 6.2 et 9.1.1) : domaines,
 * sens, périodicité, nombres saisis, état et évolution, erreurs de saisie, styles.
 */
final class EnvironmentalIndicatorRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testNormalisation(): void
    {
        $this->assertSame(Rules::AREA_WATER, Rules::area('water'));
        $this->assertSame(Rules::AREA_OTHER, Rules::area('noise'));
        $this->assertSame(Rules::DIRECTION_INCREASE, Rules::direction('increase'));
        $this->assertSame(Rules::DIRECTION_DECREASE, Rules::direction(''));
        $this->assertSame(Rules::DEFAULT_MONTHS, Rules::months(null));
        $this->assertSame(Rules::DEFAULT_MONTHS, Rules::months('-2'));
        $this->assertSame(Rules::MAX_MONTHS, Rules::months(24), 'Une mesure par an au moins.');
        $this->assertSame(1.5, Rules::number('1,5'));
        $this->assertSame(12500.25, Rules::number("12\u{00A0}500,25"));
        $this->assertSame(3.0, Rules::number(3));
        $this->assertNull(Rules::number(''));
        $this->assertNull(Rules::number('abc'));
        $this->assertNull(Rules::number(null));
        $this->assertSame('2026-06-10', Rules::nextMeasure('2026-03-10', 3));
        $this->assertNull(Rules::nextMeasure(null, 3));
    }

    public function testStateFollowsTheTargetAndTheDirection(): void
    {
        $base = ['last_measure_date' => '2026-02-01', 'measure_months' => 3];
        $this->assertSame(Rules::STATE_NO_DATA, Rules::state([], self::TODAY));
        $this->assertSame(Rules::STATE_NO_DATA, Rules::state(['last_value' => '5'], self::TODAY));
        $this->assertSame(Rules::STATE_NO_TARGET, Rules::state($base + ['last_value' => '5'], self::TODAY));
        $this->assertSame(
            Rules::STATE_ON_TARGET,
            Rules::state($base + ['last_value' => '90', 'target_value' => '100'], self::TODAY),
            'Baisse attendue (par défaut) : sous la cible.'
        );
        $this->assertSame(
            Rules::STATE_OFF_TARGET,
            Rules::state($base + ['last_value' => '110', 'target_value' => '100'], self::TODAY)
        );
        $this->assertSame(
            Rules::STATE_ON_TARGET,
            Rules::state(
                $base + ['last_value' => '60', 'target_value' => '50', 'direction' => 'increase'],
                self::TODAY
            ),
            'Hausse attendue (part recyclée) : au-dessus de la cible.'
        );
        $this->assertSame(
            Rules::STATE_OVERDUE,
            Rules::state(
                [
                    'last_measure_date' => '2025-10-01', 'measure_months' => 3, 'last_value' => '1',
                    'target_value' => '2',
                ],
                self::TODAY
            ),
            'Une valeur périmée passe avant la cible.'
        );
    }

    public function testTargetReached(): void
    {
        $this->assertNull(Rules::targetReached(['last_value' => '5']));
        $this->assertNull(Rules::targetReached(['target_value' => '5']));
        $this->assertSame(1, Rules::targetReached(['last_value' => '5', 'target_value' => '5']));
        $this->assertSame(
            0,
            Rules::targetReached(['last_value' => '4', 'target_value' => '5', 'direction' => 'increase'])
        );
    }

    public function testTrend(): void
    {
        $this->assertSame(Rules::TREND_NONE, Rules::trend(['last_value' => '5']));
        $this->assertSame(Rules::TREND_BETTER, Rules::trend(['last_value' => '4', 'previous_value' => '5']));
        $this->assertSame(Rules::TREND_WORSE, Rules::trend(['last_value' => '6', 'previous_value' => '5']));
        $this->assertSame(Rules::TREND_STABLE, Rules::trend(['last_value' => '5', 'previous_value' => '5.000']));
        $this->assertSame(
            Rules::TREND_BETTER,
            Rules::trend(['last_value' => '6', 'previous_value' => '5', 'direction' => 'increase'])
        );
    }

    public function testErrors(): void
    {
        $this->assertSame('', Rules::error([], self::TODAY));
        $this->assertSame('', Rules::error(['last_value' => '3', 'last_measure_date' => self::TODAY], self::TODAY));
        $this->assertSame(
            Rules::ERROR_MEASURE_FUTURE,
            Rules::error(['last_value' => '3', 'last_measure_date' => '2026-03-11'], self::TODAY)
        );
        $this->assertSame(Rules::ERROR_VALUE_WITHOUT_DATE, Rules::error(['last_value' => '0'], self::TODAY));
        $this->assertSame(
            Rules::ERROR_DATE_WITHOUT_VALUE,
            Rules::error(['last_measure_date' => '2026-03-01'], self::TODAY)
        );
        $this->assertSame(Rules::ERROR_OUT_OF_RANGE, Rules::error(['target_value' => '1e12'], self::TODAY));
    }

    public function testStyles(): void
    {
        $this->assertSame('red', Rules::stateStyle(Rules::STATE_OFF_TARGET)['color']);
        $this->assertSame('green', Rules::stateStyle(Rules::STATE_ON_TARGET)['color']);
        $this->assertSame('orange', Rules::stateStyle(Rules::STATE_OVERDUE)['color']);
        $this->assertSame('red', Rules::trendStyle(Rules::TREND_WORSE)['color']);
        $this->assertSame('secondary', Rules::trendStyle(Rules::TREND_NONE)['color']);
    }
}
