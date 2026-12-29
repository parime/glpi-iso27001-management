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
 * Issue #1942 : lignes laissées en base par la purge d'un incident de sécurité. Les versions
 * précédentes ne supprimaient pas ces sept types de lignes ; elles sont retirées à la mise à jour.
 *
 * Seules partent les lignes rattachées à un incident absent de la base. Un incident à la corbeille y
 * est encore : ses lignes restent. Une ligne sans incident (identifiant 0) n'est pas touchée non
 * plus, rien ne prouve qu'elle vienne d'une purge. Aucune table créée ici.
 */
final class SecurityIncidentOrphanTables implements FeatureTables
{
    public const INCIDENTS = 'glpi_plugin_grcmanager_securityincidents';

    public const CHILDREN = [
        'glpi_plugin_grcmanager_securityincidentcves',
        'glpi_plugin_grcmanager_securityincidentiocs',
        'glpi_plugin_grcmanager_securityincidenttechniques',
        'glpi_plugin_grcmanager_securityincidentactions',
        'glpi_plugin_grcmanager_securityincidentplaybooktasks',
        'glpi_plugin_grcmanager_securityincidentedrimports',
        'glpi_plugin_grcmanager_securityincidentteams',
    ];

    private const FOREIGN_KEY = 'plugin_grcmanager_securityincidents_id';

    private const BATCH = 500;

    public static function install(string $keySign, string $charset, string $collation): void
    {
    }

    public static function migrate(Migration $migration): void
    {
        $removed = self::purgeOrphans();
        if ($removed > 0) {
            $migration->addInfoMessage(sprintf(
                __('Rows left behind by permanently deleted security incidents: %d removed.', 'grcmanager'),
                $removed
            ));
        }
    }

    /**
     * Rejouable : une seconde exécution ne trouve plus rien.
     *
     * @return int nombre de lignes supprimées
     */
    public static function purgeOrphans(int $batch = self::BATCH): int
    {
        global $DB;

        // Ancien schéma des incidents (colonne incident_date, voir Installer) : la table va être
        // recréée avec d'autres identifiants, elle ne permet pas de dire quel incident existe.
        if (!$DB->tableExists(self::INCIDENTS) || $DB->fieldExists(self::INCIDENTS, 'incident_date')) {
            return 0;
        }

        $removed = 0;
        foreach (self::CHILDREN as $table) {
            if (!$DB->tableExists($table)) {
                continue;
            }
            do {
                $ids = [];
                foreach (
                    $DB->request([
                        'SELECT'    => [$table . '.id'],
                        'FROM'      => $table,
                        'LEFT JOIN' => [
                            self::INCIDENTS => ['FKEY' => [
                                $table          => self::FOREIGN_KEY,
                                self::INCIDENTS => 'id',
                            ]],
                        ],
                        'WHERE'     => [
                            $table . '.' . self::FOREIGN_KEY => ['>', 0],
                            self::INCIDENTS . '.id'          => null,
                        ],
                        'LIMIT'     => $batch,
                    ]) as $row
                ) {
                    $ids[] = (int) $row['id'];
                }
                if ($ids === []) {
                    break;
                }
                $DB->delete($table, ['id' => $ids]);
                $deleted = max(0, (int) $DB->affectedRows());
                $removed += $deleted;
            } while ($deleted > 0 && count($ids) === $batch);
        }

        return $removed;
    }

    public static function uninstall(Migration $migration): void
    {
    }

    public static function pluginClasses(): array
    {
        return [];
    }
}
