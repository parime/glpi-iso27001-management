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
     * Numéros des bonnes réponses saisis par l'auteur (issue #1384) : « 2 », « 1, 3 » ou « 1 3 ».
     * Numérotés à partir de 1 comme à l'écran ; doublons retirés, ordre croissant. Un texte qui
     * contient autre chose que des nombres et des séparateurs donne une liste vide (refusée).
     *
     * @return list<int>
     */
    public static function parseCorrectNumbers(mixed $value): array
    {
        if (is_int($value)) {
            return [$value];
        }
        if (is_array($value)) {
            $value = implode(',', array_map(static fn ($v): string => is_scalar($v) ? (string) $v : '', $value));
        }
        $text = trim(is_scalar($value) ? (string) $value : '');
        if ($text === '' || preg_match('/^[0-9]+(?:\s*[,;\s]\s*[0-9]+)*$/', $text) !== 1) {
            return [];
        }
        $numbers = array_values(array_unique(array_map('intval', preg_split('/[\s,;]+/', $text) ?: [])));
        sort($numbers);

        return $numbers;
    }

    /**
     * Erreur d'une question saisie, null si elle est valable. Les bonnes réponses sont numérotées à
     * partir de 1, comme l'affiche l'écran ; il en faut au moins une (issue #1384 : plusieurs
     * possibles).
     *
     * @param list<string> $choices
     * @param int|list<int> $correctNumbers
     */
    public static function validate(string $question, array $choices, int|array $correctNumbers): ?string
    {
        if (trim($question) === '') {
            return self::ERROR_QUESTION_REQUIRED;
        }
        if (count($choices) < 2) {
            return self::ERROR_TWO_CHOICES;
        }
        $correctNumbers = is_int($correctNumbers) ? [$correctNumbers] : $correctNumbers;
        if ($correctNumbers === []) {
            return self::ERROR_CORRECT_CHOICE;
        }
        foreach ($correctNumbers as $number) {
            if ($number < 1 || $number > count($choices)) {
                return self::ERROR_CORRECT_CHOICE;
            }
        }

        return null;
    }

    /**
     * Index des bonnes réponses d'une question enregistrée (issue #1384) : la liste JSON si elle
     * existe, sinon l'unique bonne réponse des questions écrites avant (aucune migration de données).
     *
     * @return list<int>
     */
    public static function correctIndexes(mixed $json, int $legacyIndex): array
    {
        $list = is_string($json) && $json !== '' ? json_decode($json, true) : null;
        if (is_array($list)) {
            $indexes = array_values(array_unique(array_map('intval', array_filter($list, 'is_numeric'))));
            sort($indexes);
            if ($indexes !== []) {
                return $indexes;
            }
        }

        return [$legacyIndex];
    }

    /**
     * Réponse d'un participant ramenée à une liste d'index : un bouton radio envoie un nombre, des
     * cases à cocher une liste ; rien de coché donne une liste vide.
     *
     * @return list<int>
     */
    public static function givenIndexes(mixed $given): array
    {
        if (is_array($given)) {
            $indexes = array_values(array_unique(array_map('intval', array_filter($given, 'is_numeric'))));
            sort($indexes);

            return $indexes;
        }

        return is_numeric($given) ? [(int) $given] : [];
    }

    /**
     * Règle de notation (issue #1384) : une question est réussie si la personne a coché toutes les
     * bonnes réponses et aucune mauvaise. Pas de point partiel.
     *
     * @param int|list<int> $correct
     */
    public static function isRight(int|array $correct, mixed $given): bool
    {
        $expected = is_int($correct) ? [$correct] : self::givenIndexes($correct);

        return $expected !== [] && self::givenIndexes($given) === $expected;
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
     * Nombre de questions réussies (voir isRight()).
     *
     * @param array<int, int|list<int>> $correct identifiant de question => index de la (des) bonne(s) réponse(s)
     * @param array<int|string, mixed> $answers identifiant de question => index choisi(s)
     */
    public static function grade(array $correct, array $answers): int
    {
        $good = 0;
        foreach ($correct as $questionId => $indexes) {
            if (self::isRight($indexes, $answers[$questionId] ?? null)) {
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
