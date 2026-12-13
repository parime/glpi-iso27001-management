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

use GlpiPlugin\Grcmanager\Services\Risk\SupplierAnswerFile;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;

/**
 * Issue #544 : fichier CSV du questionnaire d'un client (PHP pur, testé seul).
 *
 * Import : chaque client a son propre format. La première ligne non vide est l'en-tête ; les
 * colonnes du code, de la section, de la question et de la réponse sont reconnues par leur titre
 * (plusieurs langues), la question à défaut par le texte le plus long, et la personne peut les
 * corriger dans l'aperçu. Une ligne sans question est ignorée. Chaque question a une clé : son
 * code, à défaut l'empreinte de son texte. Réimporter le même fichier retrouve les questions par
 * cette clé, sans doublon. Rien n'est écrit ici.
 *
 * Export : le fichier du client tel qu'il est arrivé, la colonne de réponse remplie (ajoutée en
 * dernière colonne s'il n'en avait pas). Les cellules qui commencent par = + - @ ou une tabulation
 * sont neutralisées comme dans le questionnaire fournisseur (SupplierAnswerFile::protectCell()).
 */
final class CustomerQuestionnaireCsv
{
    public const MAX_BYTES = SupplierAnswerFile::MAX_BYTES;
    public const MAX_ROWS = 500;
    public const MAX_COLUMNS = 50;
    public const MAX_CODE_LENGTH = 60;

    public const ERROR_EMPTY = SupplierAnswerFile::ERROR_EMPTY;
    public const ERROR_TOO_LARGE = SupplierAnswerFile::ERROR_TOO_LARGE;
    public const ERROR_BINARY = SupplierAnswerFile::ERROR_BINARY;
    public const ERROR_NO_QUESTION = 'no_question';

    public const WARNING_DUPLICATE = 'duplicate';
    public const WARNING_TOO_MANY = 'too_many';

    public const COLUMNS = ['code', 'section', 'question', 'answer'];

    /** Mots des titres de colonne (minuscules, sans accent) ; un titre égal ou qui contient le mot. */
    private const HEADER_WORDS = [
        'code'     => [
            'exact'    => ['id', 'ref', 'ref.', 'reference', 'n', 'no', 'no.', 'n°', 'nº', '#', 'code', 'number',
                'numero', 'num', 'item', 'question id', 'id question', 'nr', 'nr.'],
            'contains' => [],
        ],
        'section'  => [
            'exact'    => [],
            'contains' => ['section', 'domain', 'domaine', 'category', 'categorie', 'chapter', 'chapitre', 'theme',
                'topic', 'rubrique', 'kategorie', 'categoria', 'dominio', 'bereich', 'kategoria'],
        ],
        'answer'   => [
            'exact'    => [],
            'contains' => ['answer', 'reponse', 'response', 'reply', 'respuesta', 'risposta', 'antwort',
                'odpowiedz', 'resposta'],
        ],
        'question' => [
            'exact'    => [],
            'contains' => ['question', 'exigence', 'requirement', 'requisito', 'anforderung',
                'pregunta', 'domanda', 'frage', 'pytanie', 'pergunta', 'control', 'controle', 'intitule',
                'libelle', 'description', 'wymaganie'],
        ],
    ];

