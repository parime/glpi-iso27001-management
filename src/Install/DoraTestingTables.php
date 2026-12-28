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
use GlpiPlugin\Grcmanager\DoraTest;
use GlpiPlugin\Grcmanager\DoraTlpt;
use GlpiPlugin\Grcmanager\NotificationTargetDoraTlpt;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use Migration;
use Notification;
use NotificationTemplate;
use ProfileRight;

/**
 * Issue #1893 : tests de résilience opérationnelle numérique (DORA, articles 24 à 27).
 *
 * - tests du programme annuel ;
 * - tests de pénétration fondés sur la menace (TLPT) : phases, jalons, attestation, échéance ;
 * - liens d'un test ou d'un TLPT vers les processus métier (fonctions testées) et les
 *   non-conformités (constats) ;
 * - droit dédié au TLPT (ensureTlptRight()), à 0 pour tous les profils : l'existence même d'un TLPT ne
 *   doit être connue que de l'équipe chargée du contrôle (article 4, paragraphe 2, point a), du règlement
 *   délégué (UE) 2025/1190) ;
 * - tâche automatique quotidienne « doratlptdue » et sa notification : rien n'est envoyé tant que le
 *   référentiel DORA et le réglage « entité désignée » ne sont pas activés.
 */
final class DoraTestingTables implements FeatureTables
{
    public const TESTS = 'glpi_plugin_grcmanager_doratests';
    public const TLPTS = 'glpi_plugin_grcmanager_doratlpts';
    public const LINKS = 'glpi_plugin_grcmanager_doratestlinks';

    public const TLPT_RIGHT = 'plugin_grcmanager_doratlpt';

    private const TEST_COLUMNS = [
        'id'                => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'       => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'      => 'tinyint NOT NULL DEFAULT 0',
        'name'              => "varchar(255) NOT NULL DEFAULT ''",
        'year'              => "smallint NOT NULL DEFAULT 0 COMMENT 'Annee du programme, tiree de la date prevue'",
        'test_type'         => "varchar(32) NOT NULL DEFAULT ''",
        'scope'             => "text COMMENT 'Systemes et applications testes'",
        'tester'            => "varchar(16) NOT NULL DEFAULT 'internal' COMMENT 'internal, external'",
        'suppliers_id'      => "int %u NOT NULL DEFAULT 0 COMMENT 'Prestataire externe'",
        'tester_name'       => "varchar(255) NOT NULL DEFAULT ''",
        'is_independent'    => "tinyint NOT NULL DEFAULT 0 COMMENT 'Independance verifiee'",
        'users_id_owner'    => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable'",
        'planned_date'      => 'date DEFAULT NULL',
        'performed_date'    => 'date DEFAULT NULL',
        'result'            => "varchar(16) NOT NULL DEFAULT '' COMMENT 'passed, findings, failed'",
        'summary'           => "text COMMENT 'Conclusions du test'",
        'scannerimports_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Rapport importe'",
        'crisisexercises_id' => "int %u NOT NULL DEFAULT 0 COMMENT 'Exercice de crise'",
        'users_id'          => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'     => 'timestamp NULL DEFAULT NULL',
        'date_mod'          => 'timestamp NULL DEFAULT NULL',
    ];

    private const TLPT_COLUMNS = [
        'id'                        => 'int %u NOT NULL AUTO_INCREMENT',
        'entities_id'               => 'int %u NOT NULL DEFAULT 0',
        'is_recursive'              => 'tinyint NOT NULL DEFAULT 0',
        'name'                      => "varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom de code'",
        'phase'                     => "varchar(24) NOT NULL DEFAULT 'preparation'",
        'users_id_lead'             => "int %u NOT NULL DEFAULT 0 COMMENT 'Chef de l equipe de controle'",
        'authority'                 => "varchar(255) NOT NULL DEFAULT ''",
        'tester'                    => "varchar(16) NOT NULL DEFAULT 'external' COMMENT 'internal, external'",
        'suppliers_id'              => "int %u NOT NULL DEFAULT 0 COMMENT 'Testeurs externes'",
        'suppliers_id_intelligence' => "int %u NOT NULL DEFAULT 0 COMMENT 'Renseignement sur la menace'",
        'scope'                     => 'text',
        'notification_date'         => 'date DEFAULT NULL',
        'charter_date'              => 'date DEFAULT NULL',
        'scope_date'                => 'date DEFAULT NULL',
        'red_start_date'            => 'date DEFAULT NULL',
        'red_end_date'              => 'date DEFAULT NULL',
        'red_report_date'           => 'date DEFAULT NULL',
        'blue_report_date'          => 'date DEFAULT NULL',
        'replay_date'               => 'date DEFAULT NULL',
        'closure_notice_date'       => 'date DEFAULT NULL',
        'summary_date'              => 'date DEFAULT NULL',
        'plan_date'                 => 'date DEFAULT NULL',
        'attestation_date'          => 'date DEFAULT NULL',
        'frequency_months'          => 'smallint NOT NULL DEFAULT 36',
        'next_due_date'             => "date DEFAULT NULL COMMENT 'Calcule'",
        'last_alert_status'         => "varchar(16) NOT NULL DEFAULT ''",
        'date_last_alert'           => 'date DEFAULT NULL',
        'users_id'                  => "int %u NOT NULL DEFAULT 0 COMMENT 'Saisi par'",
        'date_creation'             => 'timestamp NULL DEFAULT NULL',
        'date_mod'                  => 'timestamp NULL DEFAULT NULL',
    ];

