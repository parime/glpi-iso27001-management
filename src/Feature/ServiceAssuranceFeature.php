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

use GlpiPlugin\Grcmanager\ServiceAssurance;
use GlpiPlugin\Grcmanager\ServiceAssuranceReport;

/**
 * Issue #1900 : disponibilité et capacité des services. Cartes du tableau de bord, preuves des mesures
 * A.8.6 et A.8.14 et aide de l'onglet (voir FeatureRegistry). L'écran est un onglet de la fiche
 * Application : aucune entrée de menu.
 */
final class ServiceAssuranceFeature implements DashboardCardsProvider, ControlEvidenceProvider, PageHelpProvider
{
    public static function dashboardCards(): array
    {
        if (!ServiceAssurance::isFrameworkEnabled()) {
            return [];
        }

        return [
            'grcmanager_services_off_target' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Services below their availability target', 'grcmanager'),
                'provider'   => ServiceAssuranceReport::class . '::offTargetCard',
            ],
            'grcmanager_service_capacity' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Service resources close to saturation', 'grcmanager'),
                'provider'   => ServiceAssuranceReport::class . '::capacityCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Availability and capacity of the services', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_service_assurance_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return ServiceAssuranceReport::evidence($code);
    }

    public static function pageHelp(): array
    {
        return [
            'serviceassurance' => [
                'purpose'   => __(
                    'Follows one service, that is this appliance: its availability target, its outages, the '
                        . 'availability of each month and the resources it needs to keep working.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Set the target and the service hours once. Record the outages, planned or not, and confirm each '
                        . 'finished month: a month that nobody confirmed stays unknown. For the capacity, list the '
                        . 'resources, enter their use regularly, plan an action before saturation and review the plan.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 20000-1, clauses 8.4.3 and 8.7.1', 'grcmanager'),
            ],
        ];
    }
}
