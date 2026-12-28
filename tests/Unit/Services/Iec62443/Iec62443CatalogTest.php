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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Iec62443;

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443Rules as Rules;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1871 : catalogue et règles IEC 62443. Les nombres attendus sont ceux des sommaires publics de
 * l'ISA (87 exigences de la 2-1:2024, 51 exigences système de la 3-3) et des tableaux publics des
 * renforcements (49).
 */
final class Iec62443CatalogTest extends TestCase
{
    public function testNumbersMatchThePublicTablesOfContents(): void
    {
        $program = $system = $enhancements = [];
        foreach (Catalog::codes() as $code) {
            $group = Catalog::groupOf($code);
            if (Catalog::partOf($code) === Catalog::PART_PROGRAM) {
                self::assertMatchesRegularExpression('/^(ORG|CM|NET|COMP|DATA|USER|EVENT|AVAIL) [1-3]\.\d+$/D', $code);
                $program[$group] = ($program[$group] ?? 0) + 1;
            } elseif (str_contains($code, ' RE ')) {
                self::assertMatchesRegularExpression('/^SR [1-7]\.\d+ RE [1-4]$/D', $code);
                self::assertContains(explode(' RE ', $code)[0], Catalog::codes(), $code);
                $enhancements[$group] = ($enhancements[$group] ?? 0) + 1;
            } else {
                self::assertMatchesRegularExpression('/^SR [1-7]\.\d+$/D', $code);
                $system[$group] = ($system[$group] ?? 0) + 1;
            }
        }
        self::assertSame([
            'SPE 1' => 11, 'SPE 2' => 4, 'SPE 3' => 15, 'SPE 4' => 10, 'SPE 5' => 7, 'SPE 6' => 23, 'SPE 7' => 9,
            'SPE 8' => 8,
        ], $program);
        self::assertSame(
            ['FR 1' => 13, 'FR 2' => 12, 'FR 3' => 9, 'FR 4' => 3, 'FR 5' => 4, 'FR 6' => 2, 'FR 7' => 8],
            $system
        );
        self::assertSame(49, array_sum($enhancements));
        self::assertSame(array_keys(Catalog::GROUPS), array_keys($program + $system));
        self::assertSame(Catalog::codes(), FrameworkCodes::codes(FrameworkSelection::IEC62443));
    }

    public function testLevelsAreCumulativeAndUnsureLevelIsFlagged(): void
    {
        $counts = [];
        foreach ([1, 2, 3, 4] as $level) {
            $counts[] = count(array_filter(
                Catalog::codes(),
                static fn (string $code): bool => Rules::inScope($code, 'sl' . $level)
            ));
        }
        // SR 3.4 est suivi dès SL 1 par précaution (sources publiques divergentes).
        self::assertSame([38, 60, 90, 100], $counts);
        self::assertSame(['SR 3.4'], array_values(array_filter(
            Catalog::codes(),
            static fn (string $code): bool => Catalog::isLevelToConfirm($code)
        )));
        self::assertSame([1, 2, 4, 0], array_map(
            [Catalog::class, 'levelOf'],
            ['SR 3.4', 'SR 1.1 RE 1', 'SR 2.1 RE 4', 'NET 1.1']
        ));
        foreach (Catalog::codes() as $code) {
            // Un renforcement n'est jamais demandé avant l'exigence qu'il complète.
            self::assertGreaterThanOrEqual(Catalog::levelOf(explode(' RE ', $code)[0]), Catalog::levelOf($code), $code);
        }
    }

    public function testEveryRequirementIsBilingualAndMappedToExistingControls(): void
    {
        $annexA = array_map('strval', array_keys(ControlCatalogDefaults::CONTROLS));
        foreach (Catalog::requirements() as $code => $requirement) {
            self::assertNotSame('', $requirement['fr'], $code);
            self::assertNotSame('', $requirement['en'], $code);
            self::assertNotSame($requirement['fr'], $requirement['en'], $code);
            self::assertNotSame([], $requirement['annex_a'], $code);
            self::assertSame([], array_diff($requirement['annex_a'], $annexA), $code);
        }
        self::assertSame(['', '', []], [Catalog::title('XX 9'), Catalog::groupOf('XX'), Catalog::annexAFor('XX 9')]);
        self::assertSame('', Catalog::groupTitle('FR 9'));
    }

