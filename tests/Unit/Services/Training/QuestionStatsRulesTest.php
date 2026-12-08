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

use GlpiPlugin\Grcmanager\Services\Training\QuestionStatsRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1384 : statistiques par question (taux de réussite, réponses fausses les plus choisies,
 * questions jamais posées), sur des tentatives fictives.
 */
final class QuestionStatsRulesTest extends TestCase
{
    public function testAggregatesAttempts(): void
    {
        $questions = [
            10 => ['correct_choices' => [0], 'choices' => ['A', 'B', 'C']],
            11 => ['correct_choices' => [0, 2], 'choices' => ['A', 'B', 'C']],
            12 => ['correct_choices' => [1], 'choices' => ['A', 'B']],
        ];
        $attempts = [
            ['questions' => '[10,11]', 'answers' => '{"10":0,"11":[0,2]}'],
            ['questions' => '[10,11]', 'answers' => '{"10":2,"11":[0]}'],
            ['questions' => [10, 11], 'answers' => ['10' => 2, '11' => [0, 1, 2]]],
            ['questions' => '[10,99]', 'answers' => '{"10":null}'],
        ];
        $stats = QuestionStatsRules::compute($questions, $attempts);

        $this->assertSame(4, $stats[10]['asked']);
        $this->assertSame(1, $stats[10]['right']);
        $this->assertSame(1, $stats[10]['unanswered']);
        $this->assertSame(25, $stats[10]['rate']);
        $this->assertSame(QuestionStatsRules::LEVEL_WEAK, $stats[10]['level']);
        $this->assertSame([['index' => 2, 'count' => 2]], $stats[10]['wrong']);

        // Plusieurs bonnes réponses : il manque une bonne (aucune fausse comptée) ou une fausse en trop.
        $this->assertSame(3, $stats[11]['asked']);
        $this->assertSame(1, $stats[11]['right']);
        $this->assertSame(33, $stats[11]['rate']);
        $this->assertSame([['index' => 1, 'count' => 1]], $stats[11]['wrong']);

        // Jamais posée.
        $this->assertSame(0, $stats[12]['asked']);
        $this->assertNull($stats[12]['rate']);
        $this->assertSame(QuestionStatsRules::LEVEL_NEVER, $stats[12]['level']);
        $this->assertArrayNotHasKey(99, $stats);
    }

    public function testLevelsAndTopWrong(): void
    {
        $this->assertSame(QuestionStatsRules::LEVEL_GOOD, QuestionStatsRules::level(80));
        $this->assertSame(QuestionStatsRules::LEVEL_MEDIUM, QuestionStatsRules::level(50));
        $this->assertSame(QuestionStatsRules::LEVEL_WEAK, QuestionStatsRules::level(49));
        $this->assertSame(QuestionStatsRules::LEVEL_NEVER, QuestionStatsRules::level(null));

        $this->assertSame(
            [['index' => 3, 'count' => 5], ['index' => 1, 'count' => 2], ['index' => 2, 'count' => 2]],
            QuestionStatsRules::topWrong([1 => 2, 2 => 2, 3 => 5, 4 => 1])
        );
    }

    public function testFiltersAndCsv(): void
    {
        $this->assertSame('2026-01-31', QuestionStatsRules::filterDate('2026-01-31'));
        $this->assertSame('', QuestionStatsRules::filterDate('2026-02-31'));
        $this->assertSame('', QuestionStatsRules::filterDate("2026-01-01' OR 1"));
        $this->assertSame('', QuestionStatsRules::filterDate(['2026-01-01']));

        $this->assertSame("'=SUM(A1)", QuestionStatsRules::csvCell('=SUM(A1)'));
        $this->assertSame('Phishing', QuestionStatsRules::csvCell('Phishing'));
    }
}
