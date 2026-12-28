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

use GlpiPlugin\Grcmanager\Iso27036Register;
use GlpiPlugin\Grcmanager\Iso27036Requirement;
use GlpiPlugin\Grcmanager\SupplierRisk;

/**
 * Issue #1876 : registre ISO/IEC 27036. Sous-page de « Gestion > Sécurité des fournisseurs », aide de
 * page, carte du tableau de bord et cadre des mesures de l'Annexe A (A.5.19 à A.5.23 et voisines).
 */
final class Iso27036Feature implements
    ControlEvidenceProvider,
    DashboardCardsProvider,
    MenuPagesProvider,
    PageHelpProvider
{
    public static function menuPages(): array
    {
        return [SupplierRisk::class => [Iso27036Requirement::class => [
            'card_title'       => 'ISO/IEC 27036',
            'card_description' => __(
                'Take stock of how you manage supplier security, from the choice to the end of the relationship.',
                'grcmanager'
            ),
        ]]];
    }

    public static function pageHelp(): array
    {
        return ['iso27036requirement' => [
            'purpose'   => __(
                'Shows how well you manage the security of your supplier relationships: your overall way of working, '
                    . 'then the steps of each relationship, from preparing it to ending it.',
                'grcmanager'
            ),
            'expected'  => __(
                'Open each point to give its status, an owner and the evidence; justify a point that does not apply. '
                    . 'Then open a supplier in the table to assess its steps: what GRC already knows is shown beside '
                    . 'each one. No status changes by itself.',
                'grcmanager'
            ),
            'reference' => __(
                'ISO/IEC 27036-2:2022, clause numbers only; ISO/IEC 27001, controls A.5.19 to A.5.23',
                'grcmanager'
            ),
        ]];
    }

    public static function dashboardCards(): array
    {
        return Iso27036Requirement::canView() ? [
            'grcmanager_iso27036_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('ISO/IEC 27036: implementation rate (%)', 'grcmanager'),
                'provider'   => Iso27036Register::class . '::dashboardCard',
            ],
        ] : [];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Supplier relationships (ISO/IEC 27036)', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_iso27036_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return Iso27036Register::evidence($code);
    }
}
