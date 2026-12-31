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
use CronTask;
use GlpiPlugin\Grcmanager\Services\Whistleblowing\WhistleblowDigest;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use Migration;
use ProfileRight;

/**
 * Issue #1441 : canal de signalement anonyme (alerte éthique et sécurité).
 *
 * Aucune colonne ne peut désigner l'auteur : ni adresse IP, ni agent utilisateur, ni session, ni
 * compte GLPI. Le code de suivi n'est gardé que sous forme d'empreinte. Les compteurs de la
 * limitation de débit ne gardent que des HMAC dont le sel, renouvelé chaque heure, est effacé avec
 * eux (table des sels, une seule ligne).
 *
 * Droit dédié « plugin_grcmanager_whistleblowing » créé à 0 pour tous les profils, Super-Admin
 * compris : l'administrateur l'accorde lui-même aux personnes chargées des signalements.
 */
final class WhistleblowingTables implements FeatureTables
{
    public const REPORTS = 'glpi_plugin_grcmanager_whistleblowreports';
    public const MESSAGES = 'glpi_plugin_grcmanager_whistleblowmessages';
    public const THROTTLES = 'glpi_plugin_grcmanager_whistleblowthrottles';
    public const SALTS = 'glpi_plugin_grcmanager_whistleblowsalts';
    public const REPORT_FK = 'plugin_grcmanager_whistleblowreports_id';

