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

namespace GlpiPlugin\Grcmanager\Services\Energy;

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as NumberRules;
use GlpiPlugin\Grcmanager\Services\Export\HeaderedCsvReader;

/**
 * Issue #1902 : valeurs mensuelles des variables pertinentes d'un indicateur, saisies ou lues dans un
 * fichier CSV, sans accès à la base.
 *
 * Colonnes du fichier : mois (AAAA-MM, MM/AAAA ou une date du mois), puis une colonne par variable, qui
 * porte son nom. Une case vide ne change rien ; une valeur illisible fait refuser la ligne.
 */
final class EnergyVariableCsv
{
    public const ERROR_MONTH = 'invalid_month';
    public const ERROR_FUTURE = 'future_month';
    public const ERROR_NUMBER = 'invalid_number';
    public const ERROR_NO_VALUE = 'no_value';

    private const MONTH_HEADERS = ['mois', 'month', 'periode', 'period', 'debut', 'start', 'date'];

    /**
     * Nom reconnu en tête de colonne ; vide si le nom ne peut pas désigner une colonne (aucune lettre
     * latine ni chiffre, ou nom réservé au mois).
     */
    public static function columnKey(string $name): string
    {
        $slug = HeaderedCsvReader::slug($name);

        return in_array($slug, self::MONTH_HEADERS, true) ? '' : $slug;
    }

    /** Mois AAAA-MM, null si illisible. */
    public static function month(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        if (preg_match('/^\d{4}-\d{2}$/', $value) === 1) {
            $value .= '-01';
        } elseif (preg_match('#^\d{2}/\d{4}$#', $value) === 1) {
            $value = '01/' . $value;
        }
        $date = HeaderedCsvReader::date($value);

        return is_string($date) && $date >= '1990-01-01' ? substr($date, 0, 7) : null;
    }

    /** Valeur enregistrable (nombre dans les bornes, arrondi au millième), null sinon. */
    public static function value(mixed $value): ?float
    {
        $number = NumberRules::number($value);

        return $number !== null && abs($number) <= NumberRules::MAX_ABS ? round($number, 3) : null;
    }

    /**
     * @param array<int, string> $variables identifiant => nom
     * @return array{rows: list<array{line: int, month: string, values: array<int, float>}>,
     *     errors: list<array{line: int, message: string}>}
     */
    public static function parse(string $content, array $variables, string $today): array
    {
        $headers = ['month' => self::MONTH_HEADERS];
        foreach ($variables as $id => $name) {
            $headers['v' . $id] = [self::columnKey($name)];
        }

        return HeaderedCsvReader::read(
            $content,
            $headers,
            ['month'],
            static fn (array $values, int $line): array|string
                => self::buildRow($values, $line, array_keys($variables), $today)
        );
    }

    /**
     * @param array<string, string> $values
     * @param list<int> $ids
     * @return array{line: int, month: string, values: array<int, float>}|string
     */
    private static function buildRow(array $values, int $line, array $ids, string $today): array|string
    {
        $month = self::month($values['month'] ?? '');
        if ($month === null) {
            return self::ERROR_MONTH;
        }
        if ($month > substr($today, 0, 7)) {
            return self::ERROR_FUTURE;
        }
        $numbers = [];
        foreach ($ids as $id) {
            $raw = $values['v' . $id] ?? '';
            if ($raw === '') {
                continue;
            }
            $number = self::value($raw);
            if ($number === null) {
                return self::ERROR_NUMBER;
            }
            $numbers[$id] = $number;
        }

        return $numbers === [] ? self::ERROR_NO_VALUE : ['line' => $line, 'month' => $month, 'values' => $numbers];
    }
}
