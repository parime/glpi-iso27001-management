<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Install\WhistleblowingTables;

/**
 * Issue #876 : risques et incidents créés depuis une alerte interne (WhistleblowReport::createRisk()
 * et createIncident()). Ils reprennent le texte de l'alerte : le serveur MCP ne les transmet jamais.
 *
 * Deux sources réunies : les alertes présentes, et le journal d'audit du plugin, jamais purgé, qui
 * garde la provenance quand l'alerte est supprimée à la fin de sa durée de conservation. Toutes les
 * entités sont lues : seuls des identifiants à écarter sortent d'ici.
 */
final class McpAlertOrigin
{
    private const RISK = 'plugin_grcmanager_risks_id';
    private const INCIDENT = 'plugin_grcmanager_securityincidents_id';

    /**
     * @return array{risks: list<int>, incidents: list<int>}
     */
    public static function ids(): array
    {
        global $DB;

        $risks = [];
        $incidents = [];
        foreach (
            $DB->request([
                'SELECT' => [self::RISK, self::INCIDENT],
                'FROM'   => WhistleblowingTables::REPORTS,
                'WHERE'  => ['OR' => [[self::RISK => ['>', 0]], [self::INCIDENT => ['>', 0]]]],
            ]) as $row
        ) {
            $risks[] = (int) $row[self::RISK];
            $incidents[] = (int) $row[self::INCIDENT];
        }
        foreach (
            $DB->request([
                'SELECT' => [self::INCIDENT, 'details'],
                'FROM'   => AuditLog::getTable(),
                'WHERE'  => ['itemtype' => WhistleblowReport::class, 'action' => 'update'],
            ]) as $row
        ) {
            $details = json_decode((string) $row['details'], true);
            $risks[] = is_array($details) ? (int) ($details['risk'] ?? 0) : 0;
            $incidents[] = (int) $row[self::INCIDENT];
        }

        return ['risks' => self::clean($risks), 'incidents' => self::clean($incidents)];
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private static function clean(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