    public const RIGHT = 'plugin_grcmanager_whistleblowing';
    public const CONFIG_KEYS = ['whistleblowing_enabled', 'whistleblowing_entity', 'whistleblowing_intro'];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $suffix = "ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if (!$DB->tableExists(self::REPORTS)) {
            $DB->doQuery("CREATE TABLE `" . self::REPORTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite qui recoit les signalements (reglage)',
                `category` varchar(32) NOT NULL DEFAULT 'other',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Objet ecrit par l auteur',
                `content` text COMMENT 'Description ecrite par l auteur',
                `code_hash` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du code de suivi, jamais le code',
                `status` varchar(16) NOT NULL DEFAULT 'received' COMMENT 'received, acknowledged, closed',
                `outcome` varchar(32) NOT NULL DEFAULT '' COMMENT 'Issue a la cloture',
                `date_acknowledged` timestamp NULL DEFAULT NULL,
                `date_feedback` timestamp NULL DEFAULT NULL,
                `date_closed` timestamp NULL DEFAULT NULL,
                `users_id_handler` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Gestionnaire (jamais l auteur)',
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` date DEFAULT NULL COMMENT 'Jour de reception, sans heure (anonymat)',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `code_hash` (`code_hash`),
                KEY `entities_id` (`entities_id`),
                KEY `status` (`status`),
                KEY `users_id_handler` (`users_id_handler`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`),
                KEY `date_creation` (`date_creation`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::MESSAGES)) {
            $DB->doQuery("CREATE TABLE `" . self::MESSAGES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `" . self::REPORT_FK . "` int {$keySign} NOT NULL DEFAULT 0,
                `direction` varchar(16) NOT NULL DEFAULT 'reporter' COMMENT 'reporter ou handler',
                `content` text,
                `is_feedback` tinyint NOT NULL DEFAULT 0 COMMENT 'Retour d information de la directive',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Gestionnaire ; toujours 0 pour l auteur',
                `date_creation` date DEFAULT NULL COMMENT 'Jour du message, sans heure (anonymat)',
                PRIMARY KEY (`id`),
                KEY `" . self::REPORT_FK . "` (`" . self::REPORT_FK . "`),
                KEY `users_id` (`users_id`)
            ) {$suffix}");
        }
        if (!$DB->tableExists(self::THROTTLES)) {
            $DB->doQuery("CREATE TABLE `" . self::THROTTLES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `bucket` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 d un compteur global ou d un HMAC sale',
                `hits` int NOT NULL DEFAULT 0,
                `window_start` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `bucket` (`bucket`),
                KEY `window_start` (`window_start`)
            ) {$suffix}");
        }
        CronTask::Register(WhistleblowReport::class, WhistleblowDigest::CRON_NAME, HOUR_TIMESTAMP, [
            'comment' => 'Avis groupe quotidien aux gestionnaires du canal d alerte',
            'mode'    => self::mailQueueMode(),
        ]);
        if (!$DB->tableExists(self::SALTS)) {
            $DB->doQuery("CREATE TABLE `" . self::SALTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `salt` char(64) NOT NULL DEFAULT '' COMMENT 'Sel aleatoire de la fenetre en cours',
                `window_start` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) {$suffix}");
        }
    }

    /**
     * Droit créé une seule fois, à 0 pour tous les profils (aucun n'est choisi à la place de l'administrateur).
     * Les dates écrites par la page publique sont au jour : une table créée avant ce choix (branche de
     * développement) perd l'heure de ses dates.
     */
    public static function migrate(Migration $migration): void
    {
        global $DB;

        foreach ([self::REPORTS, self::MESSAGES] as $table) {
            if (!$DB->tableExists($table)) {
                continue;
            }
            $field = $DB->listFields($table)['date_creation'] ?? null;
            if (is_array($field) && stripos((string) $field['Type'], 'timestamp') === 0) {
                $migration->changeField($table, 'date_creation', 'date_creation', 'date', ['null' => true]);
                $migration->migrationOneTable($table);
            }
            if (!$DB->fieldExists($table, 'notify_pending', false)) {
                $migration->addField($table, 'notify_pending', 'bool', [
                    'value' => 0, 'comment' => 'A annoncer dans le prochain avis groupe',
                ]);
                $migration->migrationOneTable($table);
            }
        }
        if (!$DB->fieldExists(self::REPORTS, 'is_to_moderate', false)) {
            $migration->addField(self::REPORTS, 'is_to_moderate', 'bool', [
                'value' => 0, 'comment' => 'Recu au-dessus de la limite commune, a verifier',
            ]);
            $migration->migrationOneTable(self::REPORTS);
        }
        self::forgetQueuedNotifications();
        self::followMailQueue();

        if ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::RIGHT]])->count() === 0) {
            ProfileRight::addProfileRights([self::RIGHT]);
        }
    }

    /**
     * Mode (visites de GLPI ou ligne de commande) de la tâche qui envoie les courriels de GLPI : là où les
     * courriels partent, l'avis groupé part aussi, même sans planificateur sur le serveur.
     *
     * @return CronTask::MODE_INTERNAL|CronTask::MODE_EXTERNAL
     */
    private static function mailQueueMode(): int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['mode'],
            'FROM'   => 'glpi_crontasks',
            'WHERE'  => ['itemtype' => 'QueuedNotification', 'name' => 'queuednotification'],
        ])->current();

        return (int) ($row['mode'] ?? 0) === CronTask::MODE_INTERNAL
            ? CronTask::MODE_INTERNAL
            : CronTask::MODE_EXTERNAL;
    }

    /** Tâche déjà enregistrée mais jamais lancée : même mode que l'envoi des courriels. */
    private static function followMailQueue(): void
    {
        global $DB;

        $DB->update('glpi_crontasks', ['mode' => self::mailQueueMode()], [
            'itemtype' => WhistleblowReport::class,
            'name'     => WhistleblowDigest::CRON_NAME,
            'lastrun'  => null,
        ]);
    }

    /**
     * Les notifications des versions précédentes, une par signalement, gardent son numéro et l'heure exacte
     * dans la file d'envoi de GLPI : elles en sont retirées. Celles qui n'étaient pas parties sont remplacées
     * par l'avis groupé. L'avis lui-même n'a pas de numéro (0) et n'est pas touché.
     */
    private static function forgetQueuedNotifications(): void
    {
        global $DB;

        $where = ['itemtype' => WhistleblowReport::class, 'items_id' => ['>', 0]];
        $waiting = array_column(iterator_to_array($DB->request([
            'SELECT' => 'items_id',
            'FROM'   => 'glpi_queuednotifications',
            'WHERE'  => $where + ['is_deleted' => 0, 'sent_time' => null],
        ]), false), 'items_id');
        if ($waiting !== []) {
            $DB->update(self::REPORTS, ['notify_pending' => 1], ['id' => $waiting]);
        }
        if (countElementsInTable('glpi_queuednotifications', $where) > 0) {
            $DB->delete('glpi_queuednotifications', $where);
        }
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        foreach ([self::REPORTS, self::MESSAGES, self::THROTTLES, self::SALTS] as $table) {
            $migration->dropTable($table);
        }
        ProfileRight::deleteProfileRights([self::RIGHT]);
        Config::deleteConfigurationValues('plugin:grcmanager', self::CONFIG_KEYS);
        $itemtype = WhistleblowReport::class;
        $notification = new \Notification();
        foreach ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => $itemtype]]) as $row) {
            $notification->delete(['id' => $row['id']], true);
        }
        $template = new \NotificationTemplate();
        foreach ($DB->request(['FROM' => 'glpi_notificationtemplates', 'WHERE' => ['itemtype' => $itemtype]]) as $row) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    public static function pluginClasses(): array
    {
        return [
            WhistleblowReport::class,
            \GlpiPlugin\Grcmanager\NotificationTargetWhistleblowReport::class,
        ];
    }
}
