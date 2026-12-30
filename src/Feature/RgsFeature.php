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

use GlpiPlugin\Grcmanager\RgsRequirement;
use GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1882 : registre RGS. Sous-page de « Réglementations », aide de la page, carte du tableau de
 * bord et cadre des mesures de l'Annexe A reliées ; rien n'apparaît tant que le référentiel est
 * désactivé.
 */
final class RgsFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                RgsRequirement::class => [
                    'after'            => RegulationSection::DL125,
                    // Registres nationaux, repliés sous un onglet (7 onglets au plus).
                    'tab_group'        => __('National guides', 'grcmanager'),
                    'tab_group_icon'   => 'ti ti-map-pin',
                    'card_title'       => RgsRequirement::getTypeName(2),
                    'card_description' => __(
                        'The French security rules for the online services of public authorities, followed for each '
                            . 'accredited system.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'rgsrequirement' => [
                'purpose'   => __(
                    'Follows, system by system, the French general security framework (RGS 2.0) for the electronic '
                        . 'exchanges of public authorities. Its legal basis was repealed at the end of 2026: check '
                        . 'which rules apply to you.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose the accreditation dossier of the system, choose a status for each requirement and save. '
                        . 'Click a number to name an owner, set a due date, justify an exclusion or attach evidence. '
                        . 'The accreditation itself is decided in its dossier.',
                    'grcmanager'
                ),
                'reference' => __('RGS version 2.0 of 13 June 2014, chapters 1 to 7', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return RgsRequirement::canView() ? [
            'grcmanager_rgs_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('RGS: implementation rate (%)', 'grcmanager'),
                'provider'   => RgsRequirement::class . '::dashboardCard',
            ],
        ] : [];
    }

    public static function controlEvidenceTitle(): string
    {
        return RgsRequirement::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_rgs_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return RgsRequirement::evidence($code);
    }
}
