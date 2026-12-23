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

use Dropdown;
use GlpiPlugin\Grcmanager\Install\CustomAssessmentTables;
use GlpiPlugin\Grcmanager\Services\Compliance\CustomAssessmentRules;
use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkAssessmentRules;
use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\RequirementLevels;
use GlpiPlugin\Grcmanager\Services\Perimeter\PerimeterRules;
use Session;

/**
 * Issue #1500 : auto-évaluation d'un référentiel personnalisé par entité.
 *
 * Le référentiel et ses exigences sont communs à toutes les entités (un seul import, un seul
 * réimport à chaque nouvelle édition). L'évaluation (statut et commentaire de chaque exigence) est
 * tenue par entité, sur le modèle de la SoA : l'entité racine tient toujours la sienne, stockée sur
 * l'exigence comme avant ; une autre entité suit celle de l'entité parente la plus proche tant
 * qu'elle n'a pas créé la sienne (table CustomAssessmentTables::TABLE). Une évaluation n'est
 * modifiable que par un profil qui a accès à son entité.
 */
final class CustomAssessment
{
    /** @var array<int, list<int>> référentiel => entités qui tiennent leur évaluation */
    private static array $withOwn = [];

    public static function reset(): void
    {
        self::$withOwn = [];
    }

    private static function tableReady(): bool
    {
        global $DB;

        return $DB->tableExists(CustomAssessmentTables::TABLE);
    }

    /**
     * Entités qui tiennent leur propre évaluation du référentiel (la racine toujours).
     *
     * @return list<int>
     */
    public static function entitiesWithOwn(int $frameworkId): array
    {
        global $DB;

        if (!isset(self::$withOwn[$frameworkId])) {
            $entities = [0];
            if (self::tableReady()) {
                foreach (
                    $DB->request([
                        'SELECT'     => ['a.entities_id'],
                        'DISTINCT'   => true,
                        'FROM'       => CustomAssessmentTables::TABLE . ' AS a',
                        'INNER JOIN' => [
                            CustomRequirement::getTable() . ' AS r' => [
                                'ON' => ['a' => 'plugin_grcmanager_customrequirements_id', 'r' => 'id'],
                            ],
                        ],
                        'WHERE'      => ['r.plugin_grcmanager_customframeworks_id' => $frameworkId],
                    ]) as $row
                ) {
                    $entities[] = (int) $row['entities_id'];
                }
            }
            self::$withOwn[$frameworkId] = array_values(array_unique($entities));
        }

        return self::$withOwn[$frameworkId];
    }

    /**
     * Entité dont l'évaluation s'applique à l'entité donnée (par défaut l'entité active).
     */
    public static function followedEntity(int $frameworkId, ?int $entityId = null): int
    {
        return PerimeterRules::soaEntity(
            PerimeterRules::chain($entityId ?? EntityPerimeter::activeEntity(), EntityPerimeter::parents()),
            self::entitiesWithOwn($frameworkId)
        );
    }

