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
 * Issue #1494 : registre des traitements aligné sur le modèle de la CNIL. Une table des acteurs du
 * registre par entité (responsable de traitement, représentant dans l'Union, délégué à la protection
 * des données), une ligne par rôle ; deux champs du modèle ajoutés à la fiche du traitement
 * (sous-finalités, documentation des transferts hors UE).
 */
final class PrivacyRegisterTables implements FeatureTables
{
    public const ACTORS = 'glpi_plugin_grcmanager_privacyregisteractors';

    public const ACTIVITIES = 'glpi_plugin_grcmanager_processingactivities';

    /** @var array<string, string> colonnes ajoutées à la fiche du traitement => colonne qui précède */
    public const ACTIVITY_FIELDS = [
        'sub_purposes'           => 'purpose',
        'transfer_documentation' => 'transfer_safeguards',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::ACTORS)) {
            return;
        }
        $DB->doQuery("CREATE TABLE `" . self::ACTORS . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `role` varchar(16) NOT NULL DEFAULT '' COMMENT 'controller, representative, dpo',
            `lastname` varchar(255) NOT NULL DEFAULT '',
            `firstname` varchar(255) NOT NULL DEFAULT '',
            `company` varchar(255) NOT NULL DEFAULT '' COMMENT 'Organisme (DPO externe, personne morale)',
            `address` text,
            `postcode` varchar(32) NOT NULL DEFAULT '',
            `town` varchar(255) NOT NULL DEFAULT '',
            `country` varchar(255) NOT NULL DEFAULT '',
            `phone` varchar(64) NOT NULL DEFAULT '',
            `email` varchar(255) NOT NULL DEFAULT '',
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`entities_id`, `role`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::ACTIVITIES)) {
            return;
        }
        $added = false;
        foreach (self::ACTIVITY_FIELDS as $field => $after) {
            if (!$DB->fieldExists(self::ACTIVITIES, $field)) {
                $migration->addField(self::ACTIVITIES, $field, 'text', ['after' => $after]);
                $added = true;
            }
        }
        if ($added) {
            $migration->migrationOneTable(self::ACTIVITIES);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ACTORS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
