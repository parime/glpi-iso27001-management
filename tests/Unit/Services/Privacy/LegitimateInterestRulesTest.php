<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Privacy;

use GlpiPlugin\Grcmanager\Services\Privacy\LegitimateInterestRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1898 : règles de l'analyse d'intérêt légitime (RGPD, article 6.1.f).
 */
final class LegitimateInterestRulesTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function activity(): array
    {
        return [
            'id' => 1, 'status' => 'active', 'role' => 'controller', 'legal_basis' => 'legitimate_interests',
            'purpose' => 'Finalité fictive', 'data_subjects' => '["customers"]', 'sensitive_data' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function complete(): array
    {
        $answers = array_fill_keys(array_merge(...array_values(Rules::QUESTIONS)), 'Réponse fictive');

        return [
            'answers' => Rules::encodeAnswers($answers), 'conclusion' => 'valid',
            'conclusion_detail' => 'Motif fictif',
        ];
    }

    public function testAnswersKeepOnlyKnownQuestions(): void
    {
        $answers = Rules::normalizeAnswers(['interest' => " a\r\nb ", 'pirate' => 'x', 'impact' => ['x']]);
        self::assertSame("a\nb", $answers['interest']);
        self::assertSame('', $answers['impact']);
        self::assertArrayNotHasKey('pirate', $answers);
        self::assertCount(9, $answers);
        self::assertSame($answers, Rules::normalizeAnswers(Rules::encodeAnswers($answers)));
        self::assertSame(array_fill_keys(array_keys($answers), ''), Rules::normalizeAnswers('pas du JSON'));
        self::assertSame('', Rules::normalizeConclusion('pirate'));
        self::assertSame('', Rules::normalizeConclusion(['valid']));
        self::assertSame('not_valid', Rules::normalizeConclusion('not_valid'));
    }

    public function testApprovalNeedsEveryStepAndAReasonedConclusion(): void
    {
        self::assertSame(
            ['purpose', 'necessity', 'balancing', 'conclusion', 'conclusion_detail'],
            Rules::missingForApproval([])
        );
        self::assertSame([], Rules::missingForApproval(self::complete()), 'Avis du DPO recommandé, pas exigé.');
        self::assertSame(['balancing'], Rules::missingForApproval(
            ['answers' => ['objection' => ' '] + Rules::normalizeAnswers(self::complete()['answers'])]
                + self::complete()
        ));
        // Des garanties annoncées doivent être décrites ; une conclusion défavorable s'approuve aussi.
        $withSafeguards = ['conclusion' => 'valid_with_safeguards'] + self::complete();
        self::assertSame(['safeguards'], Rules::missingForApproval($withSafeguards));
        self::assertSame([], Rules::missingForApproval($withSafeguards + ['safeguards' => 'Pseudonymisation']));
        self::assertSame([], Rules::missingForApproval(['conclusion' => 'not_valid'] + self::complete()));
    }

    public function testOnlyRunningControllerProcessingOnLegitimateInterestIsConcerned(): void
    {
        self::assertTrue(Rules::isConcerned(self::activity()));
        self::assertTrue(Rules::isConcerned(['role' => 'joint_controller'] + self::activity()));
        self::assertFalse(Rules::isConcerned(['legal_basis' => 'consent'] + self::activity()));
        self::assertFalse(Rules::isConcerned(['status' => 'archived'] + self::activity()));
        self::assertFalse(Rules::isConcerned(['role' => 'processor'] + self::activity()));
        self::assertFalse(Rules::isConcerned([]));
    }

    public function testGapsFollowTheAssessmentAndTheChangesOfTheProcessing(): void
    {
        $activity = self::activity();
        self::assertSame([Rules::GAP_MISSING], Rules::gaps($activity, null));
        self::assertSame([Rules::GAP_MISSING], Rules::gaps($activity, ['status' => 'draft']));
        self::assertSame([], Rules::gaps(['legal_basis' => 'contract'] + $activity, null));

        $approved = [
            'status' => 'approved', 'conclusion' => 'valid',
            'activity_state' => (string) json_encode(Rules::activityState($activity)),
        ];
        self::assertSame([], Rules::gaps($activity, $approved));
        // Liste vide sous une autre forme, date de revue et commentaire : rien à refaire.
        $same = ['sensitive_data' => '[]', 'last_review_date' => '2026-01-01', 'comment' => 'x'] + $activity;
        self::assertSame([], Rules::gaps($same, $approved));

        $changed = ['purpose' => 'Autre finalité', 'recipients' => 'Partenaire fictif'] + $activity;
        self::assertSame(['purpose', 'recipients'], Rules::changedFields($approved['activity_state'], $changed));
        self::assertSame([Rules::GAP_OUTDATED], Rules::gaps($changed, $approved));
        self::assertSame(
            [Rules::GAP_NOT_VALID, Rules::GAP_OUTDATED],
            Rules::gaps($changed, ['conclusion' => 'not_valid'] + $approved)
        );
        self::assertSame([], Rules::changedFields('', $changed));
    }

    public function testWatchPointsComeFromTheRecord(): void
    {
        self::assertSame([], Rules::watchPoints(self::activity()));
        self::assertSame(['minors', 'employees', 'sensitive'], Rules::watchPoints([
            'data_subjects' => '["employees","minors"]', 'sensitive_data' => '["health"]',
        ]));
    }
}
