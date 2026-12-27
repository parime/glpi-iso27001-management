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

namespace GlpiPlugin\Grcmanager\Services\Export;

/**
 * Issue #1812 : lecture d'un CSV à en-tête, sans accès à la base. BOM retiré, séparateur « ; » ou « , »
 * détecté sur l'en-tête, colonnes reconnues par leurs alias (accents et casse ignorés), lignes vides
 * sautées, lignes invalides rapportées avec leur numéro plutôt qu'ignorées en silence.
 */
final class HeaderedCsvReader
{
    /**
     * @template T of array
     * @param array<string, list<string>> $headers clé => alias de l'en-tête (en minuscules, sans accent)
     * @param list<string> $required clés obligatoires dans l'en-tête
     * @param callable(array<string, string>, int): (T|string) $buildRow ligne prête ou code d'erreur
     * @return array{rows: list<T>, errors: list<array{line: int, message: string}>}
     */
    public static function read(string $content, array $headers, array $required, callable $buildRow): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $rows = [];
        $errors = [];
        $columns = null;
        $delimiter = ';';
        foreach ($lines as $index => $line) {
            $number = $index + 1;
            if (trim($line) === '') {
                continue;
            }
            if ($columns === null) {
                $delimiter = substr_count($line, ';') >= substr_count($line, ',') ? ';' : ',';
                $columns = self::mapHeader(str_getcsv($line, $delimiter, '"', ''), $headers);
                if (array_diff($required, $columns) !== []) {
                    $errors[] = ['line' => $number, 'message' => 'missing_columns'];
                    break;
                }
                continue;
            }
            $values = [];
            foreach (str_getcsv($line, $delimiter, '"', '') as $position => $value) {
                if (isset($columns[$position]) && $columns[$position] !== '') {
                    $values[$columns[$position]] = trim((string) $value);
                }
            }
            $row = $buildRow($values, $number);
            if (is_string($row)) {
                $errors[] = ['line' => $number, 'message' => $row];
            } else {
                $rows[] = $row;
            }
        }
        if ($columns === null) {
            $errors[] = ['line' => 1, 'message' => 'empty'];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * @return string|null|false date AAAA-MM-JJ (saisie AAAA-MM-JJ ou JJ/MM/AAAA), null si vide,
     *     false si invalide
     */
    public static function date(string $value): string|null|false
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $value, $m) === 1) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $value, $m) === 1) {
            [$year, $month, $day] = [(int) $m[3], (int) $m[2], (int) $m[1]];
        } else {
            return false;
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : false;
    }

    /** Minuscules sans accent, suites de signes remplacées par « _ » (« Début de période » : debut_de_periode). */
    public static function slug(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ô' => 'o', 'î' => 'i', 'ï' => 'i',
            'û' => 'u', 'ù' => 'u', 'ç' => 'c',
        ]);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $value), '_');
    }

    /**
     * @param list<?string> $header
     * @param array<string, list<string>> $headers
     * @return array<int, string> position => clé reconnue ('' si inconnue)
     */
    private static function mapHeader(array $header, array $headers): array
    {
        $columns = [];
        foreach ($header as $position => $label) {
            $label = self::slug((string) $label);
            $columns[$position] = '';
            foreach ($headers as $key => $aliases) {
                if (in_array($label, $aliases, true)) {
                    $columns[$position] = $key;
                    break;
                }
            }
        }

        return $columns;
    }
}
