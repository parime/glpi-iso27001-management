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

use GlpiPlugin\Grcmanager\Iso27035Requirement;
use GlpiPlugin\Grcmanager\Playbook;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1877 : registre ISO/IEC 27035. Onglet de « Assistance > Incidents de sécurité », là où le
 * processus se vit ; aide de page, carte du tableau de bord et cadre des mesures de l'Annexe A.
 */
final class Iso27035Feature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            PluginGrcmanagerSecurityIncident::class => [
                Iso27035Requirement::class => [
                    'after' => Playbook::class,
                    // Sans le droit de lire tous les incidents, le registre reste ouvert depuis Référentiels.
                    'right' => [
                        PluginGrcmanagerSecurityIncident::RIGHTNAME,
                        PluginGrcmanagerSecurityIncident::READALL,
                    ],
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'iso27035requirement' => [
                'purpose'   => __(
                    'Shows how well you handle security incidents as a whole, from getting ready to drawing lessons. '
                        . 'The incidents themselves stay in the incident list: the figures here are read from it.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Look at the figures, then open each point to give its status, an owner and the evidence. A '
                        . 'point that does not apply to you must be justified. No status changes by itself.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27035-1:2023 and ISO/IEC 27035-2:2023, clause numbers only', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!Iso27035Requirement::canView()) {
            return [];
        }

        return [
            'grcmanager_iso27035_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('ISO/IEC 27035: implementation rate (%)', 'grcmanager'),
                'provider'   => Iso27035Requirement::class . '::dashboardCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Incident management process (ISO/IEC 27035)', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_iso27035_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return Iso27035Requirement::evidence($code);
    }
}
