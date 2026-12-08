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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Questionnaire;

use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #544 : bibliothèque des réponses aux questionnaires des clients : états, versions,
 * validation, revue, état des preuves et réponses proposées par mots-clés (données fictives).
 */
final class AnswerLibraryRulesTest extends TestCase
{
    private const NOW = '2099-06-30 10:00:00';
    private const TODAY = '2099-06-30';

    public function testStatusAndKeywordsAreCleaned(): void
    {
        $this->assertSame(Rules::STATUS_VALIDATED, Rules::sanitizeStatus('validated'));
        $this->assertSame(Rules::STATUS_DRAFT, Rules::sanitizeStatus('approved'));
        $this->assertSame(Rules::STATUS_DRAFT, Rules::sanitizeStatus(['validated']));
        $this->assertSame(
            'encryption, at rest, AES',
            Rules::normalizeKeywords(" encryption ;at   rest\nAES, Encryption,, ")
        );
        $this->assertSame('', Rules::normalizeKeywords(null));
    }

    public function testTextChangeIgnoresSpacesAndLineEndings(): void
    {
        $this->assertFalse(Rules::textChanged("Yes.\r\nAES-256 ", "Yes.\nAES-256"));
        $this->assertTrue(Rules::textChanged('Yes.', 'Yes, AES-256.'));
    }

    public function testNewTextCreatesAVersionAndAskForANewValidation(): void
    {
        $current = [
            'answer' => 'Old text', 'status' => Rules::STATUS_VALIDATED, 'version' => 3,
            'users_id_validator' => 7, 'date_validation' => '2099-01-01 08:00:00',
        ];
        $input = ['answer' => 'New text', 'status' => Rules::STATUS_VALIDATED];
        $result = Rules::applyUpdate($current, $input, 9, self::NOW);
        $this->assertTrue($result['archive']);
        $this->assertTrue($result['revalidate']);
        $this->assertSame(4, $result['input']['version']);
        $this->assertSame(Rules::STATUS_DRAFT, $result['input']['status']);
        $this->assertSame(0, $result['input']['users_id_validator']);
        $this->assertNull($result['input']['date_validation']);
    }

    public function testSameTextKeepsTheVersionAndTheValidation(): void
    {
        $current = ['answer' => 'Same', 'status' => Rules::STATUS_VALIDATED, 'version' => 2];
        $input = ['answer' => ' Same ', 'status' => Rules::STATUS_VALIDATED];
        $result = Rules::applyUpdate($current, $input, 9, self::NOW);
        $this->assertFalse($result['archive']);
        $this->assertFalse($result['revalidate']);
        $this->assertArrayNotHasKey('version', $result['input']);
        $this->assertArrayNotHasKey('users_id_validator', $result['input']);
    }

    public function testValidationRecordsThePersonTheDateAndTheNextReview(): void
    {
        $current = ['answer' => 'Draft text', 'status' => Rules::STATUS_DRAFT, 'version' => 1];
        $result = Rules::applyUpdate($current, ['status' => Rules::STATUS_VALIDATED], 9, self::NOW);
        $this->assertSame(9, $result['input']['users_id_validator']);
        $this->assertSame(self::NOW, $result['input']['date_validation']);
        $this->assertSame('2100-06-30', $result['input']['review_date']);

        // Nouveau texte et validation dans le même envoi, depuis un brouillon : validé par cette personne.
        $input = ['answer' => 'Final', 'status' => Rules::STATUS_VALIDATED];
        $result = Rules::applyUpdate($current, $input, 9, self::NOW);
        $this->assertSame(2, $result['input']['version']);
        $this->assertSame(Rules::STATUS_VALIDATED, $result['input']['status']);
        $this->assertSame(9, $result['input']['users_id_validator']);

        // Une date de revue choisie est gardée.
        $kept = Rules::validation(['review_date' => '2099-09-01'], 9, self::NOW);
        $this->assertSame('2099-09-01', $kept['review_date']);

        // Retirée : la validation est effacée.
        $retired = Rules::applyUpdate(
            ['answer' => 'x', 'status' => Rules::STATUS_VALIDATED, 'version' => 1],
            ['status' => Rules::STATUS_RETIRED],
            9,
            self::NOW
        );
        $this->assertSame(0, $retired['input']['users_id_validator']);
    }

    public function testOnlyValidatedAnswersExpectAReview(): void
    {
        $this->assertSame(
            ApprovedApplicationRules::REVIEW_NONE,
            Rules::reviewState(Rules::STATUS_DRAFT, '2000-01-01', self::TODAY)
        );
        $this->assertSame(
            ApprovedApplicationRules::REVIEW_OVERDUE,
            Rules::reviewState(Rules::STATUS_VALIDATED, '2099-06-01', self::TODAY)
        );
        $this->assertSame(
            ApprovedApplicationRules::REVIEW_SOON,
            Rules::reviewState(Rules::STATUS_VALIDATED, '2099-07-10', self::TODAY)
        );
        $this->assertSame(
            ApprovedApplicationRules::REVIEW_OK,
            Rules::reviewState(Rules::STATUS_VALIDATED, '2100-01-01', self::TODAY)
        );
    }

    public function testTheWorstEvidenceWins(): void
    {
        $this->assertSame(EvidenceValidity::STATUS_NONE, Rules::evidenceState([], self::TODAY));
        $this->assertSame(EvidenceValidity::STATUS_NONE, Rules::evidenceState([null], self::TODAY));
        $this->assertSame(EvidenceValidity::STATUS_VALID, Rules::evidenceState([null, '2100-01-01'], self::TODAY));
        $this->assertSame(
            EvidenceValidity::STATUS_EXPIRING,
            Rules::evidenceState(['2100-01-01', '2099-07-15'], self::TODAY)
        );
        $this->assertSame(
            EvidenceValidity::STATUS_EXPIRED,
            Rules::evidenceState(['2099-07-15', '2099-06-29', '2100-01-01'], self::TODAY)
        );
    }

