<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Risk\ErmRiskSummary;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1198 : chiffres des risques d'entreprise (plugin ERM) du rapport au comité.
 */
final class ErmRiskSummaryTest extends TestCase
{
    private const TODAY = '2026-11-15';

    private const BOUNDS = ['start' => '2026-10-01', 'end' => '2026-12-31'];

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function risk(int $id, array $fields): array
    {
        return $fields + [
            'id' => $id, 'code' => 'ERM-' . $id, 'name' => 'Risque fictif ' . $id, 'status' => 'identified',
            'residual_level' => 'low', 'residual_score' => 2, 'review_date' => null,
            'acceptance_valid_until' => null, 'date_creation' => '2025-01-10 09:00:00',
        ];
    }

    public function testEmpty(): void
    {
        $summary = ErmRiskSummary::summarize([], self::TODAY, self::BOUNDS);

        self::assertSame(0, $summary['open']);
        self::assertSame(
            ['low' => 0, 'medium' => 0, 'high' => 0, 'critical' => 0, 'not_assessed' => 0],
            $summary['by_level']
        );
        self::assertSame([], $summary['top']);
    }

    public function testCountsOpenAcceptedAndClosed(): void
    {
        $summary = ErmRiskSummary::summarize([
            self::risk(1, ['status' => 'identified', 'residual_level' => 'critical', 'residual_score' => 20]),
            self::risk(2, ['status' => 'assessed', 'residual_level' => 'high', 'residual_score' => 12]),
            self::risk(3, ['status' => 'in_treatment', 'residual_level' => '', 'residual_score' => 0]),
            self::risk(4, ['status' => 'accepted', 'acceptance_valid_until' => '2026-11-14']),
            self::risk(5, ['status' => 'accepted', 'acceptance_valid_until' => '2026-11-15']),
            self::risk(6, ['status' => 'accepted', 'acceptance_valid_until' => null]),
            self::risk(7, ['status' => 'closed', 'residual_level' => 'critical', 'residual_score' => 25]),
        ], self::TODAY, self::BOUNDS);

        self::assertSame(3, $summary['open']);
        self::assertSame(
            ['low' => 0, 'medium' => 0, 'high' => 1, 'critical' => 1, 'not_assessed' => 1],
            $summary['by_level']
        );
        self::assertSame(3, $summary['accepted']);
        // Échue la veille seulement : une acceptation valable jusqu'à aujourd'hui court encore.
        self::assertSame(1, $summary['acceptance_expired']);
    }

    public function testReviewOverdueOnlyForOpenRisks(): void
    {
        $summary = ErmRiskSummary::summarize([
            self::risk(1, ['review_date' => '2026-11-01']),
            self::risk(2, ['review_date' => '2026-11-15']),
            self::risk(3, ['review_date' => null]),
            self::risk(4, ['status' => 'closed', 'review_date' => '2026-01-01']),
        ], self::TODAY, self::BOUNDS);

        self::assertSame(1, $summary['review_overdue']);
    }

    public function testIdentifiedDuringTheQuarterWhateverTheStatus(): void
    {
        $summary = ErmRiskSummary::summarize([
            self::risk(1, ['date_creation' => '2026-10-01 00:00:00']),
            self::risk(2, ['date_creation' => '2026-12-31 23:59:59', 'status' => 'closed']),
            self::risk(3, ['date_creation' => '2026-09-30 23:59:59']),
            self::risk(4, ['date_creation' => null]),
        ], self::TODAY, self::BOUNDS);

        self::assertSame(2, $summary['identified']);
        self::assertSame(0, ErmRiskSummary::summarize([self::risk(1, [])], self::TODAY, null)['identified']);
    }

    public function testTopOpenRisksByResidualScore(): void
    {
        $rows = [self::risk(99, ['status' => 'closed', 'residual_score' => 25])];
        foreach ([3, 20, 12, 8, 16, 1, 9] as $i => $score) {
            $rows[] = self::risk($i + 1, ['residual_score' => $score, 'residual_level' => 'medium']);
        }
        $rows[] = self::risk(50, ['residual_score' => 16, 'residual_level' => 'nonsense', 'name' => 'A']);

        $top = ErmRiskSummary::summarize($rows, self::TODAY, self::BOUNDS)['top'];

        self::assertCount(ErmRiskSummary::TOP, $top);
        self::assertSame([20, 16, 16, 12, 9], array_column($top, 'score'));
        // À score égal, ordre du nom ; un niveau inconnu est traité comme non évalué.
        self::assertSame(50, $top[1]['id']);
        self::assertSame(ErmRiskSummary::NOT_ASSESSED, $top[1]['level']);
        self::assertSame(['id', 'code', 'name', 'level', 'score'], array_keys($top[0]));
    }
}
