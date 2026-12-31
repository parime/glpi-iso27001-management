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

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ContinuityPlanTables;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Cartography\DependencyWalker;
use GlpiPlugin\Grcmanager\Services\Cartography\Layers;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanRules as Rules;
use GlpiPlugin\Grcmanager\Services\Impact\ImpactGraph;

/**
 * Issue #2026 : dépendances d'un plan de continuité, choisies dans la cartographie du SI (issue #1082),
 * avec leur ordre de reprise. Onglet « Dépendances » du plan.
 *
 * - Les propositions sont les éléments dont dépendent les processus couverts, du réseau à
 *   l'application. Rien n'est retenu sans clic, et seul un élément proposé peut être retenu.
 * - Un élément que la personne ne peut pas lire est compté sans être nommé, et elle ne peut ni le
 *   retirer ni changer son rang.
 * - Le contenu d'un plan en approbation ou approuvé est figé, dépendances comprises. Elles entrent dans
 *   la version soumise et dans le PDF, à côté du champ texte, qui reste libre.
 */
class ContinuityPlanDependency extends CommonGLPI
{
    public const RIGHTNAME = Installer::CONTINUITY_RIGHT;

    public const MAX_ORDER = 999;

    public static function getTypeName($nb = 0)
    {
        return _n('Dependency', 'Dependencies', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-sitemap';
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Dépendances retenues, par ordre de reprise.
     *
     * @return list<array{id: int, key: string, order: int, visible: bool, missing: bool, name: string,
     *     type: string, url: string, layer: string, icon: string}>
     */
    public static function forPlan(ContinuityPlan $plan): array
    {
        global $DB;

        $labels = Layers::labels();
        $icons = Layers::icons();
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => ContinuityPlanTables::DEPENDENCIES,
                'WHERE' => [ContinuityPlan::FK => (int) $plan->getID()],
                'ORDER' => ['recovery_order', 'id'],
            ]) as $row
        ) {
            $itemtype = (string) $row['itemtype'];
            $itemsId = (int) $row['items_id'];
            $item = self::item($itemtype, $itemsId);
            $visible = $item !== null && $item->can($itemsId, READ);
            $layer = Layers::of($itemtype);
            $rows[] = [
                'id'      => (int) $row['id'],
                'key'     => ImpactGraph::key($itemtype, $itemsId),
                'order'   => (int) $row['recovery_order'],
                'visible' => $visible,
                'missing' => $item === null,
                'name'    => $visible ? (string) $item->getName() : '',
                'type'    => $visible ? (string) $itemtype::getTypeName(1) : '',
                'url'     => $visible ? (string) $item->getLinkURL() : '',
                'layer'   => $visible ? $labels[$layer] : '',
                'icon'    => $icons[$layer],
            ];
        }

