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
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkAssessmentRules;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use GlpiPlugin\Grcmanager\Services\Mapping\ProjectionRules;

/**
 * Issue #1448 (lot 2) : projection de l'évaluation d'un référentiel sur un autre à travers les tables
 * de correspondance importées (FrameworkMapping), sans passer par l'Annexe A. Référentiels source
 * possibles : ceux dont le plugin tient un état propre, à savoir ISO 27001 (mesures de l'Annexe A de
 * la SoA de l'entité active, avec leurs preuves) et les référentiels personnalisés (auto-évaluation
 * suivie par l'entité active). Les autres référentiels intégrés n'ont qu'un état déduit de l'Annexe A
 * (FrameworkAssessment) : les projeter serait projeter une projection.
 *
 * Aperçu en lecture seule ; la copie, sur clic, ne vise qu'un référentiel personnalisé et ne remplit
 * que ses exigences non encore évaluées (rien n'est écrasé).
 */
final class FrameworkProjection
{
    /**
     * Référentiels qui peuvent servir de source : activés et dotés d'un état propre.
     *
     * @return array<string, string> clé => nom affiché
     */
    public static function sourceFrameworks(): array
    {
        return array_filter(
            FrameworkMapping::availableFrameworks(),
            static fn (string $key): bool => self::hasOwnState($key),
            ARRAY_FILTER_USE_KEY
        );
    }

    public static function hasOwnState(string $key): bool
    {
        return $key === FrameworkSelection::ISO27001 || CustomFrameworkCatalog::idFromKey($key) !== null;
    }

    /**
     * État des exigences évaluées du référentiel source, par code ; null s'il n'a pas d'état propre.
     *
     * @return array<string, array{applicable: bool, implementation_status: string, evidence: string|null,
     *     label: string}>|null
     */
    public static function sourceStates(string $key, ?string $today = null): ?array
    {
        $today ??= date('Y-m-d');
        if ($key === FrameworkSelection::ISO27001) {
            $labels = Control::getImplementationStatuses();
            $states = [];
            foreach (FrameworkAssessment::controls($today) as $code => $control) {
                $applicable = $control['applicability'] !== 'no';
                $states[(string) $code] = [
                    'applicable'            => $applicable,
                    'implementation_status' => $control['implementation_status'],
                    'evidence'              => $control['evidence'],
                    'label'                 => $applicable
                        ? ($labels[$control['implementation_status']] ?? $control['implementation_status'])
                        : __('Not applicable', 'grcmanager'),
                ];
            }

            return $states;
        }
        $customId = CustomFrameworkCatalog::idFromKey($key);
        if ($customId === null) {
            return null;
        }
        $labels = CustomRequirement::getStatuses();
        $states = [];
        $requirements = CustomAssessment::requirements($customId, CustomAssessment::followedEntity($customId));
        foreach ($requirements as $requirement) {
            $status = (string) $requirement['status'];
            // Exigence retirée ou non évaluée : aucun état à projeter.
            if ((int) $requirement['is_removed'] === 1 || $status === CustomRequirement::STATUS_NONE) {
                continue;
            }
            $states[(string) $requirement['code']] = FrameworkAssessmentRules::fromCustomStatus($status) + [
                'evidence' => null,
                'label'    => (string) ($labels[$status]['label'] ?? $status),
            ];
        }

        return $states;
    }

