<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Physical;

use GlpiPlugin\Grcmanager\Services\Physical\TapaRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1509 : règles de la certification TAPA FSR d'un site (document public « FSR 2023
 * Certification Framework Document »).
 */
final class TapaRulesTest extends TestCase
{
    public function testNormalization(): void
    {
        self::assertSame('A', TapaRules::normalizeLevel(' a '));
        self::assertSame('', TapaRules::normalizeLevel('D'));
        self::assertSame('', TapaRules::normalizeLevel(['A']));
        self::assertSame(TapaRules::SCHEME_SELF, TapaRules::normalizeScheme('self_certification'));
        self::assertSame('', TapaRules::normalizeScheme('self'));
        self::assertSame('FSR 2023', TapaRules::cleanShortText("  FSR \n 2023 ", 32));
        self::assertSame('abc', TapaRules::cleanShortText('abcdef', 3));
    }

    public function testSelfCertificationOnlyLeadsToLevelC(): void
    {
        self::assertTrue(TapaRules::isAllowed(TapaRules::LEVEL_C, TapaRules::SCHEME_SELF));
        self::assertTrue(TapaRules::isAllowed('', TapaRules::SCHEME_SELF));
        self::assertFalse(TapaRules::isAllowed(TapaRules::LEVEL_A, TapaRules::SCHEME_SELF));
        self::assertFalse(TapaRules::isAllowed(TapaRules::LEVEL_B, TapaRules::SCHEME_SELF));
        foreach (TapaRules::LEVELS as $level) {
            self::assertTrue(TapaRules::isAllowed($level, TapaRules::SCHEME_SINGLE_SITE));
            self::assertTrue(TapaRules::isAllowed($level, TapaRules::SCHEME_MULTI_SITE));
        }
        self::assertSame([TapaRules::WARNING_SELF_LEVEL], TapaRules::warnings('A', TapaRules::SCHEME_SELF));
        self::assertSame([], TapaRules::warnings('A', TapaRules::SCHEME_SINGLE_SITE));
    }

    public function testExpiryIsThreeYearsLater(): void
    {
        self::assertSame('2029-03-15', TapaRules::expiryDate('2026-03-15'));
        self::assertSame('2027-02-28', TapaRules::expiryDate('2024-02-29'));
        self::assertNull(TapaRules::expiryDate(null));
        self::assertNull(TapaRules::expiryDate('2026-02-30'));
    }

    public function testMilestones(): void
    {
        $milestones = TapaRules::milestones('2026-03-15', [], '2026-12-22');

        self::assertSame(
            [TapaRules::MILESTONE_INTERIM, TapaRules::MILESTONE_INTERIM, TapaRules::MILESTONE_RECERTIFICATION,
                TapaRules::MILESTONE_EXPIRY],
            array_column($milestones, 'type')
        );
        self::assertSame(['2027-03-15', '2028-03-15', '2028-12-15', '2029-03-15'], array_column($milestones, 'date'));
        self::assertSame(
            ['2027-04-14', '2028-04-14', '2029-03-15', '2029-03-15'],
            array_column($milestones, 'deadline')
        );
        self::assertSame([1, 2, 0, 0], array_column($milestones, 'number'));
        self::assertSame(array_fill(0, 4, TapaRules::STATE_UPCOMING), array_column($milestones, 'state'));
        self::assertSame([], TapaRules::milestones(null, [], '2026-12-22'));
    }

    public function testInterimAuditDoneByACompletedAssessmentInItsPeriod(): void
    {
        // Évaluation le jour du certificat : ne compte pour aucun audit intermédiaire.
        $states = array_column(TapaRules::milestones('2026-03-15', ['2026-03-15'], '2027-05-01'), 'state');
        self::assertSame(TapaRules::STATE_OVERDUE, $states[0]);

        // Évaluation 20 jours après l'anniversaire : dans le délai de remise de 30 jours.
        $states = array_column(TapaRules::milestones('2026-03-15', ['2027-04-04'], '2027-05-01'), 'state');
        self::assertSame(TapaRules::STATE_DONE, $states[0]);
        self::assertSame(TapaRules::STATE_UPCOMING, $states[1]);

        // Une seule évaluation ne vaut pas pour deux anniversaires.
        $states = array_column(TapaRules::milestones('2026-03-15', ['2027-04-14'], '2028-04-20'), 'state');
        self::assertSame([TapaRules::STATE_DONE, TapaRules::STATE_OVERDUE], array_slice($states, 0, 2));
    }

    public function testDueSoonAndNextMilestone(): void
    {
        $milestones = TapaRules::milestones('2026-03-15', [], '2027-03-01');
        self::assertSame(TapaRules::STATE_DUE_SOON, $milestones[0]['state']);
        self::assertSame($milestones[0], TapaRules::nextMilestone($milestones));

        $done = TapaRules::milestones('2026-03-15', ['2027-03-20'], '2027-03-25');
        self::assertSame(2, TapaRules::nextMilestone($done)['number'] ?? null);
        self::assertNull(TapaRules::nextMilestone([]));
    }

    public function testScarDeadlines(): void
    {
        self::assertSame('2027-02-20', TapaRules::scarDeadline('2026-12-22'));
        // Notifiée un vendredi : dix jours ouvrés mènent au vendredi suivant le suivant.
        self::assertSame('2027-01-08', TapaRules::scarResponseDate('2026-12-25'));
        self::assertNull(TapaRules::scarResponseDate('bad'));
        self::assertNull(TapaRules::scarDeadline(null));
    }
}
