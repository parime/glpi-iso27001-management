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

use Migration;

/**
 * Issue #1620 : colonne `platforms` de la table des CVE du parc, systÃ¨mes d'exploitation visÃ©s par
 * la CVE pour cette version (Services\Cve\CpePlatform), vide si elle les vise tous. Une installation
 * neuve la reÃ§oit Ã  la crÃ©ation de la table (Installer) ; une installation plus ancienne ici, avec
 * la valeur vide pour les lignes existantes, soit le comportement d'avant (la CVE s'applique Ã 
 * toutes les machines) jusqu'au rapprochement suivant de la tÃ¢che planifiÃ©e, qui la calcule.
 */
final class ParkCvePlatformTables implements FeatureTables
{
    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        // Les migrations des FeatureTables passent par ordre alphabétique : celle-ci avant
        // ParkCveSourcesTables, qui ajoute la colonne `origin` placée devant `platforms`. Sur une
        // base antérieure aux deux, `origin` doit exister d'abord (sinon « Unknown column origin ») ;
        // l'appel est sans effet quand la colonne existe déjà.
        ParkCveSourcesTables::migrate($migration);

        if (
            !$DB->tableExists(ParkCveSourcesTables::PARK_CVES)
            || $DB->fieldExists(ParkCveSourcesTables::PARK_CVES, 'platforms')
        ) {
            return;
        }
        $migration->addField(ParkCveSourcesTables::PARK_CVES, 'platforms', 'varchar(64) NOT NULL DEFAULT \'\'', [
            'after'   => 'origin',
            'comment' => 'Systemes vises (target_sw), vide : tous',
        ]);
        $migration->migrationOneTable(ParkCveSourcesTables::PARK_CVES);
    }

    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
