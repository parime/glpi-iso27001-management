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
use GlpiPlugin\Grcmanager\EnvironmentalEmergency;

/**
 * Issue #1506 (lot 2) : page « Préparation et réponse aux situations d'urgence » de la rubrique
 * « Environnement (ISO 14001) » : sous-page, aide et carte du tableau de bord. Sources publiques citées
 * dans EnvironmentalEmergencyRules (directive Seveso III).
 */
final class EnvironmentalEmergencyFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            EnvironmentalAspect::class => [
                EnvironmentalEmergency::class => [
                    'card_title'       => __('Emergency preparedness and response', 'grcmanager'),
                    'card_description' => __(
                        'Environmental emergency situations (spill, leak, fire, flood): response means and '
                            . 'actions, who to alert, exercises and lessons learned.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'environmentalemergency' => [
                'purpose'   => __(
                    'Prepares the response to the environmental emergencies that can reasonably happen on your '
                        . 'sites, such as a fuel or chemical spill, a leak of refrigerant gas, a fire and its '
                        . 'extinguishing water, or a flood, and keeps track of the exercises that test this response.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each situation, link the environmental aspect, describe what can happen, the response '
                        . 'equipment and resources, the actions to control the event and limit its consequences, '
                        . 'who triggers and coordinates the response and which authorities and services to alert. '
                        . 'Link the crisis scenario of the continuity plan when there is one. Test the response '
                        . 'regularly, record the date, the result and the lessons learned, and attach the exercise '
                        . 'report in the Documents tab.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 14001, clause 8.2 (emergency preparedness and response); Seveso III Directive '
                        . '2012/18/EU, article 12 and Annex IV (public reference for internal emergency plans)',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return EnvironmentalEmergency::canView() ? [
            'grcmanager_environmental_exercises_due' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Environmental emergency exercises due', 'grcmanager'),
                'provider'   => EnvironmentalEmergency::class . '::exercisesDueCard',
            ],
        ] : [];
    }
}
