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

use GlpiPlugin\Grcmanager\RedAssessment;

/**
 * Issue #1879 : évaluation des équipements radio (RED, EN 18031). Aide de la page et carte du tableau
 * de bord, absente tant que le référentiel est désactivé.
 */
final class RedAssessmentFeature implements DashboardCardsProvider, PageHelpProvider
{
    public static function dashboardCards(): array
    {
        if (!RedAssessment::canView()) {
            return [];
        }

        return [
            'grcmanager_red_to_approve' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Radio equipment assessments to approve', 'grcmanager'),
                'provider'   => RedAssessment::class . '::toApproveCard',
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'redassessment' => [
                'purpose'   => __(
                    'For makers of connected radio equipment (Wi-Fi, Bluetooth, mobile network...): checks a product '
                        . 'against the EU cybersecurity rules for radio equipment, with the EN 18031 standards.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Say which rules apply to the product, answer the official restrictions and the requirements with '
                        . 'your copy of the standard at hand, write your conclusion, then approve. The page shows '
                        . 'the rules and their source: you decide, nothing is concluded for you.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Directive 2014/53/EU, articles 3(3), 16 and 17; Delegated Regulations (EU) 2022/30 and 2026/339; '
                        . 'Implementing Decision (EU) 2025/138',
                    'grcmanager'
                ),
            ],
        ];
    }
}
