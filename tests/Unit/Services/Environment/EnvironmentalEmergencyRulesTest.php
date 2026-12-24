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

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalEmergencyRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1506 (lot 2) : règles des situations d'urgence environnementales (ISO 14001, 8.2) :
 * résultat et périodicité, prochain exercice et son état, erreurs de saisie, fiche prête, styles.
 */
final class EnvironmentalEmergencyRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testResultAndPeriodicity(): void
    {
        $this->assertSame(Rules::RESULT_NONE, Rules::result('great'));
        $this->assertSame(Rules::RESULT_PARTIAL, Rules::result('partial'));
        $this->assertSame(Rules::DEFAULT_MONTHS, Rules::months(null));
        $this->assertSame(Rules::DEFAULT_MONTHS, Rules::months('0'));
        $this->assertSame(6, Rules::months('6'));
        $this->assertSame(Rules::MAX_MONTHS, Rules::months(60), 'Trois ans au plus.');
        $this->assertNull(Rules::date('2026-13-01'));
    }

    public function testNextExerciseAndState(): void
    {
        $this->assertNull(Rules::nextExercise(null, 12));
        $this->assertSame('2027-01-15', Rules::nextExercise('2026-01-15', 12));
        $this->assertSame('2026-07-15', Rules::nextExercise('2026-01-15', 6));

        $this->assertSame(Rules::STATE_NEVER, Rules::exerciseState(null, 12, self::TODAY));
        $this->assertSame(Rules::STATE_OVERDUE, Rules::exerciseState('2025-03-09', 12, self::TODAY));
        $this->assertSame(Rules::STATE_SOON, Rules::exerciseState('2025-03-10', 12, self::TODAY));
        $this->assertSame(Rules::STATE_SOON, Rules::exerciseState('2025-04-09', 12, self::TODAY));
        $this->assertSame(Rules::STATE_OK, Rules::exerciseState('2025-04-10', 12, self::TODAY));
        $this->assertSame('2025-03-10', Rules::overdueBefore(self::TODAY, 12));
        $this->assertSame('2023-03-10', Rules::overdueBefore(self::TODAY, 99));
    }

    public function testInputErrors(): void
    {
        $this->assertSame('', Rules::error([], self::TODAY));
        $this->assertSame(Rules::ERROR_EXERCISE_FUTURE, Rules::error([
            'last_exercise_date' => '2026-03-11', 'last_exercise_result' => 'success',
        ], self::TODAY));
        $this->assertSame(
            Rules::ERROR_RESULT_WITHOUT_DATE,
            Rules::error(['last_exercise_result' => 'success'], self::TODAY)
        );
        $this->assertSame(
            Rules::ERROR_DATE_WITHOUT_RESULT,
            Rules::error(['last_exercise_date' => '2026-02-01'], self::TODAY)
        );
        $this->assertSame(Rules::ERROR_LESSONS_MISSING, Rules::error([
            'last_exercise_date' => '2026-02-01', 'last_exercise_result' => 'failed', 'lessons_learned' => ' ',
        ], self::TODAY));
        $this->assertSame('', Rules::error([
            'last_exercise_date' => '2026-02-01', 'last_exercise_result' => 'partial',
            'lessons_learned'    => 'Kit absorbant trop loin du stockage.',
        ], self::TODAY));
        $this->assertSame('', Rules::error([
            'last_exercise_date' => self::TODAY, 'last_exercise_result' => 'success',
        ], self::TODAY));
    }

    public function testReadinessListsTheEmptyParts(): void
    {
        $this->assertSame(
            [Rules::READY_MEANS, Rules::READY_ACTIONS, Rules::READY_LEAD, Rules::READY_ALERT],
            Rules::notReady([])
        );
        $this->assertSame([Rules::READY_LEAD], Rules::notReady([
            'response_means' => 'Kit absorbant', 'response_actions' => 'Contenir, pomper',
            'alert_contacts' => 'Pompiers 18', 'users_id_owner' => 0,
        ]));
        $this->assertSame([], Rules::notReady([
            'response_means' => 'Kit absorbant', 'response_actions' => 'Contenir, pomper',
            'alert_contacts' => 'Pompiers 18', 'users_id_owner' => 4,
        ]));
    }

    public function testStyles(): void
    {
        $this->assertSame('red', Rules::stateStyle(Rules::STATE_OVERDUE)['color']);
        $this->assertSame('orange', Rules::stateStyle(Rules::STATE_NEVER)['color']);
        $this->assertSame('yellow', Rules::stateStyle(Rules::STATE_SOON)['color']);
        $this->assertSame('green', Rules::stateStyle(Rules::STATE_OK)['color']);
        $this->assertSame('green', Rules::resultStyle('success')['color']);
        $this->assertSame('orange', Rules::resultStyle('partial')['color']);
        $this->assertSame('red', Rules::resultStyle('failed')['color']);
        $this->assertSame('secondary', Rules::resultStyle('')['color']);
    }
}
