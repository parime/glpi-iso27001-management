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

use GlpiPlugin\Grcmanager\ImpactAnalysis;
use GlpiPlugin\Grcmanager\LossEvent;
use GlpiPlugin\Grcmanager\RiskCommitteeReport;

/**
 * Issue #1183 : base des événements de perte. Sous-page de la rubrique « Analyses de risques »,
 * après le rapport au comité (la rubrique « Risques » a déjà ses 7 onglets) ; aide de la page ;
 * carte « Risques sous-estimés d'après l'historique des pertes », après celle des plans terminés
 * sans atteindre la cible. Son fournisseur refuse lui-même sans la lecture du registre des risques
 * (LossEvent::underestimatedRisks()). Lot 2 : carte « Perte annuelle attendue par catégorie de
 * risque », juste après, refusée de même (LossEvent::annualLossByCategory()).
 */
final class LossEventFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            ImpactAnalysis::class => [
                LossEvent::class => [
                    'after'            => RiskCommitteeReport::class,
                    // Issue #1183, dernier lot : onglet replié partagé avec la simulation des pertes.
                    'tab_group'        => RiskSimulationFeature::lossGroup()['label'],
                    'tab_group_icon'   => RiskSimulationFeature::lossGroup()['icon'],
                    'card_title'       => __('Loss events', 'grcmanager'),
                    'card_description' => __(
                        'Losses, near misses and gains, linked to the risks: the facts behind each assessment.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'lossevent' => [
                'purpose'   => __(
                    'Records the losses, near misses and gains linked to the risks of the register, with the '
                        . 'tickets, problems, changes and security incidents that document them. The last three '
                        . 'years suggest the likelihood and the impact of each risk, so that the assessment rests '
                        . 'on facts.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record each event with its date, amount and risk; a solved or closed security incident is '
                        . 'recorded in one click from the list below or from its own tab. Then review the risks '
                        . 'flagged as underestimated: nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clauses 6.1.2 and 10.2', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return [
            'grcmanager_risks_underestimated_by_losses' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Risks underestimated according to loss history', 'grcmanager'),
                'provider'   => LossEvent::class . '::underestimatedCard',
                'after'      => 'grcmanager_risks_target_not_reached',
            ],
            'grcmanager_annual_loss_expectancy_by_category' => [
                'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
                'label'      => __('Annual loss expectancy by risk category', 'grcmanager'),
                'provider'   => LossEvent::class . '::annualLossByCategoryCard',
                'after'      => 'grcmanager_risks_underestimated_by_losses',
            ],
        ];
    }
}