    /**
     * Évaluation propre d'une entité autre que la racine, par exigence.
     *
     * @return array<int, array{status: string, comment: string}>
     */
    public static function ownRows(int $frameworkId, int $entityId): array
    {
        global $DB;

        $rows = [];
        if (!self::tableReady()) {
            return $rows;
        }
        foreach (
            $DB->request([
                'SELECT'     => ['a.plugin_grcmanager_customrequirements_id', 'a.status', 'a.comment'],
                'FROM'       => CustomAssessmentTables::TABLE . ' AS a',
                'INNER JOIN' => [
                    CustomRequirement::getTable() . ' AS r' => [
                        'ON' => ['a' => 'plugin_grcmanager_customrequirements_id', 'r' => 'id'],
                    ],
                ],
                'WHERE'      => [
                    'r.plugin_grcmanager_customframeworks_id' => $frameworkId,
                    'a.entities_id'                           => $entityId,
                ],
            ]) as $row
        ) {
            $rows[(int) $row['plugin_grcmanager_customrequirements_id']] = [
                'status'  => (string) $row['status'],
                'comment' => (string) ($row['comment'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Exigences du référentiel avec le statut et le commentaire de l'évaluation de l'entité (celle
     * de la racine est sur l'exigence même).
     *
     * @return list<array<string, mixed>>
     */
    public static function requirements(int $frameworkId, int $entityId): array
    {
        $requirements = CustomFramework::getRequirements($frameworkId);

        return $entityId === 0
            ? $requirements
            : CustomAssessmentRules::overlay($requirements, self::ownRows($frameworkId, $entityId));
    }

    /**
     * Droit de modifier l'évaluation d'une entité : modifier les référentiels, et accéder à l'entité.
     */
    public static function canEdit(int $entityId): bool
    {
        return (bool) Session::haveRight(CustomFramework::RIGHTNAME, UPDATE)
            && (!EntityPerimeter::hasSession() || (bool) Session::haveAccessToEntity($entityId));
    }

    /**
     * L'entité peut-elle créer sa propre évaluation du référentiel ? Pas la racine (elle en a
     * toujours une), pas une entité qui en a déjà une.
     */
    public static function canCreate(int $frameworkId, int $entityId): bool
    {
        return $entityId > 0
            && self::followedEntity($frameworkId, $entityId) !== $entityId
            && self::canEdit($entityId);
    }

    /**
     * Crée l'évaluation propre de l'entité, à partir de celle qu'elle suivait (voir
     * CustomAssessmentRules::startingPoint()). Retourne le nombre d'exigences reprises.
     */
    public static function create(int $frameworkId, int $entityId): int
    {
        global $DB;

        if (!self::tableReady() || !self::canCreate($frameworkId, $entityId)) {
            return 0;
        }
        $followed = self::followedEntity($frameworkId, $entityId);
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $created = 0;
        foreach (CustomAssessmentRules::startingPoint(self::requirements($frameworkId, $followed)) as $id => $row) {
            $DB->insert(CustomAssessmentTables::TABLE, [
                'plugin_grcmanager_customrequirements_id' => $id,
                'entities_id'                             => $entityId,
                'status'                                  => $row['status'],
                'comment'                                 => $row['comment'],
                'date_creation'                           => $now,
                'date_mod'                                => $now,
            ]);
            $created++;
        }
        self::reset();

        return $created;
    }

    /**
     * Enregistre les statuts et commentaires saisis dans l'évaluation de l'entité. Seules les
     * exigences de ce référentiel sont modifiées. Retourne le nombre d'exigences modifiées.
     *
     * @param array<mixed, mixed> $statuses
     * @param array<mixed, mixed> $comments
     */
    public static function save(int $frameworkId, int $entityId, array $statuses, array $comments): int
    {
        global $DB;

        if (!self::canEdit($entityId) || ($entityId !== 0 && !self::tableReady())) {
            return 0;
        }
        $changes = CustomAssessmentRules::changes(
            self::requirements($frameworkId, $entityId),
            $statuses,
            $comments,
            array_map('strval', array_keys(CustomRequirement::getStatuses()))
        );
        $requirement = new CustomRequirement();
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        foreach ($changes as $id => $row) {
            if ($entityId === 0) {
                $requirement->update(['id' => $id] + $row);
                continue;
            }
            $DB->updateOrInsert(
                CustomAssessmentTables::TABLE,
                $row + ['date_mod' => $now],
                ['plugin_grcmanager_customrequirements_id' => $id, 'entities_id' => $entityId]
            );
        }

        return count($changes);
    }

    /**
     * Supprime les évaluations par entité des exigences données (purge du référentiel).
     *
     * @param list<int> $requirementIds
     */
    public static function purgeRequirements(array $requirementIds): void
    {
        global $DB;

        if ($requirementIds !== [] && self::tableReady()) {
            $DB->delete(CustomAssessmentTables::TABLE, [
                'plugin_grcmanager_customrequirements_id' => $requirementIds,
            ]);
        }
        self::reset();
    }

    /**
     * Encadré de la fiche du référentiel : entité active, évaluation suivie, création de la sienne.
     * Null sur une instance à une seule entité.
     *
     * @return array{entity: string, followed: string, own: bool, can_create: bool}|null
     */
    public static function banner(int $frameworkId): ?array
    {
        if (!EntityPerimeter::isMultiEntity()) {
            return null;
        }
        $active = EntityPerimeter::activeEntity();
        $followed = self::followedEntity($frameworkId, $active);

        return [
            'entity'     => Dropdown::getDropdownName('glpi_entities', $active),
            'followed'   => Dropdown::getDropdownName('glpi_entities', $followed),
            'own'        => $followed === $active,
            'can_create' => self::canCreate($frameworkId, $active),
        ];
    }

    /**
     * Nombre d'exigences actives par statut, pour l'évaluation d'une entité ; avec $level, seulement
     * celles qui s'appliquent à ce niveau (issue #1509).
     *
     * @return array<string, int>
     */
    public static function counts(int $frameworkId, int $entityId, string $level = ''): array
    {
        $counts = array_fill_keys(array_map('strval', array_keys(CustomRequirement::getStatuses())), 0);
        foreach (self::requirements($frameworkId, $entityId) as $row) {
            // Issue #1509 : seulement les exigences qui s'appliquent au niveau visé, s'il est donné.
            if (
                (int) $row['is_removed'] === 1
                || !RequirementLevels::appliesTo((string) ($row['levels'] ?? ''), $level)
            ) {
                continue;
            }
            $status = (string) $row['status'];
            $counts[array_key_exists($status, $counts) ? $status : CustomRequirement::STATUS_NONE]++;
        }

        return $counts;
    }

    /**
     * Tableau de bord > Périmètres : taux d'auto-évaluation de chaque référentiel personnalisé
     * activé, pour chaque entité, selon l'évaluation qu'elle suit.
     *
     * @param list<int> $entityIds
     * @return array<int, list<array{name: string, rate: int|null, own: bool, url: string}>>
     */
    public static function perimeterRates(array $entityIds): array
    {
        $rates = array_fill_keys($entityIds, []);
        foreach (CustomFramework::getList() as $framework) {
            $frameworkId = (int) $framework['id'];
            if (!FrameworkConfig::isEnabled(CustomFrameworkCatalog::key($frameworkId))) {
                continue;
            }
            $byEntity = [];
            foreach ($entityIds as $entityId) {
                $followed = self::followedEntity($frameworkId, $entityId);
                $byEntity[$followed] ??= FrameworkAssessmentRules::customSelfRate(
                    self::counts($frameworkId, $followed)
                );
                $rates[$entityId][] = [
                    'name' => (string) $framework['name'],
                    'rate' => $byEntity[$followed],
                    'own'  => $followed === $entityId,
                    'url'  => CustomFramework::getFormURLWithID($frameworkId),
                ];
            }
        }

        return $rates;
    }
}
