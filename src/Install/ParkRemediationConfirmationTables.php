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

use Migration;

/**
 * Confirmation des corrections des vulnérabilités du parc par l'inventaire
 * (Services\Cve\FixConfirmationRules) : colonnes du suivi des délais de correction. Une
 * installation neuve les reçoit à la création de la table (Installer) ; une installation plus
 * ancienne ici. Les corrections déjà enregistrées gardent leur date, sans être tenues pour
 * confirmées (`fix_confirmed` à 0) : leur retour n'est pas signalé comme une régression.
 */
final class ParkRemediationConfirmationTables implements FeatureTables
{
    public const TABLE = 'glpi_plugin_grcmanager_parkcveremediations';

    /** Colonne => [type, options de Migration::addField()]. */
    private const FIELDS = [
        'date_observed'   => ['timestamp', [
            'value' => null, 'after' => 'entities', 'comment' => 'Dernier constat (date et heure)',
        ]],
        'scope'           => ['mediumtext', [
            'value'   => null,
            'after'   => 'date_observed',
            'comment' => 'Versions, systemes et machines du dernier constat (JSON)',
        ]],
        'fix_confirmed'   => ['tinyint NOT NULL DEFAULT 0', [
            'after' => 'scope', 'comment' => 'Correction confirmee par l inventaire',
        ]],
        'date_gone'       => ['date', [
            'value' => null, 'after' => 'fix_confirmed', 'comment' => 'Disparue, correction non confirmee depuis',
        ]],
        'date_closed'     => ['date', [
            'value' => null, 'after' => 'date_gone', 'comment' => 'Close : la source ne vise plus la version',
        ]],
        'regressions'     => ['integer', ['value' => 0, 'after' => 'date_closed']],
        'date_regression' => ['date', ['value' => null, 'after' => 'regressions']],
    ];

    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            return;
        }
        $changed = false;
        foreach (self::FIELDS as $field => [$type, $options]) {
            if (!$DB->fieldExists(self::TABLE, $field)) {
                $migration->addField(self::TABLE, $field, $type, $options);
                $changed = true;
            }
        }
        if ($changed) {
            $migration->migrationOneTable(self::TABLE);
        }
    }

    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
