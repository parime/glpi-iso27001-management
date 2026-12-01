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
use GlpiPlugin\Grcmanager\RiskTargetAlert;
use Migration;

/**
 * Issue #1196 : courriel quand un plan de traitement se termine sans atteindre le risque cible.
 *
 * - colonne du registre des risques : date du courriel envoyé pour le plan terminé en cours
 *   (RiskTargetAlert::FIELD), ajoutée si elle manque (rejouable) ;
 * - tâche automatique quotidienne « treatmenttarget », active : elle n'envoie rien tant que les
 *   notifications de GLPI sont désactivées.
 *
 * La notification et son modèle sont créés avec les autres notifications du plugin
 * (NotificationTemplateDefaults, clé « risk_target_not_reached ») et supprimés avec celles du
 * risque ; la colonne disparaît avec la table des risques à la désinstallation. Nom de fichier
 * choisi pour passer après RiskTreatmentEffectivenessTables (ordre alphabétique).
 */
final class RiskTreatmentTargetAlertTables implements FeatureTables
{
    public const RISKS = 'glpi_plugin_grcmanager_risks';

    public static function install(string $keySign, string $charset, string $collation): void
    {
        CronTask::Register(
            RiskTargetAlert::class,
            RiskTargetAlert::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Previent quand un plan de traitement est termine sans atteindre le risque cible',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::RISKS) || $DB->fieldExists(self::RISKS, RiskTargetAlert::FIELD)) {
            return;
        }
        $migration->addField(self::RISKS, RiskTargetAlert::FIELD, 'timestamp NULL DEFAULT NULL', [
            'nodefault' => true,
            'comment'   => 'Courriel envoye pour le plan de traitement termine sans atteindre la cible, vide sinon',
        ]);
        $migration->migrationOneTable(self::RISKS);
    }

    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [RiskTargetAlert::class];
    }
}
