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

use GlpiPlugin\Grcmanager\Services\Training\QuizRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #883 : tirage des questions (graines fixes), saisie, note et résultat.
 */
final class QuizRulesTest extends TestCase
{
    /** @return array<int, string> */
    private function bank(): array
    {
        $themes = [];
        foreach (range(1, 12) as $id) {
            $themes[$id] = ['Passwords', 'Phishing', 'Physical'][$id % 3];
        }

        return $themes;
    }

    public function testSameSeedGivesSameDraw(): void
    {
        $first = QuizRules::draw($this->bank(), 5, false, 4242);
        $this->assertCount(5, $first);
        $this->assertSame($first, QuizRules::draw($this->bank(), 5, false, 4242));
        $this->assertSame($first, array_values(array_unique($first)), 'Aucune question en double.');
        foreach ($first as $id) {
            $this->assertArrayHasKey($id, $this->bank());
        }
    }

    public function testDifferentSeedsGiveDifferentDraws(): void
    {
        $draws = [];
        foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $seed) {
            $draws[] = implode(',', QuizRules::draw($this->bank(), 5, false, $seed));
        }
        $this->assertGreaterThan(1, count(array_unique($draws)), 'Deux participants n ont pas le meme quiz.');
    }

    public function testSmallBankGivesEveryQuestion(): void
    {
        $draw = QuizRules::draw([3 => '', 9 => '', 4 => ''], 10, false, 99);
        sort($draw);
        $this->assertSame([3, 4, 9], $draw);
        $this->assertSame([], QuizRules::draw([], 10, false, 99));
        $this->assertSame([], QuizRules::draw([1 => ''], 0, false, 99));
    }

    public function testDrawByThemeCoversEveryTheme(): void
    {
        foreach ([11, 22, 33] as $seed) {
            $draw = QuizRules::draw($this->bank(), 3, true, $seed);
            $this->assertCount(3, $draw);
            $themes = array_map(fn (int $id): string => $this->bank()[$id], $draw);
            sort($themes);
            $this->assertSame(['Passwords', 'Phishing', 'Physical'], $themes, 'Un theme par question.');
            $this->assertSame($draw, QuizRules::draw($this->bank(), 3, true, $seed));
        }
        // 4 questions sur 3 thèmes : chaque thème au moins une fois.
        $themes = array_map(fn (int $id): string => $this->bank()[$id], QuizRules::draw($this->bank(), 4, true, 5));
        $this->assertCount(3, array_unique($themes));
    }

    public function testThemesAreGroupedWithoutCase(): void
    {
        $draw = QuizRules::draw([1 => 'Passwords', 2 => ' passwords ', 3 => 'Other'], 2, true, 7);
        sort($draw);
        $this->assertContains(3, $draw, 'Le second theme est toujours tire.');
        $this->assertSame('passwords', QuizRules::themeKey(' Passwords '));
    }

    public function testChoiceOrderIsAStablePermutation(): void
    {
        $order = QuizRules::choiceOrder(4, 123, 8);
        $sorted = $order;
        sort($sorted);
        $this->assertSame([0, 1, 2, 3], $sorted);
        $this->assertSame($order, QuizRules::choiceOrder(4, 123, 8));
        $this->assertSame([], QuizRules::choiceOrder(0, 123, 8));
    }

    public function testChoicesAndValidation(): void
    {
        $this->assertSame(['A', 'B'], QuizRules::parseChoices(" A \r\n\r\n B \n"));
        $this->assertCount(QuizRules::MAX_CHOICES, QuizRules::parseChoices(implode("\n", range(1, 15))));
        $this->assertSame(QuizRules::ERROR_QUESTION_REQUIRED, QuizRules::validate(' ', ['A', 'B'], 1));
        $this->assertSame(QuizRules::ERROR_TWO_CHOICES, QuizRules::validate('Q', ['A'], 1));
        $this->assertSame(QuizRules::ERROR_CORRECT_CHOICE, QuizRules::validate('Q', ['A', 'B'], 3));
        $this->assertSame(QuizRules::ERROR_CORRECT_CHOICE, QuizRules::validate('Q', ['A', 'B'], 0));
        $this->assertNull(QuizRules::validate('Q', ['A', 'B'], 2));
    }

    public function testCountGradeAndResult(): void
    {
        $this->assertSame(QuizRules::DEFAULT_QUESTIONS, QuizRules::questionCount(''));
        $this->assertSame(QuizRules::DEFAULT_QUESTIONS, QuizRules::questionCount(0));
        $this->assertSame(QuizRules::MAX_QUESTIONS, QuizRules::questionCount(500));
        $this->assertSame(4, QuizRules::questionCount('4'));

        $this->assertSame(2, QuizRules::grade([1 => 0, 2 => 1, 3 => 2], [1 => '0', 2 => 1, 3 => 0]));
        $this->assertSame(0, QuizRules::grade([1 => 0], []));
        $this->assertSame(67, QuizRules::percent(2, 3));
        $this->assertSame(0, QuizRules::percent(0, 0));

        $this->assertSame(QuizRules::DEFAULT_PASS_THRESHOLD, QuizRules::threshold(0));
        $this->assertSame(70, QuizRules::threshold(70));
        $this->assertSame(QuizRules::RESULT_PASSED, QuizRules::result(8, 10, 80));
        $this->assertSame(QuizRules::RESULT_FAILED, QuizRules::result(7, 10, 80));
        $this->assertSame(QuizRules::RESULT_FAILED, QuizRules::result(0, 0, 80));

        $this->assertSame(16.0, QuizRules::scaledScore(8, 10, 20));
        $this->assertNull(QuizRules::scaledScore(8, 10, 0));
    }

    /** Issue #1384 : plusieurs bonnes réponses, toutes les bonnes et aucune mauvaise. */
    public function testSeveralRightAnswers(): void
    {
        $this->assertSame([2], QuizRules::parseCorrectNumbers('2'));
        $this->assertSame([1, 3], QuizRules::parseCorrectNumbers(' 3, 1 ;3 '));
        $this->assertSame([1, 4], QuizRules::parseCorrectNumbers('1 4'));
        $this->assertSame([], QuizRules::parseCorrectNumbers('1 et 3'));
        $this->assertSame([], QuizRules::parseCorrectNumbers(''));
        $this->assertSame([2], QuizRules::parseCorrectNumbers(2));

        $this->assertNull(QuizRules::validate('Q', ['A', 'B', 'C'], [1, 3]));
        $this->assertSame(QuizRules::ERROR_CORRECT_CHOICE, QuizRules::validate('Q', ['A', 'B'], [1, 3]));
        $this->assertSame(QuizRules::ERROR_CORRECT_CHOICE, QuizRules::validate('Q', ['A', 'B'], []));

        // Questions écrites avant : leur unique bonne réponse.
        $this->assertSame([2], QuizRules::correctIndexes(null, 2));
        $this->assertSame([2], QuizRules::correctIndexes('', 2));
        $this->assertSame([0, 2], QuizRules::correctIndexes('[2,0]', 0));

        $this->assertTrue(QuizRules::isRight([0, 2], ['2', '0']));
        $this->assertFalse(QuizRules::isRight([0, 2], ['0']));
        $this->assertFalse(QuizRules::isRight([0, 2], [0, 1, 2]));
        $this->assertFalse(QuizRules::isRight([0, 2], null));
        $this->assertTrue(QuizRules::isRight(1, '1'));
        $this->assertFalse(QuizRules::isRight([1], [0, 1]));

        $this->assertSame(1, QuizRules::grade([1 => [0, 2], 2 => [1]], [1 => [0, 2], 2 => [1, 2]]));
    }
}
