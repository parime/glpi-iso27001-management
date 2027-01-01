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

namespace GlpiPlugin\Grcmanager\Tests\Unit;

use GlpiPlugin\Grcmanager\Services\Capa\EffectivenessRules as Rules;
use GlpiPlugin\Grcmanager\Services\Capa\GapStockRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #2060 : règles des actions d'une non-conformité et de la vérification de leur efficacité.
 */
final class EffectivenessRulesTest extends TestCase
{
    private const OWNER = 7;
    private const ACTOR = 8;
    private const REVIEWER = 9;

    /** @return array<string, mixed> */
    private static function action(int $owner = self::ACTOR, string $status = 'done'): array
    {
        return ['users_id' => $owner, 'action_status' => $status];
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function review(array $override = []): array
    {
        return $override + [
            'result' => 'effective', 'users_id_reviewer' => self::REVIEWER, 'users_id_recorder' => self::REVIEWER,
            'comment' => 'Aucun nouveau cas fictif.', 'is_superseded' => 0,
        ];
    }

    public function testUnknownValuesFallBackToTheCorrectiveActionAndAPlannedStatus(): void
    {
        $this->assertSame('preventive', Rules::normalizeType('preventive'));
        $this->assertSame('corrective', Rules::normalizeType('bogus'));
        $this->assertSame('corrective', Rules::normalizeType(['correction']));
        $this->assertSame('done', Rules::statusFrom('verified'));
        $this->assertSame('done', Rules::statusFrom('closed'));
        $this->assertSame('in_progress', Rules::statusFrom('in_progress'));
        $this->assertSame('planned', Rules::statusFrom('open'));
    }

    public function testAnActionWithoutOwnerBelongsToTheOwnerOfTheFinding(): void
    {
        $this->assertSame([self::OWNER], Rules::owners([], self::OWNER));
        $this->assertSame([], Rules::owners([], 0));
        $this->assertSame([self::ACTOR], Rules::owners([self::action(), self::action()], self::OWNER));
        $this->assertSame([self::ACTOR, self::OWNER], Rules::owners([self::action(), self::action(0)], self::OWNER));
    }

    /** @return iterable<string, array{array<string, mixed>, list<array<string, mixed>>, bool, ?string}> */
    public static function reviews(): iterable
    {
        $open = self::action(self::ACTOR, 'in_progress');
        yield 'complete' => [self::review(), [self::action()], true, null];
        yield 'no result' => [self::review(['result' => '']), [self::action()], true, 'result'];
        yield 'unknown result' => [self::review(['result' => 'maybe']), [self::action()], true, 'result'];
        yield 'no reviewer' => [self::review(['users_id_reviewer' => 0]), [self::action()], true, 'reviewer'];
        yield 'no comment' => [self::review(['comment' => "  \n"]), [self::action()], true, 'comment'];
        yield 'effective, action open' => [self::review(), [self::action(), $open], true, 'unfinished'];
        yield 'ineffective, action open' => [self::review(['result' => 'ineffective']), [$open], true, null];
        $own = self::review(['users_id_reviewer' => self::ACTOR]);
        yield 'owner reviews' => [$own, [self::action()], true, 'own_action'];
        yield 'owner reviews, rule off' => [$own, [self::action()], false, null];
        $recorded = self::review(['users_id_recorder' => self::ACTOR]);
        yield 'owner records for someone else' => [$recorded, [self::action()], true, 'own_action'];
        yield 'one owner among several' => [$own, [self::action(3), self::action()], true, 'own_action'];
    }

    /**
     * @param array<string, mixed>       $review
     * @param list<array<string, mixed>> $actions
     */
    #[DataProvider('reviews')]
    public function testAReviewIsRefusedForOneClearReason(
        array $review,
        array $actions,
        bool $separated,
        ?string $expected
    ): void {
        $this->assertSame($expected, Rules::refusal($review, $actions, self::OWNER, $separated));
    }

    public function testVerifiedNeedsALastEffectiveReviewMadeSinceTheReopening(): void
    {
        $actions = [self::action()];
        $check = static fn (array $reviews, array $list = [], bool $separated = true): ?string =>
            Rules::verifiedRefusal($reviews, $list ?: $actions, self::OWNER, $separated);
        $this->assertSame('missing', $check([]));
        $this->assertNull($check([self::review(), self::review(['result' => 'ineffective'])]));
        $this->assertSame('missing', $check([self::review(['result' => 'ineffective']), self::review()]));
        $this->assertSame('missing', $check([self::review(['is_superseded' => 1])]));
        $this->assertSame('unfinished', $check([self::review()], [self::action(self::ACTOR, 'planned')]));
        $own = self::review(['users_id_reviewer' => self::ACTOR]);
        $this->assertSame('own_action', $check([$own]));
        $this->assertNull($check([$own], [], false));
    }

    public function testAnActionRepeatsItsFindingOnlyWithTheSameOwnerAndDate(): void
    {
        $finding = ['users_id' => self::OWNER, 'due_date' => '2031-05-01'];
        $action = ['source_field' => 'corrective_action'] + $finding;
        $this->assertTrue(Rules::repeatsFinding($action, $finding));
        $this->assertFalse(Rules::repeatsFinding(['source_field' => ''] + $action, $finding));
        $this->assertFalse(Rules::repeatsFinding(['users_id' => self::ACTOR] + $action, $finding));
        $this->assertFalse(Rules::repeatsFinding(['due_date' => null] + $action, $finding));
    }

    public function testTheGapReportCountsTheIneffectiveChecksOfThePeriod(): void
    {
        $row = [
            'kind' => 'nonconformity', 'severity' => '', 'origin' => 'other', 'entities_id' => 0, 'users_id' => 0,
            'created' => '2030-01-10', 'due' => null, 'closed' => null, 'verified' => false,
            'ineffective' => ['2030-12-31', '2031-02-01', '2031-02-28', '2031-03-02'],
        ];
        $summary = GapStockRules::summarize([$row], '2031-01', '2031-02', '2031-06-01');
        $this->assertSame(2, $summary['ineffective']);
        unset($row['ineffective']);
        $this->assertSame(0, GapStockRules::summarize([$row], '2031-01', '2031-02', '2031-06-01')['ineffective']);
    }
}
