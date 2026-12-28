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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Dora;

use GlpiPlugin\Grcmanager\Services\Dora\ResilienceTestRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #1893 : programme de tests de résilience (DORA, articles 24 et 25). */
final class ResilienceTestRulesTest extends TestCase
{
    private const TODAY = '2026-03-10';

    public function testClosedValues(): void
    {
        $this->assertCount(14, Rules::TYPES);
        $this->assertSame('penetration', Rules::type('penetration'));
        $this->assertSame(Rules::TYPE_OTHER, Rules::type('inconnu'));
        $this->assertSame(Rules::TYPE_OTHER, Rules::type(['penetration']));
        $this->assertSame(Rules::EXTERNAL, Rules::tester('external'));
        $this->assertSame(Rules::INTERNAL, Rules::tester('autre'));
        $this->assertSame(Rules::EXTERNAL, Rules::tester(null, Rules::EXTERNAL));
        $this->assertSame(Rules::RESULT_FAILED, Rules::result('failed'));
        $this->assertSame(Rules::RESULT_NONE, Rules::result('autre'));
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('inputs')]
    public function testInputErrors(array $fields, string $error): void
    {
        $this->assertSame($error, Rules::error($fields, self::TODAY));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function inputs(): array
    {
        $planned = ['planned_date' => '2026-05-01'];

        return [
            'prevu'              => [$planned, ''],
            'realise'            => [$planned + ['performed_date' => self::TODAY, 'result' => 'passed'], ''],
            'sans date prevue'   => [['planned_date' => '2026-02-30'], Rules::ERROR_PLANNED_MISSING],
            'futur'              => [
                $planned + ['performed_date' => '2026-03-11', 'result' => 'passed'], Rules::ERROR_PERFORMED_FUTURE,
            ],
            'resultat sans date' => [$planned + ['result' => 'findings'], Rules::ERROR_RESULT_WITHOUT_DATE],
            'date sans resultat' => [$planned + ['performed_date' => self::TODAY], Rules::ERROR_DATE_WITHOUT_RESULT],
        ];
    }

    public function testState(): void
    {
        $this->assertSame(Rules::STATE_DONE, Rules::state('2026-01-01', '2026-02-01', self::TODAY));
        $this->assertSame(Rules::STATE_OVERDUE, Rules::state('2026-03-09', null, self::TODAY));
        $this->assertSame(Rules::STATE_SOON, Rules::state(self::TODAY, null, self::TODAY));
        $this->assertSame(Rules::STATE_SOON, Rules::state('2026-04-09', null, self::TODAY));
        $this->assertSame(Rules::STATE_PLANNED, Rules::state('2026-04-10', null, self::TODAY));
        $this->assertSame(Rules::STATE_PLANNED, Rules::state(null, null, self::TODAY));
    }

    public function testCompletionNeverRoundsUpToOneHundred(): void
    {
        $this->assertNull(Rules::completion(0, 0));
        $this->assertSame(0, Rules::completion(0, 3));
        $this->assertSame(99, Rules::completion(299, 300));
        $this->assertSame(100, Rules::completion(3, 3));
    }

    public function testDates(): void
    {
        $this->assertSame('2027-02-28', Rules::nextYear('2026-02-28'));
        $this->assertSame('2025-02-28', Rules::nextYear('2024-02-29'));
        $this->assertSame('2026-02-28', Rules::addMonths('2025-11-30', 3));
        $this->assertSame('2029-01-31', Rules::addMonths('2026-01-31', 36));
        $this->assertSame(2026, Rules::year(self::TODAY));
        $this->assertSame(0, Rules::year(null));
        $this->assertSame(2027, Rules::requestedYear('2027', self::TODAY));
        $this->assertSame(2026, Rules::requestedYear('99999', self::TODAY));
        $this->assertSame(2026, Rules::requestedYear(['2027'], self::TODAY));
    }

    public function testCoverageOfTheFunctions(): void
    {
        $test = static fn (int $id, int $year, ?string $performed, array $functions): array => [
            'id' => $id, 'year' => $year, 'performed_date' => $performed, 'functions' => $functions,
        ];
        $coverage = Rules::coverage([1, 2, 3], [
            $test(10, 2026, '2026-01-15', [1, 1, 9]),
            $test(11, 2026, '2026-02-20', [1]),
            $test(12, 2026, null, [2]),
            // Programme de 2025 réalisé en retard, en 2026 : la fonction est bien testée en 2026.
            $test(13, 2025, '2026-01-05', [2]),
            // Programme de 2026 réalisé en avance, en 2025 : ne compte pas pour 2026.
            $test(14, 2026, '2025-12-20', [3]),
            $test(15, 2025, null, [3]),
        ], 2026);

        $this->assertSame([1, 2, 3], array_keys($coverage));
        $this->assertSame(['pending' => 0, 'done' => 2, 'last_id' => 11, 'last_date' => '2026-02-20'], $coverage[1]);
        $this->assertSame(['pending' => 1, 'done' => 1, 'last_id' => 13, 'last_date' => '2026-01-05'], $coverage[2]);
        $this->assertSame(['pending' => 0, 'done' => 0, 'last_id' => 0, 'last_date' => ''], $coverage[3]);
    }

    public function testStyles(): void
    {
        foreach ([Rules::STATE_PLANNED, Rules::STATE_SOON, Rules::STATE_OVERDUE, Rules::STATE_DONE] as $state) {
            $this->assertStringStartsWith('ti-', Rules::stateStyle($state)['icon']);
        }
        foreach ([Rules::RESULT_NONE, ...Rules::RESULTS] as $result) {
            $this->assertNotSame('', Rules::resultStyle($result)['color']);
        }
    }
}
