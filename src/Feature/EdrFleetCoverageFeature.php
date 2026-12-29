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

use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\EdrFleetCoverage;
use GlpiPlugin\Grcmanager\LogCoverage;
use GlpiPlugin\Grcmanager\Navigation\Section\AssetSecuritySection;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;

/**
 * Issue #850 : couverture EDR du parc, quel que soit l'éditeur. Page de « Parc > Sécurité du parc »
 * (groupe supervision), aide de la page, carte du tableau de bord et source de KRI, déclarées ici
 * plutôt que dans les listes communes (voir FeatureRegistry).
 */
final class EdrFleetCoverageFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    RiskIndicatorSourcesProvider
{
    public static function menuPages(): array
    {
        $group = AssetSecuritySection::groups()['monitoring'];

        return [
            AssetSecurity::class => [
                EdrFleetCoverage::class => [
                    'after'          => LogCoverage::class,
                    'tab_group'      => $group['label'],
                    'tab_group_icon' => $group['icon'],
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'edrcoverage' => [
                'purpose'   => __(
                    'Shows which computers are protected by an active EDR agent, whatever the vendor: SentinelOne, '
                        . 'Sophos Central, ESET PROTECT, CrowdStrike Falcon, Trend Vision One and Microsoft Defender '
                        . 'for Endpoint, as read by their read-only connectors. Lists the computers without an '
                        . 'agent and those whose agent is no longer active.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Set up at least one EDR connector in the plugin configuration (Connectors tab) and start a '
                        . 'reading. Then deploy the agent on the computers without one and check those whose agent '
                        . 'is inactive. Nothing is ever sent to the vendors. Record the result as an effectiveness '
                        . 'test of the control to keep the evidence.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.8.7 and A.8.16', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return [
            // Après les actifs critiques sans journalisation : la surveillance des postes (A.8.16) suit.
            'grcmanager_edr_fleet_coverage' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('EDR coverage of the fleet (%)', 'grcmanager'),
                'provider'   => EdrFleetCoverage::class . '::dashboardCard',
                'after'      => 'grcmanager_log_critical_without_logs',
            ],
        ];
    }

    public static function riskIndicatorSources(): array
    {
        return [
            // Ordinateurs protégés par un agent EDR actif, toutes sources confondues.
            'edr_fleet_coverage' => [
                'label'     => __('EDR coverage of the fleet (%)', 'grcmanager'),
                'unit'      => '%',
                'direction' => KriRules::LOWER_IS_WORSE,
                'rights'    => ['computer' => READ],
                'global'    => false,
                'compute'   => [EdrFleetCoverage::class, 'rate'],
                'after'     => 'endpoint_critical_vulnerabilities',
            ],
        ];
    }
}
