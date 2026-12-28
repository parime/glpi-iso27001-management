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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\AiSystem\AiResourceRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1892 : état d'une version de modèle, écarts des jeux de données et des systèmes, saisies refusées.
 */
final class AiResourceRulesTest extends TestCase
{
    private const TODAY = '2026-06-15';

    /** @return array<string, mixed> */
    private static function row(int $id, string $kind, string $result, string $date): array
    {
        return ['id' => $id, 'kind' => $kind, 'result' => $result, 'date_done' => $date];
    }

    public function testAVersionIsValidatedOnlyByAValidation(): void
    {
        self::assertSame(Rules::STATE_NONE, Rules::state([]));
        $verified = [self::row(1, 'verification', 'passed', '2026-01-10')];
        self::assertSame(Rules::STATE_NONE, Rules::state($verified));
        self::assertFalse(Rules::isValidated(Rules::STATE_NONE));

        $validated = [...$verified, self::row(2, 'validation', 'reserved', '2026-01-12')];
        self::assertSame(Rules::RESULT_RESERVED, Rules::state($validated));
        self::assertTrue(Rules::isValidated(Rules::RESULT_RESERVED));
        self::assertFalse(Rules::isValidated(Rules::RESULT_FAILED));
    }

    public function testTheMostRecentResultCountsWhateverTheOrder(): void
    {
        $rows = [
            self::row(3, 'validation', 'failed', '2026-03-01'),
            self::row(1, 'validation', 'passed', '2026-01-01'),
        ];
        self::assertSame(Rules::RESULT_FAILED, Rules::state($rows));
        self::assertSame(Rules::RESULT_FAILED, Rules::state(array_reverse($rows)));
        // Même jour : la dernière enregistrée.
        self::assertSame(Rules::RESULT_PASSED, Rules::state([
            self::row(10, 'validation', 'passed', '2026-03-01'), self::row(9, 'validation', 'failed', '2026-03-01'),
        ]));
        // Une vérification échouée l'emporte sur une validation favorable.
        self::assertSame(Rules::RESULT_FAILED, Rules::state([
            self::row(1, 'validation', 'passed', '2026-03-01'), self::row(2, 'verification', 'failed', '2026-02-01'),
        ]));
    }

    public function testProductionPeriod(): void
    {
        self::assertFalse(Rules::isInProduction([], self::TODAY));
        self::assertTrue(Rules::isInProduction(['date_production' => self::TODAY], self::TODAY));
        self::assertFalse(Rules::isInProduction(['date_production' => '2026-06-16'], self::TODAY));
        $ended = ['date_production' => '2026-01-01', 'date_end' => self::TODAY];
        self::assertFalse(Rules::isInProduction($ended, self::TODAY));
        self::assertTrue(Rules::isRetired($ended, self::TODAY));
    }

    public function testVersionInput(): void
    {
        self::assertSame(Rules::ERROR_VERSION, Rules::version(['name' => ' '], []));
        self::assertSame(Rules::ERROR_DUPLICATE, Rules::version(['name' => 'V2'], ['v1', 'v2']));
        self::assertSame(Rules::ERROR_DATE, Rules::version(['name' => 'v3', 'date_end' => '2026-02-31'], []));
        self::assertSame(Rules::ERROR_ORDER, Rules::version(
            ['name' => 'v3', 'date_production' => '2026-02-02', 'date_end' => '2026-02-01'],
            []
        ));
        self::assertSame(
            ['name' => 'v3', 'changes' => '', 'date_production' => '2026-02-02', 'date_end' => null],
            Rules::version(['name' => ' v3 ', 'date_production' => '2026-02-02', 'date_end' => ''], ['v2'])
        );
    }

    public function testRecordInput(): void
    {
        $valid = [
            'kind' => 'validation', 'criteria' => 'C', 'result' => 'passed', 'comment' => '',
            'date_done' => self::TODAY,
        ];
        self::assertSame($valid, Rules::record($valid, self::TODAY));
        foreach (
            [
                Rules::ERROR_KIND     => ['kind' => 'other'],
                Rules::ERROR_CRITERIA => ['criteria' => ' '],
                Rules::ERROR_RESULT   => ['result' => ''],
                Rules::ERROR_DATE     => ['date_done' => '2026-06-16'],
                Rules::ERROR_COMMENT  => ['result' => 'reserved'],
            ] as $error => $change
        ) {
            self::assertSame($error, Rules::record($change + $valid, self::TODAY));
        }
        self::assertSame(Rules::ERROR_KIND, Rules::record(['kind' => ['validation']], self::TODAY));
    }

    public function testDatasetGaps(): void
    {
        self::assertSame([
            Rules::GAP_NO_PROVENANCE, Rules::GAP_PERSONAL_UNKNOWN, Rules::GAP_NO_QUALITY, Rules::GAP_NO_BIAS,
        ], Rules::datasetGaps([], false));
        $dataset = [
            'provenance' => 'P', 'personal_data' => 'yes', 'quality_checks' => 'Q', 'quality_date' => '2026-01-01',
            'bias_checks' => 'B', 'bias_date' => '2026-01-01',
        ];
        self::assertSame([], Rules::datasetGaps($dataset, true));
        self::assertSame([Rules::GAP_NO_PROCESSING], Rules::datasetGaps($dataset, false));
        self::assertSame([], Rules::datasetGaps(['personal_data' => 'no'] + $dataset, false));
        // Un contrôle sans date n'est pas une preuve.
        self::assertSame([Rules::GAP_NO_BIAS], Rules::datasetGaps(['bias_date' => null] + $dataset, true));
    }

    public function testSystemGapsNeverConcludeFromAHiddenModel(): void
    {
        self::assertSame([Rules::GAP_NO_MODEL], Rules::systemGaps([], false));
        self::assertSame([], Rules::systemGaps([], true));
        self::assertSame([], Rules::systemGaps(['passed', 'reserved'], false));
        self::assertSame(
            [Rules::GAP_NO_VERSION, Rules::GAP_NOT_VALIDATED],
            Rules::systemGaps([null, 'none', 'failed'], false)
        );
    }
}