    /**
     * Couples des tables qui relient $source et $target, dans un sens ou dans l'autre, avec la
     * relation vue depuis l'exigence de $target.
     *
     * @return list<array{target_code: string, source_code: string, relationship: string,
     *     mapping_id: int, mapping_name: string}>
     */
    public static function pairs(string $source, string $target): array
    {
        global $DB;

        if (
            $source === $target
            || !$DB->tableExists(FrameworkMappingTables::TABLE)
            || !$DB->tableExists(FrameworkMappingTables::ENTRIES_TABLE)
        ) {
            return [];
        }
        $tables = [];
        foreach (
            $DB->request([
                'FROM'  => FrameworkMappingTables::TABLE,
                'WHERE' => ['OR' => [
                    ['source_framework' => $source, 'target_framework' => $target],
                    ['source_framework' => $target, 'target_framework' => $source],
                ]],
                'ORDER' => ['id'],
            ]) as $row
        ) {
            $tables[(int) $row['id']] = [
                'name'     => (string) $row['name'],
                'reversed' => (string) $row['source_framework'] === $target,
            ];
        }
        if ($tables === []) {
            return [];
        }
        $pairs = [];
        foreach (
            $DB->request([
                'FROM'  => FrameworkMappingTables::ENTRIES_TABLE,
                'WHERE' => ['plugin_grcmanager_frameworkmappings_id' => array_keys($tables)],
                'ORDER' => ['id'],
            ]) as $row
        ) {
            $table = $tables[(int) $row['plugin_grcmanager_frameworkmappings_id']];
            $relationship = MappingRelationship::known($row['relationship']);
            $pairs[] = [
                'target_code'  => (string) ($table['reversed'] ? $row['source_code'] : $row['target_code']),
                'source_code'  => (string) ($table['reversed'] ? $row['target_code'] : $row['source_code']),
                // La relation d'une table est vue depuis sa colonne source.
                'relationship' => $table['reversed'] ? $relationship : MappingRelationship::inverse($relationship),
                'mapping_id'   => (int) $row['plugin_grcmanager_frameworkmappings_id'],
                'mapping_name' => $table['name'],
            ];
        }

        return $pairs;
    }

    /**
     * Projection de $source sur $target, pour l'affichage : niveau déduit de chaque exigence de
     * $target, source de chaque déduction, exigences sans correspondance. Null si $source n'a pas
     * d'état propre.
     *
     * @return array<string, mixed>|null
     */
    public static function project(string $source, string $target, ?string $today = null): ?array
    {
        $states = self::sourceStates($source, $today);
        if ($states === null || $source === $target) {
            return null;
        }
        $targetCustomId = CustomFrameworkCatalog::idFromKey($target);
        $pairs = self::pairs($source, $target);
        $projection = ProjectionRules::project(
            self::targetRequirements($target, $targetCustomId),
            $pairs,
            $states
        );
        $current = [];
        $entityId = 0;
        if ($targetCustomId !== null) {
            $entityId = CustomAssessment::followedEntity($targetCustomId);
            foreach (CustomAssessment::requirements($targetCustomId, $entityId) as $requirement) {
                $current[(string) $requirement['code']] = [
                    'id'     => (int) $requirement['id'],
                    'status' => (string) $requirement['status'],
                ];
            }
        }
        foreach ($projection['rows'] as $index => $row) {
            $now = $current[$row['code']] ?? null;
            $projection['rows'][$index]['current_status'] = $now['status'] ?? null;
            // Copie possible : exigence du référentiel personnalisé cible, non évaluée, niveau déduit.
            $projection['rows'][$index]['copyable'] = $now !== null
                && $now['status'] === CustomRequirement::STATUS_NONE
                && $row['custom_status'] !== '';
        }

        return $projection + [
            'source'        => $source,
            'target'        => $target,
            'tables'        => array_values(array_unique(array_column($pairs, 'mapping_name'))),
            'target_custom' => $targetCustomId !== null,
            'can_copy'      => $targetCustomId !== null && CustomAssessment::canEdit($entityId),
            'entity_id'     => $entityId,
        ];
    }

