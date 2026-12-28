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
 * Tables d'un registre d'exigences tenu par entité (NationalRegisterTrait et NationalCodeRegisterTrait) :
 * catégorie de chaque entité, et une fiche par élément du catalogue. Même schéma pour ReCyF (#599),
 * NIS2 Portugal (#1255) et BSI C5 (#1872) ; rien si les tables existent déjà.
 */
final class EntityRegisterSchema
{
    /**
     * Les textes sont des constantes du plugin, écrites telles quelles dans les commentaires SQL.
     *
     * @param string $categories catégories possibles d'une entité (commentaire de la colonne)
     * @param string $codeComment exemple de code du catalogue (commentaire de la colonne)
     */
    public static function install(
        string $entities,
        string $requirements,
        string $categories,
        string $codeComment,
        int $codeLength,
        string $keySign,
        string $charset,
        string $collation
    ): void {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists($entities)) {
            $DB->doQuery("CREATE TABLE `" . $entities . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `category` varchar(16) NOT NULL DEFAULT '' COMMENT '{$categories}',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `entities_id` (`entities_id`)
            ) {$suffix}");
        }
        if (!$DB->tableExists($requirements)) {
            $DB->doQuery("CREATE TABLE `" . $requirements . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `code` varchar({$codeLength}) NOT NULL DEFAULT '' COMMENT '{$codeComment}',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, partial, no',
                `justification` text,
                `implementation_status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, implemented, verified',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `due_date` date DEFAULT NULL,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `code`),
                KEY `is_recursive` (`is_recursive`),
                KEY `implementation_status` (`implementation_status`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
    }

    public static function uninstall(Migration $migration, string $entities, string $requirements): void
    {
        $migration->dropTable($requirements);
        $migration->dropTable($entities);
    }
}
