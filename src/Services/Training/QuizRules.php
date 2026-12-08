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

namespace GlpiPlugin\Grcmanager\Services\Training;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Issue #883 : règles de la banque de questions d'une formation, sans base de données.
 *
 * Chaque participant reçoit un tirage de N questions (éventuellement réparti entre les thèmes),
 * calculé depuis une graine mémorisée avec la tentative : le même tirage se recalcule à
 * l'identique, et deux graines différentes donnent en général deux tirages différents. Le
 * générateur (Mt19937) est propre au tirage : il ne touche pas au hasard global de PHP.
 */
final class QuizRules
{
    public const DEFAULT_QUESTIONS = 10;
    public const MAX_QUESTIONS = 100;
    public const MAX_CHOICES = 10;
    /** Seuil de réussite quand la formation n'en a pas (en %). */
    public const DEFAULT_PASS_THRESHOLD = 80;

    public const ERROR_QUESTION_REQUIRED = 'question_required';
    public const ERROR_TWO_CHOICES = 'two_choices';
    public const ERROR_CORRECT_CHOICE = 'correct_choice';

    public const RESULT_PASSED = 'passed';
    public const RESULT_FAILED = 'failed';

    /** Nombre de questions par participant : entre 1 et MAX_QUESTIONS, valeur par défaut sinon. */
    public static function questionCount(mixed $value): int
    {
        if (!is_numeric($value) || (int) $value < 1) {
            return self::DEFAULT_QUESTIONS;
        }

        return min(self::MAX_QUESTIONS, (int) $value);
    }

    /**
     * Réponses proposées, une par ligne : lignes vides retirées, MAX_CHOICES au plus.
     *
     * @return list<string>
     */
    public static function parseChoices(string $text): array
    {
        $choices = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $choices[] = mb_substr($line, 0, 500);
            }
        }

        return array_slice($choices, 0, self::MAX_CHOICES);
    }

    /**
     * Erreur d'une question saisie, null si elle est valable. La bonne réponse est numérotée à
     * partir de 1, comme l'affiche l'écran.
     *
     * @param list<string> $choices
     */
    public static function validate(string $question, array $choices, int $correctNumber): ?string
    {
        if (trim($question) === '') {
            return self::ERROR_QUESTION_REQUIRED;
        }
        if (count($choices) < 2) {
            return self::ERROR_TWO_CHOICES;
        }
        if ($correctNumber < 1 || $correctNumber > count($choices)) {
            return self::ERROR_CORRECT_CHOICE;
        }

        return null;
    }

    /** Thème normalisé pour le regroupement : « Mots de passe » et « mots de passe » se rejoignent. */
    public static function themeKey(string $theme): string
    {
        return mb_strtolower(trim($theme));
    }

    /**
     * Tirage des questions d'une tentative.
     *
     * Sans répartition par thème : N questions au hasard parmi la banque. Avec répartition : les
     * thèmes sont pris tour à tour (dans un ordre tiré au hasard), une question au hasard de chacun,
     * jusqu'à N questions ou l'épuisement de la banque ; l'ordre final est ensuite mélangé. Une
     * banque plus petite que N donne toutes ses questions.
     *
     * @param array<int, string> $themes identifiant de question => thème
     * @return list<int> identifiants tirés, dans l'ordre de présentation
     */
    public static function draw(array $themes, int $count, bool $byTheme, int $seed): array
    {
        if ($themes === [] || $count < 1) {
            return [];
        }
        $random = new Randomizer(new Mt19937($seed));
        $ids = array_map('intval', array_keys($themes));
        sort($ids);

        if (!$byTheme) {
            return array_slice($random->shuffleArray($ids), 0, $count);
        }

        $groups = [];
        foreach ($ids as $id) {
            $groups[self::themeKey((string) $themes[$id])][] = $id;
        }
        ksort($groups, SORT_STRING);
        foreach ($groups as $key => $group) {
            $groups[$key] = $random->shuffleArray($group);
        }
        $order = $random->shuffleArray(array_map('strval', array_keys($groups)));

        $picked = [];
        while (count($picked) < $count) {
            $added = false;
            foreach ($order as $key) {
                if (count($picked) >= $count) {
                    break;
                }
                if ($groups[$key] !== []) {
                    $picked[] = (int) array_shift($groups[$key]);
                    $added = true;
                }
            }
            if (!$added) {
                break;
            }
        }

        return $random->shuffleArray($picked);
    }

    /**
     * Ordre d'affichage des réponses d'une question pour une tentative : mélangé depuis la graine
     * de la tentative et l'identifiant de la question, stable d'un affichage à l'autre.
     *
     * @return list<int> index d'origine des réponses (0, 1, 2...) dans l'ordre d'affichage
     */
    public static function choiceOrder(int $choiceCount, int $seed, int $questionId): array
    {
        if ($choiceCount < 1) {
            return [];
        }
        $random = new Randomizer(new Mt19937(($seed + $questionId * 7919) & 0x7FFFFFFF));

        return $random->shuffleArray(range(0, $choiceCount - 1));
    }

    /**
     * Nombre de bonnes réponses.
     *
     * @param array<int, int> $correct identifiant de question => index de la bonne réponse
     * @param array<int|string, mixed> $answers identifiant de question => index choisi
     */
    public static function grade(array $correct, array $answers): int
    {
        $good = 0;
        foreach ($correct as $questionId => $index) {
            $given = $answers[$questionId] ?? null;
            if (is_numeric($given) && (int) $given === $index) {
                $good++;
            }
        }

        return $good;
    }

    public static function percent(int $correct, int $total): int
    {
        return $total > 0 ? (int) round($correct / $total * 100) : 0;
    }

    /** Seuil appliqué : celui de la formation, sinon DEFAULT_PASS_THRESHOLD. */
    public static function threshold(int $trainingThreshold): int
    {
        return $trainingThreshold > 0 ? min(100, $trainingThreshold) : self::DEFAULT_PASS_THRESHOLD;
    }

    public static function result(int $correct, int $total, int $threshold): string
    {
        return $total > 0 && self::percent($correct, $total) >= $threshold ? self::RESULT_PASSED : self::RESULT_FAILED;
    }

    /**
     * Note sur la note maximale de la formation (ex. 8 bonnes réponses sur 10, formation notée sur
     * 20 : 16), arrondie au centième ; null si la formation n'est pas notée.
     */
    public static function scaledScore(int $correct, int $total, int $maxScore): ?float
    {
        if ($maxScore <= 0 || $total <= 0) {
            return null;
        }

        return round($correct / $total * $maxScore, 2);
    }

    /** Graine d'une nouvelle tentative. */
    public static function newSeed(): int
    {
        return random_int(1, 0x7FFFFFFF);
    }
}
