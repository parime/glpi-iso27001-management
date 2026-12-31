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

namespace GlpiPlugin\Grcmanager\Feature;

use GlpiPlugin\Grcmanager\GrundschutzObject;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1873 : objets cibles d'IT-Grundschutz. Sous-page de « Réglementations », aide de la page et carte du
 * tableau de bord ; rien n'apparaît tant qu'aucun catalogue du BSI n'est importé et activé.
 */
final class GrundschutzFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [Referentials::class => [GrundschutzObject::class => [
            'tab_group'        => __('National guides', 'grcmanager'),
            'tab_group_icon'   => 'ti ti-map-pin',
            'card_title'       => GrundschutzObject::getTypeName(2),
            'card_description' => __(
                'The German BSI method: apply the requirements of the catalog to your applications, processes, '
                    . 'devices and locations, then check them object by object.',
                'grcmanager'
            ),
        ]]];
    }

    public static function pageHelp(): array
    {
        return ['grundschutzobject' => [
            'purpose'   => __(
                'Applies the BSI IT-Grundschutz requirements to what you really operate: each target object stands '
                    . 'for one or more similar applications, processes, devices or locations, and gets the '
                    . 'requirements of its categories.',
                'grcmanager'
            ),
            'expected'  => __(
                'Create one object for the whole organisation (requirements without category), then one for each '
                    . 'group of similar items. On its Verification tab, give each requirement a status, an owner, a due '
                    . 'date and the evidence. The Risk analysis tab links the gaps to the risk register.',
                'grcmanager'
            ),
            'reference' => 'BSI IT-Grundschutz (Grundschutz++), BSI-Standard 200-2, BSI-Standard 200-3',
        ]];
    }

    public static function dashboardCards(): array
    {
        return !GrundschutzObject::canView() ? [] : ['grcmanager_grundschutz_rate' => [
            'widgettype' => ['bigNumber'],
            'label'      => __('IT-Grundschutz: compliance of the target objects (%)', 'grcmanager'),
            'provider'   => GrundschutzObject::class . '::dashboardCard',
        ]];
    }
}