    /**
     * Lit le fichier : en-tête et lignes non vides.
     *
     * @return array{error: ?string, header: list<string>, rows: list<array{line: int, cells: list<string>}>,
     *     truncated: bool}
     */
    public static function read(string $content): array
    {
        $result = ['error' => null, 'header' => [], 'rows' => [], 'truncated' => false];
        if (strlen($content) > self::MAX_BYTES) {
            return ['error' => self::ERROR_TOO_LARGE] + $result;
        }
        if (str_starts_with($content, "\u{FEFF}")) {
            $content = substr($content, 3);
        }
        if (trim($content) === '') {
            return ['error' => self::ERROR_EMPTY] + $result;
        }
        // Classeur, archive ou PDF renommé en .csv : refusé sans être interprété.
        if (str_contains($content, "\0") || str_starts_with($content, 'PK') || str_starts_with($content, '%PDF')) {
            return ['error' => self::ERROR_BINARY] + $result;
        }
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $line = 0;
        foreach (self::records($content) as $cells) {
            $line++;
            $cells = array_slice(array_map(
                static fn (string $cell): string => WeightedQuestionnaire::cleanText($cell),
                $cells
            ), 0, self::MAX_COLUMNS);
            if (implode('', $cells) === '') {
                continue;
            }
            if ($result['header'] === []) {
                $result['header'] = $cells;
                continue;
            }
            if (count($result['rows']) >= self::MAX_ROWS) {
                $result['truncated'] = true;
                break;
            }
            $result['rows'][] = ['line' => $line, 'cells' => $cells];
        }
        if ($result['header'] === []) {
            return ['error' => self::ERROR_EMPTY] + $result;
        }

        return $result;
    }

    /**
     * Colonnes reconnues : code, section, question, réponse ; -1 si absente.
     *
     * @param list<string>                                      $header
     * @param list<array{line: int, cells: list<string>}>       $rows
     * @return array{code: int, section: int, question: int, answer: int}
     */
    public static function detectColumns(array $header, array $rows): array
    {
        $columns = ['code' => -1, 'section' => -1, 'question' => -1, 'answer' => -1];
        $taken = [];
        foreach (['code', 'answer', 'section', 'question'] as $kind) {
            foreach ($header as $index => $title) {
                if (isset($taken[$index])) {
                    continue;
                }
                $key = trim(AnswerLibraryRules::fold($title));
                $words = self::HEADER_WORDS[$kind];
                $found = in_array($key, $words['exact'], true);
                foreach ($words['contains'] as $word) {
                    $found = $found || str_contains($key, $word);
                }
                if ($found) {
                    $columns[$kind] = $index;
                    $taken[$index] = true;
                    break;
                }
            }
        }
        if ($columns['question'] === -1) {
            // À défaut : la colonne au texte moyen le plus long, hors colonnes déjà reconnues.
            $best = 0.0;
            foreach (array_keys($header) as $index) {
                if (isset($taken[$index])) {
                    continue;
                }
                $lengths = array_map(static fn (array $row): int => mb_strlen($row['cells'][$index] ?? ''), $rows);
                $average = $lengths === [] ? 0.0 : array_sum($lengths) / count($lengths);
                if ($average > $best) {
                    $best = $average;
                    $columns['question'] = $index;
                }
            }
        }

        return $columns;
    }

    /**
     * Colonnes choisies dans l'aperçu : index existants, question obligatoire, une colonne par rôle.
     *
     * @param array<mixed>  $wanted
     * @param list<string>  $header
     * @return array{code: int, section: int, question: int, answer: int}
     */
    public static function sanitizeColumns(array $wanted, array $header): array
    {
        $columns = [];
        $used = [];
        foreach (self::COLUMNS as $kind) {
            $index = is_numeric($wanted[$kind] ?? null) ? (int) $wanted[$kind] : -1;
            if ($index < 0 || $index >= count($header) || isset($used[$index])) {
                $index = -1;
            }
            if ($index >= 0) {
                $used[$index] = true;
            }
            $columns[$kind] = $index;
        }

        return $columns;
    }

