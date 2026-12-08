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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\TrainingProgrammeTables;
use GlpiPlugin\Grcmanager\Services\Training\QuizRules;

/**
 * Issue #883 : banque de questions d'une formation (onglet « Banque de questions » de la formation
 * principale ; ses sessions et ses cycles s'en servent). Chaque participant reçoit son propre
 * tirage (TrainingAttempt) et répond depuis « Mes formations » de ses préférences.
 *
 * Une formation sans question garde son fonctionnement actuel (note saisie par le formateur, copie
 * de quiz jointe) : rien ne change tant que la banque est vide.
 */
class TrainingQuestion extends CommonGLPI
{
    public const TABLE = TrainingProgrammeTables::QUESTIONS;

    public static function getTypeName($nb = 0)
    {
        return __('Question bank', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    /** Formation dont la banque sert à $trainingId : sa formation principale, ou elle-même. */
    public static function bankTrainingId(int $trainingId): int
    {
        $training = new Training();
        if ($trainingId <= 0 || !$training->getFromDB($trainingId)) {
            return 0;
        }
        $mainId = (int) ($training->fields['plugin_grcmanager_trainings_id'] ?? 0);

        return $mainId > 0 ? $mainId : $trainingId;
    }

    /**
     * Questions de la banque.
     *
     * @return list<array{id: int, theme: string, question: string, choices: list<string>,
     *     correct_choice: int, correct_choices: list<int>, multiple: bool, is_active: bool}>
     */
    public static function questions(int $bankId, bool $activeOnly = false): array
    {
        global $DB;

        if ($bankId <= 0) {
            return [];
        }
        $where = ['plugin_grcmanager_trainings_id' => $bankId];
        if ($activeOnly) {
            $where['is_active'] = 1;
        }
        $questions = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => $where, 'ORDER' => ['theme', 'id']]) as $row) {
            $questions[] = self::normalizeRow($row);
        }

