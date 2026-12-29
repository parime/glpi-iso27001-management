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

use GlpiPlugin\Grcmanager\Services\Iec62443\Iec62443ZoneRules as Rules;
use PHPUnit\Framework\TestCase;

/** Issue #1871 : niveaux, états et exigences manquantes des zones et conduits IEC 62443. */
final class Iec62443ZoneRulesTest extends TestCase
{
    public function testLevelsAreReadAndStoredSafely(): void
    {
        self::assertSame([1 => 2, 2 => 2, 3 => 0, 4 => 1, 5 => 3, 6 => 1, 7 => 3], Rules::levels('2201313'));
        self::assertSame(array_fill(1, 7, 0), Rules::levels(null));
        self::assertSame([1 => 4, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0], Rules::levels('49x'));
        self::assertSame('3201313', Rules::store([1 => '3'], '2201313'), 'Les autres niveaux restent.');
        self::assertSame('0001000', Rules::store([1 => '5', 2 => ['4'], 3 => '-1', 4 => 1, 8 => '4']));
        self::assertSame(7, strlen(Rules::store([])));
    }

    public function testStateComparesEachFoundationalRequirement(): void
    {
        self::assertSame(Rules::STATE_UNSET, Rules::state('0000000', '4444444'));
        self::assertSame(Rules::STATE_OK, Rules::state('2000000', '2000000'));
        self::assertSame(Rules::STATE_GAP, Rules::state('2222222', '4444441'), 'Un excédent ne compense pas.');
        $lines = Rules::compare('2100000', '1300000');
        self::assertSame(['group' => 'FR 1', 'target' => 2, 'achieved' => 1, 'gap' => true], $lines[1]);
        self::assertSame([true, false, false, false, false, false, false], array_values(array_column($lines, 'gap')));
    }

    public function testKindAndConduitEnds(): void
    {
        self::assertSame(Rules::KIND_CONDUIT, Rules::kind('conduit'));
        self::assertSame(Rules::KIND_ZONE, Rules::kind(['conduit']));
        self::assertTrue(Rules::areEndsValid(1, 2));
        self::assertFalse(Rules::areEndsValid(1, 1));
        self::assertFalse(Rules::areEndsValid(0, 2));
    }

    public function testMissingRequirementsLieBetweenTheTwoLevels(): void
    {
        $row = static fn (string $code, string $status = 'not_started', string $applicability = 'yes'): array => [
            'code' => $code, 'implementation_status' => $status, 'applicability' => $applicability,
        ];
        // SR 1.1 : SL 1 ; SR 1.1 RE 1 : SL 2 ; SR 1.1 RE 2 : SL 3 ; SR 1.1 RE 3 : SL 4.
        $rows = [
            $row('SR 1.1'), $row('SR 1.1 RE 1'), $row('SR 1.1 RE 2'), $row('SR 1.1 RE 3'), $row('SR 2.1'),
            $row('ORG 1.1'),
        ];
        $codes = static fn (array $rows, int $achieved, int $target): array => array_column(
            Rules::missingRequirements($rows, 'FR 1', $achieved, $target),
            'code'
        );
        self::assertSame(['SR 1.1 RE 1', 'SR 1.1 RE 2'], $codes($rows, 1, 3));
        self::assertSame([], $codes($rows, 3, 3));
        self::assertSame([], $codes([$row('SR 1.1', 'verified'), $row('SR 1.1', 'not_started', 'no')], 0, 4));
    }
}
