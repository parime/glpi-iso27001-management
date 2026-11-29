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
use GlpiPlugin\Grcmanager\RiskCommitteeReport;
use GlpiPlugin\Grcmanager\RiskIndicator;

/**
 * Issue #1184 : rapport trimestriel des risques au comité de direction. Sous-page de la rubrique
 * « Analyses de risques », juste après les indicateurs (KRI), et aide de la page, déclarées ici
 * plutôt que dans les listes communes (voir FeatureRegistry).
 */
final class RiskCommitteeFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            ImpactAnalysis::class => [
                RiskCommitteeReport::class => ['after' => RiskIndicator::class],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'riskcommitteereport' => [
                'purpose'   => __(
                    'Prepares the quarterly risk report for the management committee: open information security '
                        . 'risks and supplier risks by level, with their heatmap, overdue treatment actions and '
                        . 'each risk indicator (KRI), compared with the previous quarter, for the active entity '
                        . 'and its sub-entities.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose the quarter, read the changes (in red when the situation gets worse), then download '
                        . 'the PDF for the committee. The current quarter shows the figures of today; a past '
                        . 'quarter shows the situation recorded on its last day by the daily automatic action. '
                        . 'Nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clauses 9.1 and 9.3', 'grcmanager'),
            ],
        ];
    }
}
