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

namespace GlpiPlugin\Grcmanager\Install;

/**
 * Création d'une table simple de fonctionnalité : colonnes (« %u » remplacé par le signe des clés),
 * clé primaire `id` et une clé simple par colonne indexée. Rien si la table existe déjà.
 */
final class SimpleTable
{
    /**
     * @param array<string, string> $columns colonne => définition SQL
     * @param list<string> $keys colonnes indexées
     */
    public static function createTable(
        string $table,
        array $columns,
        array $keys,
        string $keySign,
        string $charset,
        string $collation
    ): void {
        global $DB;

        if ($DB->tableExists($table)) {
            return;
        }
        $lines = [];
        foreach ($columns as $column => $definition) {
            $lines[] = '`' . $column . '` ' . str_replace('%u', $keySign, $definition);
        }
        $lines[] = 'PRIMARY KEY (`id`)';
        foreach ($keys as $key) {
            $lines[] = 'KEY `' . $key . '` (`' . $key . '`)';
        }
        $DB->doQuery('CREATE TABLE `' . $table . "` (\n    " . implode(",\n    ", $lines)
            . "\n) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }
}
