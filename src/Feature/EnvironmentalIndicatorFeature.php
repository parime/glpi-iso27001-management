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

use GlpiPlugin\Grcmanager\EnvironmentalAspect;
use GlpiPlugin\Grcmanager\EnvironmentalIndicator;

/**
 * Issue #1506 (lot 3) : page « Indicateurs de performance environnementale » de la rubrique
 * « Environnement (ISO 14001) » : sous-page, aide et carte du tableau de bord. Source publique citée
 * dans EnvironmentalIndicatorRules (règlement EMAS, annexe IV).
 */
final class EnvironmentalIndicatorFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            EnvironmentalAspect::class => [
                EnvironmentalIndicator::class => [
                    'card_title'       => __('Environmental performance indicators', 'grcmanager'),
                    'card_description' => __(
                        'Energy, water, waste, materials, emissions: values measured over time, targets and the '
                            . 'environmental objectives they measure.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'environmentalindicator' => [
                'purpose'   => __(
                    'Follows the environmental performance with figures: energy and water used, waste produced '
                        . 'and recycled, materials, greenhouse gas emissions, and shows whether the environmental '
                        . 'objectives are being reached.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each indicator, give its area, its unit, whether lower or higher is better, the aspect it '
                        . 'follows and the objective it measures, the baseline and the target. Say where the '
                        . 'figures come from and who measures them. At each measurement, replace the last value '
                        . 'and its date: the previous value is kept for the trend and the value is added to the '
                        . 'measurements of the objective.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 14001, clauses 6.2 (environmental objectives) and 9.1.1 (monitoring and measurement); '
                        . 'EMAS Regulation (EC) No 1221/2009, Annex IV (public reference for the core indicators)',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return EnvironmentalIndicator::canView() ? [
            'grcmanager_environmental_measures_due' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Environmental indicators to measure', 'grcmanager'),
                'provider'   => EnvironmentalIndicator::class . '::measuresDueCard',
            ],
        ] : [];
    }
}
