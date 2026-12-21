<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\SecureDevelopment;

use GlpiPlugin\Grcmanager\Services\SecureDevelopment\ThreatModelRules as R;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1688 : analyse des menaces (STRIDE) d'une application.
 */
final class ThreatModelRulesTest extends TestCase
{
    public function testTheGridHasTheSixStrideCategoriesInOrder(): void
    {
        self::assertSame(
            ['spoofing', 'tampering', 'repudiation', 'information_disclosure', 'denial_of_service',
                'elevation_of_privilege'],
            R::CATEGORIES
        );
        self::assertStringStartsWith('https://learn.microsoft.com/', R::SOURCE_URL);
    }

    public function testSanitizersKeepOnlyKnownValues(): void
    {
        self::assertSame(R::TAMPERING, R::sanitizeCategory('tampering'));
        self::assertSame('', R::sanitizeCategory('<script>'));
        self::assertSame('', R::sanitizeCategory(['tampering']));
        self::assertSame(R::STATUS_ACCEPTED, R::sanitizeStatus('accepted'));
        self::assertSame(R::STATUS_OPEN, R::sanitizeStatus('closed'));
        self::assertSame(R::STATUS_OPEN, R::sanitizeStatus(null));
        self::assertSame('API', R::sanitizeComponent('  API  '));
        self::assertSame(R::COMPONENT_MAX, mb_strlen(R::sanitizeComponent(str_repeat('é', 300))));
        self::assertSame('', R::sanitizeText(['x']));
    }

    public function testAThreatNeedsComponentCategoryDescriptionAndAMeasureOnceInPlace(): void
    {
        $threat = [
            'component' => 'Login page', 'category' => R::SPOOFING, 'description' => 'Stolen password',
            'mitigation' => '', 'status' => R::STATUS_OPEN,
        ];
        self::assertNull(R::invalidField($threat));
        self::assertSame('component', R::invalidField(['component' => ''] + $threat));
        self::assertSame('category', R::invalidField(['category' => ''] + $threat));
        self::assertSame('description', R::invalidField(['description' => ''] + $threat));
        self::assertSame('mitigation', R::invalidField(['status' => R::STATUS_MITIGATED] + $threat));
        self::assertNull(R::invalidField(['status' => R::STATUS_MITIGATED, 'mitigation' => 'MFA'] + $threat));
        self::assertNull(R::invalidField(['status' => R::STATUS_ACCEPTED] + $threat));
    }

    public function testTheAnalysisIsReviewedEveryTwelveMonths(): void
    {
        self::assertSame(R::REVIEW_NEVER, R::reviewState(null, '2026-12-21 10:00:00'));
        self::assertSame(R::REVIEW_NEVER, R::reviewState('', '2026-12-21'));
        self::assertSame('2026-12-21', R::nextReview('2025-12-21 09:00:00'));
        self::assertSame(R::REVIEW_OK, R::reviewState('2025-12-21 09:00:00', '2026-12-21 10:00:00'));
        self::assertSame(R::REVIEW_DUE, R::reviewState('2025-12-20 09:00:00', '2026-12-21 10:00:00'));
        self::assertSame(R::REVIEW_OK, R::reviewState('2026-06-01', '2026-12-21'));
    }

    public function testTheSummaryCountsOpenThreatsAndUncoveredCategories(): void
    {
        $summary = R::summary([
            ['category' => R::SPOOFING, 'status' => R::STATUS_OPEN],
            ['category' => R::SPOOFING, 'status' => R::STATUS_MITIGATED],
            ['category' => R::TAMPERING, 'status' => R::STATUS_PLANNED],
            ['category' => R::DENIAL_OF_SERVICE, 'status' => R::STATUS_ACCEPTED],
        ]);

        self::assertSame(4, $summary['total']);
        self::assertSame(2, $summary['open']);
        self::assertSame(2, $summary['by_category'][R::SPOOFING]);
        self::assertSame(1, $summary['by_status'][R::STATUS_ACCEPTED]);
        self::assertSame(
            [R::REPUDIATION, R::INFORMATION_DISCLOSURE, R::ELEVATION_OF_PRIVILEGE],
            $summary['uncovered']
        );
    }

    public function testIndicatorsCountAnalysedAndReviewedApplications(): void
    {
        $now = '2026-12-21 10:00:00';
        $indicators = R::indicators([
            ['threats' => 3, 'open' => 1, 'last_review' => '2026-11-02 08:00:00'],
            ['threats' => 2, 'open' => 2, 'last_review' => '2024-01-10 08:00:00'],
            ['threats' => 1, 'open' => 0, 'last_review' => null],
            ['threats' => 0, 'open' => 0, 'last_review' => '2026-11-02 08:00:00'],
        ], $now);

        self::assertSame(
            ['applications' => 4, 'analysed' => 3, 'reviewed' => 1, 'open_threats' => 3],
            $indicators
        );
    }
}
