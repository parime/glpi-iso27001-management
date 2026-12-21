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

use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\DesignProject;

/**
 * Issue #1690 : conception et développement des produits et services (ISO 9001, 8.3). Sous-page de la
 * rubrique « Qualité (ISO 9001) », aide de la page et carte du tableau de bord, déclarées ici plutôt que
 * dans les listes communes.
 *
 * La carte n'est proposée qu'avec le droit de la rubrique, l'accès à ISO 9001 et la norme active
 * (DesignProject::canView()) ; son fournisseur refuse aussi lui-même (compteurs vides).
 */
final class DesignProjectFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            CalibrationPlan::class => [
                DesignProject::class => [
                    'card_title'       => DesignProject::getTypeName(2),
                    'card_description' => __(
                        'Design files of new products and services: planning, inputs, reviews, verifications, '
                            . 'validations, outputs and changes.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'designproject' => [
                'purpose'   => __(
                    'Keeps one design file per new product or service, so that the design follows a planned '
                        . 'and controlled path: planning, inputs, reviews, verifications and validations, outputs '
                        . 'and changes, each with its date, its result and its evidence.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open a file for each product or service designed, optionally linked to the GLPI project that '
                        . 'carries the schedule and the tasks. Describe the planning, the inputs and the outputs, '
                        . 'record each review, verification, validation and change in the dedicated tab, and attach '
                        . 'the minutes and test reports as documents. Create or link a nonconformity when a check '
                        . 'finds a problem. The file can be completed once every step is done. Nothing is changed '
                        . 'automatically.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 9001, clause 8.3 (design and development of products and services)',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!DesignProject::canView()) {
            return [];
        }

        return [
            'grcmanager_design_projects_open' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Designs in progress', 'grcmanager'),
                'provider'   => DesignProject::class . '::openCard',
            ],
        ];
    }
}
