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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Quality;

use GlpiPlugin\Grcmanager\Services\Quality\DesignProjectRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1690 : règles du registre de conception et développement (ISO 9001, 8.3) : statuts, types
 * d'enregistrement, résultats, dates, étapes faites, avancement, contrôle des enregistrements.
 */
final class DesignProjectRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testValuesAreNormalised(): void
    {
        $this->assertSame(Rules::STATUS_PLANNING, Rules::status(null));
        $this->assertSame(Rules::STATUS_PLANNING, Rules::status('unknown'));
        $this->assertSame(Rules::STATUS_COMPLETED, Rules::status('completed'));
        $this->assertSame('', Rules::kind('audit'));
        $this->assertSame(Rules::KIND_CHANGE, Rules::kind('change'));
        $this->assertSame('', Rules::result(1));
        $this->assertSame(Rules::RESULT_ACTIONS, Rules::result('actions'));
        $this->assertSame('2026-03-01', Rules::date('2026-03-01'));
        $this->assertNull(Rules::date('pas une date'));
        $this->assertTrue(Rules::isOpen(Rules::STATUS_IN_PROGRESS));
        $this->assertFalse(Rules::isOpen(Rules::STATUS_CANCELLED));
        $this->assertFalse(Rules::isOpen(Rules::STATUS_COMPLETED));
    }

    public function testEveryKindHasAClauseAndAStyle(): void
    {
        foreach (Rules::KINDS as $kind) {
            $this->assertArrayHasKey($kind, Rules::CLAUSES);
            $this->assertStringStartsWith('8.3.', Rules::CLAUSES[$kind]);
            $this->assertStringStartsWith('ti-', Rules::kindStyle($kind)['icon']);
        }
        foreach (Rules::STATUSES as $status) {
            $this->assertNotSame('', Rules::statusStyle($status)['color']);
        }
        foreach (Rules::RESULTS as $result) {
            $this->assertNotSame('secondary', Rules::resultStyle($result)['color']);
        }
        $this->assertSame('secondary', Rules::resultStyle('')['color']);
    }

    public function testTheTargetDateCannotPrecedeTheStart(): void
    {
        $this->assertSame('', Rules::dateError('2026-03-01', '2026-06-30'));
        $this->assertSame('', Rules::dateError(null, '2026-06-30'));
        $this->assertSame('', Rules::dateError('2026-03-01', '2026-03-01'));
        $this->assertSame('target_before_start', Rules::dateError('2026-03-01', '2026-02-28'));
    }

    public function testStepsProgressAndMissingSteps(): void
    {
        $steps = Rules::steps([], []);
        $this->assertSame(Rules::STEPS, array_keys($steps));
        $this->assertSame(0, Rules::progress($steps));
        $this->assertSame(0, Rules::progress([]));
        $this->assertSame([], Rules::missing(Rules::STATUS_IN_PROGRESS, [], []));
        $this->assertSame(Rules::STEPS, Rules::missing(Rules::STATUS_COMPLETED, [], []));

        $fields = ['planned_stages' => 'Maquette, prototype', 'inputs' => ' ', 'outputs' => 'Plans fictifs'];
        $records = [
            ['kind' => Rules::KIND_REVIEW, 'result' => Rules::RESULT_ACTIONS],
            ['kind' => Rules::KIND_VERIFICATION, 'result' => Rules::RESULT_CONFORM],
            ['kind' => Rules::KIND_VALIDATION, 'result' => Rules::RESULT_NOT_CONFORM],
        ];
        $this->assertSame(
            [Rules::STEP_INPUTS, Rules::STEP_VALIDATION],
            Rules::missing(Rules::STATUS_COMPLETED, $fields, $records)
        );
        $this->assertSame(67, Rules::progress(Rules::steps($fields, $records)));

        $fields['inputs'] = 'Exigences du client fictif';
        $records[] = ['kind' => Rules::KIND_VALIDATION, 'result' => Rules::RESULT_CONFORM];
        $this->assertSame([], Rules::missing(Rules::STATUS_COMPLETED, $fields, $records));
        $this->assertSame(100, Rules::progress(Rules::steps($fields, $records)));
    }

    public function testRecordsAreChecked(): void
    {
        $this->assertSame(
            [Rules::RECORD_MISSING_DATE, Rules::RECORD_MISSING_SUMMARY],
            Rules::recordErrors(['kind' => Rules::KIND_REVIEW], self::TODAY)
        );
        $this->assertSame(
            [Rules::RECORD_DATE_FUTURE],
            Rules::recordErrors(
                ['kind' => Rules::KIND_REVIEW, 'record_date' => '2026-03-11', 'summary' => 'Revue'],
                self::TODAY
            )
        );
        $review = ['kind' => Rules::KIND_REVIEW, 'record_date' => self::TODAY, 'summary' => 'Revue de maquette'];
        $this->assertSame([], Rules::recordErrors($review, self::TODAY));
        $this->assertSame([], Rules::recordErrors($review + ['result' => Rules::RESULT_CONFORM], self::TODAY));
        $this->assertSame(
            [Rules::RECORD_MISSING_ACTIONS],
            Rules::recordErrors($review + ['result' => Rules::RESULT_NOT_CONFORM], self::TODAY)
        );
        $this->assertSame(
            [],
            Rules::recordErrors(
                $review + ['result' => Rules::RESULT_ACTIONS, 'actions' => 'Revoir le contraste'],
                self::TODAY
            )
        );

        $change = ['kind' => Rules::KIND_CHANGE, 'record_date' => '2026-03-02', 'summary' => 'Nouveau logo'];
        $this->assertSame([Rules::RECORD_MISSING_AUTHORISER], Rules::recordErrors($change, self::TODAY));
        $this->assertSame([], Rules::recordErrors($change + ['users_id_decision' => 7], self::TODAY));
    }
}
