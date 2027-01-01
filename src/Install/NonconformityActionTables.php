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
use GlpiPlugin\Grcmanager\EffectivenessReview;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NonconformityActionTab;
use GlpiPlugin\Grcmanager\Services\Capa\EffectivenessRules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use Migration;

/**
 * Issue #2060 : actions des non-conformités et vérifications de leur efficacité.
 *
 * À la première mise à jour, chaque texte d'une fiche (correction, action corrective, action préventive)
 * devient une action ; le texte reste sur la fiche. La reprise ne se fait qu'une fois (réglage
 * MIGRATED_KEY) : une action supprimée ensuite ne revient pas. Interrompue, elle reprend où elle en était.
 */
final class NonconformityActionTables implements FeatureTables
{
    public const ACTIONS = 'glpi_plugin_grcmanager_nonconformityactions';
    public const REVIEWS = 'glpi_plugin_grcmanager_effectivenessreviews';
    public const FK = 'plugin_grcmanager_nonconformities_id';

    public const MIGRATED_KEY = 'nonconformity_actions_taken_over_at';

    private const ACTION_COLUMNS = [
        'id'              => 'int %u NOT NULL AUTO_INCREMENT',
        self::FK          => 'int %u NOT NULL DEFAULT 0',
        'action_type'     => "varchar(16) NOT NULL DEFAULT 'corrective' COMMENT 'correction, corrective, preventive'",
        'description'     => 'text',
        'users_id'        => "int %u NOT NULL DEFAULT 0 COMMENT 'Responsable'",
        'due_date'        => 'date DEFAULT NULL',
        'action_status'   => "varchar(16) NOT NULL DEFAULT 'planned' COMMENT 'planned, in_progress, done'",
        'completion_date' => 'date DEFAULT NULL',
        'documents_id'    => "int %u NOT NULL DEFAULT 0 COMMENT 'Preuve : document de la fiche'",
        'source_field'    => "varchar(32) NOT NULL DEFAULT '' COMMENT 'Texte de la fiche suivi par l''action'",
        'reminder_date'   => "date DEFAULT NULL COMMENT 'Jour du rappel envoye'",
        'date_creation'   => 'timestamp NULL DEFAULT NULL',
        'date_mod'        => 'timestamp NULL DEFAULT NULL',
    ];

    private const REVIEW_COLUMNS = [
        'id'                => 'int %u NOT NULL AUTO_INCREMENT',
        self::FK            => 'int %u NOT NULL DEFAULT 0',
        'planned_date'      => 'date DEFAULT NULL',
        'criterion'         => "text COMMENT 'Resultat attendu'",
        'users_id_reviewer' => "int %u NOT NULL DEFAULT 0 COMMENT 'Verificateur'",
        'result'            => "varchar(16) NOT NULL DEFAULT '' COMMENT 'Vide : prevue ; effective, ineffective'",
        'comment'           => 'text',
        'review_date'       => 'date DEFAULT NULL',
        'users_id_recorder' => "int %u NOT NULL DEFAULT 0 COMMENT 'Enregistree par'",
        'is_superseded'     => "tinyint NOT NULL DEFAULT 0 COMMENT 'Anterieure a une reouverture'",
        'reminder_date'     => "date DEFAULT NULL COMMENT 'Jour du rappel envoye'",
        'date_creation'     => 'timestamp NULL DEFAULT NULL',
        'date_mod'          => 'timestamp NULL DEFAULT NULL',
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        $isNew = !$DB->tableExists(self::ACTIONS);
        SimpleTable::createTable(self::ACTIONS, self::ACTION_COLUMNS, [
            self::FK, 'action_type', 'users_id', 'due_date', 'action_status', 'documents_id', 'date_creation',
            'date_mod',
        ], $keySign, $charset, $collation);
        SimpleTable::createTable(self::REVIEWS, self::REVIEW_COLUMNS, [
            self::FK, 'planned_date', 'users_id_reviewer', 'result', 'review_date', 'users_id_recorder',
            'date_creation', 'date_mod',
        ], $keySign, $charset, $collation);

        $settings = Config::getConfigurationValues(EffectivenessReview::CONFIG_CONTEXT);
        // Règle « le responsable d'une action ne vérifie pas seul » : en service sur un registre vide, arrêtée
        // là où une équipe travaille déjà, qui pourrait n'avoir personne d'autre pour vérifier.
        if ($isNew && !isset($settings[EffectivenessReview::SEPARATION_KEY])) {
            EffectivenessReview::setSeparationRequired(countElementsInTable(Nonconformity::getTable()) === 0);
        }
        if (empty($settings[self::MIGRATED_KEY])) {
            self::takeOverTexts();
            Config::setConfigurationValues(EffectivenessReview::CONFIG_CONTEXT, [
                self::MIGRATED_KEY => date('Y-m-d H:i:s'),
            ]);
        }
    }

    public static function migrate(Migration $migration): void
    {
    }

    /** @return int actions créées */
    public static function takeOverTexts(): int
    {
        global $DB;

        $table = Nonconformity::getTable();
        $fields = array_values(array_filter(
            array_keys(EffectivenessRules::SOURCES),
            static fn (string $field): bool => $DB->fieldExists($table, $field)
        ));
        $done = [];
        $known = ['SELECT' => [self::FK, 'source_field'], 'FROM' => self::ACTIONS, 'WHERE' => [
            ['NOT' => ['source_field' => '']],
        ]];
        foreach ($DB->request($known) as $row) {
            $done[$row[self::FK] . '#' . $row['source_field']] = true;
        }
        $created = 0;
        foreach ($DB->request(['FROM' => $table, 'ORDER' => 'id']) as $finding) {
            foreach ($fields as $field) {
                $text = trim((string) ($finding[$field] ?? ''));
                if ($text === '' || isset($done[$finding['id'] . '#' . $field])) {
                    continue;
                }
                $status = EffectivenessRules::statusFrom((string) $finding['status']);
                $closed = ($finding['date_closed'] ?? null) ?: ($finding['closure_verification_date'] ?? null);
                $DB->insert(self::ACTIONS, [
                    self::FK          => (int) $finding['id'],
                    'action_type'     => EffectivenessRules::SOURCES[$field],
                    'description'     => $text,
                    'users_id'        => (int) $finding['users_id'],
                    'due_date'        => $finding['due_date'] ?: null,
                    'action_status'   => $status,
                    'completion_date' => $status === TreatmentPlanRules::STATUS_DONE && $closed !== null
                        ? substr((string) $closed, 0, 10) : null,
                    'source_field'    => $field,
                    'date_creation'   => $finding['date_creation'],
                    'date_mod'        => $finding['date_mod'],
                ]);
                $created++;
            }
        }

        return $created;
    }

    public static function uninstall(Migration $migration): void
    {
        $migration->dropTable(self::ACTIONS);
        $migration->dropTable(self::REVIEWS);
    }

    public static function pluginClasses(): array
    {
        return [NonconformityActionTab::class];
    }
}
