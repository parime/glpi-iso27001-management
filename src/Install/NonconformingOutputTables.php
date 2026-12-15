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

use GlpiPlugin\Grcmanager\NonconformingOutput;
use GlpiPlugin\Grcmanager\NotificationTargetNonconformingOutput;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use Migration;
use Notification;
use NotificationTemplate;

/**
 * Issue #1507 (lot 5) : éléments de sortie non conformes (ISO 9001, 8.7).
 *
 * - registre des produits et services non conformes : produit ou service (texte et lien facultatif
 *   vers un élément de GLPI), détection, quantité ou lot, décision et personne habilitée, statut,
 *   client informé, non-conformité liée, étalonnage à l'origine ;
 * - notification « Décision attendue sur un élément non conforme » et son modèle (anglais par défaut
 *   et une traduction par langue du plugin), créés une seule fois : une notification modifiée par
 *   l'administrateur n'est jamais réécrite.
 *
 * Désinstallation : table, puis notification et modèle par les classes du cœur.
 */
final class NonconformingOutputTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_nonconformingoutputs';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Produit ou service concerne',
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Element de GLPI lie (facultatif)',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `detection_date` date DEFAULT NULL,
                `users_id_detection` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Detecte par',
                `description` text,
                `quantity` varchar(255) NOT NULL DEFAULT '' COMMENT 'Quantite ou lot',
                `decision` varchar(16) NOT NULL DEFAULT '' COMMENT 'rework, concession, scrap, recall, other',
                `users_id_decision` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne habilitee',
                `decision_date` date DEFAULT NULL,
                `justification` text,
                `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open, decided, closed',
                `customer_informed` tinyint NOT NULL DEFAULT 0,
                `nonconformities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Non-conformite liee',
                `calibrationrecords_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Etalonnage a l origine',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Saisi par',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `detection_date` (`detection_date`),
                KEY `users_id_detection` (`users_id_detection`),
                KEY `users_id_decision` (`users_id_decision`),
                KEY `status` (`status`),
                KEY `decision` (`decision`),
                KEY `nonconformities_id` (`nonconformities_id`),
                KEY `calibrationrecords_id` (`calibrationrecords_id`),
                KEY `users_id` (`users_id`),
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
     * Notification de la décision attendue, créée une seule fois : destinataire par défaut, la personne
     * habilitée à décider (validateSendTo() filtre ensuite droits, norme et entité).
     */
    public static function seedNotification(): void
    {
        global $DB, $CFG_GLPI;

        $where = ['itemtype' => NonconformingOutput::class, 'event' => NonconformingOutput::EVENT];
        if ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count() > 0) {
            return;
        }
        $names = MoCatalog::translator((string) ($CFG_GLPI['language'] ?? 'en_GB'));
        $name = NotificationTemplateDefaults::NAME_PREFIX . $names('Decision expected on a nonconforming output');
        $templateId = (int) (new NotificationTemplate())->add([
            'name'     => $name,
            'itemtype' => NonconformingOutput::class,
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
            'itemtype'     => NonconformingOutput::class,
            'event'        => NonconformingOutput::EVENT,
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
            'items_id'         => NotificationTargetNonconformingOutput::TARGET_DECIDER,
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
        $title = sprintf($t('%1$s: %2$s'), $t('Decision expected'), '##nonconformingoutput.name##');
        $lines = [
            $line('Product or service', '##nonconformingoutput.name##'),
            $line('Detection date', '##nonconformingoutput.detectiondate##'),
            $line('Quantity or batch', '##nonconformingoutput.quantity##'),
            $line('Description', '##nonconformingoutput.description##'),
        ];
        $advice = $t(
            'You are the person authorised to decide what to do with this nonconforming output: rework, '
                . 'concession, scrap, recall or other. Record the decision and its justification on the form. '
                . 'Nothing is changed automatically.'
        );
        $text = $title . "\n\n" . implode("\n", $lines) . "\n\n" . $advice . "\n\n"
            . $line('View the nonconforming output', '##nonconformingoutput.url##') . "\n"
            . $line('Nonconforming outputs', '##nonconformingoutput.listurl##');

        return ['subject' => $title, 'content_text' => $text, 'content_html' => nl2br(htmlescape($text))];
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        $migration->dropTable(self::TABLE);
        $notification = new Notification();
        foreach (
            $DB->request([
                'FROM'  => 'glpi_notifications',
                'WHERE' => ['itemtype' => NonconformingOutput::class],
            ]) as $row
        ) {
            $notification->delete(['id' => $row['id']], true);
        }
        $template = new NotificationTemplate();
        foreach (
            $DB->request([
                'FROM'  => 'glpi_notificationtemplates',
                'WHERE' => ['itemtype' => NonconformingOutput::class],
            ]) as $row
        ) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    public static function pluginClasses(): array
    {
        return [NonconformingOutput::class, NotificationTargetNonconformingOutput::class];
    }
}
