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

namespace GlpiPlugin\Grcmanager\Services\Mapping;

use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCsv;

/**
 * Issue #1448 : lecture du fichier CSV d'une table de correspondance entre deux référentiels, sans
 * dépendance à GLPI (testée unitairement). Même lecture que les référentiels personnalisés
 * (CustomFrameworkCsv::records()) : UTF-8 avec ou sans BOM, séparateur « ; », « , » ou tabulation,
 * champs entre guillemets acceptés, en-têtes français ou anglais.
 *
 * Colonnes : source_code et target_code (obligatoires, un couple par ligne), relationship
 * (MappingRelationship, vide = lien sans nature précisée) et comment. Quand la liste des exigences
 * d'un référentiel est connue (FrameworkCodes), chaque code y est cherché sans tenir compte de la
 * casse et remplacé par son écriture officielle ; un code inconnu rejette la ligne. Une ligne
 * invalide est rejetée avec son numéro et sa raison, jamais ignorée en silence.
 */
final class FrameworkMappingCsv
{
    public const MAX_ROWS = 5000;
    public const MAX_CODE_LENGTH = 50;

    public const ERROR_EMPTY = 'empty';
    public const ERROR_MISSING_COLUMNS = 'missing_columns';
    public const ERROR_MISSING_SOURCE = 'missing_source';
    public const ERROR_MISSING_TARGET = 'missing_target';
    public const ERROR_CODE_TOO_LONG = 'code_too_long';
    public const ERROR_UNKNOWN_SOURCE = 'unknown_source';
    public const ERROR_UNKNOWN_TARGET = 'unknown_target';
    public const ERROR_UNKNOWN_RELATIONSHIP = 'unknown_relationship';
    public const ERROR_DUPLICATE = 'duplicate';
    public const ERROR_TOO_MANY_ROWS = 'too_many_rows';

    /** En-tête conseillé, dans l'ordre des colonnes. */
    public const TEMPLATE_HEADER = ['source_code', 'target_code', 'relationship', 'comment'];

    private const HEADERS = [
        'source_code'  => ['source_code', 'source', 'code_source', 'source_id', 'source_requirement',
            'exigence_source', 'from', 'de'],
        'target_code'  => ['target_code', 'target', 'code_cible', 'cible', 'target_id', 'target_requirement',
            'exigence_cible', 'to', 'vers'],
        'relationship' => ['relationship', 'relation', 'type', 'nature', 'rel'],
        'comment'      => ['comment', 'commentaire', 'note', 'notes', 'rationale', 'justification'],
    ];

