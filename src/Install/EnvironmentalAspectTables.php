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

use GlpiPlugin\Grcmanager\EnvironmentalAspect;
use Migration;

/**
 * Issue #1506 (lot 1) : table du registre des aspects et impacts environnementaux (ISO 14001, 6.1.2).
 *
 * Un aspect par ligne : activité, produit ou service et lieu de GLPI, famille d'aspect, impact,
 * aspect direct ou indirect, condition de fonctionnement (normale, anormale, urgence), cotation
 * (gravité x fréquence), obligation de conformité liée et attente des parties intéressées, moyens de
 * maîtrise et leur efficacité, actions prévues avec échéance et responsable, statut, dernière revue,
 * non-conformité liée. Le score et la significativité sont recalculés à chaque enregistrement (tri et
 * filtres de la liste). Création rejouable (table créée si absente).
 */
final class EnvironmentalAspectTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_environmentalaspects';

    /**
     * Colonnes de la table : nom => définition SQL (`%u` remplacé par l'attribut de signe des clés).
     */
    private const COLUMNS = [
        'id'                       => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'              => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'             => 'tinyint NOT NULL DEFAULT 0',
        'name'                     => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Aspect'",
        'activity'                 => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Activite, produit ou service'",
        'locations_id'             => "int %u NOT NULL DEFAULT 0 COMMENT 'Lieu de GLPI'",
        'aspect_category'          => "varchar(16) NOT NULL DEFAULT 'other' COMMENT 'Famille d aspect'",
        'impact'                   => "text COMMENT 'Impact sur l environnement'",
        'aspect_scope'             => "varchar(8) NOT NULL DEFAULT 'direct' COMMENT 'direct, indirect'",
        'situation'                => "varchar(16) NOT NULL DEFAULT 'normal' COMMENT 'normal, abnormal, emergency'",
        'severity'                 => 'tinyint NOT NULL DEFAULT 1',
        'frequency'                => 'tinyint NOT NULL DEFAULT 1',
        'score'                    => 'tinyint NOT NULL DEFAULT 1',
        'complianceobligations_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Obligation de conformite liee'",
        'stakeholder_concern'      => "tinyint NOT NULL DEFAULT 0 COMMENT 'Attente de parties interessees'",
        'is_significant'           => "tinyint NOT NULL DEFAULT 0 COMMENT 'Calcule'",
        'existing_controls'        => "text COMMENT 'Moyens de maitrise'",
        'control_level'            => "varchar(16) NOT NULL DEFAULT 'none' COMMENT 'none, partial, effective'",
        'planned_actions'          => "text COMMENT 'Actions prevues'",
        'action_due_date'          => 'date DEFAULT NULL',
        'users_id_owner'           => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable des actions'",
        'status'                   => "varchar(16) NOT NULL DEFAULT 'identified' COMMENT 'Statut'",
        'last_review_date'         => "date DEFAULT NULL COMMENT 'Derniere revue'",
        'nonconformities_id'       => "int %u NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee'",
        'users_id'                 => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'            => 'timestamp NULL DEFAULT NULL',
        'date_mod'                 => 'timestamp NULL DEFAULT NULL',
    ];

    /** Colonnes indexées (une clé simple chacune). */
    private const KEYS = [
        'entities_id', 'is_recursive', 'locations_id', 'aspect_category', 'situation', 'is_significant',
        'complianceobligations_id', 'action_due_date', 'users_id_owner', 'status', 'last_review_date',
        'nonconformities_id', 'users_id', 'date_creation', 'date_mod',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            return;
        }
        $definitions = array_map(
            static fn (string $column, string $sql): string
                => sprintf('`%s` %s', $column, str_replace('%u', $keySign, $sql)),
            array_keys(self::COLUMNS),
            self::COLUMNS
        );
        $definitions[] = 'PRIMARY KEY (`id`)';
        foreach (self::KEYS as $key) {
            $definitions[] = sprintf('KEY `%1$s` (`%1$s`)', $key);
        }
        $DB->doQuery(sprintf(
            "CREATE TABLE `%s` (\n    %s\n) ENGINE=InnoDB DEFAULT CHARSET=%s COLLATE=%s",
            self::TABLE,
            implode(",\n    ", $definitions),
            $charset,
            $collation
        ));
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TABLE);
    }

    public static function pluginClasses(): array
    {
        return [EnvironmentalAspect::class];
    }
}
