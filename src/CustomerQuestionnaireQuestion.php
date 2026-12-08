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

namespace GlpiPlugin\Grcmanager;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\CustomerQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceValidity;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules as Rules;
use GlpiPlugin\Grcmanager\Services\Questionnaire\CustomerQuestionnaireCsv as Csv;

/**
 * Issue #544 : questions d'un questionnaire client, importées du fichier CSV du client, et réponses
 * données. Pour chaque question, les réponses validées de la bibliothèque sont proposées par
 * mots-clés (AnswerLibraryRules::suggest()) ; la personne en choisit une (son texte est repris, avec
 * sa version) ou écrit la sienne, puis exporte le fichier du client rempli.
 */
final class CustomerQuestionnaireQuestion
{
    /** Questions par page de l'écran des réponses (champs envoyés limités). */
    public const PAGE_SIZE = 25;

    public const SESSION_KEY = 'grcmanager_customer_questionnaire_import';

    /**
     * @return array{total: int, answered: int}
     */
    public static function counts(int $questionnaireId): array
    {
        global $DB;

        if ($questionnaireId <= 0) {
            return ['total' => 0, 'answered' => 0];
        }
        $total = countElementsInTable(Tables::QUESTIONS, [Tables::QUESTIONNAIRE_FK => $questionnaireId]);
        $answered = 0;
        foreach (
            $DB->request([
                'SELECT' => ['response'],
                'FROM'   => Tables::QUESTIONS,
                'WHERE'  => [Tables::QUESTIONNAIRE_FK => $questionnaireId],
            ]) as $row
        ) {
            if (trim((string) ($row['response'] ?? '')) !== '') {
                $answered++;
            }
        }

        return ['total' => $total, 'answered' => $answered];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function getQuestions(int $questionnaireId, int $offset = 0, int $limit = 0): array
    {
        global $DB;

        if ($questionnaireId <= 0) {
            return [];
        }
        $criteria = [
            'FROM'  => Tables::QUESTIONS,
            'WHERE' => [Tables::QUESTIONNAIRE_FK => $questionnaireId],
            'ORDER' => ['position', 'id'],
        ];
        if ($limit > 0) {
            $criteria['START'] = max(0, $offset);
            $criteria['LIMIT'] = $limit;
        }

        return array_values(iterator_to_array($DB->request($criteria), false));
    }

    public static function pageURL(int $questionnaireId, int $page = 1): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/customerquestionnaireanswer.php?'
            . http_build_query(['id' => $questionnaireId, 'page' => max(1, $page)]);
    }

    public static function fileURL(int $questionnaireId, bool $export = false): string
    {
        global $CFG_GLPI;

        $query = ['id' => $questionnaireId];
        if ($export) {
            $query['export'] = 1;
        }

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/customerquestionnairefile.php?'
            . http_build_query($query);
    }

    /** Un fichier du client a été importé et il a des questions : l'export est possible. */
    public static function canExport(CustomerQuestionnaire $questionnaire, int $total): bool
    {
        return $total > 0 && (string) ($questionnaire->fields['source_header'] ?? '') !== '';
    }

    // ------------------------------------------------------------------ Onglet « Questions ».

    public static function showTab(CustomerQuestionnaire $questionnaire): void
    {
        $id = $questionnaire->getID();
        $rows = [];
        foreach (self::getQuestions($id) as $question) {
            $rows[] = [
                'code'     => (string) $question['code'],
                'section'  => (string) $question['section'],
                'question' => (string) $question['question'],
                'answered' => trim((string) ($question['response'] ?? '')) !== '',
                'library'  => (int) $question[Tables::ANSWER_FK] > 0,
            ];
        }
        $counts = self::counts($id);
        TemplateRenderer::getInstance()->display('@grcmanager/customer_questionnaire_questions.html.twig', [
            'questionnaire_id' => $id,
            'rows'             => $rows,
            'answered'         => $counts['answered'],
            'total'            => $counts['total'],
            'can_edit'         => $questionnaire->can($id, UPDATE),
            'can_export'       => self::canExport($questionnaire, $counts['total']),
            'answers_url'      => self::pageURL($id),
            'file_url'         => self::fileURL($id),
            'export_url'       => self::fileURL($id, true),
            'max_rows'         => Csv::MAX_ROWS,
            'source'           => (string) ($questionnaire->fields['source_name'] ?? ''),
        ]);
    }

