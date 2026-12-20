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

use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\CustomerFeedback;

/**
 * Issue #1507 (lot 6) : page « Satisfaction des clients » de la rubrique « Qualité (ISO 9001) », aide
 * de la page et carte du tableau de bord, déclarées ici plutôt que dans les listes centrales.
 */
final class CustomerFeedbackFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            CalibrationPlan::class => [
                CustomerFeedback::class => [
                    'card_title'       => __('Customer satisfaction', 'grcmanager'),
                    'card_description' => __(
                        'Satisfaction surveys, complaints and compliments, with indicators, including the '
                            . 'satisfaction surveys of GLPI tickets.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'customerfeedback' => [
                'purpose'   => __(
                    'Shows how customers perceive the products and services delivered: satisfaction surveys, '
                        . 'complaints, compliments and suggestions, their analysis and the actions decided, with '
                        . 'indicators over a period. The satisfaction surveys of GLPI tickets are read directly, '
                        . 'without entering them again.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record each survey with its period, the number of questionnaires sent, of respondents and '
                        . 'the average score out of 5, and each complaint, compliment or suggestion received. '
                        . 'Analyse it and record the actions decided, then close it; a complaint is closed once '
                        . 'the customer has received an answer. Create or link a nonconformity when a corrective '
                        . 'action is needed. To keep the results of GLPI ticket surveys as evidence, use Record '
                        . 'these results. Nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __('ISO 9001, clause 9.1.2 (customer satisfaction)', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!CustomerFeedback::canView()) {
            return [];
        }

        return [
            'grcmanager_customer_feedback_to_analyse' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Customer feedback to analyse', 'grcmanager'),
                'provider'   => CustomerFeedback::class . '::toAnalyseCard',
            ],
        ];
    }
}
