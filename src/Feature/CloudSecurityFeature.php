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

use CommonDBTM;
use Computer;
use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\CloudSecurity;
use GlpiPlugin\Grcmanager\ConfigurationCompliance;
use GlpiPlugin\Grcmanager\IsmsWording;
use GlpiPlugin\Grcmanager\Navigation\Section\AssetSecuritySection;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;

/**
 * Issue #857 : sécurité du cloud public (Prowler, ScoutSuite). Sous-page de Parc > Sécurité du parc,
 * groupe Durcissement, après la conformité de configuration des machines ; aide de la page ; KRI des
 * constats critiques ou élevés ouverts ; preuve des mesures A.5.23 et A.8.9 ; source de l'onglet
 * Sécurité 360° d'un ordinateur dont le nom est celui d'une ressource cloud signalée.
 */
final class CloudSecurityFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    RiskIndicatorSourcesProvider,
    ControlEvidenceProvider,
    AssetSecuritySourcesProvider
{
    public static function menuPages(): array
    {
        $group = AssetSecuritySection::groups()['configuration'];

        return [
            AssetSecurity::class => [
                CloudSecurity::class => [
                    'after'          => ConfigurationCompliance::class,
                    'tab_group'      => $group['label'],
                    'tab_group_icon' => $group['icon'],
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'cloudsecurity' => [
                'purpose'   => IsmsWording::pick(
                    __(
                        'Brings the results of the cloud configuration scanners Prowler and ScoutSuite into the ISMS: '
                            . 'findings by cloud account and by service, with their severity and their CIS and ISO/IEC '
                            . '27001 references, followed from one report to the next (new, still present, fixed).',
                        'grcmanager'
                    ),
                    __(
                        'Brings the results of the cloud configuration scanners Prowler and ScoutSuite into the '
                            . 'management system: findings by cloud account and by service, with their severity and '
                            . 'their CIS and ISO/IEC 27001 references, followed from one report to the next (new, '
                            . 'still present, fixed).',
                        'grcmanager'
                    )
                ),
                'expected'  => __(
                    'Run Prowler or ScoutSuite on your accounts yourself, import the report after each run, link '
                        . 'each account to its supplier, then handle the critical and high findings first. A '
                        . 'non-conformity or a treatment action is proposed on click only. The plugin never '
                        . 'connects to your cloud accounts and changes nothing there.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.5.23 and A.8.9', 'grcmanager'),
            ],
        ];
    }

    public static function riskIndicatorSources(): array
    {
        return [
            'cloud_open_high_findings' => [
                'label'     => __('Open critical or high cloud findings', 'grcmanager'),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => [],
                'global'    => false,
                'compute'   => [CloudSecurity::class, 'openHighFindings'],
                'after'     => 'scanner_open_high_findings',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Public cloud security', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_cloud_security_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return CloudSecurity::evidence($code);
    }

    public static function assetSecuritySources(): array
    {
        return [
            'cloud_findings' => [
                'label'     => __('Cloud configuration findings', 'grcmanager'),
                'icon'      => 'ti ti-cloud-lock',
                'itemtypes' => [Computer::class],
                'weight'    => 1,
                'compute'   => [self::class, 'cloudFindings'],
                'after'     => 'scanner_findings',
            ],
        ];
    }

    /**
     * Constats cloud ouverts dont la ressource porte le nom de l'ordinateur ; absente sinon.
     *
     * @return array<string, mixed>|null
     */
    public static function cloudFindings(CommonDBTM $item): ?array
    {
        return $item instanceof Computer && !$item->isNewItem() ? CloudSecurity::computerSource($item) : null;
    }
}
