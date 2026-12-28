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

use GlpiPlugin\Grcmanager\IsmsChange;
use GlpiPlugin\Grcmanager\IsmsChangeTask;
use GlpiPlugin\Grcmanager\NotificationTargetIsmsChange;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use Migration;
use Notification;
use NotificationTemplate;

/**
 * Issue #1864 : planification des modifications du SMSI (exigence 6.3).
 *
 * - CHANGES : registre des modifications (objet, motif, conséquences possibles, effet sur l'intégrité
 *   du SMSI, ressources, demandeur, responsable, date prévue, approbation, lien facultatif vers un
 *   changement ou un projet de GLPI, revue de direction, revue après la mise en œuvre) ;
 * - TASKS : tâches de mise à jour issues de l'analyse d'impact, une par domaine touché (périmètre,
 *   contexte, risques, SoA, politiques, responsabilités, formation, communication, autre) ;
 * - notification « Modification du SMSI à approuver » et son modèle (anglais par défaut et une
 *   traduction par langue du plugin), créés une seule fois : une notification modifiée par
 *   l'administrateur n'est jamais réécrite.
 *
 * Désinstallation : tables, puis notification et modèle par les classes du cœur.
 */
final class IsmsChangeTables implements FeatureTables
{
    public const CHANGES = 'glpi_plugin_grcmanager_ismschanges';
    public const TASKS = 'glpi_plugin_grcmanager_ismschangetasks';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::CHANGES)) {
            $DB->doQuery("CREATE TABLE `" . self::CHANGES . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Objet de la modification',
                `reason` varchar(20) NOT NULL DEFAULT 'other' COMMENT 'organisation, site, acquisition, supplier, technology, people, framework, regulation, improvement, other',
                `description` text COMMENT 'Ce qui change et pourquoi',
                `consequences` text COMMENT 'Consequences possibles',
                `integrity` text COMMENT 'Maintien de l integrite du SMSI pendant la modification',
                `resources` text COMMENT 'Ressources necessaires',
                `users_id_requester` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Demandeur',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Groupe responsable',
                `date_planned` date DEFAULT NULL COMMENT 'Date prevue',
                `status` varchar(16) NOT NULL DEFAULT 'proposed' COMMENT 'proposed, approved, in_progress, done, abandoned',
                `users_id_approval` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Approuvee ou refusee par',
                `date_approval` timestamp NULL DEFAULT NULL,
                `approval_comment` text,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Change ou Project de GLPI (facultatif)',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_managementreviews_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Revue de direction',
                `date_done` date DEFAULT NULL COMMENT 'Date de realisation',
                `date_review` date DEFAULT NULL COMMENT 'Revue apres la mise en oeuvre',
                `review_comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `reason` (`reason`),
                KEY `status` (`status`),
                KEY `users_id_requester` (`users_id_requester`),
                KEY `users_id` (`users_id`),
                KEY `groups_id` (`groups_id`),
                KEY `users_id_approval` (`users_id_approval`),
                KEY `date_planned` (`date_planned`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `plugin_grcmanager_managementreviews_id` (`plugin_grcmanager_managementreviews_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::TASKS)) {
            $DB->doQuery("CREATE TABLE `" . self::TASKS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ismschanges_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Celle de la modification',
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `area` varchar(20) NOT NULL DEFAULT 'other' COMMENT 'scope, context, risks, soa, policies, responsibilities, training, communication, other',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Ce qu il faut mettre a jour',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `date_due` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open, done, justified',
                `justification` text COMMENT 'Pourquoi rien n est a mettre a jour',
                `date_done` date DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ismschanges_id` (`plugin_grcmanager_ismschanges_id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `area` (`area`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`),
                KEY `date_due` (`date_due`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        self::seedNotification();
    }

    public static function migrate(Migration $migration): void
    {
    }

    /**
     * Notification « Modification du SMSI à approuver », créée une seule fois : destinataires par
     * défaut, les approbateurs réglés (validateSendTo() filtre ensuite droits et entité).
     */
    public static function seedNotification(): void
    {
        global $DB, $CFG_GLPI;

        $where = ['itemtype' => IsmsChange::class, 'event' => IsmsChange::EVENT_APPROVAL];
        if ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count() > 0) {
            return;
        }
        $names = MoCatalog::translator((string) ($CFG_GLPI['language'] ?? 'en_GB'));
        $name = NotificationTemplateDefaults::NAME_PREFIX . $names('ISMS change to approve');
        $templateId = (int) (new NotificationTemplate())->add([
            'name'     => $name,
            'itemtype' => IsmsChange::class,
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
            'itemtype'     => IsmsChange::class,
            'event'        => IsmsChange::EVENT_APPROVAL,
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
            'items_id'         => NotificationTargetIsmsChange::TARGET_APPROVERS,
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
        $title = sprintf($t('%1$s: %2$s'), $t('ISMS change to approve'), '##ismschange.name##');
        $lines = [
            $line('Reason for the change', '##ismschange.reason##'),
            $line('Planned date', '##ismschange.dateplanned##'),
            $line('Requested by', '##ismschange.requester##'),
            $line('Description', '##ismschange.description##'),
        ];
        $advice = $t(
            'You are one of the approvers of the changes to the management system. Read the possible '
                . 'consequences and the resources needed, then approve or reject the change on its form. '
                . 'Nothing is changed automatically.'
        );
        $text = $title . "\n\n" . implode("\n", $lines) . "\n\n" . $advice . "\n\n"
            . $line('View the change', '##ismschange.url##') . "\n"
            . $line('ISMS changes', '##ismschange.listurl##');

        return ['subject' => $title, 'content_text' => $text, 'content_html' => nl2br(htmlescape($text))];
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::CHANGES);
        $migration->dropTable(self::TASKS);
        $notification = new Notification();
        foreach (
            $DB->request([
                'FROM'  => 'glpi_notifications',
                'WHERE' => ['itemtype' => IsmsChange::class],
            ]) as $row
        ) {
            $notification->delete(['id' => $row['id']], true);
        }
        $template = new NotificationTemplate();
        foreach (
            $DB->request([
                'FROM'  => 'glpi_notificationtemplates',
                'WHERE' => ['itemtype' => IsmsChange::class],
            ]) as $row
        ) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    public static function pluginClasses(): array
    {
        return [IsmsChange::class, IsmsChangeTask::class, NotificationTargetIsmsChange::class];
    }
}
