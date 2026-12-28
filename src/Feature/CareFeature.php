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

use GlpiPlugin\Grcmanager\CareObjective;
use GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1883 : registre du programme CaRE. Sous-page de « Réglementations », aide de la page, carte du
 * tableau de bord et cadre des mesures de l'Annexe A reliées ; rien n'apparaît tant que le référentiel est
 * désactivé.
 */
final class CareFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                CareObjective::class => [
                    'after'            => RegulationSection::DL125,
                    // Registres des autorités nationales, repliés sous un onglet (7 onglets au plus).
                    'tab_group'        => __('National implementation', 'grcmanager'),
                    'tab_group_icon'   => 'ti ti-flag',
                    'card_title'       => CareObjective::getTypeName(2),
                    'card_description' => __(
                        'The cybersecurity programme for French hospitals: prerequisites and objectives of each '
                            . 'domain, targets reached, evidence to gather and official dates.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'careobjective' => [
                'purpose'   => __(
                    'Follows the prerequisites and objectives of the CaRE programme (French Ministry of Health and '
                        . 'digital health agency) for the hospitals and clinics that take part in it.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose a status for each objective and save. Click a code to see the evidence to gather and '
                        . 'where it already is in the plugin, enter the value reached, name an owner and attach '
                        . 'the documents.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Orders published in the French official gazette, linked on this page. Nothing here says whether '
                        . 'your facility can be funded.',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!CareObjective::canView()) {
            return [];
        }

        return [
            'grcmanager_care_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('CaRE: implementation rate (%)', 'grcmanager'),
                'provider'   => CareObjective::class . '::dashboardCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return CareObjective::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_care_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return CareObjective::evidence($code);
    }
}
