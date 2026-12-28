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

use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\Iec62443Requirement;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1871 : registre IEC 62443. Sous-page de « Réglementations », aide de la page, carte du tableau
 * de bord et cadre des mesures de l'Annexe A reliées ; rien n'apparaît tant que le référentiel est
 * désactivé.
 */
final class Iec62443Feature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        $group = CraProductFeature::industryGroup();

        return [Referentials::class => [Iec62443Requirement::class => [
            'after'            => CraProduct::class,
            'tab_group'        => $group['label'],
            'tab_group_icon'   => $group['icon'],
            'card_title'       => Iec62443Requirement::getTypeName(2),
            'card_description' => __(
                'The security of your workshops and industrial systems: what the site must organise, and what its '
                    . 'systems must be able to do.',
                'grcmanager'
            ),
        ]]];
    }

    public static function pageHelp(): array
    {
        return ['iec62443requirement' => [
            'purpose'   => __(
                'Follows the IEC 62443 requirements for industrial systems (controllers, supervision, workshop '
                    . 'networks) and shows, for each theme, the security level reached compared with the level '
                    . 'you aim for.',
                'grcmanager'
            ),
            'expected'  => __(
                'Keep your copy of the standard at hand: this page only shows its numbers and short titles written '
                    . 'by the project. Choose a status for each line and save. Click a number to name an owner, set '
                    . 'a due date, attach the evidence or justify that the requirement does not apply.',
                'grcmanager'
            ),
            'reference' => 'IEC 62443-2-1:2024, IEC 62443-3-3:2013',
        ], 'iec62443zone' => [
            'purpose'   => __(
                'Divides an industrial site into zones (devices with the same security needs) and conduits (the '
                    . 'links between two zones), and shows where the security level aimed for is not reached yet.',
                'grcmanager'
            ),
            'expected'  => __(
                'Create your zones first, then the conduits between them. For each one, give the level aimed for and '
                    . 'the level reached on the seven themes, and attach its devices. The Gaps tab then lists what '
                    . 'to look at and lets you create the risk. No level changes by itself.',
                'grcmanager'
            ),
            'reference' => 'IEC 62443-3-2:2020, IEC 62443-3-3:2013',
        ]];
    }

    public static function dashboardCards(): array
    {
        return !Iec62443Requirement::canView() ? [] : ['grcmanager_iec62443_rate' => [
            'widgettype' => ['bigNumber'],
            'label'      => __('IEC 62443: implementation rate (%)', 'grcmanager'),
            'provider'   => Iec62443Requirement::class . '::dashboardCard',
        ]];
    }

    public static function controlEvidenceTitle(): string
    {
        return Iec62443Requirement::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_iec62443_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return Iec62443Requirement::evidence($code);
    }
}
