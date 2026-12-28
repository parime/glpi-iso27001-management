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

use GlpiPlugin\Grcmanager\C5Requirement;
use GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1872 : registre BSI C5. Sous-page de « Réglementations », aide de la page, carte du tableau
 * de bord et cadre des mesures de l'Annexe A reliées ; rien n'apparaît tant que le référentiel est
 * désactivé.
 */
final class C5Feature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                C5Requirement::class => [
                    'after'            => RegulationSection::DL125,
                    // Registres des agences nationales, repliés sous un onglet (7 onglets au plus).
                    'tab_group'        => __('National implementation', 'grcmanager'),
                    'tab_group_icon'   => 'ti ti-flag',
                    'card_title'       => C5Requirement::getTypeName(2),
                    'card_description' => __(
                        'The German reference for secure cloud services: follow each criterion as a provider, or '
                            . 'what remains for you to do as a customer.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'c5requirement' => [
                'purpose'   => __(
                    'Follows the BSI C5:2026 criteria for secure cloud services, expected by many customers in '
                        . 'Germany. A provider follows the basic criteria, and the additional ones if it chose '
                        . 'to; a customer follows what stays on its side.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open the official catalogue next to this page: it holds the full criteria. Choose a status '
                        . 'for each line and save. Click a number to name an owner, set a due date, attach the '
                        . 'evidence or justify that the criterion does not apply.',
                    'grcmanager'
                ),
                'reference' => __('BSI, criteria catalogue C5:2026', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!C5Requirement::canView()) {
            return [];
        }

        return [
            'grcmanager_c5_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('BSI C5: implementation rate (%)', 'grcmanager'),
                'provider'   => C5Requirement::class . '::dashboardCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return C5Requirement::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_c5_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return C5Requirement::evidence($code);
    }
}
