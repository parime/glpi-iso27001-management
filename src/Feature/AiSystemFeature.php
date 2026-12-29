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
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #621 : registre des systèmes d'IA. Sous-page de la rubrique « Réglementation » (classe
 * parente Referentials), après l'évaluation des référentiels, absente (getMenuContent()) tant que les
 * référentiels AI Act et ISO/IEC 42001 sont désactivés ; aide de la page ; cartes « Systèmes d'IA par
 * catégorie de risque » et « Systèmes d'IA non approuvés », refusées par leur fournisseur sans
 * droit (AiSystem::systems()).
 */
final class AiSystemFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                AiSystem::class => [
                    'after'            => FrameworkAssessment::class,
                    // Issue #1825 : onglet replié « Intelligence artificielle » avec les usages d'IA repérés.
                    'tab_group'        => self::aiGroup()['label'],
                    'tab_group_icon'   => self::aiGroup()['icon'],
                    'card_title'       => AiSystem::getTypeName(2),
                    'card_description' => __(
                        'The AI tools your teams use or that you provide: role, risk category, data, approval '
                            . 'and review.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    /**
     * Issue #1825 : onglet replié de la rubrique Réglementations qui regroupe le registre des systèmes
     * d'IA et les usages d'IA repérés (barre de 7 onglets au plus).
     *
     * @return array{label: string, icon: string}
     */
    public static function aiGroup(): array
    {
        return ['label' => __('Artificial intelligence', 'grcmanager'), 'icon' => 'ti ti-robot'];
    }

    public static function pageHelp(): array
    {
        return [
            'aisystem' => [
                'purpose'   => __(
                    'Lists the AI systems the organisation uses or provides (chat assistants, AI features built '
                        . 'into software, tools that sort applications...). For each one: the role of the '
                        . 'organisation, the risk category under the European AI Act, the data used, the human '
                        . 'oversight, the approval and the periodic review. The obligations that apply are shown on '
                        . 'each sheet when the AI Act framework is enabled.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record each AI system, classify it and justify the category, link it to its supplier, '
                        . 'software, processing activity and risk, attach the evidence in the Documents tab, then '
                        . 'review it when due (a review ticket is opened for its owner). Nothing is changed '
                        . 'automatically. In the User training tab, choose the groups that use the system and the '
                        . 'trainings they should follow to know who is trained.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Regulation (EU) 2024/1689, articles 4, 5, 6, 26 and 50; ISO/IEC 42001',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return [
            'grcmanager_ai_systems_by_category' => [
                'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
                'label'      => __('AI systems by risk category', 'grcmanager'),
                'provider'   => AiSystem::class . '::byCategoryCard',
            ],
            'grcmanager_ai_systems_not_approved' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('AI systems not approved', 'grcmanager'),
                'provider'   => AiSystem::class . '::notApprovedCard',
                'after'      => 'grcmanager_ai_systems_by_category',
            ],
        ];
    }
}