    // ------------------------------------------------------------------ Écran des réponses.

    /**
     * Données d'une page de l'écran des réponses : questions, réponses proposées, autres réponses
     * validées de la bibliothèque, état des preuves.
     *
     * @return array<string, mixed>
     */
    public static function pageData(CustomerQuestionnaire $questionnaire, int $page): array
    {
        $id = $questionnaire->getID();
        $counts = self::counts($id);
        $pages = max(1, (int) ceil($counts['total'] / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);
        $questions = self::getQuestions($id, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE);
        $library = QuestionnaireAnswer::library((int) $questionnaire->fields['entities_id'], true);
        $byId = [];
        foreach ($library as $answer) {
            $byId[(int) $answer['id']] = $answer;
        }
        $chosenIds = array_values(array_filter(array_map(
            static fn (array $q): int => (int) $q[Tables::ANSWER_FK],
            $questions
        )));
        $today = date('Y-m-d');
        $rows = [];
        $needed = $chosenIds;
        // Bibliothèque découpée en mots une seule fois pour toute la page (issue #1149).
        $index = Rules::index($library);
        foreach ($questions as $question) {
            $suggested = Rules::suggestIndexed((string) $question['question'], $index);
            $needed = array_merge($needed, array_column($suggested, 'id'));
            $rows[] = ['question' => $question, 'suggested' => $suggested];
        }
        $states = QuestionnaireAnswer::evidenceStates(array_values(array_unique($needed)), $today);
        $describe = static function (int $answerId) use ($byId, $states, $today): ?array {
            $answer = $byId[$answerId] ?? null;
            if ($answer === null) {
                return null;
            }

            return [
                'id'       => $answerId,
                'name'     => (string) $answer['name'],
                'answer'   => (string) $answer['answer'],
                'version'  => (int) $answer['version'],
                'url'      => QuestionnaireAnswer::getFormURLWithID($answerId),
                'evidence' => QuestionnaireAnswer::evidenceBadge($states[$answerId] ?? EvidenceValidity::STATUS_NONE),
                'review'   => QuestionnaireAnswer::reviewBadge(
                    Rules::reviewState((string) $answer['status'], $answer['review_date'] ?? null, $today)
                ),
            ];
        };
        $items = [];
        foreach ($rows as $row) {
            $question = $row['question'];
            $chosenId = (int) $question[Tables::ANSWER_FK];
            $suggestions = [];
            foreach ($row['suggested'] as $suggestion) {
                $described = $describe($suggestion['id']);
                if ($described !== null) {
                    $suggestions[] = $described + ['score' => $suggestion['score']];
                }
            }
            $chosen = $chosenId > 0 ? $describe($chosenId) : null;
            $items[] = [
                'id'             => (int) $question['id'],
                'code'           => (string) $question['code'],
                'section'        => (string) $question['section'],
                'question'       => (string) $question['question'],
                'response'       => (string) ($question['response'] ?? ''),
                'chosen_id'      => $chosenId,
                'chosen'         => $chosen,
                'chosen_version' => (int) $question['answer_version'],
                'outdated'       => $chosen !== null && (int) $question['answer_version'] > 0
                    && (int) $question['answer_version'] < $chosen['version'],
                'chosen_gone'    => $chosenId > 0 && $chosen === null,
                'suggestions'    => $suggestions,
            ];
        }
        $others = [];
        foreach ($library as $answer) {
            $others[(int) $answer['id']] = (string) $answer['name'];
        }

        return [
            'questionnaire' => [
                'id'     => $id,
                'name'   => (string) $questionnaire->fields['name'],
                'url'    => $questionnaire->getLinkURL(),
                'status' => CustomerQuestionnaire::statusBadge((string) $questionnaire->fields['status']),
            ],
            'items'          => $items,
            'library'        => $others,
            'page'           => $page,
            'pages'          => $pages,
            'pages_urls'     => array_map(static fn (int $p): string => self::pageURL($id, $p), range(1, $pages)),
            'answered'       => $counts['answered'],
            'total'          => $counts['total'],
            'can_edit'       => $questionnaire->can($id, UPDATE),
            'action'         => self::pageURL($id, $page),
            'export_url'     => self::canExport($questionnaire, $counts['total']) ? self::fileURL($id, true) : '',
            'library_url'    => QuestionnaireAnswer::getSearchURL(),
            'can_add_answer' => QuestionnaireAnswer::canCreate(),
            'add_answer_url' => QuestionnaireAnswer::getFormURL(),
        ];
    }

    /**
     * Enregistre les réponses d'une page. Une réponse de la bibliothèque nouvellement choisie (ou sa
     * dernière version, case « refresh ») remplace le texte par le sien, avec sa version ; sinon le
     * texte saisi est gardé. « Aucune » retire le lien et garde le texte saisi.
     *
     * @param array<mixed> $rows id de question => [answer => id, response => texte, refresh => 1]
     * @return int questions modifiées
     */
    public static function saveResponses(CustomerQuestionnaire $questionnaire, array $rows): int
    {
        global $DB;

        $library = [];
        foreach (QuestionnaireAnswer::library((int) $questionnaire->fields['entities_id'], true) as $answer) {
            $library[(int) $answer['id']] = $answer;
        }
        $existing = [];
        foreach (self::getQuestions($questionnaire->getID()) as $question) {
            $existing[(int) $question['id']] = $question;
        }
        $changed = 0;
        foreach ($rows as $id => $row) {
            $id = (int) $id;
            if (!isset($existing[$id]) || !is_array($row)) {
                continue;
            }
            $current = $existing[$id];
            $currentChoice = (int) $current[Tables::ANSWER_FK];
            $choice = max(0, (int) ($row['answer'] ?? $currentChoice));
            $fields = [
                'response'       => Rules::cleanText($row['response'] ?? '', Rules::MAX_ANSWER_LENGTH),
                Tables::ANSWER_FK => $currentChoice,
                'answer_version' => (int) $current['answer_version'],
            ];
            if ($choice === 0) {
                $fields[Tables::ANSWER_FK] = 0;
                $fields['answer_version'] = 0;
            } elseif (
                isset($library[$choice])
                && ($choice !== $currentChoice || !empty($row['refresh']))
            ) {
                // Réponse choisie, ou nouvelle version de la même réponse demandée.
                $fields['response'] = (string) $library[$choice]['answer'];
                $fields[Tables::ANSWER_FK] = $choice;
                $fields['answer_version'] = (int) $library[$choice]['version'];
            }
            $changes = array_diff_assoc(
                array_map('strval', $fields),
                array_map('strval', [
                    'response'        => (string) ($current['response'] ?? ''),
                    Tables::ANSWER_FK => $currentChoice,
                    'answer_version'  => (int) $current['answer_version'],
                ])
            );
            if ($changes !== []) {
                $DB->update(Tables::QUESTIONS, $fields + ['date_mod' => date('Y-m-d H:i:s')], ['id' => $id]);
                $changed++;
            }
        }

        return $changed;
    }

    // ------------------------------------------------------------------ Import et export.

    /**
     * Lecture du fichier du client avec les colonnes choisies (reconnues à défaut).
     *
     * @param array<mixed>|null $wanted colonnes choisies dans l'aperçu
     * @return array<string, mixed>
     */
    public static function analyse(string $content, ?array $wanted = null): array
    {
        $file = Csv::read($content);
        if ($file['error'] !== null) {
            return ['error' => $file['error'], 'header' => [], 'columns' => [], 'questions' => [],
                'warnings' => [], 'truncated' => false];
        }
        $columns = $wanted === null
            ? Csv::detectColumns($file['header'], $file['rows'])
            : Csv::sanitizeColumns($wanted, $file['header']);
        $parsed = Csv::questions($file['rows'], $columns);
        $warnings = $parsed['warnings'];
        if ($file['truncated']) {
            $warnings[] = ['line' => 0, 'warning' => Csv::WARNING_TOO_MANY, 'value' => (string) Csv::MAX_ROWS];
        }

        return [
            'error'     => $parsed['error'],
            'header'    => $file['header'],
            'columns'   => $columns,
            'questions' => $parsed['questions'],
            'warnings'  => $warnings,
            'truncated' => $file['truncated'],
        ];
    }

    /**
     * Questions déjà présentes, par clé (rapprochement d'un nouvel import).
     *
     * @return array<string, array<string, mixed>>
     */
    private static function byKey(int $questionnaireId): array
    {
        $byKey = [];
        foreach (self::getQuestions($questionnaireId) as $question) {
            $byKey[(string) $question['match_key']] = $question;
        }

        return $byKey;
    }

    /**
     * Ce que l'import ferait : questions nouvelles, mises à jour, inchangées.
     *
     * @param array<string, mixed> $analysis
     * @return array{added: int, updated: int, unchanged: int}
     */
    public static function plan(CustomerQuestionnaire $questionnaire, array $analysis): array
    {
        $plan = ['added' => 0, 'updated' => 0, 'unchanged' => 0];
        $byKey = self::byKey($questionnaire->getID());
        foreach ($analysis['questions'] as $question) {
            $current = $byKey[$question['key']] ?? null;
            if ($current === null) {
                $plan['added']++;
            } elseif (
                (string) $current['question'] !== $question['question']
                || (string) $current['section'] !== $question['section']
                || (string) $current['source_cells'] !== self::encode($question['cells'])
            ) {
                $plan['updated']++;
            } else {
                $plan['unchanged']++;
            }
        }

        return $plan;
    }

    /**
     * Enregistre l'import : questions ajoutées ou mises à jour par leur clé (jamais en double), réponses
     * déjà données gardées ; une réponse présente dans le fichier remplit une question encore vide.
     *
     * @param array<string, mixed> $analysis
     * @return array{added: int, updated: int, unchanged: int}
     */
    public static function import(CustomerQuestionnaire $questionnaire, array $analysis, string $sourceName): array
    {
        global $DB;

        $id = $questionnaire->getID();
        $plan = ['added' => 0, 'updated' => 0, 'unchanged' => 0];
        $byKey = self::byKey($id);
        $now = date('Y-m-d H:i:s');
        $position = 0;
        foreach ($analysis['questions'] as $question) {
            $position += 10;
            $fields = [
                'position'     => $position,
                'code'         => $question['code'],
                'section'      => $question['section'],
                'question'     => $question['question'],
                'source_cells' => self::encode($question['cells']),
            ];
            $current = $byKey[$question['key']] ?? null;
            if ($current === null) {
                $DB->insert(Tables::QUESTIONS, $fields + [
                    Tables::QUESTIONNAIRE_FK => $id,
                    'match_key'              => $question['key'],
                    'response'               => Rules::cleanText($question['answer'], Rules::MAX_ANSWER_LENGTH),
                    'date_creation'          => $now,
                    'date_mod'               => $now,
                ]);
                $plan['added']++;
                continue;
            }
            $update = array_diff_assoc(
                array_map('strval', $fields),
                array_map('strval', array_intersect_key($current, $fields))
            );
            if (trim((string) ($current['response'] ?? '')) === '' && $question['answer'] !== '') {
                $update['response'] = Rules::cleanText($question['answer'], Rules::MAX_ANSWER_LENGTH);
            }
            if ($update === [] || array_keys($update) === ['position']) {
                if ($update !== []) {
                    $DB->update(Tables::QUESTIONS, $update, ['id' => (int) $current['id']]);
                }
                $plan['unchanged']++;
                continue;
            }
            $DB->update(Tables::QUESTIONS, $update + ['date_mod' => $now], ['id' => (int) $current['id']]);
            $plan['updated']++;
        }
        $questionnaire->update([
            'id'                             => $id,
            CustomerQuestionnaire::IMPORT_MARKER => 1,
            'source_name'                    => mb_substr($sourceName, 0, 255),
            'source_header'                  => self::encode($analysis['header']),
            'column_code'                    => (int) $analysis['columns']['code'],
            'column_section'                 => (int) $analysis['columns']['section'],
            'column_question'                => (int) $analysis['columns']['question'],
            'column_answer'                  => (int) $analysis['columns']['answer'],
        ]);

        return $plan;
    }

    /**
     * Contenu du fichier rempli, dans le format du client.
     */
    public static function export(CustomerQuestionnaire $questionnaire): string
    {
        $header = self::decode((string) ($questionnaire->fields['source_header'] ?? ''));
        $rows = [];
        foreach (self::getQuestions($questionnaire->getID()) as $question) {
            $rows[] = [
                'cells'    => self::decode((string) ($question['source_cells'] ?? '')),
                'response' => (string) ($question['response'] ?? ''),
            ];
        }

        return Csv::build(
            $header,
            (int) $questionnaire->fields['column_answer'],
            __('Our answer', 'grcmanager'),
            $rows
        );
    }

    /** Nom du fichier exporté : nom du questionnaire, lettres et chiffres seulement. */
    public static function fileName(CustomerQuestionnaire $questionnaire): string
    {
        $name = (string) preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $questionnaire->fields['name']);
        $name = trim($name, '-');

        return ($name === '' ? 'questionnaire' : mb_substr($name, 0, 80)) . '-' . date('Y-m-d') . '.csv';
    }

