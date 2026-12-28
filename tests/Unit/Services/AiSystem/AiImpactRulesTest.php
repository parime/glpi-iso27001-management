<?php

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\AiSystem;

use GlpiPlugin\Grcmanager\Services\AiSystem\AiImpactRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1889 : règles de l'évaluation d'impact d'un système d'IA (AI Act, article 27 ; ISO/IEC 42001).
 */
final class AiImpactRulesTest extends TestCase
{
    private const HIGH = ['org_role' => 'deployer', 'risk_category' => 'high', 'status' => 'evaluation'];
    private const BOTH = [Rules::KIND_FRIA, Rules::KIND_ISO];

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function complete(string $kind, array $fields = []): array
    {
        return $fields + [
            'kind'              => $kind,
            'ground'            => $kind === Rules::KIND_FRIA ? 'public_body' : '',
            'ground_detail'     => $kind === Rules::KIND_FRIA ? 'Motif fictif' : '',
            'answers'           => array_fill_keys(array_merge(...array_values(Rules::steps($kind))), 'Réponse'),
            'conclusion'        => 'conditions',
            'conclusion_detail' => 'Motif fictif',
        ];
    }

    public function testCatalogIsConsistent(): void
    {
        $questions = array_merge(...array_values(Rules::QUESTIONS));
        self::assertSame($questions, array_unique($questions));
        self::assertSame([], array_diff(Rules::DPIA_QUESTIONS, $questions));
        self::assertSame([], array_diff(Rules::DPIA_NOT_ENOUGH, Rules::DPIA_QUESTIONS));
        // Chaque question de l'article 27 a son point, et les six points a) à f) sont couverts.
        $fria = array_merge(...array_values(Rules::steps(Rules::KIND_FRIA)));
        self::assertSame($fria, array_keys(Rules::POINTS));
        self::assertSame(['a', 'b', 'c', 'd', 'e', 'f'], array_values(array_unique(Rules::POINTS)));
        self::assertArrayHasKey(Rules::ISO_STEP, Rules::steps(Rules::KIND_ISO));
        self::assertArrayNotHasKey(Rules::ISO_STEP, Rules::steps(Rules::KIND_FRIA));
    }

    public function testMissingForApproval(): void
    {
        self::assertSame(
            ['ground', 'ground_detail', 'use', 'people', 'measures', 'conclusion', 'conclusion_detail'],
            Rules::missingForApproval(['kind' => Rules::KIND_FRIA], false)
        );
        self::assertSame(
            ['use', 'people', 'society', 'measures', 'conclusion', 'conclusion_detail'],
            Rules::missingForApproval(['kind' => Rules::KIND_ISO], false)
        );
        self::assertSame([], Rules::missingForApproval($this->complete(Rules::KIND_FRIA), false));
        self::assertSame([], Rules::missingForApproval($this->complete(Rules::KIND_ISO), false));

        // « Pas concerné » : seulement les motifs.
        $none = ['kind' => Rules::KIND_FRIA, 'ground' => Rules::GROUND_NOT_CONCERNED];
        self::assertSame(['ground_detail'], Rules::missingForApproval($none, false));
        self::assertSame([], Rules::missingForApproval($none + ['ground_detail' => 'Motif'], false));
    }

    public function testDpiaAnswersReplaceTheTextExceptForHarms(): void
    {
        $answers = $this->complete(Rules::KIND_FRIA)['answers'];
        $covered = $this->complete(Rules::KIND_FRIA, [
            'answers' => ['groups' => '', 'response' => ''] + $answers, 'dpia_answers' => '["groups","response"]',
        ]);
        self::assertSame([], Rules::missingForApproval($covered, true));
        // AIPD pas approuvée, ou illisible : même refus.
        self::assertSame(['dpia'], Rules::missingForApproval($covered, false));

        $harms = $this->complete(Rules::KIND_FRIA, [
            'answers' => ['harms' => ''] + $answers, 'dpia_answers' => ['harms'],
        ]);
        self::assertSame(['people'], Rules::missingForApproval($harms, true));
        // Une question que l'AIPD ne traite pas ne peut pas y renvoyer.
        self::assertSame([], Rules::choices(['governance', 'x', ['y']], Rules::DPIA_QUESTIONS));
    }

