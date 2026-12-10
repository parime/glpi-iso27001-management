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

use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\ResponsibilityVersion;

/**
 * Issue #1415 : approbation de la matrice des responsabilités par la direction, historique des
 * révisions et revue annuelle. Sous-page de la rubrique « Organisation du SMSI » (classe parente
 * ContextItem), juste après la matrice, visible avec le droit de lire la matrice ; aide de la page.
 */
final class ResponsibilityVersionFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            ContextItem::class => [
                ResponsibilityVersion::MENU_KEY => [
                    'after'            => ResponsibilityActivity::class,
                    'title'            => __('Matrix approval', 'grcmanager'),
                    'page'             => ResponsibilityVersion::getPageURL(false),
                    'icon'             => 'ti ti-signature',
                    'rights_of'        => ResponsibilityActivity::class,
                    'tab_group'        => ResponsibilityVersion::tabGroup(),
                    'tab_group_icon'   => 'ti ti-users-group',
                    'card_title'       => __('Approval of the responsibility matrix', 'grcmanager'),
                    'card_description' => __(
                        'Versions of the matrix approved by management, revision history and annual review.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'responsibilityapproval' => [
                'purpose'   => __(
                    'Keeps the approved versions of the responsibility matrix: who approved it and when, why '
                        . 'it was revised, and which assignments were added or removed since the approved version.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Have the matrix approved by management after each change to the organisation, and at '
                        . 'least once a year. The author of a revision cannot approve it.',
                    'grcmanager'
                ),
                'reference' => __('ISO 27001, clauses 5.3, 7.5 and 9.3', 'grcmanager'),
            ],
        ];
    }
}
