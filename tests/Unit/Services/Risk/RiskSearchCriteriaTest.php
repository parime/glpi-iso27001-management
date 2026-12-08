<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\RiskSearchCriteria;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1198 : critères des listes ouvertes par les chiffres du tableau de bord des risques et du
 * rapport au comité (même définition que chaque chiffre).
 */
final class RiskSearchCriteriaTest extends TestCase
{
    public function testAnyOfLinksTheValuesWithOr(): void
    {
        self::assertSame([
            ['field' => 8, 'searchtype' => 'equals', 'value' => 'identified'],
            ['link' => 'OR', 'field' => 8, 'searchtype' => 'equals', 'value' => 'in_treatment'],
        ], RiskSearchCriteria::anyOf(8, ['identified', 'in_treatment']));
    }

    public function testIdsListsExactlyTheGivenItems(): void
    {
        self::assertSame([['criteria' => [
            ['field' => 10, 'searchtype' => 'equals', 'value' => '4'],
            ['link' => 'OR', 'field' => 10, 'searchtype' => 'equals', 'value' => '9'],
        ]]], RiskSearchCriteria::ids(10, [4, 9]));
    }

    public function testNoIdGivesAnEmptyListRatherThanTheWholeRegister(): void
    {
        self::assertSame(
            [['field' => 10, 'searchtype' => 'equals', 'value' => 0]],
            RiskSearchCriteria::ids(10, [])
        );
    }

    public function testOverdueActionsMirrorIsOverdue(): void
    {
        self::assertSame([
            ['field' => 6, 'searchtype' => 'notequals', 'value' => TreatmentPlanRules::STATUS_DONE],
            ['link' => 'AND', 'field' => 5, 'searchtype' => 'lessthan', 'value' => '2026-05-10'],
        ], RiskSearchCriteria::overdueActions(6, 5, '2026-05-10'));
        // Même règle que TreatmentPlanRules::isOverdue() : la veille compte, le jour même non.
        $today = new \DateTimeImmutable('2026-05-10');
        self::assertTrue(TreatmentPlanRules::isOverdue('2026-05-09', 'planned', $today));
        self::assertFalse(TreatmentPlanRules::isOverdue('2026-05-10', 'planned', $today));
    }

    public function testCreatedBetweenKeepsBothDaysWhole(): void
    {
        self::assertSame([
            ['field' => 121, 'searchtype' => 'morethan', 'value' => '2026-03-31 23:59:59'],
            ['link' => 'AND', 'field' => 121, 'searchtype' => 'lessthan', 'value' => '2026-07-01 00:00:00'],
        ], RiskSearchCriteria::createdBetween(121, '2026-04-01', '2026-06-30'));
    }

    public function testAllOfGroupsEachSetOfCriteriaWithAnd(): void
    {
        $open = RiskSearchCriteria::anyOf(8, ['identified', 'in_treatment']);
        $entity = [['field' => 80, 'searchtype' => 'under', 'value' => 3]];

        self::assertSame([
            ['criteria' => $open],
            ['link' => 'AND', 'criteria' => $entity],
        ], RiskSearchCriteria::allOf($open, [], $entity));
        self::assertSame([], RiskSearchCriteria::allOf());
    }

    public function testQueryReplacesTheSearchKeptInSession(): void
    {
        $criteria = [['field' => 8, 'searchtype' => 'equals', 'value' => 'identified']];
        parse_str(RiskSearchCriteria::query($criteria), $params);

        self::assertSame('reset', $params['reset']);
        self::assertSame('identified', $params['criteria'][0]['value']);
    }
}
