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

use GlpiPlugin\Grcmanager\Iso37001Requirements;
use GlpiPlugin\Grcmanager\Sapin2Measures;

/** Issue #1881 : aides des deux pages de la rubrique « Anticorruption » et cartes du tableau de bord. */
final class AntiBriberyFeature implements PageHelpProvider, DashboardCardsProvider
{
    public static function pageHelp(): array
    {
        return [
            'iso37001requirement' => [
                'purpose'   => __(
                    'Shows how far the organisation meets ISO 37001 (fight against bribery): each requirement '
                        . 'in short, in our own words, with its status, its evidence and the screen of GRC '
                        . 'Manager that helps answer it.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Start with the bribery risks (4.5), then click Assess on each requirement: choose its '
                        . 'status, write what is done and attach the evidence. Never write the name of a '
                        . 'person who reported something, nor the facts of a case.',
                    'grcmanager'
                ),
                'reference' => __('ISO 37001:2025, clauses 4 to 10 (numbers only)', 'grcmanager'),
            ],
            'sapin2measure'       => [
                'purpose'   => __(
                    'Helps follow the eight anti-corruption measures of article 17 of the French Sapin II law '
                        . 'and keep their evidence. GRC Manager does not say whether the law applies to you '
                        . 'or whether you comply with it.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Have the person in charge conclude whether the law applies and write it down in the '
                        . 'obligations register. Then assess each measure, starting with the risk map, on '
                        . 'which the others rest. Never write the name of a person who reported something, '
                        . 'nor the facts of a case.',
                    'grcmanager'
                ),
                'reference' => __(
                    'French law 2016-1691 of 9 December 2016, article 17; guidelines of the French '
                        . 'Anti-Corruption Agency (AFA)',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        $cards = [];
        if (Iso37001Requirements::canView()) {
            $cards['grcmanager_iso37001_rate'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('ISO 37001 compliance rate (%)', 'grcmanager'),
                'provider'   => Iso37001Requirements::class . '::rateCard',
            ];
        }
        if (Sapin2Measures::canView()) {
            $cards['grcmanager_sapin2_rate'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('Sapin II measures: progress according to your assessment (%)', 'grcmanager'),
                'provider'   => Sapin2Measures::class . '::rateCard',
            ];
        }

        return $cards;
    }
}
