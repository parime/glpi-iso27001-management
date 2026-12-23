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

use GlpiPlugin\Grcmanager\OccupationalRisk;

/**
 * Issue #1508 (lot 1) : page « Dangers et risques professionnels » de la rubrique « Santé et sécurité
 * au travail (ISO 45001) » : aide de la page et carte du tableau de bord, déclarées ici plutôt que dans
 * les listes centrales. Sources publiques citées dans OccupationalRiskRules.
 */
final class OccupationalRiskFeature implements PageHelpProvider, DashboardCardsProvider
{
    public static function pageHelp(): array
    {
        return [
            'occupationalrisk' => [
                'purpose'   => __(
                    'Lists the occupational hazards and risks of your entities by work unit, with their rating '
                        . 'before and after the measures in place and the prevention actions planned. In France, '
                        . 'this register can serve as the single risk assessment document: export the list in CSV '
                        . 'or PDF to obtain the inventory by work unit.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each work unit, record the risks with the people exposed, rate their severity and '
                        . 'probability, describe the measures in place and the actions planned with their due '
                        . 'date and the person in charge. Prefer avoiding the risk, then acting at source, '
                        . 'substitution and collective protection: personal protective equipment comes last. '
                        . 'Involve the workers and their representatives. Update each risk at least once a '
                        . 'year and after any significant change or accident. The status never changes by itself.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 45001, clause 6.1.2 (hazard identification and assessment of risks); in France, '
                        . 'Labour Code articles L. 4121-2 and R. 4121-1 (general principles of prevention, single '
                        . 'risk assessment document)',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!OccupationalRisk::canView()) {
            return [];
        }

        return [
            'grcmanager_occupational_risks_high' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('High occupational risks', 'grcmanager'),
                'provider'   => OccupationalRisk::class . '::highRisksCard',
            ],
        ];
    }
}
