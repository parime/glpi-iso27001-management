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
use Migration;

/**
 * Issue #874 : page de confiance (Trust Center) servie par GLPI, désactivée par défaut.
 * - éléments : ce que l'organisation choisit de montrer, un par un (certificat, résumé de la SoA,
 *   politique, réponse de la bibliothèque des questionnaires, document), public ou réservé aux
 *   détenteurs d'un jeton (accord de confidentialité) ; jamais publié à la création ;
 * - jetons : accès aux éléments réservés, accordé à un destinataire, expirant, révocable ; seule
 *   l'empreinte SHA-256 du jeton est gardée ;
 * - consultations : chaque ouverture de la page et chaque téléchargement fait avec un jeton.
 * Créées si absentes (rejouable), supprimées à la désinstallation avec les réglages.
 */
final class TrustCenterTables implements FeatureTables
{
    public const ITEMS = 'glpi_plugin_grcmanager_trustcenteritems';
    public const TOKENS = 'glpi_plugin_grcmanager_trustcentertokens';
    public const ACCESSES = 'glpi_plugin_grcmanager_trustcenteraccesses';
    public const ITEM_FK = 'plugin_grcmanager_trustcenteritems_id';
    public const TOKEN_FK = 'plugin_grcmanager_trustcentertokens_id';

    /** Réglages de la page (onglet Général de la configuration du plugin). */
    public const CONFIG_KEYS = [
        'trust_center_enabled', 'trust_center_public_url', 'trust_center_token_days', 'trust_center_title',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::ITEMS)) {
            $DB->doQuery("CREATE TABLE `" . self::ITEMS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `kind` varchar(32) NOT NULL DEFAULT '' COMMENT 'certificate, soa_summary, policy, answer, document',
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text COMMENT 'Texte public de l element',
                `audience` varchar(16) NOT NULL DEFAULT 'nda' COMMENT 'public ou nda (jeton exige)',
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Politique ou reponse de la bibliotheque',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Document GLPI propose au telechargement',
                `issuer` varchar(255) NOT NULL DEFAULT '' COMMENT 'Organisme de certification',
                `date_expiration` date DEFAULT NULL COMMENT 'Fin de validite du certificat',
                `public_key` char(32) NOT NULL DEFAULT '' COMMENT 'Cle aleatoire des adresses publiques',
                `is_published` tinyint NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la derniere publication',
                `date_publication` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `public_key` (`public_key`),
                KEY `entities_id` (`entities_id`),
                KEY `kind` (`kind`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `documents_id` (`documents_id`),
                KEY `is_published` (`is_published`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::TOKENS)) {
            $DB->doQuery("CREATE TABLE `" . self::TOKENS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Elements reserves de cette entite et de ses sous-entites',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Destinataire',
                `nda_reference` varchar(255) NOT NULL DEFAULT '' COMMENT 'Reference de l accord de confidentialite',
                `token_hash` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du jeton, jamais le jeton',
                `date_expiration` timestamp NULL DEFAULT NULL,
                `is_revoked` tinyint NOT NULL DEFAULT 0,
                `date_revoked` timestamp NULL DEFAULT NULL,
                `users_id_revoke` int {$keySign} NOT NULL DEFAULT 0,
                `access_count` int NOT NULL DEFAULT 0,
                `date_last_access` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a accorde l acces',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `token_hash` (`token_hash`),
                KEY `entities_id` (`entities_id`),
                KEY `name` (`name`),
                KEY `is_revoked` (`is_revoked`),
                KEY `users_id` (`users_id`),
                KEY `users_id_revoke` (`users_id_revoke`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::ACCESSES)) {
            $tokenFk = self::TOKEN_FK;
            $itemFk = self::ITEM_FK;
            $DB->doQuery("CREATE TABLE `" . self::ACCESSES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `{$tokenFk}` int {$keySign} NOT NULL DEFAULT 0,
                `{$itemFk}` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 : ouverture de la page',
                `event` varchar(16) NOT NULL DEFAULT 'view' COMMENT 'view ou download',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `{$tokenFk}` (`{$tokenFk}`),
                KEY `{$itemFk}` (`{$itemFk}`),
                KEY `date_creation` (`date_creation`)
            ) {$suffix}");
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ITEMS);
        $migration->dropTable(self::TOKENS);
        $migration->dropTable(self::ACCESSES);
        Config::deleteConfigurationValues('plugin:grcmanager', self::CONFIG_KEYS);
    }

    public static function pluginClasses(): array
    {
        return [
            \GlpiPlugin\Grcmanager\TrustCenterItem::class,
            \GlpiPlugin\Grcmanager\TrustCenterToken::class,
        ];
    }
}
