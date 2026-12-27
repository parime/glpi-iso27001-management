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
use GlpiPlugin\Grcmanager\AiToolUsage;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1825 : usages d'IA repérés sur le parc. Sous-page de la rubrique « Réglementations » après le
 * registre des systèmes d'IA (absente tant que ce registre l'est, AiToolUsage::getMenuContent()),
 * aide de la page et carte « Usages d'IA non déclarés » du tableau de bord, refusée par son
 * fournisseur sans droit.
 */
final class AiToolUsageFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                AiToolUsage::class => [
                    'after'            => AiSystem::class,
                    'tab_group'        => AiSystemFeature::aiGroup()['label'],
                    'tab_group_icon'   => AiSystemFeature::aiGroup()['icon'],
                    'card_title'       => AiToolUsage::getTypeName(2),
                    'card_description' => __(
                        'AI assistants, agents, MCP servers and local models found in the software inventory, '
                            . 'compared with the AI systems register.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'aitoolusage' => [
                'purpose'   => __(
                    'AI tools are often installed without asking: chat assistants, coding agents, MCP servers that '
                        . 'give an assistant access to files or tools, models running on the computer. This page '
                        . 'compares the software inventoried by GLPI with a list of known AI tools and tells, for '
                        . 'each tool found, whether it is declared in the AI systems register or the approved '
                        . 'applications, refused, or not declared, with the computers and users concerned.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Start with the undeclared tools: record them in the AI systems register (the sheet is '
                        . 'pre-filled), approve or refuse them as applications, or open a ticket to check their use '
                        . 'with the users. Nothing is changed automatically and nothing is sent outside GLPI. The '
                        . 'list of known AI tools can be completed in the plugin configuration (Assets tab).',
                    'grcmanager'
                ),
                'reference' => __(
                    'Regulation (EU) 2024/1689, article 26; ISO/IEC 42001, Annex A.4; ISO/IEC 27001, control A.5.9',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return [
            'grcmanager_ai_usages_undeclared' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Undeclared AI usages', 'grcmanager'),
                'provider'   => AiToolUsage::class . '::undeclaredCard',
                'after'      => 'grcmanager_ai_systems_not_approved',
            ],
        ];
    }
}