    /**
     * @param list<string>|null $sourceCodes exigences connues du référentiel source (null : non vérifiées)
     * @param list<string>|null $targetCodes exigences connues du référentiel cible (null : non vérifiées)
     * @return array{rows: list<array{line: int, source_code: string, target_code: string,
     *     relationship: string, comment: string}>,
     *     errors: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    public static function parse(string $content, ?array $sourceCodes, ?array $targetCodes): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $records = CustomFrameworkCsv::records($content);
        if ($records === []) {
            return ['rows' => [], 'errors' => [self::error(1, '', self::ERROR_EMPTY)]];
        }
        [$headerLine, $header] = $records[0];
        $columns = self::mapHeader($header);
        if (!in_array('source_code', $columns, true) || !in_array('target_code', $columns, true)) {
            return ['rows' => [], 'errors' => [self::error($headerLine, '', self::ERROR_MISSING_COLUMNS)]];
        }
        $entries = [];
        foreach (array_slice($records, 1) as [$line, $fields]) {
            $values = [];
            foreach ($fields as $position => $value) {
                if (($columns[$position] ?? '') !== '') {
                    $values[$columns[$position]] = trim((string) $value);
                }
            }
            $entries[] = [$line, $values];
        }

        return self::validate($entries, $sourceCodes, $targetCodes);
    }

    /**
     * Contrôle des couples lus, quel que soit le format du fichier (CSV, ou table OSCAL depuis
     * OscalMappingImport) : codes connus, relation reconnue, doublons, nombre de couples.
     *
     * @param list<array{0: int, 1: array<string, string>}> $entries numéro de ligne (ou d'entrée)
     *     et valeurs source_code, target_code, relationship, comment
     * @param list<string>|null $sourceCodes
     * @param list<string>|null $targetCodes
     * @return array{rows: list<array{line: int, source_code: string, target_code: string,
     *     relationship: string, comment: string}>,
     *     errors: list<array{line: int, code: string, reason: string, detail: string}>}
     */
    public static function validate(array $entries, ?array $sourceCodes, ?array $targetCodes): array
    {
        $sourceIndex = self::index($sourceCodes);
        $targetIndex = self::index($targetCodes);
        $rows = [];
        $errors = [];
        $seen = [];
        foreach ($entries as [$line, $values]) {
            if (implode('', $values) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                $errors[] = self::error($line, '', self::ERROR_TOO_MANY_ROWS, (string) self::MAX_ROWS);
                break;
            }
            $source = self::normalizeSpaces($values['source_code'] ?? '');
            $target = self::normalizeSpaces($values['target_code'] ?? '');
            if ($source === '') {
                $errors[] = self::error($line, $target, self::ERROR_MISSING_SOURCE);
                continue;
            }
            if ($target === '') {
                $errors[] = self::error($line, $source, self::ERROR_MISSING_TARGET);
                continue;
            }
            if (mb_strlen($source) > self::MAX_CODE_LENGTH || mb_strlen($target) > self::MAX_CODE_LENGTH) {
                $errors[] = self::error($line, mb_substr($source, 0, self::MAX_CODE_LENGTH), self::ERROR_CODE_TOO_LONG);
                continue;
            }
            $canonicalSource = self::canonical($source, $sourceIndex);
            if ($canonicalSource === null) {
                $errors[] = self::error($line, $source, self::ERROR_UNKNOWN_SOURCE, $source);
                continue;
            }
            $canonicalTarget = self::canonical($target, $targetIndex);
            if ($canonicalTarget === null) {
                $errors[] = self::error($line, $source, self::ERROR_UNKNOWN_TARGET, $target);
                continue;
            }
            $relationship = MappingRelationship::fromCell($values['relationship'] ?? '');
            if ($relationship === '') {
                $errors[] = self::error(
                    $line,
                    $source,
                    self::ERROR_UNKNOWN_RELATIONSHIP,
                    mb_substr($values['relationship'] ?? '', 0, 50)
                );
                continue;
            }
            $key = mb_strtolower($canonicalSource) . "\n" . mb_strtolower($canonicalTarget);
            if (isset($seen[$key])) {
                $errors[] = self::error($line, $canonicalSource, self::ERROR_DUPLICATE, (string) $seen[$key]);
                continue;
            }
            $seen[$key] = $line;
            $rows[] = [
                'line'         => $line,
                'source_code'  => $canonicalSource,
                'target_code'  => $canonicalTarget,
                'relationship' => $relationship,
                'comment'      => mb_substr($values['comment'] ?? '', 0, 1000),
            ];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * @param list<string>|null $codes
     * @return array<string, string>|null code en minuscules => code officiel
     */
    private static function index(?array $codes): ?array
    {
        if ($codes === null) {
            return null;
        }
        $index = [];
        foreach ($codes as $code) {
            $index[mb_strtolower($code)] = $code;
        }

        return $index;
    }

    /**
     * Code saisi ramené à sa forme officielle (« gv.rm-01 » donne « GV.RM-01 ») ; inconnu ou
     * référentiel sans liste connue : le code tel qu'écrit.
     *
     * @param list<string>|null $codes
     */
    public static function canonicalCode(string $code, ?array $codes): string
    {
        return self::canonical($code, self::index($codes)) ?? $code;
    }

    /**
     * Code officiel ; référentiel sans liste connue : le code tel qu'écrit. « 5.1 » et « a.5.1 »
     * sont reconnus pour « A.5.1 » quand la liste ne connaît que la seconde forme (Annexe A).
     *
     * @param array<string, string>|null $index
     */
    private static function canonical(string $code, ?array $index): ?string
    {
        if ($index === null) {
            return $code;
        }
        $lower = mb_strtolower($code);
        if (isset($index[$lower])) {
            return $index[$lower];
        }
        if (preg_match('/^\d/', $code) === 1 && isset($index['a.' . $lower])) {
            return $index['a.' . $lower];
        }

        return null;
    }

    /**
     * @param list<string> $header
     * @return array<int, string>
     */
    private static function mapHeader(array $header): array
    {
        $columns = [];
        $used = [];
        foreach ($header as $position => $label) {
            $slug = CustomFrameworkCsv::slug($label);
            $columns[$position] = '';
            foreach (self::HEADERS as $key => $aliases) {
                if (!isset($used[$key]) && in_array($slug, $aliases, true)) {
                    $columns[$position] = $key;
                    $used[$key] = true;
                    break;
                }
            }
        }

        return $columns;
    }

    private static function normalizeSpaces(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * @return array{line: int, code: string, reason: string, detail: string}
     */
    public static function error(int $line, string $code, string $reason, string $detail = ''): array
    {
        return ['line' => $line, 'code' => $code, 'reason' => $reason, 'detail' => $detail];
    }
}
