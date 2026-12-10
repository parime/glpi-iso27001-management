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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Training;

use GlpiPlugin\Grcmanager\Services\Training\ResultsPrivacy;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1426 : seuil minimal de répondants des taux de réussite et des statistiques par question.
 */
final class ResultsPrivacyTest extends TestCase
{
    public function testThresholdIsNormalized(): void
    {
        self::assertSame(5, ResultsPrivacy::normalize(null));
        self::assertSame(5, ResultsPrivacy::normalize(''));
        self::assertSame(5, ResultsPrivacy::normalize('abc'));
        self::assertSame(5, ResultsPrivacy::normalize('-3'));
        self::assertSame(1, ResultsPrivacy::normalize('0'));
        self::assertSame(8, ResultsPrivacy::normalize(' 8 '));
        self::assertSame(12, ResultsPrivacy::normalize(12));
        self::assertSame(100, ResultsPrivacy::normalize('5000'));
    }

    public function testMaskedOnlyBetweenOneAndTheThreshold(): void
    {
        self::assertFalse(ResultsPrivacy::isMasked(0, 5));
        self::assertTrue(ResultsPrivacy::isMasked(1, 5));
        self::assertTrue(ResultsPrivacy::isMasked(4, 5));
        self::assertFalse(ResultsPrivacy::isMasked(5, 5));
        self::assertFalse(ResultsPrivacy::isMasked(1, 1));
    }

    public function testRateBelowTheThresholdHidesPassedAndRate(): void
    {
        self::assertSame(
            ['passed' => null, 'assessed' => 3, 'rate' => null, 'masked' => true],
            ResultsPrivacy::maskRate(['passed' => 2, 'assessed' => 3, 'rate' => 67], 5)
        );
        self::assertSame(
            ['passed' => 4, 'assessed' => 5, 'rate' => 80, 'masked' => false],
            ResultsPrivacy::maskRate(['passed' => 4, 'assessed' => 5, 'rate' => 80], 5)
        );
        self::assertSame(
            ['passed' => 0, 'assessed' => 0, 'rate' => null, 'masked' => false],
            ResultsPrivacy::maskRate(['passed' => 0, 'assessed' => 0, 'rate' => null], 5)
        );
    }

    public function testMaskedQuestionKeepsOnlyTheTimesAsked(): void
    {
        $row = ResultsPrivacy::maskQuestion([
            'id' => 7, 'asked' => 2, 'right' => 1, 'unanswered' => 0, 'rate' => 50, 'level' => 'medium',
            'wrong' => [['text' => 'B', 'count' => 1, 'percent' => 50]], 'masked' => false,
        ]);
        self::assertSame(2, $row['asked']);
        self::assertNull($row['right']);
        self::assertNull($row['rate']);
        self::assertSame([], $row['wrong']);
        self::assertSame(ResultsPrivacy::LEVEL_MASKED, $row['level']);
        self::assertTrue($row['masked']);
    }
}
