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

namespace GlpiPlugin\Grcmanager\Services\Input;

/**
 * Ce qu'une colonne accepte, d'après son type MariaDB (« varchar(255) », « int unsigned », « decimal(14,2) »).
 */
final class ColumnLimits
{
    private const INTEGER_BITS = ['tinyint' => 8, 'smallint' => 16, 'mediumint' => 24, 'int' => 32, 'bigint' => 64];

    /** Dernière année entière d'un « timestamp » : 2038 sur MySQL, 2106 depuis MariaDB 11.5. */
    private const LAST_YEAR = 2037;
    private const LAST_YEAR_MARIADB = 2105;

    /** Nombre de caractères d'une colonne de texte court ; null pour les autres types. */
    public static function textLength(string $type): ?int
    {
        return preg_match('/^(?:var)?char\((\d+)\)/i', $type, $m) === 1 ? (int) $m[1] : null;
    }

    /**
     * La valeur tient-elle dans cette colonne de nombre ou de date ? Vrai pour les autres types, et pour
     * une valeur vide ou qui n'est pas un nombre : GLPI la traite lui-même.
     *
     * @param string $server version annoncée par la base (« 11.8.2-MariaDB », « 8.0.40 »)
     */
    public static function fits(string $type, string $value, string $server = ''): bool
    {
        $value = trim($value);
        if ($value === '' || $value === 'NULL') {
            return true;
        }
        $name = strtolower((string) preg_replace('/[^a-z].*$/i', '', $type));

        return match (true) {
            isset(self::INTEGER_BITS[$name])                    => self::integerFits($name, $type, $value),
            $name === 'decimal'                                 => self::decimalFits($type, $value),
            in_array($name, ['date', 'datetime', 'timestamp'], true) => self::dateFits($name, $value, $server),
            default                                             => true,
        };
    }

    private static function integerFits(string $name, string $type, string $value): bool
    {
        if (!is_numeric($value)) {
            return true;
        }
        $number = (float) $value;
        $bits = self::INTEGER_BITS[$name];
        if (stripos($type, 'unsigned') !== false) {
            return $number >= 0 && $number < 2 ** $bits;
        }

        return $number >= -(2 ** ($bits - 1)) && $number < 2 ** ($bits - 1);
    }

    private static function decimalFits(string $type, string $value): bool
    {
        $value = str_replace(',', '.', $value);
        if (!is_numeric($value) || preg_match('/\((\d+),(\d+)\)/', $type, $m) !== 1) {
            return true;
        }

        return abs(round((float) $value, (int) $m[2])) < 10 ** ((int) $m[1] - (int) $m[2]);
    }

    private static function dateFits(string $name, string $value, string $server): bool
    {
        // Année sur quatre chiffres : un « 20270 » saisi au clavier passe les champs de date du navigateur.
        if (preg_match('/^(\d+)-(\d{1,2})-(\d{1,2})(?:[ T]|$)/', $value, $m) !== 1) {
            return true;
        }
        $year = (int) $m[1];
        $valid = strlen($m[1]) === 4 && checkdate((int) $m[2], (int) $m[3], $year);

        return $valid && ($name !== 'timestamp' || ($year >= 1971 && $year <= self::lastTimestampYear($server)));
    }

    private static function lastTimestampYear(string $server): int
    {
        $mariadb = stripos($server, 'mariadb') !== false && version_compare($server, '11.5', '>=');

        return $mariadb ? self::LAST_YEAR_MARIADB : self::LAST_YEAR;
    }
}
