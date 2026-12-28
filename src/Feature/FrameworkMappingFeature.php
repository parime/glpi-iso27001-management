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

use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\FrameworkMapping;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1448 : consultation des tables de correspondance entre référentiels, sous-page de la
 * rubrique « Réglementations » (classe parente Referentials) après la conformité aux référentiels,
 * et aide de la page. L'import et la suppression des tables sont des réglages (configuration,
 * onglet Référentiels).
 */
final class FrameworkMappingFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                FrameworkMapping::MENU_KEY => [
                    'after'            => FrameworkAssessment::class,
                    'tab_group'        => FrameworkAssessment::getTypeName(),
                    'tab_group_icon'   => FrameworkAssessment::getIcon(),
                    'title'            => __('Correspondences between frameworks', 'grcmanager'),
                    'page'             => FrameworkMapping::getPageURL([], false),
                    'icon'             => 'ti ti-arrows-exchange',
                    'rights_of'        => FrameworkAssessment::class,
                    'card_title'       => __('Correspondences between frameworks', 'grcmanager'),
                    'card_description' => __(
                        'Which requirements of the other frameworks match a requirement, through the '
                            . 'correspondence tables you imported.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            FrameworkMapping::MENU_KEY => [
                'purpose'   => __(
                    'Shows the correspondence tables imported between two frameworks, without going through '
                        . 'ISO 27001 Annex A, and finds which requirements of the other frameworks match a '
                        . 'requirement, in both directions.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose a framework, type the code of a requirement and click Search. Correspondence tables '
                        . 'are imported in the settings of the plugin (Frameworks tab), with their source and '
                        . 'their licence.',
                    'grcmanager'
                ),
                'reference' => __(
                    'NIST IR 8278 Rev.1 (set theory relationship mapping), NIST OLIR programme',
                    'grcmanager'
                ),
            ],
        ];
    }
}
