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

use GlpiPlugin\Grcmanager\ActiveFleet;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\SectionRights;
use Html;
use Session;

/**
 * Issue #1818 : statuts GLPI du matériel actif. Limite Parc > Sécurité du parc et ses indicateurs au
 * matériel réellement en service ; sans statut réglé, tout le parc compte (ActiveFleet).
 */
final class ActiveFleetBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'assets';
    }

    /** En tête de l'onglet : le réglage cadre tous les autres. */
    public static function order(): int
    {
        return 5;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_active_fleet.html.twig';
    }

    /** Lecture de la rubrique Sécurité du parc. */
    public static function canView(): bool
    {
        return (bool) Session::haveRight(SectionRights::ASSET, READ);
    }

    public static function anchors(): array
    {
        return [ActiveFleet::ANCHOR];
    }

    public static function data(): array
    {
        $settings = ActiveFleet::getSettings();

        return [
            'active_fleet' => [
                'states'        => $settings['states'],
                'labels'        => ActiveFleet::stateLabels(),
                'include_unset' => $settings['include_unset'],
                'can_manage'    => ActiveFleet::canManage(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_active_fleet'])) {
            return false;
        }
        Session::checkRight(SectionRights::ASSET, UPDATE);

        $before = ActiveFleet::getSettings();
        $states = $_POST['active_fleet_states'] ?? [];
        $after = ActiveFleet::setSettings(
            is_array($states) ? $states : [],
            !empty($_POST['active_fleet_include_unset'])
        );
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [
                    ActiveFleet::STATES_KEY => $after['states'],
                    ActiveFleet::UNSET_KEY  => $after['include_unset'],
                ],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Active equipment statuses saved.', 'grcmanager')));
        Html::redirect(ConfigTabs::url('assets', ActiveFleet::ANCHOR));
    }
}
