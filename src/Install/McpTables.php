<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use Migration;

/**
 * Issue #876 : serveur MCP en lecture seule pour un assistant IA, désactivé par défaut.
 * - jetons personnels : liés à un utilisateur GLPI, seule l'empreinte SHA-256 du secret est
 *   gardée, révocables, avec une date d'expiration ;
 * - compteurs de limitation de débit (par jeton, et par adresse IP pour les échecs
 *   d'authentification), purgés au fil de l'eau.
 * Le journal des accès est celui de GLPI (Administration > Journaux). Créées si absentes
 * (rejouable), supprimées à la désinstallation avec les réglages.
 */
final class McpTables implements FeatureTables
{
    public const TOKENS = 'glpi_plugin_grcmanager_mcptokens';
    public const THROTTLES = 'glpi_plugin_grcmanager_mcpthrottles';
    private const AUDIT_LOGS = 'glpi_plugin_grcmanager_auditlogs';

    public const ENABLED_KEY = 'mcp_enabled';
    public const SCOPE_KEY = 'mcp_scope';
    public const RATE_KEY = 'mcp_rate_limit';
    public const DAYS_KEY = 'mcp_token_days';
    /** Noms de personnes transmis à l'assistant (absent ou 0 : masqués). */
    public const NAMES_KEY = 'mcp_person_names';
    public const CONFIG_KEYS = [
        self::ENABLED_KEY, self::SCOPE_KEY, self::RATE_KEY, self::DAYS_KEY, self::NAMES_KEY,
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::TOKENS)) {
            $DB->doQuery("CREATE TABLE `" . self::TOKENS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Utilisateur dont les droits s appliquent',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom donne par l utilisateur (assistant, poste)',
                `token_hash` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du secret, jamais le secret',
                `date_expiration` timestamp NULL DEFAULT NULL,
                `is_revoked` tinyint NOT NULL DEFAULT 0,
                `date_revoked` timestamp NULL DEFAULT NULL,
                `users_id_revoke` int {$keySign} NOT NULL DEFAULT 0,
                `date_last_use` timestamp NULL DEFAULT NULL,
                `call_count` int NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `token_hash` (`token_hash`),
                KEY `users_id` (`users_id`),
                KEY `users_id_revoke` (`users_id_revoke`),
                KEY `is_revoked` (`is_revoked`),
                KEY `date_expiration` (`date_expiration`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::THROTTLES)) {
            $DB->doQuery("CREATE TABLE `" . self::THROTTLES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `bucket` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du jeton ou de l adresse IP',
                `hits` int NOT NULL DEFAULT 0,
                `window_start` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `bucket` (`bucket`),
                KEY `window_start` (`window_start`)
            ) {$suffix}");
        }
    }

    /**
     * Journal d'audit, jamais purgé : clé pour y lire la provenance des fiches (RestrictedOrigin) sans le
     * parcourir en entier. Une installation neuve la reçoit avec la table (Installer).
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        if ($DB->tableExists(self::AUDIT_LOGS)) {
            $migration->addKey(self::AUDIT_LOGS, ['itemtype', 'action'], 'itemtype_action');
            $migration->migrationOneTable(self::AUDIT_LOGS);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::TOKENS);
        $migration->dropTable(self::THROTTLES);
        Config::deleteConfigurationValues('plugin:grcmanager', self::CONFIG_KEYS);
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