    /**
     * Questions du fichier selon les colonnes choisies.
     *
     * @param list<array{line: int, cells: list<string>}> $rows
     * @param array{code: int, section: int, question: int, answer: int} $columns
     * @return array{error: ?string, questions: list<array{line: int, key: string, code: string, section: string,
     *     question: string, answer: string, cells: list<string>}>, warnings: list<array{line: int, warning: string,
     *     value: string}>}
     */
    public static function questions(array $rows, array $columns): array
    {
        $result = ['error' => null, 'questions' => [], 'warnings' => []];
        if ($columns['question'] < 0) {
            return ['error' => self::ERROR_NO_QUESTION] + $result;
        }
        $seen = [];
        foreach ($rows as $row) {
            $cell = static fn (int $index): string => $index >= 0 ? self::unprotect($row['cells'][$index] ?? '') : '';
            $question = $cell($columns['question']);
            if ($question === '') {
                continue;
            }
            $code = mb_substr($cell($columns['code']), 0, self::MAX_CODE_LENGTH);
            $key = self::matchKey($code, $question);
            if (isset($seen[$key])) {
                $result['warnings'][] = [
                    'line' => $row['line'], 'warning' => self::WARNING_DUPLICATE,
                    'value' => $code !== '' ? $code : mb_substr($question, 0, 64),
                ];
                continue;
            }
            $seen[$key] = true;
            $result['questions'][] = [
                'line'     => $row['line'],
                'key'      => $key,
                'code'     => $code,
                'section'  => mb_substr($cell($columns['section']), 0, WeightedQuestionnaire::MAX_NAME_LENGTH),
                'question' => $question,
                'answer'   => $cell($columns['answer']),
                'cells'    => $row['cells'],
            ];
        }
        if ($result['questions'] === []) {
            $result['error'] = self::ERROR_NO_QUESTION;
        }

        return $result;
    }

    /**
     * Clé de rapprochement d'une question : son code, à défaut l'empreinte de son texte.
     */
    public static function matchKey(string $code, string $question): string
    {
        $code = mb_strtolower(trim($code));
        if ($code !== '') {
            return 'c:' . mb_substr($code, 0, self::MAX_CODE_LENGTH);
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', AnswerLibraryRules::fold($question)));

        // Issue #1498 : clé de réimport d'une question (colonne match_key), pas une empreinte de
        // sécurité ; la changer dupliquerait les questions des questionnaires déjà importés.
        return 'q:' . sha1($text); // NOSONAR : clé de rapprochement non sécuritaire
    }

    /**
     * Contenu CSV (UTF-8 avec BOM, séparateur « ; ») du questionnaire rempli, dans le format du client.
     *
     * @param list<string>                                       $header       en-tête du fichier du client
     * @param int                                                $answerColumn colonne de réponse, -1 : ajoutée
     * @param string                                             $answerTitle  titre de la colonne ajoutée
     * @param list<array{cells: list<string>, response: string}> $rows
     */
    public static function build(array $header, int $answerColumn, string $answerTitle, array $rows): string
    {
        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            return '';
        }
        $width = count($header);
        if ($answerColumn < 0 || $answerColumn >= $width) {
            $answerColumn = $width;
            $header[] = $answerTitle;
            $width++;
        }
        $write = static function (array $cells) use ($stream): void {
            fputcsv($stream, array_map([SupplierAnswerFile::class, 'protectCell'], $cells), ';', '"', '');
        };
        fwrite($stream, "\u{FEFF}");
        $write(array_values($header));
        foreach ($rows as $row) {
            $cells = array_slice(array_pad(array_values($row['cells']), $width, ''), 0, $width);
            $cells[$answerColumn] = $row['response'];
            $write($cells);
        }
        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    /** Apostrophe de protection retirée (fichier exporté par ce plugin puis réimporté). */
    public static function unprotect(string $value): string
    {
        $value = trim($value);
        if (strlen($value) > 1 && $value[0] === "'" && strpbrk($value[1], "=+-@\t\r") !== false) {
            $value = substr($value, 1);
        }

        return $value;
    }

    /**
     * @return list<list<string>>
     */
    private static function records(string $content): array
    {
        $firstLine = (string) strtok($content, "\r\n");
        $delimiter = ';';
        $best = -1;
        foreach ([';', ',', "\t"] as $candidate) {
            $count = substr_count($firstLine, $candidate);
            if ($count > $best) {
                $delimiter = $candidate;
                $best = $count;
            }
        }
        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            return [];
        }
        fwrite($stream, $content);
        rewind($stream);
        $records = [];
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            if ($cells === [null]) {
                $records[] = [];
                continue;
            }
            $records[] = array_map(static fn ($cell): string => (string) $cell, $cells);
            if (count($records) > self::MAX_ROWS + 50) {
                break;
            }
        }
        fclose($stream);

        return $records;
    }
}
