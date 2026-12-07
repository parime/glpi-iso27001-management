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

use GlpiPlugin\Grcmanager\BusinessData;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\CrisisContinuity;
use GlpiPlugin\Grcmanager\Services\Cartography\Source\BusinessDataSource;

/**
 * Issue #1329 : registre des données métier. Sous-page de « Assistance > Crise et continuité »
 * (groupe « Se préparer », juste après les processus métier), aide de la page et couche « Données
 * métier » de la cartographie du SI (entre les applications et les processus).
 */
final class BusinessDataFeature implements MenuPagesProvider, PageHelpProvider, CartographySourcesProvider
{
    public static function menuPages(): array
    {
        return [
            CrisisContinuity::class => [
                BusinessData::class => [
                    'group'          => __('Prepare', 'grcmanager'),
                    'after'          => BusinessProcess::class,
                    // Même onglet replié que les processus métier (CrisisContinuitySection).
                    'tab_group'      => __('Business impact analysis', 'grcmanager'),
                    'tab_group_icon' => 'ti ti-building',
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'businessdata' => [
                'purpose'   => __(
                    'The business data of the organisation (customer file, payroll, manufacturing drawings...), '
                        . 'kept apart from the IT assets: their owner, their confidentiality, integrity and '
                        . 'availability, and the maximum data loss they tolerate (RPO). Each one lists the '
                        . 'business processes that create, update or read it, and the applications, servers or '
                        . 'suppliers that store or process it.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Describe each important data once, link it to its processes and to where it is stored, '
                        . 'then use it as a supporting asset in the risk register. The IT system map shows it '
                        . 'in its own layer, between the applications and the business processes.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.5.9, A.5.12 and A.5.30; ISO 22301', 'grcmanager'),
            ],
        ];
    }

    public static function cartographySources(): array
    {
        return [BusinessDataSource::class];
    }
}