    public function testTokensIgnoreCaseAccentsStopWordsAndPlurals(): void
    {
        $this->assertSame(['donnee', 'client', 'chiffree', 'repo'], Rules::tokens(
            'Les données des clients sont-elles chiffrées au repos ?'
        ));
        $this->assertSame(['backup', 'tested'], Rules::tokens('How are your backups tested?'));
    }

    public function testSuggestionsPreferKeywordsAndIgnoreDraftAnswers(): void
    {
        $answers = [
            ['id' => 1, 'status' => Rules::STATUS_VALIDATED, 'name' => 'Backups',
                'question' => 'How are backups tested?', 'answer' => 'Restore tests every month.',
                'keywords' => 'backup'],
            ['id' => 2, 'status' => Rules::STATUS_VALIDATED, 'name' => 'Encryption at rest',
                'question' => '', 'answer' => 'AES-256 for databases and backups.',
                'keywords' => 'encryption, at rest'],
            ['id' => 3, 'status' => Rules::STATUS_DRAFT, 'name' => 'Encryption in transit',
                'question' => '', 'answer' => 'TLS 1.3.', 'keywords' => 'encryption'],
            ['id' => 4, 'status' => Rules::STATUS_VALIDATED, 'name' => 'Physical security',
                'question' => '', 'answer' => 'Badges.', 'keywords' => 'badge'],
        ];
        $suggested = Rules::suggest('Is customer data encryption applied at rest?', $answers);
        $this->assertSame([2], array_column($suggested, 'id'), 'Brouillon et réponse sans mot commun écartés.');

        $suggested = Rules::suggest('Describe how your backups are tested and how encryption is used.', $answers);
        $this->assertSame([1, 2], array_column($suggested, 'id'), 'La meilleure d\'abord.');
        $this->assertGreaterThan($suggested[1]['score'], $suggested[0]['score']);

        $this->assertSame([], Rules::suggest('', $answers));
        $this->assertCount(1, Rules::suggest('backups encryption at rest', $answers, 1));
    }

    /**
     * Issue #1149 : l'écran des réponses découpe la bibliothèque une fois (index()) au lieu de le
     * faire pour chaque question ; les propositions et les points restent les mêmes.
     */
    public function testIndexedSuggestionsMatchTheDirectComputation(): void
    {
        $answers = [
            ['id' => 7, 'status' => Rules::STATUS_VALIDATED, 'name' => 'Backups and restores',
                'question' => 'Are backups tested?', 'answer' => 'Restore tests every month, encrypted copies.',
                'keywords' => 'backup, restore test, 2FA'],
            ['id' => 3, 'status' => Rules::STATUS_VALIDATED, 'name' => 'Encryption at rest',
                'question' => '', 'answer' => 'AES-256 for databases and backups.',
                'keywords' => 'encryption, at rest, , 123'],
            ['id' => 5, 'status' => Rules::STATUS_RETIRED, 'name' => 'Old backups',
                'question' => '', 'answer' => 'Tapes.', 'keywords' => 'backup'],
            ['id' => 9, 'status' => Rules::STATUS_VALIDATED, 'name' => 'Access reviews',
                'question' => 'How often are accesses reviewed?', 'answer' => 'Quarterly reviews, 123 accounts.',
                'keywords' => ''],
        ];
        $questions = [
            'Are backups tested with a restore test?',
            'Is encryption applied at rest on databases (123)?',
            'How often are privileged accesses reviewed?',
            'Unrelated question about the weather',
            '',
        ];
        $index = Rules::index($answers);
        $this->assertSame([7, 3, 9], array_column($index, 'id'), 'Réponses retirées hors index.');
        foreach ($questions as $question) {
            $tokens = Rules::tokens($question);
            foreach ($answers as $answer) {
                $this->assertSame(
                    self::directScore($tokens, $answer),
                    Rules::scoreIndexed($tokens, Rules::indexAnswer($answer)),
                    $question . ' / ' . $answer['id']
                );
            }
            $this->assertSame(Rules::suggest($question, $answers), Rules::suggestIndexed($question, $index), $question);
            $this->assertSame(Rules::suggest($question, $answers, 1), Rules::suggestIndexed($question, $index, 1));
        }
        $this->assertNotSame([], Rules::suggestIndexed($questions[0], $index));
        $this->assertSame(7, Rules::suggestIndexed($questions[0], $index)[0]['id']);
    }

    /**
     * Calcul d'origine, sans index (texte de la réponse redécoupé à chaque appel) : référence du test.
     *
     * @param list<string>         $questionTokens
     * @param array<string, mixed> $answer
     */
    private static function directScore(array $questionTokens, array $answer): int
    {
        if ($questionTokens === []) {
            return 0;
        }
        $inQuestion = array_flip($questionTokens);
        $score = 0;
        foreach (preg_split('/\s*,\s*/u', (string) ($answer['keywords'] ?? '')) ?: [] as $keyword) {
            $words = Rules::tokens($keyword);
            if ($words !== [] && array_diff($words, $questionTokens) === []) {
                $score += Rules::KEYWORD_POINTS;
            }
        }
        $title = Rules::tokens(((string) ($answer['name'] ?? '')) . ' ' . ((string) ($answer['question'] ?? '')));
        $score += Rules::TITLE_POINTS * count(array_intersect_key(array_flip($title), $inQuestion));
        $text = Rules::tokens((string) ($answer['answer'] ?? ''));

        return $score + min(Rules::TEXT_POINTS_MAX, count(array_intersect_key(array_flip($text), $inQuestion)));
    }
}
