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

namespace GlpiPlugin\Grcmanager\Config\Block;

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskAppetite;
use GlpiPlugin\Grcmanager\RiskCategory;
use GlpiPlugin\Grcmanager\Services\Risk\RiskTaxonomyRules;
use Session;

/**
 * Issue #1181 : taxonomie des risques (onglet « Risques » de la configuration). Familles ajoutées
 * aux cinq d'origine et sous-catégories sur plusieurs niveaux : création, renommage, suppression
 * d'une catégorie inutilisée. L'appétence de chaque catégorie se règle dans la page « Appétence et
 * tolérance au risque » (rubrique Risques), avec la direction. Registre sensible : modifiable avec
 * son droit.
 */
final class RiskTaxonomyBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-risk-taxonomy-config';

    public static function tab(): string
    {
        return 'risks';
    }

    public static function order(): int
    {
        return 25;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_risk_taxonomy.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return parent::canView() && RiskCategory::canView();
    }

    public static function data(): array
    {
        $nodes = RiskCategory::nodes();
        $custom = RiskCategory::families();
        $rows = [];
        $parents = [];
        foreach (Risk::getCategories() as $family => $label) {
            $familyId = RiskTaxonomyRules::familyNodeId($family);
            $rows[] = [
                'id'          => isset($custom[$family]) ? $familyId : 0,
                'family'      => $family,
                'label'       => $label,
                'code'        => isset($custom[$family]) ? (string) $nodes[$familyId]['code'] : '',
                'depth'       => 0,
                'builtin'     => !isset($custom[$family]),
                'can_delete'  => isset($custom[$family]) && self::blocker($familyId) === '',
                'blocker'     => isset($custom[$family]) ? self::blocker($familyId) : '',
            ];
            $parents['family:' . $family] = $label;
            foreach (RiskCategory::familyTree($family) as $id => $depth) {
                $blocker = self::blocker($id);
                $rows[] = [
                    'id'         => $id,
                    'family'     => $family,
                    'label'      => (string) $nodes[$id]['name'],
                    'code'       => (string) $nodes[$id]['code'],
                    'depth'      => $depth,
                    'builtin'    => false,
                    'can_delete' => $blocker === '',
                    'blocker'    => $blocker,
                ];
                if ($depth < RiskTaxonomyRules::MAX_DEPTH) {
                    $parents['node:' . $id] = RiskCategory::pathLabel($id);
                }
            }
        }

        return [
            'taxonomy_rows'    => $rows,
            'taxonomy_parents' => ['new_family' => __('New family (top level)', 'grcmanager')] + $parents,
            'taxonomy_max_depth' => RiskTaxonomyRules::MAX_DEPTH,
            'taxonomy_can_edit'  => RiskCategory::canUpdate(),
            'appetite_url'       => RiskAppetite::getSearchURL(),
        ];
    }

    private static function blocker(int $id): string
    {
        $category = new RiskCategory();

        return $category->getFromDB($id) ? $category->deletionBlocker() : '';
    }

    public static function handle(): bool
    {
        $actions = ['add_risk_category', 'update_risk_category', 'purge_risk_category'];
        $action = '';
        foreach ($actions as $candidate) {
            if (isset($_POST[$candidate])) {
                $action = $candidate;
            }
        }
        if ($action === '') {
            return false;
        }
        Session::checkRight(RiskCategory::RIGHTNAME, UPDATE);
        $category = new RiskCategory();
        if ($action === 'add_risk_category') {
            $parent = (string) ($_POST['parent'] ?? '');
            $input = [
                'name'    => (string) ($_POST['name'] ?? ''),
                'code'    => (string) ($_POST['code'] ?? ''),
                'comment' => (string) ($_POST['comment'] ?? ''),
            ];
            if (str_starts_with($parent, 'node:')) {
                $input['plugin_grcmanager_riskcategories_id'] = (int) substr($parent, 5);
            } elseif (str_starts_with($parent, 'family:')) {
                $input['category'] = substr($parent, 7);
            }
            if (str_starts_with($parent, 'node:') || str_starts_with($parent, 'family:') || $parent === 'new_family') {
                $category->add($input);
            }
        } elseif ($action === 'update_risk_category') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($category->getFromDB($id)) {
                $category->update([
                    'id'   => $id,
                    'name' => (string) ($_POST['name'] ?? ''),
                    'code' => (string) ($_POST['code'] ?? ''),
                ]);
            }
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            if ($category->getFromDB($id)) {
                $category->delete(['id' => $id], true);
            }
            RiskAppetite::refreshPositions();
        }
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
