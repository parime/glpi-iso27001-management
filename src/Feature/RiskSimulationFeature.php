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
use GlpiPlugin\Grcmanager\RiskSimulation;

/**
 * Issue #1183, dernier lot : simulation de Monte-Carlo de la perte annuelle. Sous-page de la
 * rubrique « Analyses de risques », juste après les événements de perte qui la nourrissent ; aide
 * de la page. La barre de la rubrique ayant déjà 7 onglets, les deux pages partagent un onglet
 * replié « Pertes financières » (option tab_group, voir lossGroup()).
 */
final class RiskSimulationFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            ImpactAnalysis::class => [
                RiskSimulation::class => [
                    'after'            => LossEvent::class,
                    'tab_group'        => self::lossGroup()['label'],
                    'tab_group_icon'   => self::lossGroup()['icon'],
                    'card_title'       => __('Loss simulation', 'grcmanager'),
                    'card_description' => __(
                        'Thousands of possible years drawn from the loss history and the financial estimates: '
                            . 'what a bad year could cost, before and after treatment.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    /**
     * Onglet replié commun aux événements de perte et à la simulation des pertes.
     *
     * @return array{label: string, icon: string}
     */
    public static function lossGroup(): array
    {
        return ['label' => __('Financial losses', 'grcmanager'), 'icon' => 'ti ti-coin'];
    }

    public static function pageHelp(): array
    {
        return [
            'risksimulation' => [
                'purpose'   => __(
                    'Estimates how much the risks could cost in a year, from an average year to an extreme '
                        . 'one, by simulating thousands of possible years (Monte Carlo method) from the financial '
                        . 'estimate of each risk or, failing that, from its real losses of the last three years.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Run the simulation after updating the estimates or recording losses, then read what a '
                        . 'bad year could cost and how much the treatment plans reduce it. The figures help '
                        . 'decide the treatment and inform the management; nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clauses 6.1.2 and 6.1.3', 'grcmanager'),
            ],
        ];
    }
}
