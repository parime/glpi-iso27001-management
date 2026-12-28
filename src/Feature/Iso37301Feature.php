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

use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\Iso37301Requirements;

/** Issue #1880 : aide de la page des exigences d'ISO 37301 et cartes du tableau de bord. */
final class Iso37301Feature implements PageHelpProvider, DashboardCardsProvider
{
    public static function pageHelp(): array
    {
        return [
            'iso37301requirement' => [
                'purpose'   => __(
                    'Shows how far the organisation meets ISO 37301 (compliance management): each requirement '
                        . 'in short, in our own words, with its status, its evidence and the screen of GRC '
                        . 'Manager that helps answer it. It also lists the compliance obligations that still '
                        . 'lack an owner, an assessment, a risk or a control.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Click Assess on each requirement: choose its status, write what is done and attach the '
                        . 'evidence. A requirement set aside needs a justification. An entity follows the '
                        . 'assessment of its parent entity until it creates its own. Then complete the '
                        . 'obligations listed at the top of the page.',
                    'grcmanager'
                ),
                'reference' => __('ISO 37301:2021, clauses 4 to 10 (numbers only)', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!Iso37301Requirements::canView()) {
            return [];
        }
        $cards = [
            'grcmanager_iso37301_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('ISO 37301 compliance rate (%)', 'grcmanager'),
                'provider'   => Iso37301Requirements::class . '::rateCard',
            ],
        ];
        if (ComplianceObligation::canView()) {
            $cards['grcmanager_iso37301_obligations'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('Compliance obligations to complete', 'grcmanager'),
                'provider'   => Iso37301Requirements::class . '::obligationsCard',
            ];
        }

        return $cards;
    }
}