    public function testExpectedKindsAndGaps(): void
    {
        self::assertSame(self::BOTH, Rules::expectedKinds(self::HIGH, self::BOTH));
        self::assertSame(
            [Rules::KIND_ISO],
            Rules::expectedKinds(['org_role' => 'provider'] + self::HIGH, self::BOTH)
        );
        self::assertSame([], Rules::expectedKinds(['risk_category' => 'minimal'] + self::HIGH, self::BOTH));
        self::assertSame([], Rules::expectedKinds(['status' => 'refused'] + self::HIGH, self::BOTH));
        self::assertSame([], Rules::expectedKinds(self::HIGH, []));

        self::assertSame([Rules::GAP_FRIA_MISSING, Rules::GAP_ISO_MISSING], Rules::gaps(self::HIGH, [], self::BOTH));
        $approved = [
            'kind' => Rules::KIND_FRIA, 'status' => 'approved', 'ground' => 'public_body', 'conclusion' => 'acceptable',
            'system_state' => (string) json_encode(Rules::systemState(self::HIGH)),
        ];
        $kinds = [Rules::KIND_FRIA];
        self::assertSame([], Rules::gaps(self::HIGH, [Rules::KIND_FRIA => $approved], $kinds));
        self::assertSame(
            [Rules::GAP_FRIA_MISSING],
            Rules::gaps(self::HIGH, [Rules::KIND_FRIA => ['status' => 'draft'] + $approved], $kinds)
        );
        self::assertSame(
            [Rules::GAP_NOT_ACCEPTABLE],
            Rules::gaps(self::HIGH, [Rules::KIND_FRIA => ['conclusion' => 'not_acceptable'] + $approved], $kinds)
        );
        // Une revue ne remet pas l'évaluation en cause, un autre usage si.
        self::assertSame([], Rules::gaps(
            self::HIGH + ['last_review_date' => '2030-01-01'],
            [Rules::KIND_FRIA => $approved],
            $kinds
        ));
        $changed = self::HIGH + ['purpose' => 'Autre usage'];
        self::assertSame([Rules::GAP_OUTDATED], Rules::gaps($changed, [Rules::KIND_FRIA => $approved], $kinds));
        self::assertSame(['purpose'], Rules::changedFields($approved['system_state'], $changed));
    }

    public function testArticleHintNeverDecides(): void
    {
        self::assertSame(Rules::HINT_LIKELY, Rules::articleHint(self::HIGH));
        self::assertSame(Rules::HINT_UNCLASSIFIED, Rules::articleHint(['risk_category' => ''] + self::HIGH));
        self::assertSame(Rules::HINT_NOT_REQUIRED, Rules::articleHint(['risk_category' => 'limited'] + self::HIGH));
        self::assertSame(Rules::HINT_NOT_REQUIRED, Rules::articleHint(['org_role' => 'provider'] + self::HIGH));
    }

    public function testNotification(): void
    {
        $approved = $this->complete(Rules::KIND_FRIA, ['status' => 'approved']);
        self::assertTrue(Rules::isNotifiable($approved));
        self::assertFalse(Rules::isNotifiable(['status' => 'draft'] + $approved));
        self::assertFalse(Rules::isNotifiable(['ground' => 'voluntary'] + $approved));
        self::assertFalse(Rules::isNotifiable(['ground' => Rules::GROUND_NOT_CONCERNED] + $approved));
        self::assertFalse(Rules::isNotifiable($this->complete(Rules::KIND_ISO, ['status' => 'approved'])));

        self::assertSame('2030-01-02', Rules::notificationDate('2030-01-02', '2030-01-02'));
        self::assertNull(Rules::notificationDate('2030-01-03', '2030-01-02'));
        self::assertNull(Rules::notificationDate('2030-02-31', '2030-03-02'));
        self::assertNull(Rules::notificationDate(['x'], '2030-01-02'));
    }

    public function testProposedAnswersKeepTheOtherAssessmentFirst(): void
    {
        $system = ['purpose' => 'Trier des demandes', 'user_services' => 'Guichet', 'human_oversight' => 'Un agent'];
        $answers = Rules::proposedAnswers($system, null);
        self::assertSame("Trier des demandes\nGuichet", $answers['process']);
        self::assertSame('Un agent', $answers['oversight']);
        self::assertSame('', $answers['harms']);

        $answers = Rules::proposedAnswers($system, ['answers' => '{"process":"Déjà dit","harms":"Refus"}']);
        self::assertSame('Déjà dit', $answers['process']);
        self::assertSame('Refus', $answers['harms']);
        self::assertSame('Un agent', $answers['oversight']);
    }

    public function testUnknownValuesAreDropped(): void
    {
        self::assertSame(Rules::KIND_FRIA, Rules::sanitizeKind(['x']));
        self::assertSame(Rules::KIND_ISO, Rules::sanitizeKind('iso42001'));
        self::assertSame('', Rules::choice('bogus', Rules::GROUNDS));
        self::assertSame(['dignity', 'remedy'], Rules::choices(
            '["remedy","dignity","dignity","x"]',
            array_keys(Rules::RIGHTS)
        ));
        self::assertSame('', Rules::answers(['process' => ['x']])['process']);
    }
}
