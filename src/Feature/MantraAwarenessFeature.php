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

use GlpiPlugin\Grcmanager\MantraAwareness;
use GlpiPlugin\Grcmanager\PersonnelCompliance;
use GlpiPlugin\Grcmanager\PhishingCampaign;

/**
 * Issue #1225 : sensibilisation lue dans Mantra (LibraCyber). Sous-page de la rubrique « Personnes
 * et sensibilisation » après les simulations d'hameçonnage, aide de la page et deux cartes du
 * tableau de bord, déclarées ici plutôt que dans les listes communes (voir FeatureRegistry).
 */
final class MantraAwarenessFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            PersonnelCompliance::class => [
                MantraAwareness::class => ['after' => PhishingCampaign::class],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'mantra' => [
                'purpose'   => __(
                    'Brings the security awareness followed in Mantra (LibraCyber) into GLPI, in read only: the '
                        . 'lessons followed by each person with their progress and score, and the results of the '
                        . 'phishing simulations (emails opened, links clicked, data entered, reports). The lessons '
                        . 'become online trainings and the simulations become one phishing campaign per month, so '
                        . 'that the existing rates, dashboards and evidence count them.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Set up the connection in the plugin configuration (Connectors tab), synchronize, then follow '
                        . 'up the people who dropped off or have not started, and the addresses that match no GLPI '
                        . 'user. Each person\'s results are also on their user form. Nothing is ever changed in '
                        . 'Mantra.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clause 7.3 and control A.6.3', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return [
            'grcmanager_mantra_completion' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Awareness lessons completed (Mantra) (%)', 'grcmanager'),
                'provider'   => MantraAwareness::class . '::completionCard',
            ],
            'grcmanager_mantra_drop_off' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('People dropping off their awareness training (Mantra)', 'grcmanager'),
                'provider'   => MantraAwareness::class . '::dropOffCard',
                'after'      => 'grcmanager_mantra_completion',
            ],
        ];
    }
}
