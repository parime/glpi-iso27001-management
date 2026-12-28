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

namespace GlpiPlugin\Grcmanager\Tests\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\AiSystem\AiRiskRules as Rules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #1878 : règles de la grille des risques d'un système d'IA. */
final class AiRiskRulesTest extends TestCase
{
    /** @return array<string, array{bool, bool, bool, string}> */
    public static function states(): array
    {
        return [
            'rien'                      => [false, false, false, Rules::STATE_OPEN],
            'risque lisible'            => [true, false, false, Rules::STATE_LINKED],
            'risque lisible et caché'   => [true, true, false, Rules::STATE_LINKED],
            'risque caché : on ne conclut pas' => [false, true, false, Rules::STATE_HIDDEN],
            'point écarté'              => [false, false, true, Rules::STATE_ASIDE],
        ];
    }

    #[DataProvider('states')]
    public function testState(bool $readable, bool $hidden, bool $aside, string $expected): void
    {
        self::assertSame($expected, Rules::state($readable, $hidden, $aside));
    }

    public function testAHiddenPointIsNeverCounted(): void
    {
        self::assertSame(
            ['linked' => 1, 'aside' => 1, 'open' => 2, 'has_hidden' => true],
            Rules::summary([
                'B.2' => Rules::STATE_OPEN, 'B.3' => Rules::STATE_OPEN, 'B.4' => Rules::STATE_LINKED,
                'A.5' => Rules::STATE_ASIDE, 'A.6' => Rules::STATE_HIDDEN,
            ])
        );
        self::assertSame(['linked' => 0, 'aside' => 0, 'open' => 0, 'has_hidden' => false], Rules::summary([]));
    }

    public function testForgedValuesAreRefused(): void
    {
        self::assertSame('B.4', Rules::topic('B.4'));
        foreach (['B.1', 'A.1', 'B.99', '', '<b>', null, ['B.4'], 4] as $value) {
            self::assertSame('', Rules::topic($value));
        }
        self::assertSame('raison', Rules::reason("  raison \n"));
        self::assertSame('', Rules::reason(['raison']));
        self::assertSame(Rules::MAX_REASON, mb_strlen(Rules::reason(str_repeat('é', Rules::MAX_REASON + 5))));
    }

    public function testReviewOverdue(): void
    {
        self::assertTrue(Rules::isReviewOverdue('2026-01-01', 'in_treatment', '2026-01-02'));
        self::assertFalse(Rules::isReviewOverdue('2026-01-02', 'in_treatment', '2026-01-02'));
        self::assertFalse(Rules::isReviewOverdue('2026-01-01', 'closed', '2026-01-02'));
        self::assertFalse(Rules::isReviewOverdue(null, 'identified', '2026-01-02'));
    }
}
