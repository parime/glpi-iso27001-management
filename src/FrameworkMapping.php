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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Install\FrameworkMappingTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingLookup;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1448 : tables de correspondance entre deux référentiels quelconques (par exemple ISO 9001
 * et NIS2, ou un référentiel personnalisé et un autre), importées depuis un fichier CSV avec la
 * source publiée et la licence de la table. Les correspondances se lisent dans les deux sens
 * (MappingLookup), sans passer par l'Annexe A. Registre global, géré dans la configuration du
 * plugin avec les droits de la rubrique « Réglementations » (comme les référentiels personnalisés).
 */
final class FrameworkMapping
{
    public const RIGHTNAME = SectionRights::REGULATION;

    private static function tablesReady(): bool
    {
        global $DB;

        return $DB->tableExists(FrameworkMappingTables::TABLE)
            && $DB->tableExists(FrameworkMappingTables::ENTRIES_TABLE);
    }

    /**
     * Référentiels proposés pour une nouvelle table : référentiels activés (intégrés et personnalisés)
     * et normes de système de management actives.
     *
     * @return array<string, string> clé => nom affiché
     */
    public static function availableFrameworks(): array
    {
        $frameworks = [];
        foreach (FrameworkConfig::frameworks() as $key => $label) {
            if (FrameworkConfig::isEnabled($key)) {
                $frameworks[$key] = $label;
            }
        }
        foreach (ActiveStandards::all() as $standard) {
            // ISO 27001 est déjà le référentiel « iso27001 » (Annexe A).
            if ($standard !== StandardRules::ISO27001) {
                $frameworks[FrameworkCodes::standardKey($standard)] = ActiveStandards::label($standard);
            }
        }

        return $frameworks;
    }

    /** Nom affiché d'un référentiel, même désactivé depuis l'import ; sa clé s'il est inconnu. */
    public static function frameworkLabel(string $key): string
    {
        $frameworks = FrameworkConfig::frameworks();
        if (isset($frameworks[$key])) {
            return $frameworks[$key];
        }
        if (str_starts_with($key, FrameworkCodes::STANDARD_PREFIX)) {
            $label = ActiveStandards::label(substr($key, strlen(FrameworkCodes::STANDARD_PREFIX)));
            if ($label !== '') {
                return $label;
            }
        }

        return $key;
    }

    /**
     * Enregistre une table et ses couples, déjà lus et vérifiés (FrameworkMappingCsv::parse()).
     *
     * @param array{name: string, source_framework: string, target_framework: string,
     *     source_reference: string, licence: string, comment: string} $meta
     * @param list<array{source_code: string, target_code: string, relationship: string, comment: string}> $rows
     * @return int identifiant de la table, 0 en cas d'échec
     */
    public static function create(array $meta, array $rows): int
    {
        global $DB;

        if (!self::tablesReady() || $meta['source_framework'] === $meta['target_framework']) {
            return 0;
        }
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $DB->insert(FrameworkMappingTables::TABLE, [
            'name'             => mb_substr(trim($meta['name']), 0, 255),
            'source_framework' => mb_substr($meta['source_framework'], 0, 64),
            'target_framework' => mb_substr($meta['target_framework'], 0, 64),
            'source_reference' => mb_substr(trim($meta['source_reference']), 0, 255),
            'licence'          => mb_substr(trim($meta['licence']), 0, 255),
            'comment'          => $meta['comment'],
            'users_id'         => (int) \Session::getLoginUserID(),
            'date_import'      => $now,
            'date_creation'    => $now,
            'date_mod'         => $now,
        ]);
        $id = (int) $DB->insertId();
        if ($id <= 0) {
            return 0;
        }
        foreach ($rows as $row) {
            $DB->insert(FrameworkMappingTables::ENTRIES_TABLE, [
                'plugin_grcmanager_frameworkmappings_id' => $id,
                'source_code'                            => $row['source_code'],
                'target_code'                            => $row['target_code'],
                'relationship'                           => in_array($row['relationship'], MappingRelationship::ALL, true)
                    ? $row['relationship'] : MappingRelationship::RELATED,
                'comment'                                => $row['comment'],
            ]);
        }

        return $id;
    }

