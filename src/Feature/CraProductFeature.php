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
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1809 : produits du Cyber Resilience Act et évaluation de l'Annexe I. Sous-page de la rubrique
 * « Réglementations » (classe parente Referentials), après le registre des systèmes d'IA, absente
 * (getMenuContent()) tant que le référentiel CRA est désactivé ; aide de la page.
 */
final class CraProductFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                CraProduct::class => [
                    'after'            => AiSystem::class,
                    'tab_group'        => self::industryGroup()['label'],
                    'tab_group_icon'   => self::industryGroup()['icon'],
                    'card_title'       => CraProduct::getTypeName(2),
                    'card_description' => __(
                        'The products with digital elements you place on the EU market, assessed against the '
                            . 'essential requirements of the Cyber Resilience Act.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    /**
     * Issue #1870 : onglet replié « Filières et produits » (registre TISAX, produits CRA) : la barre de
     * la rubrique garde 7 onglets au plus quand tous les référentiels sont activés.
     *
     * @return array{label: string, icon: string}
     */
    public static function industryGroup(): array
    {
        return ['label' => __('Industries and products', 'grcmanager'), 'icon' => 'ti ti-building-factory-2'];
    }

    public static function pageHelp(): array
    {
        return [
            'craproduct' => [
                'purpose'   => __(
                    'Lists the products with digital elements that the organisation manufactures and places on '
                        . 'the EU market (software, connected devices, applications), with their compliance with '
                        . 'the essential requirements of Annex I of the Cyber Resilience Act and the deadlines of '
                        . 'the regulation.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Add each product and link it to its appliance (where its SBOM and VEX statements are '
                        . 'imported), give the end of its support period and the vulnerability reporting contact, '
                        . 'attach the evidence in the Documents tab, then assess each requirement in the "Annex I '
                        . 'assessment" tab. Nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Regulation (EU) 2024/2847, Annex I parts I and II, articles 13, 14 and 71',
                    'grcmanager'
                ),
            ],
        ];
    }
}
