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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Project;

use GlpiPlugin\Grcmanager\Services\Project\ProjectSecurityRules as R;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Issue #1868 : règles de la sécurité dans les projets (niveau, exigences, visas, preuve). */
final class ProjectSecurityRulesTest extends TestCase
{
    /**
     * @param array<string, string> $changes
     * @return array<string, string> réponses complètes, toutes sans enjeu sauf $changes
     */
    private static function answers(array $changes = []): array
    {
        $answers = array_fill_keys(array_keys(R::builtinQuestions()), R::NO);
        $answers[R::QUESTION_CLASSIFICATION] = 'low';

        return $changes + $answers;
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function levels(): iterable
    {
        yield 'rien' => [[], R::LEVEL_NONE];
        yield 'classification moyenne' => [[R::QUESTION_CLASSIFICATION => 'medium'], R::LEVEL_LIGHT];
        yield 'classification haute' => [[R::QUESTION_CLASSIFICATION => 'high'], R::LEVEL_FULL];
        yield 'déménagement' => [[R::QUESTION_PREMISES => R::YES], R::LEVEL_LIGHT];
        yield 'le plus haut gagne' => [
            [R::QUESTION_PERSONAL_DATA => R::YES, R::QUESTION_INTERNET => R::YES], R::LEVEL_FULL,
        ];
    }

    /** @param array<string, string> $changes */
    #[DataProvider('levels')]
    public function testTheHighestAnswerGivesTheLevel(array $changes, string $expected): void
    {
        $this->assertSame($expected, R::computeLevel(self::answers($changes), R::questions(null)));
    }

    public function testAnswersAreFilteredAndEveryActiveQuestionIsRequired(): void
    {
        $questions = R::questions(['premises' => ['active' => 0]]);
        $answers = R::answers([
            R::QUESTION_CLASSIFICATION => 'yes', R::QUESTION_PERSONAL_DATA => 'yes', R::QUESTION_INTERNET => ['no'],
            R::QUESTION_PREMISES => 'yes', 'unknown' => 'yes',
        ], $questions);
        $this->assertSame([R::QUESTION_PERSONAL_DATA => 'yes'], $answers);
        $this->assertNotContains(R::QUESTION_PREMISES, R::unanswered($answers, $questions));
        $this->assertContains(R::QUESTION_INTERNET, R::unanswered($answers, $questions));
        $this->assertSame([], R::unanswered(self::answers(), $questions));
        $this->assertSame([], R::answers('{pas du json', $questions));
    }

    public function testRequirementsFollowLevelQuestionsAndNeededGates(): void
    {
        $requirements = R::requirements(null, R::questions(null));
        $this->assertSame([], R::applicable(R::LEVEL_NONE, self::answers(), $requirements));

        $light = R::applicable(R::LEVEL_LIGHT, self::answers([R::QUESTION_NEW_SUPPLIER => R::YES]), $requirements);
        $this->assertSame(R::GATE_FRAMING, $light['risk_assessment']);
        // Pas de jalon de conception au niveau léger : l'exigence est due au jalon suivant.
        $this->assertSame(R::GATE_GO_LIVE, $light['supplier_assessment']);
        $this->assertArrayNotHasKey('hardening', $light);
        $this->assertArrayNotHasKey('dpia', $light);

        $full = R::applicable(R::LEVEL_FULL, self::answers([R::QUESTION_NEW_SUPPLIER => R::YES]), $requirements);
        $this->assertSame(R::GATE_DESIGN, $full['supplier_assessment']);
        $this->assertArrayHasKey('hardening', $full);
        $this->assertArrayHasKey('go_live_check', $full);
    }

    public function testSettingsKeepBuiltinRowsAndCleanAddedOnes(): void
    {
        $questions = R::questions((string) json_encode([
            R::QUESTION_CLASSIFICATION => ['level' => R::LEVEL_NONE, 'active' => 1],
            R::QUESTION_PREMISES       => ['label' => ' Travaux ? ', 'level' => 'wrong', 'active' => 1],
            'custom_a1'                => ['label' => 'Sous-traitance ?', 'level' => R::LEVEL_FULL, 'active' => 1],
            'custom_b2'                => ['label' => '  ', 'level' => R::LEVEL_FULL, 'active' => 1],
            'custom_<script>'          => ['label' => 'x', 'active' => 1],
            'other'                    => ['label' => 'x', 'active' => 1],
        ]));
        $this->assertSame(
            [...array_keys(R::builtinQuestions()), 'custom_a1'],
            array_keys($questions)
        );
        $this->assertSame('', $questions[R::QUESTION_CLASSIFICATION]['level']);
        $this->assertSame('Travaux ?', $questions[R::QUESTION_PREMISES]['label']);
        $this->assertSame(R::LEVEL_NONE, $questions[R::QUESTION_PREMISES]['level']);

        $requirements = R::requirements([
            'dpia'      => ['when' => 'question:absent', 'gate' => 'nowhere', 'active' => 0],
            'custom_c3' => [
                'label' => 'Clause', 'when' => 'question:custom_a1', 'gate' => R::GATE_DESIGN, 'active' => 1,
            ],
            'custom_d4' => ['label' => 'Autre', 'when' => 'question:' . R::QUESTION_CLASSIFICATION, 'active' => 1],
        ], $questions);
        $this->assertSame(['question:personal_data', R::GATE_DESIGN, false], [
            $requirements['dpia']['when'], $requirements['dpia']['gate'], $requirements['dpia']['active'],
        ]);
        $this->assertSame('question:custom_a1', $requirements['custom_c3']['when']);
        $this->assertSame(R::LEVEL_LIGHT, $requirements['custom_d4']['when']);
        $applicable = R::applicable(R::LEVEL_FULL, ['custom_a1' => R::YES], $requirements);
        $this->assertSame(R::GATE_DESIGN, $applicable['custom_c3']);
    }

    public function testProjectTypesInScope(): void
    {
        $this->assertNull(R::types(null));
        $this->assertNull(R::types('null'));
        $this->assertSame([], R::types('[]'));
        $this->assertSame([0, 3], R::types(['3', 'x', '0', '3', '-1']));
        $this->assertTrue(R::inScope(7, null));
        $this->assertFalse(R::inScope(7, []));
        $this->assertTrue(R::inScope(0, [0, 3]));
    }

    public function testSignOffsAreGivenInOrderAndExplained(): void
    {
        $sign = static fn (?string $level, array $done, string $gate, string $decision, string $why, int $open): ?string
            => R::signRefusal($level, $done, $gate, $decision, $why, $open);
        $framed = [R::GATE_FRAMING => R::DECISION_APPROVED];
        $full = R::LEVEL_FULL;

        $this->assertSame(R::REFUSED_NOT_QUALIFIED, $sign(null, [], R::GATE_FRAMING, R::DECISION_APPROVED, '', 0));
        $this->assertSame(R::REFUSED_GATE, $sign(R::LEVEL_NONE, [], R::GATE_FRAMING, R::DECISION_APPROVED, '', 0));
        $light = R::LEVEL_LIGHT;
        $this->assertSame(R::REFUSED_GATE, $sign($light, $framed, R::GATE_DESIGN, R::DECISION_APPROVED, '', 0));
        $this->assertSame(R::REFUSED_ORDER, $sign($full, $framed, R::GATE_GO_LIVE, R::DECISION_APPROVED, '', 0));
        $this->assertSame(R::REFUSED_ALREADY, $sign($full, $framed, R::GATE_FRAMING, R::DECISION_REJECTED, 'x', 0));
        $this->assertSame(R::REFUSED_DECISION, $sign($full, [], R::GATE_FRAMING, R::DECISION_REOPENED, 'x', 0));
        $this->assertSame(R::REFUSED_REQUIREMENTS, $sign($full, [], R::GATE_FRAMING, R::DECISION_APPROVED, 'x', 1));
        $this->assertSame(R::REFUSED_REASON, $sign($full, [], R::GATE_FRAMING, R::DECISION_RESERVED, ' ', 1));
        $this->assertSame(R::REFUSED_REASON, $sign($full, [], R::GATE_FRAMING, R::DECISION_REJECTED, '', 0));
        $this->assertNull($sign($full, [], R::GATE_FRAMING, R::DECISION_APPROVED, '', 0));
        $this->assertNull($sign($full, [], R::GATE_FRAMING, R::DECISION_RESERVED, 'Test prévu', 2));
        // Un jalon refusé ou rouvert se vise de nouveau.
        $refused = [R::GATE_FRAMING => R::DECISION_REJECTED];
        $this->assertNull($sign(R::LEVEL_LIGHT, $refused, R::GATE_FRAMING, R::DECISION_APPROVED, '', 0));
    }

    public function testOnlyTheLastSignOffReopensAndAnswersAreFrozenMeanwhile(): void
    {
        $two = [R::GATE_FRAMING => R::DECISION_APPROVED, R::GATE_DESIGN => R::DECISION_RESERVED];
        $this->assertFalse(R::canReopen(R::LEVEL_FULL, $two, R::GATE_FRAMING));
        $this->assertTrue(R::canReopen(R::LEVEL_FULL, $two, R::GATE_DESIGN));
        $this->assertFalse(R::canReopen(R::LEVEL_FULL, [], R::GATE_FRAMING));
        $this->assertSame(R::GATE_GO_LIVE, R::nextGate(R::LEVEL_FULL, $two));
        $this->assertTrue(R::isFrozen($two));
        $this->assertFalse(R::isFrozen([R::GATE_FRAMING => R::DECISION_REJECTED]));
        $this->assertFalse(R::isFrozen([R::GATE_FRAMING => R::DECISION_REOPENED]));
    }

    public function testStateOfAProject(): void
    {
        $this->assertSame(R::STATE_NOT_QUALIFIED, R::projectState(null, '', true, ''));
        $this->assertSame(R::STATE_NOT_NEEDED, R::projectState(R::LEVEL_NONE, '', true, ''));
        $this->assertSame(R::STATE_IN_PROGRESS, R::projectState(R::LEVEL_LIGHT, '', false, ''));
        $this->assertSame(R::STATE_MISSING, R::projectState(R::LEVEL_LIGHT, '', true, '2030-03-10 00:00:00'));
        $end = '2030-03-10 00:00:00';
        $this->assertSame(R::STATE_APPROVED, R::projectState(R::LEVEL_FULL, '2030-03-10 17:00:00', true, $end));
        $this->assertSame(R::STATE_APPROVED_LATE, R::projectState(R::LEVEL_FULL, '2030-03-11 08:00:00', true, $end));
        $this->assertSame(R::STATE_APPROVED, R::projectState(R::LEVEL_FULL, '2030-03-11 08:00:00', false, $end));
    }

    public function testRateIsNeverRoundedUpToOneHundred(): void
    {
        $this->assertNull(R::indicators([])['rate']);
        $states = [...array_fill(0, 299, R::STATE_APPROVED), R::STATE_NOT_QUALIFIED];
        $indicators = R::indicators($states);
        $this->assertSame([300, 299, 99], [$indicators['total'], $indicators['qualified'], $indicators['rate']]);
        $this->assertSame(1, $indicators['counts'][R::STATE_NOT_QUALIFIED]);
    }
}
