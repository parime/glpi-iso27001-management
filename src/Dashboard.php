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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;

/**
 * Issue #247 : entrée « Tableau de bord » du menu GRC & Conformité, comme celles des menus Parc et
 * Assistance de GLPI. La page affiche le tableau de bord natif « Vue d'ensemble ISMS » (grille,
 * cartes, édition et partage de GLPI) ; aucune donnée propre.
 */
class Dashboard extends CommonGLPI
{
    public const RIGHTNAME = 'plugin_grcmanager';

    public static function getTypeName($nb = 0)
    {
        return __('Dashboard', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-dashboard';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/dashboard.php';
    }

    /**
     * Issue #1481 : la page s'ouvre à tout profil qui lit le droit commun ou au moins une rubrique ;
     * chaque carte reste sous le droit de ce qu'elle compte (SecuredDashboardCards).
     */
    public static function canView(): bool
    {
        foreach ([self::RIGHTNAME, ...SectionRights::names()] as $right) {
            if (SectionRights::can($right)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Issue #1481 : identifiants des cartes du tableau de bord $key que la session peut voir. Les
     * cartes du plugin passent par le catalogue filtré par droit ; celles de GLPI ou d'autres plugins
     * gardent leurs propres règles.
     *
     * @return list<string>
     */
    public static function visibleCards(string $key): array
    {
        $dashboard = new \Glpi\Dashboard\Dashboard($key);
        $id = $dashboard->load();
        if ($id === false) {
            return [];
        }
        \Plugin::includeHook('grcmanager');
        $allowed = function_exists('plugin_grcmanager_dashboard_cards') ? plugin_grcmanager_dashboard_cards() : [];
        $cards = array_column(\Glpi\Dashboard\Item::getForDashboard((int) $id), 'card_id');

        return array_values(array_filter(
            array_map('strval', $cards),
            static fn (string $card): bool => isset($allowed[$card]) || !str_starts_with($card, 'grcmanager_')
        ));
    }

    public static function getMenuContent()
    {
        // Rubrique « Tableau de bord » : avec le score de maturité.
        return Menu::withSubPages(self::class, [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ]);
    }

    public static function getDashboardKey(): string
    {
        return DefaultDashboardService::KEY;
    }

    /**
     * Issue #143 : tableaux de bord proposés sur la page. La vue des incidents n'apparaît que si
     * l'utilisateur peut voir leurs cartes (droit, groupe sécurité, module et cartes actifs).
     * Issue #536 : la vue « Périmètres » n'est pas un tableau de bord GLPI (clé vide).
     *
     * @return array<string, array{key: string, label: string, icon: string}>
     */
    public static function getViews(): array
    {
        $views = [
            'isms' => [
                'key'   => DefaultDashboardService::KEY,
                // Issue #1531 : nom neutre quand ISO 27001 n'est pas active.
                'label' => ActiveStandards::isActive(StandardRules::ISO27001)
                    ? __('ISMS overview', 'grcmanager') : __('Overview', 'grcmanager'),
                'icon'  => self::getIcon(),
            ],
        ];
        if (SecuredDashboardCards::canShow('open')) {
            $views['incidents'] = [
                'key'   => DefaultDashboardService::INCIDENTS_KEY,
                'label' => \PluginGrcmanagerSecurityIncident::getTypeName(Session::getPluralNumber()),
                'icon'  => \PluginGrcmanagerSecurityIncident::getIcon(),
            ];
        }

        // Issue #536 : vue consolidée d'une entité parente (conformité et risques par entité enfant).
        if (self::canShowPerimeters()) {
            $views['perimeters'] = [
                'key'   => '',
                'label' => __('Perimeters', 'grcmanager'),
                'icon'  => 'ti ti-sitemap',
            ];
        }

        return $views;
    }

    /**
     * Issue #536 : la vue consolidée n'a de sens que dans une entité qui a des sous-entités
     * visibles (vue arborescente).
     */
    public static function canShowPerimeters(): bool
    {
        if (!EntityPerimeter::isMultiEntity() || !EntityPerimeter::hasSession()) {
            return false;
        }
        $active = EntityPerimeter::activeEntity();
        foreach ((array) $_SESSION['glpiactiveentities'] as $entityId) {
            if ((int) $entityId !== $active) {
                return true;
            }
        }

        return false;
    }
}
