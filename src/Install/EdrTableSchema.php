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
 * Issue #850 : structure commune de la table des alertes proposées par un connecteur EDR (même
 * forme pour chaque éditeur, lue par EdrProposalWorkflow). Seule la longueur de l'identifiant
 * externe et les commentaires changent d'un éditeur à l'autre. Utilisée à l'installation seulement.
 */
final class EdrTableSchema
{
    /**
     * Crée la table des propositions si elle n'existe pas.
     */
    public static function createProposalTable(
        string $table,
        int $externalIdLength,
        string $agentComment,
        string $keySign,
        string $charset,
        string $collation,
        string $externalIdComment = 'Identifiant de l alerte (anti-doublon)'
    ): void {
        global $DB;

        if ($DB->tableExists($table)) {
            return;
        }
        $length = max(64, min(255, $externalIdLength));
        $comment = str_replace("'", ' ', $agentComment);
        $externalComment = str_replace("'", ' ', $externalIdComment);
        $DB->doQuery("CREATE TABLE `" . $table . "` (
            `id` int {$keySign} NOT NULL AUTO_INCREMENT,
            `external_id` varchar({$length}) NOT NULL DEFAULT '' COMMENT '{$externalComment}',
            `kind` varchar(10) NOT NULL DEFAULT 'alert',
            `name` varchar(255) NOT NULL DEFAULT '',
            `detected_at` timestamp NULL DEFAULT NULL,
            `severity` varchar(10) NOT NULL DEFAULT 'minor',
            `hostname` varchar(255) NOT NULL DEFAULT '',
            `username` varchar(255) NOT NULL DEFAULT '',
            `agent_id` varchar(64) NOT NULL DEFAULT '' COMMENT '{$comment}',
            `computers_id` int {$keySign} NOT NULL DEFAULT 0,
            `entities_id` int {$keySign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `data` longtext COMMENT 'Champs lus dans l API (JSON), jamais modifies',
            `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending, imported, ignored',
            `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
            `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Qui a importe ou ecarte',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `external_id` (`external_id`),
            KEY `status` (`status`),
            KEY `entities_id` (`entities_id`),
            KEY `computers_id` (`computers_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
    }
}
