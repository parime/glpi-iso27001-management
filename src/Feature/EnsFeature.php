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

use GlpiPlugin\Grcmanager\EnsRequirement;
use GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1874 : registre ENS (Espagne). Sous-page de « Réglementations », aide de la page, carte du
 * tableau de bord et cadre des mesures de l'Annexe A reliées ; rien n'apparaît tant que le référentiel
 * est désactivé.
 */
final class EnsFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                EnsRequirement::class => [
                    'after'            => RegulationSection::DL125,
                    // Registres des agences nationales, repliés sous un onglet (7 onglets au plus).
                    'tab_group'        => __('National implementation', 'grcmanager'),
                    'tab_group_icon'   => 'ti ti-flag',
                    'card_title'       => EnsRequirement::getTypeName(2),
                    'card_description' => __(
                        'The security framework of the Spanish public sector and its suppliers: the measures your '
                            . 'system must apply, their status and the statement of applicability.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'ensrequirement' => [
                'purpose'   => __(
                    'Follows the measures of the Esquema Nacional de Seguridad, mandatory for the Spanish public '
                        . 'sector and for the companies that serve it. The levels of the five security dimensions '
                        . 'decide which measures and reinforcements you must apply.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open the official text next to this page: it holds the full requirements. Choose a status for '
                        . 'each measure, tick the reinforcements in place and save. Click a number to name an owner, '
                        . 'set a due date, attach the evidence, or describe a compensatory measure.',
                    'grcmanager'
                ),
                'reference' => __('Real Decreto 311/2022, articles 28 and 38, Annexes I and II', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!EnsRequirement::canView()) {
            return [];
        }

        return [
            'grcmanager_ens_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('ENS: implementation rate (%)', 'grcmanager'),
                'provider'   => EnsRequirement::class . '::dashboardCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return EnsRequirement::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_ens_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return EnsRequirement::evidence($code);
    }
}