    public function testFrameworkIsOptional(): void
    {
        self::assertContains(FrameworkSelection::IEC62443, FrameworkSelection::OPTIONAL);
    }

    public function testScopeCombinesProgrammeAndTargetLevel(): void
    {
        self::assertSame(
            ['', 'sp', 'sl3', 'sp+sl2', ''],
            [Rules::scope(false, 0), Rules::scope(true, 0), Rules::scope(false, 3), Rules::scope(true, 2),
                Rules::scope(false, 5)]
        );
        foreach (['sp', 'sl1', 'sp+sl4'] as $scope) {
            self::assertSame($scope, Rules::normalizeCategory($scope));
        }
        foreach (['sl0', 'sl5', 'sl2+sp', "sp\n", ['sp'], null, ''] as $scope) {
            self::assertSame('', Rules::normalizeCategory($scope));
        }
        self::assertSame([true, 4], [Rules::hasProgram('sp+sl4'), Rules::targetOf('sp+sl4')]);
        self::assertSame([false, 1], [Rules::hasProgram('sl1'), Rules::targetOf('sl1')]);
        self::assertSame([true, 0], [Rules::hasProgram('sp'), Rules::targetOf('sp')]);
        self::assertSame([false, 0], [Rules::hasProgram(''), Rules::targetOf('')]);
    }

    public function testRegisterFollowsTheScopeInTheOrderOfTheStandard(): void
    {
        $rows = [['code' => 'SR 1.1 RE 1'], ['code' => 'SR 1.1'], ['code' => 'NET 1.1'], ['code' => 'ORG 1.1']];
        $codes = static fn (string $scope): array => array_column(Rules::inCatalog($rows, $scope), 'code');
        self::assertSame(['ORG 1.1', 'NET 1.1'], $codes('sp'));
        self::assertSame(['SR 1.1'], $codes('sl1'));
        self::assertSame(['ORG 1.1', 'NET 1.1', 'SR 1.1', 'SR 1.1 RE 1'], $codes('sp+sl2'));
        self::assertSame([], $codes(''));

        self::assertCount(186, Rules::missingCodes(['SR 1.1']));
        self::assertSame(3, Rules::registerEntity([7, 3, 0], [3 => 'sp', 0 => 'sl1']));
        self::assertNull(Rules::registerEntity([7], [7 => 'bogus']));
    }

    public function testReachedLevelStopsAtTheFirstIncompleteLevel(): void
    {
        $row = static fn (string $code, string $status, string $applicability = 'yes'): array => [
            'code' => $code, 'implementation_status' => $status, 'applicability' => $applicability,
        ];
        $base = $row('SR 7.1', 'implemented');
        self::assertSame(3, Rules::reachedLevel([$base], 3), 'Plafonné au niveau visé.');
        self::assertSame(0, Rules::reachedLevel([$row('SR 7.1', 'in_progress')], 3));
        self::assertSame(1, Rules::reachedLevel([$base, $row('SR 7.1 RE 1', 'not_started')], 3));
        self::assertSame(2, Rules::reachedLevel(
            [$base, $row('SR 7.1 RE 2', 'not_started'), $row('SR 7.1 RE 1', 'verified')],
            3
        ));
        self::assertSame(2, Rules::reachedLevel([$base, $row('SR 7.1 RE 1', 'not_started', 'no')], 2));
        self::assertSame(0, Rules::reachedLevel([$row('SR 7.1', 'in_progress', 'partial')], 2));
        self::assertNull(Rules::reachedLevel([$row('SR 7.1', 'not_started', 'no')], 2));
        self::assertNull(Rules::reachedLevel([], 2));
        self::assertSame(100.0, (float) Rules::summary([$base], '2026-01-01')['rate']);
    }
}