        return $rows;
    }

    private static function item(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if (!is_a($itemtype, CommonDBTM::class, true)) {
            return null;
        }
        $item = new $itemtype();

        return $item->getFromDB($itemsId) ? $item : null;
    }

    /**
     * Éléments dont dépendent les processus couverts par le plan, lus dans la cartographie : lisibles par
     * la personne, visibles depuis l'entité du plan et pas encore retenus, du réseau à l'application.
     * Vide sans le droit de la cartographie.
     *
     * @return array<string, array{key: string, name: string, type: string, url: string, layer: string,
     *     icon: string, processes: list<string>}>
     */
    public static function suggestions(ContinuityPlan $plan): array
    {
        if (!Cartography::canView()) {
            return [];
        }
        $known = array_column(self::forPlan($plan), 'key');
        $found = [];
        foreach ($plan->coveredProcesses() as $covered) {
            $process = new BusinessProcess();
            if (!$process->getFromDB((int) $covered['id'])) {
                continue;
            }
            foreach (Cartography::map($process, DependencyWalker::DOWN)['layers'] as $layer) {
                if ($layer['layer'] === Layers::BUSINESS) {
                    continue;
                }
                foreach ($layer['nodes'] as $node) {
                    $key = (string) $node['key'];
                    if (!$node['visible'] || in_array($key, $known, true)) {
                        continue;
                    }
                    if (!isset($found[$key])) {
                        [$itemtype, $itemsId] = ImpactGraph::split($key);
                        $item = self::item($itemtype, $itemsId);
                        if ($item === null || !$plan->inScope($item)) {
                            continue;
                        }
                        $found[$key] = [
                            'key'       => $key,
                            'name'      => (string) $node['name'],
                            'type'      => (string) $node['type'],
                            'url'       => (string) $node['url'],
                            'layer'     => (string) $layer['label'],
                            'icon'      => (string) $layer['icon'],
                            'processes' => [],
                            'rank'      => Layers::rank((int) $layer['layer']),
                        ];
                    }
                    $found[$key]['processes'][] = (string) $covered['name'];
                }
            }
        }
        // Ordre de reprise proposé : ce qui porte le reste d'abord (réseau, serveurs, applications).
        uasort($found, static fn (array $a, array $b): int => [$a['rank'], $a['type'], $a['name']]
            <=> [$b['rank'], $b['type'], $b['name']]);

        return $found;
    }

    /**
     * Contenu figé avec une version du plan : dépendances lisibles et nombre de celles qui ne le sont pas.
     *
     * @return array{dependency_items: list<array{order: int, name: string, type: string, layer: string}>,
     *     dependency_hidden: int}
     */
    public static function snapshot(ContinuityPlan $plan): array
    {
        $items = [];
        $hidden = 0;
        foreach (self::forPlan($plan) as $row) {
            if ($row['visible']) {
                $items[] = [
                    'order' => $row['order'], 'name' => $row['name'], 'type' => $row['type'],
                    'layer' => $row['layer'],
                ];
            } elseif (!$row['missing']) {
                $hidden++;
            }
        }

        return ['dependency_items' => $items, 'dependency_hidden' => $hidden];
    }

    // ------------------------------------------------------------------
    // Actions (droit de modifier le plan vérifié par front/continuityplan.form.php)
    // ------------------------------------------------------------------

    public static function isEditable(ContinuityPlan $plan): bool
    {
        return !Rules::isContentLocked((string) $plan->fields['status']) && empty($plan->fields['is_deleted']);
    }

    /**
     * Retient les propositions choisies, à la suite des dépendances déjà ordonnées. Tout ce qui n'est pas
     * proposé pour ce plan est ignoré.
     *
     * @param list<string> $keys clés « type:id »
     * @return int nombre de dépendances ajoutées
     */
    public static function add(ContinuityPlan $plan, array $keys): int
    {
        global $DB;

        if (!self::isEditable($plan)) {
            return 0;
        }
        $order = max([0, ...array_column(self::forPlan($plan), 'order')]);
        $added = 0;
        foreach (array_keys(self::suggestions($plan)) as $key) {
            if (!in_array($key, $keys, true)) {
                continue;
            }
            [$itemtype, $itemsId] = ImpactGraph::split($key);
            $order = min(self::MAX_ORDER, $order + 1);
            $DB->insert(ContinuityPlanTables::DEPENDENCIES, [
                ContinuityPlan::FK => (int) $plan->getID(),
                'itemtype'         => $itemtype,
                'items_id'         => $itemsId,
                'recovery_order'   => $order,
                'date_creation'    => date('Y-m-d H:i:s'),
            ]);
            $added++;
        }
        self::log($plan, 'added', $added);

        return $added;
    }

    /**
     * Rang de reprise de chaque dépendance (deux éléments peuvent avoir le même : reprise en parallèle).
     *
     * @param array<int|string, mixed> $orders identifiant de la ligne => rang
     */
    public static function reorder(ContinuityPlan $plan, array $orders): int
    {
        global $DB;

        if (!self::isEditable($plan)) {
            return 0;
        }
        $changed = 0;
        foreach (self::forPlan($plan) as $row) {
            $wanted = $orders[$row['id']] ?? null;
            if (!$row['visible'] || !is_numeric($wanted)) {
                continue;
            }
            $wanted = max(1, min(self::MAX_ORDER, (int) $wanted));
            if ($wanted !== $row['order']) {
                $DB->update(ContinuityPlanTables::DEPENDENCIES, ['recovery_order' => $wanted], ['id' => $row['id']]);
                $changed++;
            }
        }
        self::log($plan, 'reordered', $changed);

        return $changed;
    }

    /** Retire une dépendance lisible, ou dont l'élément n'existe plus. */
    public static function remove(ContinuityPlan $plan, int $id): bool
    {
        global $DB;

        if (!self::isEditable($plan)) {
            return false;
        }
        foreach (self::forPlan($plan) as $row) {
            if ($row['id'] === $id && ($row['visible'] || $row['missing'])) {
                $DB->delete(ContinuityPlanTables::DEPENDENCIES, ['id' => $id]);
                self::log($plan, 'removed', 1);

                return true;
            }
        }

        return false;
    }

    private static function log(ContinuityPlan $plan, string $action, int $count): void
    {
        if ($count > 0) {
            AuditLog::record('update', ContinuityPlan::class, (int) $plan->getID(), 0, 'success', [
                'dependencies' => $action, 'count' => $count,
            ]);
        }
    }

    // ------------------------------------------------------------------
    // Onglet du plan
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof ContinuityPlan || $item->isNewItem() || !ContinuityPlan::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(2),
            countElementsInTable(ContinuityPlanTables::DEPENDENCIES, [ContinuityPlan::FK => (int) $item->getID()]),
            $item::class,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : droit revérifié.
        if (!$item instanceof ContinuityPlan || $item->isNewItem() || !$item->can($item->getID(), READ)) {
            return false;
        }
        $editable = self::isEditable($item) && $item->can((int) $item->getID(), UPDATE);
        $rows = self::forPlan($item);
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/continuity_plan_dependencies.html.twig', [
            'plan_id'       => (int) $item->getID(),
            'rows'          => array_values(array_filter(
                $rows,
                static fn (array $row): bool => $row['visible'] || $row['missing']
            )),
            'hidden'        => count(array_filter(
                $rows,
                static fn (array $row): bool => !$row['visible'] && !$row['missing']
            )),
            'suggestions'   => $editable ? array_values(self::suggestions($item)) : [],
            'can_edit'      => $editable,
            'locked'        => !self::isEditable($item),
            'has_map'       => Cartography::canView(),
            'has_processes' => $item->coveredProcesses() !== [],
            'map_url'       => Cartography::getSearchURL(),
            'max_order'     => self::MAX_ORDER,
            'action'        => ContinuityPlan::getFormURL(),
        ]);

        return true;
    }
}