    private const LINK_COLUMNS = [
        'id'          => 'int %u NOT NULL AUTO_INCREMENT',
        'itemtype'    => "varchar(100) NOT NULL DEFAULT '' COMMENT 'Test ou TLPT'",
        'items_id'    => 'int %u NOT NULL DEFAULT 0',
        'linked_type' => "varchar(100) NOT NULL DEFAULT '' COMMENT 'Processus metier ou non-conformite'",
        'linked_id'   => 'int %u NOT NULL DEFAULT 0',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        SimpleTable::createTable(self::TESTS, self::TEST_COLUMNS, [
            'entities_id', 'is_recursive', 'year', 'test_type', 'suppliers_id', 'users_id_owner', 'planned_date',
            'performed_date', 'result', 'scannerimports_id', 'crisisexercises_id', 'users_id', 'date_creation',
            'date_mod',
        ], $keySign, $charset, $collation);
        SimpleTable::createTable(self::TLPTS, self::TLPT_COLUMNS, [
            'entities_id', 'is_recursive', 'phase', 'users_id_lead', 'suppliers_id', 'suppliers_id_intelligence',
            'next_due_date', 'users_id', 'date_creation', 'date_mod',
        ], $keySign, $charset, $collation);
        SimpleTable::createTable(
            self::LINKS,
            self::LINK_COLUMNS,
            ['itemtype', 'items_id', 'linked_type', 'linked_id'],
            $keySign,
            $charset,
            $collation
        );
        CronTask::Register(DoraTlpt::class, DoraTlpt::CRON_NAME, DAY_TIMESTAMP, [
            'comment' => 'Previent avant l echeance du prochain test de penetration fonde sur la menace (DORA)',
            'mode'    => CronTask::MODE_EXTERNAL,
        ]);
        self::seedNotification();
    }

    public static function migrate(Migration $migration): void
    {
    }

    /**
     * Droit dédié au TLPT, créé quand l'établissement se déclare désigné (DoraTestingConfig::save()) : tant
     * que le module ne sert pas, il n'existe pas. Aucun profil ne le reçoit, Super-Admin compris : il se donne
     * dans l'onglet GRC Manager des profils.
     */
    public static function ensureTlptRight(): void
    {
        global $DB;

        if ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::TLPT_RIGHT]])->count() === 0) {
            ProfileRight::addProfileRights([self::TLPT_RIGHT]);
        }
    }

    /**
     * Notification de l'échéance du TLPT, créée une seule fois : destinataire par défaut, le chef de
     * l'équipe chargée du contrôle (validateSendTo() filtre ensuite droit, réglage et entité).
     */
    private static function seedNotification(): void
    {
        global $DB, $CFG_GLPI;

        $where = ['itemtype' => DoraTlpt::class, 'event' => DoraTlpt::EVENT];
        if ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count() > 0) {
            return;
        }
        $translate = MoCatalog::translator((string) ($CFG_GLPI['language'] ?? 'en_GB'));
        $name = NotificationTemplateDefaults::NAME_PREFIX . $translate('Next TLPT due');
        $templateId = (int) (new NotificationTemplate())->add([
            'name' => $name, 'itemtype' => DoraTlpt::class, 'comment' => '',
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
            'itemtype'     => DoraTlpt::class,
            'event'        => DoraTlpt::EVENT,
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
            'items_id'         => NotificationTargetDoraTlpt::TARGET_LEAD,
        ]);
    }

    /**
     * Objet et textes du modèle dans la langue du traducteur (msgid anglais de NotificationTargetDoraTlpt).
     * Le conseil est une balise, traduite à l'envoi.
     *
     * @param callable(string): string $t
     * @return array{subject: string, content_text: string, content_html: string}
     */
    private static function template(callable $t): array
    {
        $line = static fn (string $label, string $value): string => sprintf($t('%1$s: %2$s'), $t($label), $value);
        $title = $line('Next TLPT due', '##tlpt.duedate##');
        $text = $title . "\n\n" . implode("\n", [
            $line('Status', '##tlpt.status##'),
            $line('Last TLPT', '##tlpt.name## (##tlpt.lastdate##)'),
        ]) . "\n\n##tlpt.advice##\n\n" . $line('View the TLPT', '##tlpt.url##');

        return ['subject' => $title, 'content_text' => $text, 'content_html' => nl2br(htmlescape($text))];
    }

    public static function uninstall(Migration $migration): void
    {
        global $DB;

        foreach ([self::LINKS, self::TLPTS, self::TESTS] as $table) {
            $migration->dropTable($table);
        }
        ProfileRight::deleteProfileRights([self::TLPT_RIGHT]);
        foreach ([new Notification(), new NotificationTemplate()] as $item) {
            $rows = $DB->request(['FROM' => $item::getTable(), 'WHERE' => ['itemtype' => DoraTlpt::class]]);
            foreach ($rows as $row) {
                $item->delete(['id' => $row['id']], true);
            }
        }
    }

    public static function pluginClasses(): array
    {
        return [DoraTest::class, DoraTlpt::class, NotificationTargetDoraTlpt::class];
    }
}
