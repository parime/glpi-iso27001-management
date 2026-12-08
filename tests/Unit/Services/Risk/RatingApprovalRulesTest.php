<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\RatingApprovalRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #885 : règles de la validation en plusieurs étapes d'une modification de cotation.
 */
final class RatingApprovalRulesTest extends TestCase
{
    private const PROBABILITIES = ['rare' => 'R', 'possible' => 'P', 'likely' => 'L'];
    private const IMPACTS = ['low' => 'L', 'medium' => 'M', 'high' => 'H'];

    public function testOnlyRealChangesOfKnownValuesAreRetained(): void
    {
        $current = [
            'probability' => 'possible', 'impact' => 'medium',
            'residual_probability' => '', 'residual_impact' => 'low',
        ];
        $input = [
            'title'                => 'Autre titre',
            'probability'          => 'possible',
            'impact'               => 'high',
            'residual_probability' => 'rare',
            'residual_impact'      => 'unknown',
        ];

        $this->assertSame([
            'impact'               => ['before' => 'medium', 'after' => 'high'],
            'residual_probability' => ['before' => '', 'after' => 'rare'],
        ], Rules::changes($current, $input, self::PROBABILITIES, self::IMPACTS));
    }

    public function testClearingTheResidualRatingIsAChangeButNotClearingTheInitialOne(): void
    {
        $current = ['probability' => 'likely', 'impact' => 'high', 'residual_probability' => 'rare'];
        $changes = Rules::changes(
            $current,
            ['probability' => '', 'residual_probability' => ''],
            self::PROBABILITIES,
            self::IMPACTS
        );

        $this->assertSame(['residual_probability' => ['before' => 'rare', 'after' => '']], $changes);
    }

    public function testNoChangeWhenTheRatingIsNotInTheInput(): void
    {
        $this->assertSame([], Rules::changes(['probability' => 'rare'], ['title' => 'x'], self::PROBABILITIES, self::IMPACTS));
        $this->assertSame([], Rules::changes(['probability' => 'rare'], ['probability' => ['rare']], self::PROBABILITIES, self::IMPACTS));
    }

    public function testStepGroupsRequireAGroupForEachUsedStep(): void
    {
        $this->assertSame([4, 7], Rules::stepGroups(2, [1 => '4', 2 => 7, 3 => 9]));
        $this->assertNull(Rules::stepGroups(3, [1 => 4, 2 => 7, 3 => 0]));
        $this->assertSame([4], Rules::stepGroups(0, [1 => 4]), 'au moins une étape');
        $this->assertCount(Rules::MAX_STEPS, Rules::stepGroups(99, array_fill(1, 9, 3)) ?? []);
    }

    public function testSanitizeGroupsKeepsOrderAndRepeatedGroups(): void
    {
        $this->assertSame([5, 3, 5], Rules::sanitizeGroups([5, 'x', 0, '3', -1, 5]));
        $this->assertCount(Rules::MAX_STEPS, Rules::sanitizeGroups(range(1, 9)));
    }

    public function testNeitherTheRequesterNorAPreviousValidatorCanDecide(): void
    {
        $this->assertTrue(Rules::canDecide(10, 20, true, [30]));
        $this->assertFalse(Rules::canDecide(20, 20, true, []), 'auteur de la demande');
        $this->assertFalse(Rules::canDecide(30, 20, true, [30]), 'a déjà validé une étape');
        $this->assertFalse(Rules::canDecide(10, 20, false, []), 'hors du groupe de l\'étape');
        $this->assertFalse(Rules::canDecide(0, 20, true, []));
    }

    public function testStepsAreApprovedInOrderAndAppliedAtTheLastOne(): void
    {
        $this->assertSame(
            ['status' => Rules::STATUS_PENDING, 'step' => 2, 'apply' => false],
            Rules::afterDecision(1, 2, true)
        );
        $this->assertSame(
            ['status' => Rules::STATUS_APPROVED, 'step' => 2, 'apply' => true],
            Rules::afterDecision(2, 2, true)
        );
        $this->assertSame(
            ['status' => Rules::STATUS_REJECTED, 'step' => 1, 'apply' => false],
            Rules::afterDecision(1, 3, false)
        );
    }

    public function testARejectionNeedsAReason(): void
    {
        $this->assertTrue(Rules::isCommentValid(true, ''));
        $this->assertFalse(Rules::isCommentValid(false, '  '));
        $this->assertTrue(Rules::isCommentValid(false, 'Pas de nouvel élément'));
    }

    public function testRequestedValuesMustFitTheCurrentScale(): void
    {
        $this->assertTrue(Rules::fitsScale(['probability' => 'rare', 'residual_impact' => ''], self::PROBABILITIES, self::IMPACTS));
        $this->assertFalse(Rules::fitsScale(['impact' => 'very_high'], self::PROBABILITIES, self::IMPACTS));
        $this->assertFalse(Rules::fitsScale(['probability' => ''], self::PROBABILITIES, self::IMPACTS));
    }

    public function testSanitizeSteps(): void
    {
        $this->assertSame(1, Rules::sanitizeSteps('abc'));
        $this->assertSame(3, Rules::sanitizeSteps('3'));
        $this->assertSame(Rules::MAX_STEPS, Rules::sanitizeSteps(42));
    }
}
