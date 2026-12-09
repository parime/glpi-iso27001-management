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

use GlpiPlugin\Grcmanager\NotificationTargetResponsibilityAcknowledgement as Target;
use GlpiPlugin\Grcmanager\ResponsibilityAcknowledgement;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationHtml;
use Migration;
use Notification;
use NotificationTemplate;
use NotificationTemplateTranslation;

/**
 * Issue #1414 : prises de connaissance des responsabilités de la matrice (#612). Une ligne par
 * confirmation, jamais modifiée : personne, empreinte et copie JSON des affectations confirmées
 * (une « version » de ses affectations, réutilisable par l'historique des révisions, #1415).
 *
 * Notification de relance « Responsabilités à confirmer » créée **désactivée** : rien ne part tant
 * qu'un administrateur ne l'a pas activée. Son modèle ne contient que des balises, remplies dans la
 * langue de chaque destinataire. Table, notification et modèle supprimés à la désinstallation.
 */
final class ResponsibilityAcknowledgementTables implements FeatureTables
{
    public const ACKNOWLEDGEMENTS = 'glpi_plugin_grcmanager_responsibilityacknowledgements';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ACKNOWLEDGEMENTS)) {
            $DB->doQuery("CREATE TABLE `" . self::ACKNOWLEDGEMENTS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui a confirme',
                `fingerprint` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte des couples activite:role',
                `assignments` longtext COMMENT 'Copie JSON des affectations confirmees',
                `activities_count` int NOT NULL DEFAULT 0,
                `date_acknowledged` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `users_id` (`users_id`),
                KEY `fingerprint` (`fingerprint`),
                KEY `date_acknowledged` (`date_acknowledged`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        self::seedNotification();
    }

    /**
     * Notification de relance, créée une seule fois et désactivée ; jamais réécrite ensuite (un
     * administrateur peut l'avoir activée ou modifiée).
     */
    private static function seedNotification(): void
    {
        global $DB;

        $where = ['itemtype' => ResponsibilityAcknowledgement::class];
        if ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count() > 0) {
            return;
        }
        $name = 'GRC Manager - ' . __('Responsibilities to acknowledge', 'grcmanager');
        $templateId = (int) (new NotificationTemplate())->add([
            'name'     => $name,
            'itemtype' => ResponsibilityAcknowledgement::class,
        ]);
        $tag = 'responsibilityack';
        (new NotificationTemplateTranslation())->add([
            'notificationtemplates_id' => $templateId,
            'language'                 => '',
            'subject'                  => "##{$tag}.subject##",
            'content_text'             => "##{$tag}.text##\n\n##{$tag}.action##: ##{$tag}.url##",
            'content_html'             => NotificationHtml::render([
                NotificationHtml::lines(["##{$tag}.text##"]),
                NotificationHtml::link("##{$tag}.url##", "##{$tag}.action##"),
            ]),
        ]);
        $notificationId = (int) (new Notification())->add([
            'name'         => $name,
            'entities_id'  => 0,
            'is_recursive' => 1,
            'itemtype'     => ResponsibilityAcknowledgement::class,
            'event'        => ResponsibilityAcknowledgement::REMINDER_EVENT,
            'is_active'    => 0,
        ]);
        $DB->insert('glpi_notifications_notificationtemplates', [
            'notifications_id'         => $notificationId,
            'mode'                     => 'mailing',
            'notificationtemplates_id' => $templateId,
        ]);
        $DB->insert('glpi_notificationtargets', [
            'notifications_id' => $notificationId,
            'type'             => Notification::USER_TYPE,
            'items_id'         => Target::TARGET_PERSON,
        ]);
    }

    public static function migrate(Migration $migration): void
    {
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::ACKNOWLEDGEMENTS);
        $itemtype = ResponsibilityAcknowledgement::class;
        $notification = new Notification();
        foreach ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => $itemtype]]) as $row) {
            $notification->delete(['id' => $row['id']], true);
        }
        $template = new NotificationTemplate();
        foreach ($DB->request(['FROM' => 'glpi_notificationtemplates', 'WHERE' => ['itemtype' => $itemtype]]) as $row) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    public static function pluginClasses(): array
    {
        return [
            ResponsibilityAcknowledgement::class,
            Target::class,
        ];
    }
}
