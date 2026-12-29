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

namespace GlpiPlugin\Grcmanager\Services\Audit;

use Appliance;
use CommonDBTM;
use Document;
use Entity;
use GlpiPlugin\Grcmanager\AdAttackPath;
use GlpiPlugin\Grcmanager\AdSecurityAudit;
use GlpiPlugin\Grcmanager\CloudSecurity;
use GlpiPlugin\Grcmanager\CodeSecurity;
use GlpiPlugin\Grcmanager\ConfigurationCompliance;
use GlpiPlugin\Grcmanager\ControlTestSample;
use GlpiPlugin\Grcmanager\DependencyTrack;
use GlpiPlugin\Grcmanager\EvidencePack;
use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use GlpiPlugin\Grcmanager\GapStockReport;
use GlpiPlugin\Grcmanager\Install\AdAttackPathTables;
use GlpiPlugin\Grcmanager\Install\AdSecurityAuditTables;
use GlpiPlugin\Grcmanager\Install\AttackSurfaceTables;
use GlpiPlugin\Grcmanager\Install\CloudSecurityTables;
use GlpiPlugin\Grcmanager\Install\ConfigScanTables;
use GlpiPlugin\Grcmanager\Install\DependencyTrackTables;
use GlpiPlugin\Grcmanager\Install\MailDomainTables;
use GlpiPlugin\Grcmanager\Install\ParkCveExclusionTables;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables;
use GlpiPlugin\Grcmanager\Install\ServerManagementTables;
use GlpiPlugin\Grcmanager\Install\ShareAccessTables;
use GlpiPlugin\Grcmanager\Install\SupplierPortalTables;
use GlpiPlugin\Grcmanager\Install\SupplierPostureTables;
use GlpiPlugin\Grcmanager\Install\SupplierReportTables;
use GlpiPlugin\Grcmanager\Install\SupplierSecNumCloudTables;
use GlpiPlugin\Grcmanager\IsmsResources;
use GlpiPlugin\Grcmanager\MailDomainSecurity;
use GlpiPlugin\Grcmanager\ParkCveExclusion;
use GlpiPlugin\Grcmanager\ScannerImport;
use GlpiPlugin\Grcmanager\ServerManagement;
use GlpiPlugin\Grcmanager\ShareAccess;
use GlpiPlugin\Grcmanager\SupplierEvaluationLink;
use GlpiPlugin\Grcmanager\SupplierPosture;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\SupplierSecNumCloud;
use PluginGrcmanagerSecurityIncident;
use Profile;
use User;

/**
 * Entité concernée par une entrée du journal d'audit : celle de l'élément, de son élément parent, ou de
 * l'incident. Null quand elle n'est pas connue (réglage global, compte, élément déjà supprimé) : l'entrée
 * n'est alors lisible qu'avec l'accès récursif à l'entité racine.
 */
final class AuditEntity
{
    /** Classes sans table propre au sens de GLPI : table désignée par `items_id` dans leurs entrées. */
    private const TABLES = [
        AdAttackPath::class            => AdAttackPathTables::IMPORTS,
        AdSecurityAudit::class         => AdSecurityAuditTables::AUDITS,
        CloudSecurity::class           => CloudSecurityTables::IMPORTS,
        ConfigurationCompliance::class => ConfigScanTables::REPORTS,
        ControlTestSample::class       => ControlTestSample::TABLE,
        DependencyTrack::class         => DependencyTrackTables::PROJECTS,
        EvidencePack::class            => EvidencePack::TABLE,
        ExternalAttackSurface::class   => AttackSurfaceTables::DOMAINS,
        MailDomainSecurity::class      => MailDomainTables::DOMAINS,
        ParkCveExclusion::class        => ParkCveExclusionTables::TABLE,
        ScannerImport::class           => ScannerImportTables::IMPORTS,
        ServerManagement::class        => ServerManagementTables::CONTROLLERS,
        ShareAccess::class             => ShareAccessTables::SHARES,
        SupplierEvaluationLink::class  => SupplierPortalTables::LINKS,
        SupplierPosture::class         => SupplierPostureTables::POSTURES,
        SupplierReport::class          => SupplierReportTables::LINKS,
        SupplierSecNumCloud::class     => SupplierSecNumCloudTables::QUALIFICATIONS,
    ];

    /** Classes dont les entrées désignent un élément d'une autre classe. */
    private const ALIASES = [
        CodeSecurity::class   => Appliance::class,
        GapStockReport::class => Document::class,
        IsmsResources::class  => Entity::class,
    ];

    /** Parents qui portent l'entité, dans l'ordre où ils sont suivis. */
    private const PARENT_KEYS = [
        'plugin_grcmanager_controls_id', 'plugin_grcmanager_riskindicators_id',
        'plugin_grcmanager_processingactivities_id', 'plugin_grcmanager_aisystems_id',
        'plugin_grcmanager_aimodels_id', 'plugin_grcmanager_supplierevaluations_id',
        'plugin_grcmanager_continuityplans_id', 'plugin_grcmanager_policies_id', 'plugin_grcmanager_audits_id',
        'plugin_grcmanager_craproducts_id', 'plugin_grcmanager_businessprocesses_id', 'appliances_id',
        'contracts_id', 'suppliers_id',
    ];

    public static function of(string $itemtype, int $itemsId, int $incidentId = 0): ?int
    {
        return self::ofItem($itemtype, $itemsId)
            ?? self::ofRow(PluginGrcmanagerSecurityIncident::getTable(), $incidentId);
    }

    private static function ofItem(string $itemtype, int $itemsId): ?int
    {
        $itemtype = self::ALIASES[$itemtype] ?? $itemtype;
        // L'entité par défaut d'un compte n'est pas celle de l'action ; un profil est commun à toutes.
        if ($itemsId < 0 || in_array($itemtype, ['', User::class, Profile::class], true)) {
            return null;
        }
        if ($itemtype === Entity::class) {
            return countElementsInTable(Entity::getTable(), ['id' => $itemsId]) > 0 ? $itemsId : null;
        }
        $table = self::TABLES[$itemtype]
            ?? (is_a($itemtype, CommonDBTM::class, true) ? $itemtype::getTable() : '');

        return self::ofRow($table, $itemsId);
    }

    /** Entité d'une ligne, ou de son premier parent connu (trois niveaux au plus). */
    private static function ofRow(string $table, int $id, int $depth = 0): ?int
    {
        global $DB;

        if ($table === '' || $id <= 0 || $depth > 2 || !$DB->tableExists($table)) {
            return null;
        }
        $row = $DB->request(['FROM' => $table, 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();
        if (!is_array($row)) {
            return null;
        }
        if (array_key_exists('entities_id', $row)) {
            return $row['entities_id'] === null ? null : (int) $row['entities_id'];
        }
        foreach (self::PARENT_KEYS as $key) {
            if ((int) ($row[$key] ?? 0) > 0) {
                return self::ofRow(getTableNameForForeignKeyField($key), (int) $row[$key], $depth + 1);
            }
        }

        return null;
    }
}
