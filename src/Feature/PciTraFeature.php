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

use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\PciTra;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1903 : analyses de risque ciblées de PCI DSS. Sous-page de la rubrique « Réglementations », dans
 * l'onglet replié des filières et produits, absente (getMenuContent()) tant que le référentiel PCI DSS
 * est désactivé ; aide de la page.
 */
final class PciTraFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        $group = CraProductFeature::industryGroup();

        return [
            Referentials::class => [
                PciTra::class => [
                    'after'            => CraProduct::class,
                    'tab_group'        => $group['label'],
                    'tab_group_icon'   => $group['icon'],
                    'card_title'       => PciTra::getTypeName(2),
                    'card_description' => __(
                        'Why each PCI DSS control that leaves you the choice runs at the frequency you chose.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'pcitra' => [
                'purpose'   => __(
                    'Some PCI DSS requirements let you choose how often a control runs, provided a documented risk '
                        . 'analysis justifies it. This page lists these requirements, shows which ones have an '
                        . 'up-to-date analysis, and holds the analyses of the requirements you meet with the '
                        . 'customized approach.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each requirement, write the analysis or record why none is needed. Attach the evidence in '
                        . 'the Documents tab, have the analysis approved, then review it at least once every twelve '
                        . 'months. The PDF gathers everything for the assessor.',
                    'grcmanager'
                ),
                'reference' => __('PCI DSS v4.0.1, requirements 12.3.1 and 12.3.2', 'grcmanager'),
            ],
        ];
    }
}
