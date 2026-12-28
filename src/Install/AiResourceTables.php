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

use GlpiPlugin\Grcmanager\AiDataset;
use GlpiPlugin\Grcmanager\AiModel;
use Migration;

/**
 * Issue #1892 : modèles et jeux de données des systèmes d'IA, dans une entité comme les systèmes ; versions
 * d'un modèle ; vérifications et validations d'une version, jamais modifiées une fois enregistrées ;
 * modèles (et leur version) et jeux de données (et leur usage) de chaque système.
 */
final class AiResourceTables implements FeatureTables
{
    public const MODELS = 'glpi_plugin_grcmanager_aimodels';
    public const VERSIONS = 'glpi_plugin_grcmanager_aimodelversions';
    public const RECORDS = 'glpi_plugin_grcmanager_aimodelvalidations';
    public const DATASETS = 'glpi_plugin_grcmanager_aidatasets';
    public const LINKS = 'glpi_plugin_grcmanager_aisystemresources';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $id = "int {$keySign} NOT NULL";
        $register = "`id` {$id} AUTO_INCREMENT,
            `entities_id` {$id} DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `name` varchar(255) NOT NULL DEFAULT '',
            `suppliers_id` {$id} DEFAULT 0 COMMENT 'Fournisseur du coeur',
            `users_id_owner` {$id} DEFAULT 0 COMMENT 'Responsable',
            `comment` text,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `name` (`name`),
            KEY `suppliers_id` (`suppliers_id`),
            KEY `users_id_owner` (`users_id_owner`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`),";
        $tables = [
            self::MODELS   => "{$register}
                `provider_type` varchar(16) NOT NULL DEFAULT 'supplier' COMMENT 'supplier, internal, open',
                `softwares_id` {$id} DEFAULT 0 COMMENT 'Logiciel du coeur',
                `license` varchar(255) NOT NULL DEFAULT '' COMMENT 'Licence ou conditions d usage',
                `description` text COMMENT 'Ce que fait le modele et ses limites',
                KEY `softwares_id` (`softwares_id`)",
            self::DATASETS => "{$register}
                `version` varchar(100) NOT NULL DEFAULT '',
                `origin` varchar(64) NOT NULL DEFAULT '' COMMENT 'Liste reglable, voir AiResourceLists',
                `provenance` text COMMENT 'Source, date de collecte, transformations',
                `personal_data` varchar(8) NOT NULL DEFAULT '' COMMENT 'yes, no ; vide : pas encore dit',
                `plugin_grcmanager_processingactivities_id` {$id} DEFAULT 0
                    COMMENT 'Traitement du registre RGPD',
                `quality_checks` text COMMENT 'Controles de qualite realises',
                `quality_date` date DEFAULT NULL,
                `bias_checks` text COMMENT 'Recherche de biais realisee',
                `bias_date` date DEFAULT NULL,
                KEY `personal_data` (`personal_data`),
                KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`)",
            self::VERSIONS => "`id` {$id} AUTO_INCREMENT,
                `plugin_grcmanager_aimodels_id` {$id} DEFAULT 0,
                `name` varchar(100) NOT NULL DEFAULT '',
                `changes` text COMMENT 'Ce qui change dans cette version',
                `date_production` date DEFAULT NULL COMMENT 'Mise en production',
                `date_end` date DEFAULT NULL COMMENT 'Fin d utilisation',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aimodels_id`, `name`),
                KEY `name` (`name`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)",
            self::RECORDS  => "`id` {$id} AUTO_INCREMENT,
                `plugin_grcmanager_aimodelversions_id` {$id} DEFAULT 0,
                `kind` varchar(16) NOT NULL DEFAULT 'validation' COMMENT 'verification, validation',
                `criteria` text COMMENT 'Criteres verifies',
                `result` varchar(16) NOT NULL DEFAULT '' COMMENT 'passed, reserved, failed',
                `comment` text,
                `date_done` date DEFAULT NULL,
                `documents_id` {$id} DEFAULT 0 COMMENT 'Preuve parmi les documents du modele',
                `document_sha1` varchar(40) NOT NULL DEFAULT '' COMMENT 'Empreinte du document a cette date',
                `users_id` {$id} DEFAULT 0 COMMENT 'Personne qui se prononce',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_aimodelversions_id` (`plugin_grcmanager_aimodelversions_id`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)",
            self::LINKS    => "`id` {$id} AUTO_INCREMENT,
                `plugin_grcmanager_aisystems_id` {$id} DEFAULT 0,
                `plugin_grcmanager_aimodels_id` {$id} DEFAULT 0 COMMENT '0 : ligne d un jeu de donnees',
                `plugin_grcmanager_aimodelversions_id` {$id} DEFAULT 0 COMMENT '0 : version non precisee',
                `plugin_grcmanager_aidatasets_id` {$id} DEFAULT 0 COMMENT '0 : ligne d un modele',
                `purpose` varchar(64) NOT NULL DEFAULT '' COMMENT 'Usage du jeu de donnees',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_aisystems_id`, `plugin_grcmanager_aimodels_id`,
                    `plugin_grcmanager_aimodelversions_id`, `plugin_grcmanager_aidatasets_id`, `purpose`),
                KEY `plugin_grcmanager_aimodels_id` (`plugin_grcmanager_aimodels_id`),
                KEY `plugin_grcmanager_aimodelversions_id` (`plugin_grcmanager_aimodelversions_id`),
                KEY `plugin_grcmanager_aidatasets_id` (`plugin_grcmanager_aidatasets_id`),
                KEY `date_creation` (`date_creation`)",
        ];
        foreach ($tables as $table => $columns) {
            if (!$DB->tableExists($table)) {
                $DB->doQuery("CREATE TABLE `{$table}` ({$columns}
                    ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
            }
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        foreach ([self::LINKS, self::RECORDS, self::VERSIONS, self::MODELS, self::DATASETS] as $table) {
            $migration->dropTable($table);
        }
    }

    /** @return list<class-string> */
    public static function pluginClasses(): array
    {
        return [AiModel::class, AiDataset::class];
    }
}
