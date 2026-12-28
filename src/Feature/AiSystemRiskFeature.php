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

use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\AiSystemRisk;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1878 : grille des risques des systèmes d'IA. Sous-page de « Réglementations », groupe « Intelligence
 * artificielle », absente tant que l'ISO/IEC 23894 est désactivée ; aide de la page ; carte du tableau de bord
 * (zéro sans droit ou référentiel désactivé).
 */
final class AiSystemRiskFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                AiSystemRisk::class => [
                    'after'            => AiSystem::class,
                    'tab_group'        => AiSystemFeature::aiGroup()['label'],
                    'tab_group_icon'   => AiSystemFeature::aiGroup()['icon'],
                    'card_title'       => AiSystemRisk::getTypeName(2),
                    'card_description' => __(
                        'For each AI system, what can go wrong, what it can affect and the risks of the register '
                            . 'that cover it.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'aisystemrisk' => [
                'purpose'   => __(
                    'Helps you not to forget a risk of an AI system. The grid asks two questions: where can the '
                        . 'problem come from (data, automation, hardware...) and what can it affect (fairness, '
                        . 'privacy, safety of people...). It uses the risks of your register: nothing is rated here.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open a system, then go through the points without an answer. Link a risk of the register, or '
                        . 'write why the point does not concern the system. The level, treatment and review of each '
                        . 'risk are read from the register and changed there.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO/IEC 23894, clause 6.4.2 and Annexes A and B; ISO/IEC 42001; ISO/IEC 27001, clause 6.1.2',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return [
            'grcmanager_ai_risk_grids_to_complete' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('AI risk grids to complete', 'grcmanager'),
                'provider'   => AiSystemRisk::class . '::toCompleteCard',
                'after'      => 'grcmanager_ai_systems_not_approved',
            ],
        ];
    }
}