    /**
     * Message d'erreur d'un fichier refusé.
     */
    public static function errorMessage(string $error): string
    {
        return match ($error) {
            Csv::ERROR_TOO_LARGE   => __('The file is too large (2 MB at most).', 'grcmanager'),
            Csv::ERROR_BINARY      => __(
                'This is not a CSV file. Save the questionnaire as CSV (UTF-8) from your spreadsheet, then try again.',
                'grcmanager'
            ),
            Csv::ERROR_NO_QUESTION => __('No question was found in the chosen column.', 'grcmanager'),
            default                => __('The file is empty.', 'grcmanager'),
        };
    }

    /**
     * Données de l'aperçu de l'import.
     *
     * @param array<string, mixed> $analysis
     * @return array<string, mixed>
     */
    public static function previewData(CustomerQuestionnaire $questionnaire, array $analysis, string $name): array
    {
        $warnings = [];
        foreach ($analysis['warnings'] as $warning) {
            $warnings[] = match ($warning['warning']) {
                Csv::WARNING_TOO_MANY  => sprintf(
                    __('More than %s questions: the following lines were not read.', 'grcmanager'),
                    $warning['value']
                ),
                default                => sprintf(
                    __('Line %1$d: question already in the file (%2$s), ignored.', 'grcmanager'),
                    $warning['line'],
                    $warning['value']
                ),
            };
        }
        $choices = [-1 => __('None', 'grcmanager')];
        foreach ($analysis['header'] as $index => $title) {
            $choices[$index] = sprintf(__('Column %1$d: %2$s', 'grcmanager'), $index + 1, $title);
        }

        return [
            'questionnaire' => [
                'id'   => $questionnaire->getID(),
                'name' => (string) $questionnaire->fields['name'],
                'url'  => $questionnaire->getLinkURL(),
            ],
            'file_name'  => $name,
            'error'      => $analysis['error'] === null ? '' : self::errorMessage((string) $analysis['error']),
            'columns'    => $analysis['columns'],
            'choices'    => $choices,
            'questions'  => array_slice($analysis['questions'], 0, 20),
            'count'      => count($analysis['questions']),
            'plan'       => $analysis['error'] === null ? self::plan($questionnaire, $analysis) : null,
            'warnings'   => $warnings,
            'action'     => self::fileURL($questionnaire->getID()),
        ];
    }

    /**
     * @param list<string> $cells
     */
    private static function encode(array $cells): string
    {
        return (string) json_encode(array_values($cells), JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return list<string>
     */
    private static function decode(string $json): array
    {
        $cells = json_decode($json, true);

        return is_array($cells) ? array_values(array_map('strval', $cells)) : [];
    }
}
