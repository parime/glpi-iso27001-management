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

use GlpiPlugin\Grcmanager\Ii901Requirement;
use GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1882 : registre II 901. Sous-page de « Réglementations », aide de la page, carte du tableau de
 * bord et cadre des mesures de l'Annexe A reliées ; rien n'apparaît tant que le référentiel est
 * désactivé.
 */
final class Ii901Feature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                Ii901Requirement::class => [
                    'after'            => RegulationSection::DL125,
                    // Registres nationaux, repliés sous un onglet (7 onglets au plus).
                    'tab_group'        => __('National implementation', 'grcmanager'),
                    'tab_group_icon'   => 'ti ti-flag',
                    'card_title'       => Ii901Requirement::getTypeName(2),
                    'card_description' => __(
                        'The French rules for systems that handle sensitive or Restricted information, followed '
                            . 'for each accredited system.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'ii901requirement' => [
                'purpose'   => __(
                    'Follows, system by system, the rules of French instruction no. 901 on sensitive and '
                        . 'Restricted (Diffusion Restreinte) information systems. Never enter Restricted '
                        . 'information here unless this GLPI instance is itself accredited for it.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose the accreditation dossier of the system and its profile, choose a status for each rule '
                        . 'and save. Click a code to name an owner, set a due date, justify an exclusion or attach '
                        . 'evidence that is not Restricted. The accreditation itself is decided in its dossier.',
                    'grcmanager'
                ),
                'reference' => __(
                    'Instruction no. 901/SGDSN/ANSSI of 28 January 2015, articles 4 to 19 and annex 1',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return Ii901Requirement::canView() ? [
            'grcmanager_ii901_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('II 901: implementation rate (%)', 'grcmanager'),
                'provider'   => Ii901Requirement::class . '::dashboardCard',
            ],
        ] : [];
    }

    public static function controlEvidenceTitle(): string
    {
        return Ii901Requirement::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_ii901_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return Ii901Requirement::evidence($code);
    }
}
