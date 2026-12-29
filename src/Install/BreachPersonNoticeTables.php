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

use GlpiPlugin\Grcmanager\BreachExposure;
use Migration;

/**
 * Issue #1960 : date du message adressé à la personne concernée, sur la table des expositions (#183),
 * que l'installeur crée et supprime. La mise à jour ajoute la colonne vide : aucune exposition déjà
 * enregistrée n'est datée ni envoyée.
 */
final class BreachPersonNoticeTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        $table = BreachExposure::getTable();
        if ($DB->tableExists($table) && !$DB->fieldExists($table, 'date_user_notified')) {
            $migration->addField($table, 'date_user_notified', 'timestamp', [
                'null'    => true,
                'after'   => 'comment',
                'comment' => 'Message a la personne concernee',
            ]);
            $migration->migrationOneTable($table);
        }
    }

    public static function uninstall(Migration $migration): void
    {
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [];
    }
}
