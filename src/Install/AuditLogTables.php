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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Services\Incident\AuditChain;
use Migration;

/**
 * Journal d'audit : entité de chaque entrée et version de la chaîne d'empreintes. La table elle-même est
 * créée par l'installeur et gardée à la désinstallation.
 *
 * Les entrées déjà écrites ne sont pas modifiées : entité inconnue (null) et version 1, donc une empreinte
 * toujours calculée sur les mêmes champs. Un seul ALTER, colonnes en fin de table : ajout immédiat sous
 * MariaDB et MySQL 8, seul l'index est à construire.
 */
final class AuditLogTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $table = AuditLog::getTable();
        if (!$DB->tableExists($table) || $DB->fieldExists($table, 'chain_version', false)) {
            return;
        }
        // Sans l'index : la base ajoute alors les colonnes sans recopier un journal déjà grand.
        $DB->doQuery("ALTER TABLE `{$table}`
            ADD COLUMN `entities_id` int {$keySign} NULL DEFAULT NULL COMMENT 'Null : entite inconnue',
            ADD COLUMN `chain_version` tinyint NOT NULL DEFAULT " . AuditChain::VERSION_LEGACY);
        // Le cache des colonnes de la requête en cours ignore encore les nouvelles.
        $DB->fieldExists($table, 'chain_version', false);
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        // Installation neuve : la table n'existe pas encore, l'installeur la crée ensuite avec ces colonnes.
        if (!$DB->tableExists(AuditLog::getTable())) {
            return;
        }
        // Sans effet si l'index existe déjà.
        $migration->addKey(AuditLog::getTable(), 'entities_id');
        $migration->migrationOneTable(AuditLog::getTable());
    }

    /** Journal conservé à la désinstallation. */
    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
