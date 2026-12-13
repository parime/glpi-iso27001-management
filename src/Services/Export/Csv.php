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
 * Point de passage unique de toute cellule écrite dans un export CSV du plugin (injection de
 * formules, recommandation OWASP « CSV Injection ») : un tableur exécute comme formule une cellule
 * qui commence par = + - @, une tabulation ou un retour chariot. Une telle cellule est préfixée
 * d'une apostrophe. Un nombre signé (-5, +3, 12.50, -1,5) reste tel quel : il n'est pas une
 * formule et doit rester un nombre dans le tableur.
 *
 * Le cœur de GLPI 11 n'offre pas de fonction équivalente pour fputcsv() (seul l'export du moteur
 * de recherche, par PhpSpreadsheet, traite les formules). Règle commune
 * `glpi-csv-cell-not-neutralized` de glpi-plugin-security : chaque appel de fputcsv() reçoit
 * directement `Csv::neutralizeRow(...)`.
 */
final class Csv
{
    /** Premiers caractères qu'un tableur interprète comme le début d'une formule. */
    private const FORMULA_START = "=+-@\t\r";

    public static function neutralizeCell(mixed $value): string
    {
        if ($value === null || is_bool($value)) {
            return $value === true ? '1' : '';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (!is_scalar($value) && !$value instanceof \Stringable) {
            return '';
        }
        $text = (string) $value;
        if ($text === '' || strpbrk($text[0], self::FORMULA_START) === false) {
            return $text;
        }
        if (preg_match('/^[+-]?\d+(?:[.,]\d+)?$/', $text) === 1) {
            return $text;
        }

        return "'" . $text;
    }

    /**
     * Ligne d'export dont chaque cellule est neutralisée (clés conservées).
     *
     * @template TKey of array-key
     * @param array<TKey, mixed> $row
     * @return ($row is list<mixed> ? list<string> : array<TKey, string>)
     */
    public static function neutralizeRow(array $row): array
    {
        return array_map(self::neutralizeCell(...), $row);
    }

    /**
     * Lignes d'export neutralisées (cellules renumérotées).
     *
     * @param iterable<array<int|string, mixed>> $rows
     * @return list<list<string>>
     */
    public static function neutralizeRows(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = array_values(self::neutralizeRow($row));
        }

        return $out;
    }

    /**
     * Inverse de neutralizeCell() à la relecture d'un fichier exporté puis complété (aller-retour
     * exact) : l'apostrophe ajoutée devant une formule est retirée.
     */
    public static function restoreCell(string $value): string
    {
        return preg_match("/^'[=+\\-@\t\r]/", $value) === 1 ? substr($value, 1) : $value;
    }
}
