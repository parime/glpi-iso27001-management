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

use CronTask;
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\NotificationTargetCalibrationPlan;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use Migration;
use Notification;
use NotificationTemplate;

/**
 * Issue #1507 (lot 4) : équipements de surveillance et de mesure (ISO 9001, 7.1.5).
 *
 * - plans d'étalonnage : un par matériel du parc (type et identifiant), avec l'entité du matériel ;
 * - étalonnages et vérifications de chaque plan (historique) ;
 * - tâche automatique quotidienne « calibrationdue », active : elle n'envoie rien tant que la norme
 *   ISO 9001 n'est pas active, ni tant que les notifications de GLPI sont désactivées ;
 * - notification « Équipement de mesure à étalonner » et son modèle (anglais par défaut et une
 *   traduction par langue du plugin), créés une seule fois, ici plutôt que dans la liste commune
 *   NotificationTemplateDefaults : une notification modifiée par l'administrateur n'est jamais
 *   réécrite.
 *
 * Désinstallation : tables, puis notification et modèle par les classes du cœur (leurs nettoyages
 * suppriment cibles, liens et traductions). La tâche automatique suit pluginClasses().
 */
final class CalibrationTables implements FeatureTables
{
    public const PLANS = 'glpi_plugin_grcmanager_calibrationplans';

    public const RECORDS = 'glpi_plugin_grcmanager_calibrationrecords';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::PLANS)) {
            $DB->doQuery("CREATE TABLE `" . self::PLANS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du materiel',
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Type du materiel du parc',
                `items_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Materiel du parc',
                `periodicity_months` int NOT NULL DEFAULT 12 COMMENT 'Periodicite de l etalonnage, en mois',
                `alert_days` int NOT NULL DEFAULT 30 COMMENT 'Alerte avant l echeance, en jours',
                `next_due_date` date DEFAULT NULL COMMENT 'Prochaine echeance',
                `last_calibration_date` date DEFAULT NULL COMMENT 'Dernier etalonnage ou verification',
                `last_result` varchar(16) NOT NULL DEFAULT '' COMMENT 'conforming, nonconforming, adjusted',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de l equipement',
                `comment` text,
                `last_alert_status` varchar(16) NOT NULL DEFAULT '' COMMENT 'Statut de la derniere alerte',
                `date_last_alert` date DEFAULT NULL COMMENT 'Date de la derniere alerte',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `item` (`itemtype`, `items_id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `users_id` (`users_id`),
                KEY `next_due_date` (`next_due_date`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::RECORDS)) {
            $fk = CalibrationPlan::FK;
            $DB->doQuery("CREATE TABLE `" . self::RECORDS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `{$fk}` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite du plan',
                `kind` varchar(16) NOT NULL DEFAULT 'calibration' COMMENT 'calibration, verification',
                `calibration_date` date DEFAULT NULL,
                `due_date` date DEFAULT NULL COMMENT 'Echeance suivante',
                `result` varchar(16) NOT NULL DEFAULT 'conforming' COMMENT 'conforming, nonconforming, adjusted',
                `performer` varchar(255) NOT NULL DEFAULT '' COMMENT 'Organisme ou personne',
                `certificate_reference` varchar(255) NOT NULL DEFAULT '',
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Certificat (document du materiel)',
                `comment` text,
                `nonconformities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Non-conformite creee',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Saisi par',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `{$fk}` (`{$fk}`),
                KEY `entities_id` (`entities_id`),
                KEY `calibration_date` (`calibration_date`),
                KEY `documents_id` (`documents_id`),
                KEY `nonconformities_id` (`nonconformities_id`),
                KEY `users_id` (`users_id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        CronTask::Register(
            CalibrationPlan::class,
            CalibrationPlan::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Previent avant l echeance de l etalonnage d un equipement de mesure (ISO 9001)',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
        self::seedNotification();
    }

    public static function migrate(Migration $migration): void
    {
    }

    /**
     * Notification de l'alerte d'étalonnage, créée une seule fois : destinataire par défaut, le
     * responsable de l'équipement (validateSendTo() filtre ensuite droits, norme et entité).
     */
    public static function seedNotification(): void
    {
        global $DB, $CFG_GLPI;

        $where = ['itemtype' => CalibrationPlan::class, 'event' => CalibrationPlan::EVENT];
        if ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count() > 0) {
            return;
        }
        $names = MoCatalog::translator((string) ($CFG_GLPI['language'] ?? 'en_GB'));
        $name = NotificationTemplateDefaults::NAME_PREFIX . $names('Measuring equipment to calibrate');
        $templateId = (int) (new NotificationTemplate())->add([
            'name'     => $name,
            'itemtype' => CalibrationPlan::class,
            'comment'  => '',
        ]);
        foreach (array_merge([''], NotificationTemplateDefaults::LANGUAGES) as $language) {
            $DB->insert('glpi_notificationtemplatetranslations', [
                'notificationtemplates_id' => $templateId,
                'language'                 => $language,
            ] + self::template(MoCatalog::translator($language)));
        }
        $notificationId = (int) (new Notification())->add([
            'name'         => $name,
            'entities_id'  => 0,
            'is_recursive' => 1,
            'itemtype'     => CalibrationPlan::class,
            'event'        => CalibrationPlan::EVENT,
            'is_active'    => 1,
        ]);
        $DB->insert('glpi_notifications_notificationtemplates', [
            'notifications_id'         => $notificationId,
            'mode'                     => 'mailing',
            'notificationtemplates_id' => $templateId,
        ]);
        $DB->insert('glpi_notificationtargets', [
            'notifications_id' => $notificationId,
            'type'             => Notification::USER_TYPE,
            'items_id'         => NotificationTargetCalibrationPlan::TARGET_RESPONSIBLE,
        ]);
    }

    /**
     * Objet et textes du modèle dans la langue du traducteur (msgid anglais).
     *
     * @param callable(string): string $t
     * @return array{subject: string, content_text: string, content_html: string}
     */
    public static function template(callable $t): array
    {
        $line = static fn (string $label, string $value): string => sprintf($t('%1$s: %2$s'), $t($label), $value);
        $title = sprintf($t('%1$s: %2$s'), '##calibration.status##', '##calibration.item##');
        $lines = [
            $line('Measuring equipment', '##calibration.item## (##calibration.itemtype##)'),
            $line('Due date', '##calibration.duedate##'),
            $line('Last calibration', '##calibration.lastdate## (##calibration.lastresult##)'),
        ];
        $advice = $t(
            'Plan the calibration or verification, then record its result on the Calibration tab of the '
                . 'equipment. Nothing is changed automatically.'
        );
        $text = $title . "\n\n" . implode("\n", $lines) . "\n\n" . $advice . "\n\n"
            . $line('View the equipment', '##calibration.url##') . "\n"
            . $line('Equipment due for calibration', '##calibration.listurl##');

        return ['subject' => $title, 'content_text' => $text, 'content_html' => nl2br(htmlescape($text))];
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::RECORDS);
        $migration->dropTable(self::PLANS);
        $notification = new Notification();
        foreach (
            $DB->request(['FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => CalibrationPlan::class]]) as $row
        ) {
            $notification->delete(['id' => $row['id']], true);
        }
        $template = new NotificationTemplate();
        foreach (
            $DB->request([
                'FROM'  => 'glpi_notificationtemplates',
                'WHERE' => ['itemtype' => CalibrationPlan::class],
            ]) as $row
        ) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    public static function pluginClasses(): array
    {
        return [CalibrationPlan::class, NotificationTargetCalibrationPlan::class];
    }
}
