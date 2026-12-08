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

use GlpiPlugin\Grcmanager\Navigation\Section\RiskSection;
use GlpiPlugin\Grcmanager\ReportedRisk;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;

/**
 * Issue #1198 : liste des actions de traitement des risques, sous-page de la rubrique « Risques »
 * (groupe « Registre », après les signalements), et aide de la page, déclarées ici plutôt que dans
 * les listes communes (voir FeatureRegistry).
 */
final class RiskTreatmentActionListFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            Risk::class => [
                RiskTreatmentAction::class => [
                    'group'            => __('Register', 'grcmanager'),
                    'after'            => ReportedRisk::class,
                    // Onglet replié « Registre » avec les signalements : 7 onglets au plus.
                    'tab_group'        => RiskSection::registerTabGroup()['label'],
                    'tab_group_icon'   => RiskSection::registerTabGroup()['icon'],
                    'card_description' => __(
                        'Every action of the treatment plans, with its owner, due date and status.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'risktreatmentaction' => [
                'purpose'   => __(
                    'Lists the actions of every risk treatment plan of your entities, with their owner, due '
                        . 'date and status, for example the overdue actions counted by the dashboard.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Filter the list (status, due date, owner), then open the risk of an action to update '
                        . 'it: actions are added and changed in the treatment plan of their risk.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clauses 6.1.3 and 8.3', 'grcmanager'),
            ],
        ];
    }
}
