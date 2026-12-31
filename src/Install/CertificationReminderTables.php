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
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\CertificationReminder;
use GlpiPlugin\Grcmanager\NotificationTargetAudit;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use Migration;
use Notification;
use NotificationTemplate;

/**
 * Issue #2005 : rappel avant les délais fixés par l'organisme de certification.
 *
 * - rappels déjà envoyés (audit, délai, date) : un seul rappel par date de délai ;
 * - tâche automatique quotidienne « certificationdeadline » ;
 * - notification et son modèle (anglais par défaut et une traduction par langue du plugin), créés une
 *   seule fois. La notification est désactivée : rien n'est envoyé tant qu'un administrateur ne l'a
 *   pas activée dans Configuration > Notifications.
 */
final class CertificationReminderTables implements FeatureTables
{
    public const REMINDERS = 'glpi_plugin_grcmanager_certificationreminders';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::REMINDERS)) {
            $DB->doQuery("CREATE TABLE `" . self::REMINDERS . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `kind` varchar(16) NOT NULL DEFAULT '' COMMENT 'response, evidence',
                `due_date` date DEFAULT NULL COMMENT 'Delai rappele',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_audits_id`, `kind`, `due_date`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        CronTask::Register(
            CertificationReminder::class,
            CertificationReminder::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Rappelle les delais d envoi fixes par l organisme de certification',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
        self::seedNotification();
    }

    public static function migrate(Migration $migration): void
    {
    }

    private static function seedNotification(): void
    {
        global $DB, $CFG_GLPI;

        $where = ['itemtype' => Audit::class, 'event' => CertificationReminder::EVENT];
        if ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count() > 0) {
            return;
        }
        $names = MoCatalog::translator((string) ($CFG_GLPI['language'] ?? 'en_GB'));
        $name = NotificationTemplateDefaults::NAME_PREFIX . $names('Certification body deadline approaching');
        $templateId = (int) (new NotificationTemplate())->add([
            'name'     => $name,
            'itemtype' => Audit::class,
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
            'itemtype'     => Audit::class,
            'event'        => CertificationReminder::EVENT,
            'is_active'    => 0,
        ]);
        $DB->insert('glpi_notifications_notificationtemplates', [
            'notifications_id'         => $notificationId,
            'mode'                     => 'mailing',
            'notificationtemplates_id' => $templateId,
        ]);
        foreach ([NotificationTargetAudit::TARGET_OWNER, NotificationTargetAudit::TARGET_FINDING_OWNERS] as $target) {
            $DB->insert('glpi_notificationtargets', [
                'notifications_id' => $notificationId,
                'type'             => Notification::USER_TYPE,
                'items_id'         => $target,
            ]);
        }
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
        $title = sprintf($t('%1$s: %2$s'), '##auditdeadline.kind##', '##auditdeadline.duedate##');
        $text = $title . "\n\n" . implode("\n", [
            $line('Audit', '##auditdeadline.audit##'),
            $line('Days left', '##auditdeadline.daysleft##'),
            $line('Findings still to send', '##auditdeadline.count##'),
        ]) . "\n\n" . $t(
            'Complete the findings, send the document to the certification body, then record the sending date. '
                . 'Nothing is changed automatically.'
        ) . "\n\n" . $line('View the audit', '##auditdeadline.url##');

        return ['subject' => $title, 'content_text' => $text, 'content_html' => nl2br(htmlescape($text))];
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::REMINDERS);
        foreach ([new Notification(), new NotificationTemplate()] as $item) {
            foreach ($DB->request(['FROM' => $item::getTable(), 'WHERE' => ['itemtype' => Audit::class]]) as $row) {
                $item->delete(['id' => $row['id']], true);
            }
        }
    }

    public static function pluginClasses(): array
    {
        return [CertificationReminder::class, NotificationTargetAudit::class];
    }
}