        return $questions;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, theme: string, question: string, choices: list<string>,
     *     correct_choice: int, correct_choices: list<int>, multiple: bool, is_active: bool}
     */
    private static function normalizeRow(array $row): array
    {
        $choices = json_decode((string) ($row['choices'] ?? '[]'), true);
        $correct = QuizRules::correctIndexes($row['correct_choices'] ?? null, (int) $row['correct_choice']);

        return [
            'id'              => (int) $row['id'],
            'theme'           => (string) $row['theme'],
            'question'        => (string) $row['question'],
            'choices'         => is_array($choices) ? array_values(array_map('strval', $choices)) : [],
            'correct_choice'  => $correct[0],
            // Issue #1384 : toutes les bonnes réponses ; plusieurs = cases à cocher pour le participant.
            'correct_choices' => $correct,
            'multiple'        => count($correct) > 1,
            'is_active'       => (bool) $row['is_active'],
        ];
    }

    /**
     * Questions par identifiant (celles qui existent encore).
     *
     * @param list<int> $ids
     * @return array<int, array{id: int, theme: string, question: string, choices: list<string>,
     *     correct_choice: int, correct_choices: list<int>, multiple: bool, is_active: bool}>
     */
    public static function byIds(array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $questions = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $ids]]) as $row) {
            $questions[(int) $row['id']] = self::normalizeRow($row);
        }

        return $questions;
    }

    /**
     * Questions actives de la banque et leur thème, pour le tirage.
     *
     * @return array<int, string>
     */
    public static function activeThemes(int $bankId): array
    {
        $themes = [];
        foreach (self::questions($bankId, true) as $question) {
            $themes[$question['id']] = $question['theme'];
        }

        return $themes;
    }

    public static function countActive(int $bankId): int
    {
        return $bankId > 0
            ? countElementsInTable(self::TABLE, ['plugin_grcmanager_trainings_id' => $bankId, 'is_active' => 1])
            : 0;
    }

    /** @return array{id: int, bank_id: int}|null */
    public static function getQuestion(int $questionId): ?array
    {
        global $DB;

        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $questionId], 'LIMIT' => 1])->current();

        return $row === null
            ? null
            : ['id' => (int) $row['id'], 'bank_id' => (int) $row['plugin_grcmanager_trainings_id']];
    }

    /**
     * Ajoute ($questionId = 0) ou modifie une question. Renvoie le code d'erreur, null si enregistrée.
     *
     * @param array<string, mixed> $input question, theme, choices (une réponse par ligne), correct (n° à
     *     partir de 1 ; plusieurs séparés par des virgules ou des espaces, issue #1384)
     */
    public static function save(int $bankId, int $questionId, array $input): ?string
    {
        global $DB;

        $question = trim((string) ($input['question'] ?? ''));
        $choices = QuizRules::parseChoices((string) ($input['choices'] ?? ''));
        $correct = QuizRules::parseCorrectNumbers($input['correct'] ?? '');
        $error = QuizRules::validate($question, $choices, $correct);
        if ($error !== null) {
            return $error;
        }
        $row = [
            'theme'           => mb_substr(trim((string) ($input['theme'] ?? '')), 0, 255),
            'question'        => $question,
            'choices'         => json_encode($choices, JSON_UNESCAPED_UNICODE),
            'correct_choice'  => $correct[0] - 1,
            'correct_choices' => json_encode(array_map(static fn (int $n): int => $n - 1, $correct)),
            'is_active'       => empty($input['is_active']) && $questionId > 0 ? 0 : 1,
            'date_mod'        => date('Y-m-d H:i:s'),
        ];
        if ($questionId > 0) {
            $DB->update(self::TABLE, $row, ['id' => $questionId, 'plugin_grcmanager_trainings_id' => $bankId]);
        } else {
            $DB->insert(self::TABLE, $row + [
                'plugin_grcmanager_trainings_id' => $bankId,
                'date_creation'                  => date('Y-m-d H:i:s'),
            ]);
        }

        return null;
    }

    /**
     * Supprime une question. Les tentatives déjà envoyées gardent leur résultat ; une tentative en
     * cours est notée sur ses questions restantes.
     */
    public static function delete(int $questionId): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['id' => $questionId]);
    }

    public static function errorMessage(string $code): string
    {
        return match ($code) {
            QuizRules::ERROR_QUESTION_REQUIRED => __('Write the question.', 'grcmanager'),
            QuizRules::ERROR_TWO_CHOICES => __('Give at least two answers, one per line.', 'grcmanager'),
            QuizRules::ERROR_CORRECT_CHOICE => __(
                'Give the numbers of the right answers, as shown in the list, separated by commas.',
                'grcmanager'
            ),
            default => __('The question could not be saved.', 'grcmanager'),
        };
    }

    /** Une formation principale supprimée définitivement emporte sa banque et ses réglages. */
    public static function purgeBank(int $trainingId): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['plugin_grcmanager_trainings_id' => $trainingId]);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (
            !$item instanceof Training || $item->isNewItem() || !Training::canView()
            || (int) ($item->fields['plugin_grcmanager_trainings_id'] ?? 0) > 0
        ) {
            return '';
        }

        return self::createTabEntry(self::getTypeName(), self::countActive($item->getID()), null, self::getIcon());
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem().
        if (!$item instanceof Training || !$item->can($item->getID(), READ)) {
            return false;
        }
        global $CFG_GLPI;

        $bankId = self::bankTrainingId($item->getID());
        $settings = TrainingCycle::settings($bankId);
        $questions = self::questions($bankId);
        $themes = [];
        foreach ($questions as $question) {
            if ($question['is_active'] && trim($question['theme']) !== '') {
                $themes[QuizRules::themeKey($question['theme'])] = $question['theme'];
            }
        }
        $active = count(array_filter($questions, static fn (array $q): bool => $q['is_active']));
        $bank = new Training();
        $bank->getFromDB($bankId);

        TemplateRenderer::getInstance()->display('@grcmanager/training_question_bank_tab.html.twig', [
            'training_id'   => $bankId,
            'is_session'    => $bankId !== $item->getID(),
            'bank_url'      => Training::getFormURLWithID($bankId),
            'questions'     => $questions,
            'active_count'  => $active,
            'themes'        => array_values($themes),
            'settings'      => $settings,
            'drawn_count'   => min($active, $settings['questions_per_attempt']),
            'threshold'     => QuizRules::threshold((int) ($bank->fields['pass_threshold'] ?? 0)),
            'has_threshold' => (int) ($bank->fields['pass_threshold'] ?? 0) > 0,
            'max_questions' => QuizRules::MAX_QUESTIONS,
            'attempts'      => TrainingAttempt::countSubmitted($bankId),
            'can_edit'      => $bank->can($bankId, UPDATE),
            'action'        => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/trainingquestion.form.php',
            // Issue #1384 : statistiques par question (taux agrégés), droit de lecture.
            'stats_url'     => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/trainingquestion.stats.php?trainings_id='
                . $bankId,
        ]);

        return true;
    }
}
