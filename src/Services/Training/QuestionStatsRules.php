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

/**
 * Issue #1384 : statistiques par question de la banque, sans base de données.
 *
 * Les tentatives envoyées sont agrégées question par question : nombre de fois posée, réussie,
 * sans réponse, et réponses fausses choisies. Rien de nominatif n'entre ni ne sort : seules les
 * questions tirées et les réponses données de chaque tentative sont lues (preuve d'efficacité de
 * la sensibilisation, mesure A.6.3).
 */
final class QuestionStatsRules
{
    /** Taux de réussite à partir duquel une question est jugée bien comprise (en %). */
    public const GOOD_RATE = 80;
    /** Taux de réussite sous lequel une question signale un point à retravailler (en %). */
    public const WEAK_RATE = 50;
    /** Réponses fausses les plus choisies affichées par question. */
    public const TOP_WRONG = 3;

    public const LEVEL_GOOD = 'good';
    public const LEVEL_MEDIUM = 'medium';
    public const LEVEL_WEAK = 'weak';
    public const LEVEL_NEVER = 'never';

    /**
     * Agrège les tentatives envoyées.
     *
     * @param array<int, array{correct_choices: list<int>, choices: list<string>}> $questions
     *     identifiant de question => bonnes réponses et réponses proposées
     * @param iterable<array{questions: mixed, answers: mixed}> $attempts questions tirées (JSON ou
     *     liste) et réponses données (JSON ou tableau) de chaque tentative envoyée
     * @return array<int, array{asked: int, right: int, unanswered: int, rate: ?int, level: string,
     *     wrong: list<array{index: int, count: int}>}>
     */
    public static function compute(array $questions, iterable $attempts): array
    {
        $stats = [];
        $wrong = [];
        foreach (array_keys($questions) as $id) {
            $stats[$id] = ['asked' => 0, 'right' => 0, 'unanswered' => 0];
            $wrong[$id] = [];
        }
        foreach ($attempts as $attempt) {
            $drawn = self::decode($attempt['questions'] ?? null);
            $answers = self::decode($attempt['answers'] ?? null);
            foreach (array_unique(array_map('intval', array_filter($drawn, 'is_numeric'))) as $id) {
                if (!isset($questions[$id])) {
                    continue;
                }
                $correct = $questions[$id]['correct_choices'];
                $given = QuizRules::givenIndexes($answers[$id] ?? ($answers[(string) $id] ?? null));
                $stats[$id]['asked']++;
                if ($given === []) {
                    $stats[$id]['unanswered']++;
                    continue;
                }
                if (QuizRules::isRight($correct, $given)) {
                    $stats[$id]['right']++;
                    continue;
                }
                $choiceCount = count($questions[$id]['choices']);
                foreach ($given as $index) {
                    if (!in_array($index, $correct, true) && $index >= 0 && $index < $choiceCount) {
                        $wrong[$id][$index] = ($wrong[$id][$index] ?? 0) + 1;
                    }
                }
            }
        }

        $result = [];
        foreach ($stats as $id => $row) {
            $rate = $row['asked'] > 0 ? QuizRules::percent($row['right'], $row['asked']) : null;
            $result[$id] = $row + [
                'rate'  => $rate,
                'level' => self::level($rate),
                'wrong' => self::topWrong($wrong[$id]),
            ];
        }

        return $result;
    }

    /** Niveau d'une question (couleur du badge) selon son taux de réussite. */
    public static function level(?int $rate): string
    {
        return match (true) {
            $rate === null => self::LEVEL_NEVER,
            $rate >= self::GOOD_RATE => self::LEVEL_GOOD,
            $rate >= self::WEAK_RATE => self::LEVEL_MEDIUM,
            default => self::LEVEL_WEAK,
        };
    }

    /**
     * Réponses fausses les plus choisies, de la plus fréquente à la moins fréquente (à égalité,
     * dans l'ordre de saisie).
     *
     * @param array<int, int> $counts index de réponse => nombre de fois choisie
     * @return list<array{index: int, count: int}>
     */
    public static function topWrong(array $counts): array
    {
        $list = [];
        foreach ($counts as $index => $count) {
            $list[] = ['index' => (int) $index, 'count' => (int) $count];
        }
        usort(
            $list,
            static fn (array $a, array $b): int => [$b['count'], $a['index']] <=> [$a['count'], $b['index']]
        );

        return array_slice($list, 0, self::TOP_WRONG);
    }

    /**
     * Date d'un filtre (AAAA-MM-JJ), chaîne vide si elle n'est pas valable.
     */
    public static function filterDate(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return '';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : '';
    }

    /**
     * Cellule de l'export CSV neutralisée contre l'injection de formules (= + - @ en tête).
     */
    public static function csvCell(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'" . $value : $value;
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function decode(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = is_string($value) && $value !== '' ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
