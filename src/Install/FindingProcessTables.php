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

use Config;
use GlpiPlugin\Grcmanager\FindingProcess;
use GlpiPlugin\Grcmanager\Nonconformity;
use Migration;

/**
 * Issue #2013 : processus d'un constat d'audit par identifiant (voir FindingProcess). La colonne est
 * ajoutée à l'installation comme à la mise à jour, puis les constats existants sont reliés une seule fois
 * au processus qui porte le nom saisi. Le repère n'est écrit qu'à la fin : une mise à jour interrompue
 * reprend le rapprochement sans rien perdre.
 */
final class FindingProcessTables implements FeatureTables
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';

    /** Date du rapprochement (état technique, jamais exporté avec les réglages). */
    public const LINKED_AT = 'finding_process_linked_at';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        // Rien : la table des constats appartient à Installer.php, la colonne est ajoutée par migrate().
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        $table = Nonconformity::getTable();
        if (!$DB->tableExists($table)) {
            return;
        }
        if (!$DB->fieldExists($table, FindingProcess::COLUMN, false)) {
            $migration->addField($table, FindingProcess::COLUMN, 'fkey', [
                'after'   => 'audited_process',
                'comment' => 'Processus audite, 0 : seulement le nom saisi',
            ]);
            $migration->addKey($table, FindingProcess::COLUMN);
            $migration->migrationOneTable($table);
        }
        $done = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::LINKED_AT]);
        if (($done[self::LINKED_AT] ?? '') === '') {
            if (countElementsInTable($table) > 0) {
                // Très ancienne version : l'entité des constats est ajoutée plus loin dans la même mise à
                // jour. Rapprochement remis à la mise à jour suivante, sans poser le repère.
                if (!$DB->fieldExists($table, 'entities_id', false)) {
                    return;
                }
                FindingProcess::linkByName();
            }
            Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::LINKED_AT => date('Y-m-d H:i:s')]);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        // Rien : la colonne part avec la table des constats, le repère avec le contexte de configuration.
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
