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

namespace GlpiPlugin\Grcmanager\Services\Cve;

use GlpiPlugin\Grcmanager\Install\ParkCveSourcesTables;

/**
 * Issue #1619 : retire du plugin les CVE rejetées par NVD (voir NvdRejection).
 *
 * Une CVE rejetée disparaît du cache d'enrichissement, des CVE du parc (gardées et écartées), de
 * ses signaux (KEV, EPSS), des correctifs de distribution et des enregistrements CVE lus pour elle.
 *
 * Tickets : aucun ticket GLPI n'est supprimé ni modifié ici. Le ticket ouvert pour la CVE (ou pour
 * son logiciel) reste en place avec son historique ; au passage suivant de la tâche planifiée, la
 * CVE ne figure plus dans le parc et le ticket reçoit le suivi habituel « plus détectée » (comme une
 * CVE corrigée), puis le technicien le clôt. Supprimer un ticket effacerait la trace du traitement.
 *
 * CVE citée par un incident de sécurité : le rattachement à l'incident est une saisie de
 * l'utilisateur, il est gardé ; seul le cache est remplacé par une ligne « not_found » (NVD ne
 * fournit pas de données exploitables pour elle), qui évite de la redemander à chaque passage.
 *
 * Rejouable : sans CVE rejetée en base, rien n'est écrit.
 *
 * NOTE : dépend du $DB de GLPI, hors de l'analyse en PHP pur comme ParkVulnerabilitySync.php ; la
 * règle de repérage (NvdRejection) est testée seule.
 */
final class RejectedCvePurge
{
    public const ENRICHMENTS_TABLE = 'glpi_plugin_grcmanager_cveenrichments';

    /**
     * CVE rejetées du cache, repérées par leur description (voir NvdRejection).
     *
     * @return list<string>
     */
    public static function storedRejectedIds(): array
    {
        global $DB;

        if (!$DB->tableExists(self::ENRICHMENTS_TABLE)) {
            return [];
        }
        $or = [];
        foreach (NvdRejection::DESCRIPTION_PREFIXES as $prefix) {
            $or[] = ['description' => ['LIKE', $prefix . '%']];
        }
        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['cve_id', 'description'],
                'FROM'   => self::ENRICHMENTS_TABLE,
                'WHERE'  => ['fetch_status' => 'ok', 'OR' => $or],
            ]) as $row
        ) {
            // Le LIKE de MySQL ignore la casse selon la collation : la règle PHP tranche.
            if (NvdRejection::isRejectedDescription((string) $row['description'])) {
                $ids[] = (string) $row['cve_id'];
            }
        }

        return $ids;
    }

    /**
     * Purge les CVE rejetées déjà en base (migration et tâche planifiée).
     *
     * @return int Nombre de CVE purgées.
     */
    public static function purgeStored(): int
    {
        $ids = self::storedRejectedIds();
        self::purge($ids);

        return count($ids);
    }

    /**
     * @param list<string> $cveIds
     */
    public static function purge(array $cveIds): void
    {
        global $DB;

        $cveIds = array_values(array_unique(array_filter($cveIds, static fn (string $id): bool => $id !== '')));
        if ($cveIds === []) {
            return;
        }
        $tables = [
            ParkCveSourcesTables::PARK_CVES,
            ParkCveSourcesTables::DISMISSALS,
            ParkCveSourcesTables::DISTRO_FIXES,
            ParkCveSourcesTables::DISTRO_CHECKS,
            ParkCveSourcesTables::CVE_RECORDS,
            ParkVulnerabilitySync::SIGNALS_TABLE,
            self::ENRICHMENTS_TABLE,
        ];
        foreach ($tables as $table) {
            if ($DB->tableExists($table)) {
                $DB->delete($table, ['cve_id' => $cveIds]);
            }
        }
        if (!$DB->tableExists(ParkVulnerabilitySync::INCIDENT_CVES_TABLE)) {
            return;
        }
        $cited = [];
        foreach (
            $DB->request([
                'SELECT'   => ['cve_id'],
                'DISTINCT' => true,
                'FROM'     => ParkVulnerabilitySync::INCIDENT_CVES_TABLE,
                'WHERE'    => ['cve_id' => $cveIds],
            ]) as $row
        ) {
            $cited[] = (string) $row['cve_id'];
        }
        foreach ($cited as $cveId) {
            $DB->insert(self::ENRICHMENTS_TABLE, [
                'cve_id'       => $cveId,
                'fetch_status' => 'not_found',
                'fetched_at'   => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
