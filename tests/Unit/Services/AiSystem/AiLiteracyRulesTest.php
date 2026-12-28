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

use GlpiPlugin\Grcmanager\Services\AiSystem\AiLiteracyRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1891 : état de formation d'une personne, taux d'un système d'IA et masquage sous le seuil.
 */
final class AiLiteracyRulesTest extends TestCase
{
    private const TODAY = '2027-03-15';

    /** @return array{status: string, result: string, date: ?string, months: int, due: ?string} */
    private static function row(
        string $status,
        ?string $date = null,
        int $months = 0,
        ?string $due = null,
        string $result = 'not_applicable'
    ): array {
        return ['status' => $status, 'result' => $result, 'date' => $date, 'months' => $months, 'due' => $due];
    }

    /** @return array<string, array{string, list<array<string, mixed>>}> */
    public static function trainingStates(): array
    {
        return [
            'jamais inscrite'                 => [Rules::STATE_NONE, []],
            'inscrite'                        => [Rules::STATE_PENDING, [self::row('pending')]],
            'faite, sans renouvellement'      => [Rules::STATE_TRAINED, [self::row('completed', '2020-01-01')]],
            'faite, sans date'                => [Rules::STATE_TRAINED, [self::row('completed', null, 12)]],
            'faite il y a douze mois pile'    => [Rules::STATE_TRAINED, [self::row('completed', '2026-03-15', 12)]],
            'à renouveler'                    => [Rules::STATE_RENEW, [self::row('completed', '2026-03-14', 12)]],
            'refaite à temps'                 => [Rules::STATE_TRAINED, [
                self::row('completed', '2025-01-10', 12), self::row('completed', '2027-01-10', 12),
            ]],
            'évaluation échouée'              => [Rules::STATE_FAILED, [
                self::row('completed', '2027-01-10', 0, null, 'failed'),
            ]],
            'échouée puis réussie'            => [Rules::STATE_TRAINED, [
                self::row('completed', '2027-01-10', 0, null, 'failed'),
                self::row('completed', '2027-02-10', 0, null, 'passed'),
            ]],
            'réussie puis échouée'            => [Rules::STATE_FAILED, [
                self::row('completed', '2027-02-10', 0, null, 'failed'),
                self::row('completed', '2027-01-10', 0, null, 'passed'),
            ]],
            'cycle suivant encore dans les temps' => [Rules::STATE_TRAINED, [
                self::row('completed', '2026-02-01'), self::row('pending', null, 0, '2027-03-15'),
            ]],
            'cycle suivant non fait à temps'  => [Rules::STATE_RENEW, [
                self::row('completed', '2026-02-01'), self::row('pending', null, 0, '2027-03-14'),
            ]],
            'faite après l\'échéance du cycle' => [Rules::STATE_TRAINED, [
                self::row('completed', '2027-03-10'), self::row('pending', null, 0, '2027-03-01'),
            ]],
            'dispensée'                       => [Rules::STATE_EXEMPTED, [
                self::row('exempted'), self::row('pending'),
            ]],
            'dispensée d\'un ancien cycle'    => [Rules::STATE_PENDING, [
                self::row('exempted'), self::row('pending', null, 0, '2027-03-01'),
            ]],
        ];
    }

    /** @param list<array{status: string, result: string, date: ?string, months: int, due: ?string}> $rows */
    #[DataProvider('trainingStates')]
    public function testTrainingState(string $expected, array $rows): void
    {
        $this->assertSame($expected, Rules::trainingState($rows, self::TODAY));
        $this->assertSame($expected, Rules::trainingState(array_reverse($rows), self::TODAY), 'Ordre sans effet.');
    }

    public function testPersonStateIsTheLeastAdvancedOne(): void
    {
        $this->assertSame(Rules::STATE_NONE, Rules::personState([]));
        $this->assertSame(Rules::STATE_NONE, Rules::personState([Rules::STATE_TRAINED, Rules::STATE_NONE]));
        $this->assertSame(Rules::STATE_PENDING, Rules::personState([Rules::STATE_PENDING, Rules::STATE_TRAINED]));
        $this->assertSame(Rules::STATE_TRAINED, Rules::personState([Rules::STATE_EXEMPTED, Rules::STATE_TRAINED]));
        $this->assertSame(Rules::STATE_EXEMPTED, Rules::personState([Rules::STATE_EXEMPTED]));
        $this->assertTrue(Rules::isToTrain(Rules::STATE_RENEW));
        $this->assertFalse(Rules::isToTrain(Rules::STATE_EXEMPTED));
    }

    public function testRateIgnoresExemptedPeopleAndNeverRoundsUp(): void
    {
        $states = array_merge(
            array_fill(0, 199, Rules::STATE_TRAINED),
            [Rules::STATE_PENDING, Rules::STATE_EXEMPTED]
        );
        $summary = Rules::summary($states);
        $this->assertSame([201, 199, 1, 1, 99], [
            $summary['total'], $summary['trained'], $summary['exempted'], $summary['to_train'], $summary['rate'],
        ]);
        $this->assertNull(Rules::summary([Rules::STATE_EXEMPTED])['rate']);
        $this->assertNull(Rules::summary([])['rate']);
    }

    public function testSmallGroupsKeepOnlyTheNumberOfPeople(): void
    {
        $summary = Rules::summary([Rules::STATE_TRAINED, Rules::STATE_NONE]);
        $masked = Rules::mask($summary, 5);
        $this->assertTrue($masked['masked']);
        $this->assertSame(2, $masked['total']);
        $this->assertNull($masked['trained']);
        $this->assertNull($masked['to_train']);
        $this->assertNull($masked['rate']);
        $this->assertSame($summary, Rules::mask($summary, 2));
    }

    public function testSystemStatus(): void
    {
        $none = Rules::summary([]);
        $partial = Rules::summary([Rules::STATE_TRAINED, Rules::STATE_NONE]);
        $this->assertSame(Rules::SYSTEM_UNDEFINED, Rules::systemStatus(0, 1, $none));
        $this->assertSame(Rules::SYSTEM_UNDEFINED, Rules::systemStatus(1, 0, $partial));
        $this->assertSame(Rules::SYSTEM_EMPTY, Rules::systemStatus(1, 1, $none));
        $this->assertSame(Rules::SYSTEM_INCOMPLETE, Rules::systemStatus(1, 1, $partial));
        $this->assertSame(Rules::SYSTEM_MASKED, Rules::systemStatus(1, 1, Rules::mask($partial, 5)));
        $this->assertSame(Rules::SYSTEM_COMPLETE, Rules::systemStatus(1, 1, Rules::summary([Rules::STATE_TRAINED])));
    }
}