    /** Supprime une table et ses couples ; false si elle n'existe pas. */
    public static function delete(int $id): bool
    {
        global $DB;

        if (!self::tablesReady() || self::get($id) === null) {
            return false;
        }
        $DB->delete(FrameworkMappingTables::ENTRIES_TABLE, ['plugin_grcmanager_frameworkmappings_id' => $id]);
        $DB->delete(FrameworkMappingTables::TABLE, ['id' => $id]);

        return true;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(int $id): ?array
    {
        global $DB;

        if ($id <= 0 || !self::tablesReady()) {
            return null;
        }
        $row = $DB->request(['FROM' => FrameworkMappingTables::TABLE, 'WHERE' => ['id' => $id]])->current();

        return is_array($row) ? $row : null;
    }

    /**
     * Tables importées, avec leur nombre de couples par relation.
     *
     * @return list<array<string, mixed>>
     */
    public static function getList(): array
    {
        global $DB;

        if (!self::tablesReady()) {
            return [];
        }
        $entries = [];
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_frameworkmappings_id', 'relationship'],
                'FROM'   => FrameworkMappingTables::ENTRIES_TABLE,
            ]) as $row
        ) {
            $entries[(int) $row['plugin_grcmanager_frameworkmappings_id']][] = ['relationship' => (string) $row['relationship']];
        }
        $list = [];
        foreach ($DB->request(['FROM' => FrameworkMappingTables::TABLE, 'ORDER' => ['name', 'id']]) as $row) {
            $id = (int) $row['id'];
            $list[] = $row + [
                'count'           => count($entries[$id] ?? []),
                'by_relationship' => MappingLookup::countByRelationship($entries[$id] ?? []),
            ];
        }

        return $list;
    }

    /**
     * Couples d'une table, dans l'ordre d'import.
     *
     * @return list<array{source_code: string, target_code: string, relationship: string, comment: string}>
     */
    public static function getEntries(int $id): array
    {
        global $DB;

        if (!self::tablesReady()) {
            return [];
        }
        $entries = [];
        foreach (
            $DB->request([
                'FROM'  => FrameworkMappingTables::ENTRIES_TABLE,
                'WHERE' => ['plugin_grcmanager_frameworkmappings_id' => $id],
                'ORDER' => ['id'],
            ]) as $row
        ) {
            $entries[] = [
                'source_code'  => (string) $row['source_code'],
                'target_code'  => (string) $row['target_code'],
                'relationship' => (string) $row['relationship'],
                'comment'      => (string) ($row['comment'] ?? ''),
            ];
        }

        return $entries;
    }

    /**
     * Correspondances d'une exigence dans toutes les tables, dans les deux sens.
     *
     * @return list<array{mapping_id: int, mapping_name: string, framework: string, code: string,
     *     relationship: string}>
     */
    public static function correspondences(string $framework, string $code): array
    {
        global $DB;

        if (!self::tablesReady() || trim($code) === '') {
            return [];
        }
        $tables = [];
        foreach (
            $DB->request([
                'FROM'  => FrameworkMappingTables::TABLE,
                'WHERE' => ['OR' => ['source_framework' => $framework, 'target_framework' => $framework]],
            ]) as $row
        ) {
            $tables[(int) $row['id']] = [
                'id'               => (int) $row['id'],
                'name'             => (string) $row['name'],
                'source_framework' => (string) $row['source_framework'],
                'target_framework' => (string) $row['target_framework'],
                'entries'          => [],
            ];
        }
        if ($tables === []) {
            return [];
        }
        foreach (
            $DB->request([
                'FROM'  => FrameworkMappingTables::ENTRIES_TABLE,
                'WHERE' => [
                    'plugin_grcmanager_frameworkmappings_id' => array_keys($tables),
                    'OR' => ['source_code' => trim($code), 'target_code' => trim($code)],
                ],
                'ORDER' => ['id'],
            ]) as $row
        ) {
            $tables[(int) $row['plugin_grcmanager_frameworkmappings_id']]['entries'][] = [
                'source_code'  => (string) $row['source_code'],
                'target_code'  => (string) $row['target_code'],
                'relationship' => (string) $row['relationship'],
            ];
        }

        return MappingLookup::find(array_values($tables), $framework, $code);
    }

    /**
     * Libellé, couleur et icône de chaque relation, du point de vue de l'exigence de gauche.
     *
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function relationshipLabels(): array
    {
        return [
            MappingRelationship::EQUIVALENT       => ['label' => __('Equivalent', 'grcmanager'),
                'class' => 'bg-green-subtle text-green-emphasis', 'icon' => 'ti ti-equal'],
            MappingRelationship::SOURCE_IN_TARGET => ['label' => __('Covered by the other one', 'grcmanager'),
                'class' => 'bg-teal-subtle text-teal-emphasis', 'icon' => 'ti ti-arrow-bar-to-right'],
            MappingRelationship::TARGET_IN_SOURCE => ['label' => __('Covers the other one', 'grcmanager'),
                'class' => 'bg-blue-subtle text-blue-emphasis', 'icon' => 'ti ti-arrow-bar-to-left'],
            MappingRelationship::PARTIAL          => ['label' => __('Partial overlap', 'grcmanager'),
                'class' => 'bg-yellow-subtle text-yellow-emphasis', 'icon' => 'ti ti-circles-relation'],
            MappingRelationship::RELATED          => ['label' => __('Related (nature not given)', 'grcmanager'),
                'class' => 'bg-secondary-subtle text-secondary-emphasis', 'icon' => 'ti ti-link'],
        ];
    }

    /** Le plugin connaît-il la liste des exigences de ce référentiel (codes vérifiés à l'import) ? */
    public static function hasKnownCodes(string $key): bool
    {
        return FrameworkCodes::codes($key) !== null;
    }
}
