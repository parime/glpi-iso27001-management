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

namespace GlpiPlugin\Grcmanager\Services\Questionnaire;

use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;

/**
 * Issue #544 : règles pures (sans GLPI) de la bibliothèque de réponses aux questionnaires des
 * clients : états, versions, revue, état des preuves et réponses proposées par mots-clés.
 *
 * Versions : modifier le texte d'une réponse crée la version suivante (l'ancien texte est
 * archivé). Une réponse validée dont le texte change repasse en brouillon : elle doit être validée
 * de nouveau. La validation note la personne, la date et, à défaut, la prochaine revue (dans
 * DEFAULT_REVIEW_MONTHS mois).
 *
 * Propositions : seules les réponses validées sont proposées. Un mot-clé (ou une expression) dont
 * tous les mots figurent dans la question rapporte KEYWORD_POINTS ; chaque mot commun avec le sujet
 * ou la question type rapporte TITLE_POINTS ; chaque mot commun avec le texte de la réponse, 1 point.
 *
 * @phpstan-type AnswerIndex array{
 *     id: int, keywords: list<list<string>>, title: array<string, int>, text: array<string, int>
 * }
 */
final class AnswerLibraryRules
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_VALIDATED = 'validated';
    public const STATUS_RETIRED = 'retired';
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_VALIDATED, self::STATUS_RETIRED];

    public const DEFAULT_REVIEW_MONTHS = 12;

    public const MAX_ANSWER_LENGTH = 20000;
    public const MAX_TEXT_LENGTH = WeightedQuestionnaire::MAX_TEXT_LENGTH;
    public const MAX_NAME_LENGTH = WeightedQuestionnaire::MAX_NAME_LENGTH;

    public const KEYWORD_POINTS = 5;
    public const TITLE_POINTS = 2;
    public const TEXT_POINTS_MAX = 4;
    public const MIN_SCORE = 3;
    public const MAX_SUGGESTIONS = 3;

    /** Mots vides (français, anglais) ignorés par la recherche, sans accent. */
    private const STOPWORDS = [
        'the', 'and', 'for', 'are', 'you', 'your', 'does', 'did', 'has', 'have', 'with', 'what', 'which', 'how',
        'who', 'when', 'where', 'this', 'that', 'these', 'those', 'from', 'into', 'any', 'all', 'can', 'not',
        'there', 'their', 'our', 'its', 'please', 'describe', 'provide', 'company', 'organisation',
        'organization', 'les', 'des', 'une', 'est', 'sont', 'pour', 'par', 'sur', 'dans', 'avec', 'vous',
        'votre', 'vos', 'nous', 'notre', 'nos', 'que', 'qui', 'quoi', 'quel', 'quelle', 'quels', 'quelles',
        'comment', 'ces', 'cet', 'cette', 'aux', 'pas', 'ont', 'avez', 'etes', 'tous', 'toutes', 'leur',
        'leurs', 'merci', 'decrire', 'decrivez', 'indiquer', 'indiquez', 'precisez', 'societe', 'entreprise',
        'existe', 'elle', 'ils', 'elles', 'son', 'ses', 'oui', 'non', 'yes',
    ];

    /** Texte libre nettoyé (caractères de contrôle retirés), tronqué. */
    public static function cleanText(mixed $text, int $max = self::MAX_TEXT_LENGTH): string
    {
        return WeightedQuestionnaire::cleanText($text, $max);
    }

    public static function sanitizeStatus(mixed $status): string
    {
        return is_string($status) && in_array($status, self::STATUSES, true) ? $status : self::STATUS_DRAFT;
    }

    /**
     * Mots-clés séparés par virgule, point-virgule ou retour à la ligne : nettoyés, sans doublon,
     * rendus séparés par « , ».
     */
    public static function normalizeKeywords(mixed $keywords): string
    {
        $text = WeightedQuestionnaire::cleanText($keywords, self::MAX_TEXT_LENGTH);
        $seen = [];
        foreach (preg_split('/[,;\n\r]+/u', $text) ?: [] as $keyword) {
            $keyword = trim((string) preg_replace('/\s+/u', ' ', $keyword));
            if ($keyword !== '') {
                $seen[mb_strtolower($keyword)] ??= $keyword;
            }
        }

        return implode(', ', array_values($seen));
    }

    /** Le texte de la réponse a-t-il changé (blancs de début et de fin, fins de ligne ignorés) ? */
    public static function textChanged(?string $old, ?string $new): bool
    {
        $clean = static fn (?string $text): string => trim(str_replace("\r\n", "\n", (string) $text));

        return $clean($old) !== $clean($new);
    }

    /**
     * Effets d'une modification sur la version et la validation.
     *
     * @param array<string, mixed> $current champs actuels de la réponse
     * @param array<string, mixed> $input    champs envoyés (déjà nettoyés)
     * @return array{input: array<string, mixed>, archive: bool, revalidate: bool}
     */
    public static function applyUpdate(array $current, array $input, int $userId, string $now): array
    {
        $oldStatus = self::sanitizeStatus($current['status'] ?? '');
        $archive = array_key_exists('answer', $input)
            && self::textChanged((string) ($current['answer'] ?? ''), (string) $input['answer']);
        $revalidate = false;
        if ($archive) {
            $input['version'] = max(1, (int) ($current['version'] ?? 1)) + 1;
            $newStatus = self::sanitizeStatus($input['status'] ?? $oldStatus);
            if ($oldStatus === self::STATUS_VALIDATED && $newStatus === self::STATUS_VALIDATED) {
                $input['status'] = self::STATUS_DRAFT;
                $revalidate = true;
            }
        }
        $status = self::sanitizeStatus($input['status'] ?? $oldStatus);
        if ($status === self::STATUS_VALIDATED && ($oldStatus !== self::STATUS_VALIDATED || $archive)) {
            $input = self::validation($input, $userId, $now);
        } elseif ($status !== self::STATUS_VALIDATED && $oldStatus === self::STATUS_VALIDATED) {
            $input['users_id_validator'] = 0;
            $input['date_validation'] = null;
        }
        if ($revalidate) {
            $input['users_id_validator'] = 0;
            $input['date_validation'] = null;
        }

        return ['input' => $input, 'archive' => $archive, 'revalidate' => $revalidate];
    }

    /**
     * Validation : personne, date et prochaine revue si aucune n'est fixée.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validation(array $input, int $userId, string $now): array
    {
        $input['users_id_validator'] = $userId;
        $input['date_validation'] = $now;
        if (ApprovedApplicationRules::sanitizeDate($input['review_date'] ?? null) === null) {
            $input['review_date'] = ApprovedApplicationRules::addMonths(
                substr($now, 0, 10),
                self::DEFAULT_REVIEW_MONTHS
            );
        }

        return $input;
    }

    /**
     * État de la revue : seule une réponse validée attend une revue.
     */
    public static function reviewState(string $status, ?string $reviewDate, string $today): string
    {
        if ($status !== self::STATUS_VALIDATED) {
            return ApprovedApplicationRules::REVIEW_NONE;
        }

        return ApprovedApplicationRules::reviewState(
            ApprovedApplicationRules::sanitizeDate($reviewDate) ?? $today,
            $today
        );
    }

    /**
     * État le plus défavorable des preuves d'une réponse : expirée, à renouveler, valide, aucune.
     *
     * @param list<?string> $validUntil dates de validité des preuves liées
     */
    public static function evidenceState(array $validUntil, string $today): string
    {
        $order = [
            EvidenceValidity::STATUS_EXPIRED  => 3,
            EvidenceValidity::STATUS_EXPIRING => 2,
            EvidenceValidity::STATUS_VALID    => 1,
            EvidenceValidity::STATUS_NONE     => 0,
        ];
        $worst = EvidenceValidity::STATUS_NONE;
        foreach ($validUntil as $date) {
            $state = EvidenceValidity::status($date, $today);
            if ($order[$state] > $order[$worst]) {
                $worst = $state;
            }
        }

        return $worst;
    }

    /**
     * Mots significatifs d'un texte : minuscules, sans accent, au moins trois lettres, sans mot vide,
     * pluriel simple retiré.
     *
     * @return list<string>
     */
    public static function tokens(string $text): array
    {
        $text = self::fold($text);
        $words = preg_split('/[^a-z0-9]+/', $text) ?: [];
        $tokens = [];
        foreach ($words as $word) {
            if (strlen($word) < 3 || in_array($word, self::STOPWORDS, true)) {
                continue;
            }
            if (strlen($word) > 4 && (str_ends_with($word, 's') || str_ends_with($word, 'x'))) {
                $word = substr($word, 0, -1);
            }
            $tokens[$word] = true;
        }

        return array_keys($tokens);
    }

    /**
     * Mots d'une réponse de la bibliothèque, découpés une fois pour toutes (issue #1149) : l'écran
     * des réponses compare chaque question de la page à toute la bibliothèque, il ne redécoupe plus
     * le texte de chaque réponse pour chaque question.
     *
     * @param array<string, mixed> $answer id, name, question, answer, keywords
     * @return AnswerIndex
     */
    public static function indexAnswer(array $answer): array
    {
        $keywords = [];
        foreach (preg_split('/\s*,\s*/u', (string) ($answer['keywords'] ?? '')) ?: [] as $keyword) {
            $words = self::tokens($keyword);
            if ($words !== []) {
                $keywords[] = $words;
            }
        }

        return [
            'id'       => (int) ($answer['id'] ?? 0),
            'keywords' => $keywords,
            'title'    => array_flip(self::tokens(
                ((string) ($answer['name'] ?? '')) . ' ' . ((string) ($answer['question'] ?? ''))
            )),
            'text'     => array_flip(self::tokens((string) ($answer['answer'] ?? ''))),
        ];
    }

    /**
     * Index des réponses validées de la bibliothèque, à préparer une fois par page.
     *
     * @param list<array<string, mixed>> $answers réponses de la bibliothèque (id, status, name...)
     * @return list<AnswerIndex>
     */
    public static function index(array $answers): array
    {
        $index = [];
        foreach ($answers as $answer) {
            if (self::sanitizeStatus($answer['status'] ?? '') === self::STATUS_VALIDATED) {
                $index[] = self::indexAnswer($answer);
            }
        }

        return $index;
    }

    /**
     * Points d'une réponse de la bibliothèque pour une question.
     *
     * @param list<string>         $questionTokens tokens() de la question
     * @param array<string, mixed> $answer         name, question, answer, keywords
     */
    public static function score(array $questionTokens, array $answer): int
    {
        return self::scoreIndexed($questionTokens, self::indexAnswer($answer));
    }

    /**
     * Points d'une réponse déjà découpée par indexAnswer().
     *
     * @param list<string> $questionTokens tokens() de la question
     * @param AnswerIndex  $entry          entrée de indexAnswer()
     */
    public static function scoreIndexed(array $questionTokens, array $entry): int
    {
        if ($questionTokens === []) {
            return 0;
        }
        $inQuestion = array_flip($questionTokens);
        $score = 0;
        foreach ($entry['keywords'] as $words) {
            if (array_diff_key(array_flip($words), $inQuestion) === []) {
                $score += self::KEYWORD_POINTS;
            }
        }
        $score += self::TITLE_POINTS * count(array_intersect_key($entry['title'], $inQuestion));
        $score += min(self::TEXT_POINTS_MAX, count(array_intersect_key($entry['text'], $inQuestion)));

        return $score;
    }

    /**
     * Réponses validées proposées pour une question, de la plus pertinente à la moins pertinente.
     *
     * @param list<array<string, mixed>> $answers réponses de la bibliothèque (id, status, name...)
     * @return list<array{id: int, score: int}>
     */
    public static function suggest(string $question, array $answers, int $limit = self::MAX_SUGGESTIONS): array
    {
        return self::suggestIndexed($question, self::index($answers), $limit);
    }

    /**
     * Comme suggest(), sur un index préparé par index().
     *
     * @param list<AnswerIndex> $index entrées de index()
     * @return list<array{id: int, score: int}>
     */
    public static function suggestIndexed(string $question, array $index, int $limit = self::MAX_SUGGESTIONS): array
    {
        $tokens = self::tokens($question);
        $scored = [];
        foreach ($index as $entry) {
            $score = self::scoreIndexed($tokens, $entry);
            if ($score >= self::MIN_SCORE) {
                $scored[] = ['id' => $entry['id'], 'score' => $score];
            }
        }
        usort($scored, static fn (array $x, array $y): int => $y['score'] <=> $x['score'] ?: $x['id'] <=> $y['id']);

        return array_slice($scored, 0, max(0, $limit));
    }

    /** Minuscules sans accent (pour comparer des mots de langues proches). */
    public static function fold(string $text): string
    {
        $text = mb_strtolower($text);

        return strtr($text, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e', 'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'ã' => 'a', 'á' => 'a', 'ą' => 'a', 'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o',
            'ó' => 'o', 'õ' => 'o', 'û' => 'u', 'ù' => 'u', 'ü' => 'u', 'ú' => 'u', 'ç' => 'c', 'ś' => 's',
            'ć' => 'c', 'ł' => 'l', 'ń' => 'n', 'ż' => 'z', 'ź' => 'z', 'ß' => 'ss', 'ñ' => 'n', 'œ' => 'oe',
            'æ' => 'ae', '’' => ' ', "'" => ' ',
        ]);
    }
}