    /**
     * Recopie dans l'évaluation du référentiel personnalisé $target (celle que suit l'entité active)
     * le statut déduit des exigences choisies, seulement si elles ne sont pas encore évaluées.
     * Retourne le nombre d'exigences remplies.
     *
     * @param list<string> $codes exigences cochées dans l'aperçu
     */
    public static function copy(string $source, string $target, array $codes): int
    {
        $targetCustomId = CustomFrameworkCatalog::idFromKey($target);
        if ($targetCustomId === null || !FrameworkConfig::isEnabled($target)) {
            return 0;
        }
        $projection = self::project($source, $target);
        if ($projection === null || !$projection['can_copy']) {
            return 0;
        }
        $wanted = array_flip($codes);
        $ids = [];
        foreach (CustomAssessment::requirements($targetCustomId, $projection['entity_id']) as $requirement) {
            $ids[(string) $requirement['code']] = (int) $requirement['id'];
        }
        $statuses = [];
        $comments = [];
        $sourceLabel = FrameworkMapping::frameworkLabel($source);
        foreach ($projection['rows'] as $row) {
            if (!$row['copyable'] || !isset($wanted[$row['code']], $ids[$row['code']])) {
                continue;
            }
            $id = $ids[$row['code']];
            $statuses[$id] = $row['custom_status'];
            $comments[$id] = sprintf(
                __('Deduced from %1$s (%2$s) through the correspondence tables.', 'grcmanager'),
                $sourceLabel,
                implode(', ', array_unique(array_column($row['sources'], 'code')))
            );
        }
        if ($statuses === []) {
            return 0;
        }
        $saved = CustomAssessment::save($targetCustomId, $projection['entity_id'], $statuses, $comments);
        AuditLog::record('framework_projection_copy', CustomFramework::class, $targetCustomId, 0, 'success', [
            'source'   => $source,
            'target'   => $target,
            'entity'   => $projection['entity_id'],
            'copied'   => $saved,
        ]);

        return $saved;
    }

    /**
     * Exigences du référentiel cible, code => intitulé : exigences actives d'un référentiel
     * personnalisé, sinon le catalogue connu du plugin, sinon (null) celles citées par les tables.
     *
     * @return array<string, string>
     */
    private static function targetRequirements(string $target, ?int $customId): array
    {
        if ($customId !== null) {
            $titles = [];
            foreach (CustomFramework::getRequirements($customId) as $requirement) {
                if ((int) $requirement['is_removed'] !== 1) {
                    $titles[(string) $requirement['code']] = (string) $requirement['title'];
                }
            }

            return $titles;
        }

        return FrameworkCodes::titles($target) ?? [];
    }

    /**
     * Libellé, icône et couleur de chaque niveau déduit.
     *
     * @return array<string, array{label: string, icon: string, class: string}>
     */
    public static function levelLabels(): array
    {
        return [
            ProjectionRules::LEVEL_MET            => [
                'label' => __('Requirement met', 'grcmanager'),
                'icon'  => 'ti ti-circle-check',
                'class' => 'bg-success-subtle text-success-emphasis',
            ],
            ProjectionRules::LEVEL_PARTIAL        => [
                'label' => __('Requirement partially met', 'grcmanager'),
                'icon'  => 'ti ti-circle-half-2',
                'class' => 'bg-warning-subtle text-warning-emphasis',
            ],
            ProjectionRules::LEVEL_NOT_MET        => [
                'label' => __('Requirement not met', 'grcmanager'),
                'icon'  => 'ti ti-circle-x',
                'class' => 'bg-danger-subtle text-danger-emphasis',
            ],
            ProjectionRules::LEVEL_NOT_APPLICABLE => [
                'label' => __('Not applicable', 'grcmanager'),
                'icon'  => 'ti ti-circle-minus',
                'class' => 'bg-secondary-subtle text-secondary-emphasis',
            ],
            ProjectionRules::LEVEL_UNKNOWN        => [
                'label' => __('Not assessed in the source', 'grcmanager'),
                'icon'  => 'ti ti-help-circle',
                'class' => 'bg-azure-subtle text-azure-emphasis',
            ],
            ProjectionRules::LEVEL_NONE           => [
                'label' => __('No correspondence', 'grcmanager'),
                'icon'  => 'ti ti-link-off',
                'class' => 'bg-orange-subtle text-orange-emphasis',
            ],
        ];
    }
}
