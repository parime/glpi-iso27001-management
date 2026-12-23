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

/**
 * Issue #1506 (lot 1) : page « Aspects et impacts environnementaux » de la rubrique « Environnement
 * (ISO 14001) » : aide de la page et carte du tableau de bord. Sources publiques citées dans
 * EnvironmentalAspectRules (règlement EMAS).
 */
final class EnvironmentalAspectFeature implements PageHelpProvider, DashboardCardsProvider
{
    public static function pageHelp(): array
    {
        $purpose = __(
            'Lists how the activities, products and services of your entities interact with the environment '
                . '(aspects) and what they change in it (impacts), in normal and abnormal operation and in '
                . 'foreseeable emergency situations. The significant aspects are the ones to control first.',
            'grcmanager'
        );
        $expected = __(
            'For each activity, record its aspects, rate their severity and frequency, link the compliance '
                . 'obligation that applies and tick the concern of interested parties when there is one: the '
                . 'significance is then computed. Describe the controls in place, plan actions for the '
                . 'significant aspects that are not controlled, and review the register when an activity changes. '
                . 'Your organisation chooses its own criteria: this grid is a default that you can adapt.',
            'grcmanager'
        );

        return [
            'environmentalaspect' => [
                'purpose'   => $purpose,
                'expected'  => $expected,
                'reference' => __(
                    'ISO 14001, clause 6.1.2 (environmental aspects); EMAS Regulation (EC) No 1221/2009, Annex I '
                        . 'points 4 and 5 (public criteria for significance)',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return EnvironmentalAspect::canView() ? [
            'grcmanager_environmental_aspects_significant' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Significant environmental aspects', 'grcmanager'),
                'provider'   => EnvironmentalAspect::class . '::significantCard',
            ],
        ] : [];
    }
}
