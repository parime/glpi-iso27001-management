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
use GlpiPlugin\Grcmanager\DiskEncryption;
use GlpiPlugin\Grcmanager\EndpointCompliance;
use GlpiPlugin\Grcmanager\Navigation\Section\AssetSecuritySection;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules;

/**
 * Issue #839 : conformité des postes lue dans Microsoft Intune et Defender for Endpoint (lecture
 * seule). Onglet de la rubrique Parc > Sécurité du parc (groupe Durcissement, après le chiffrement
 * des disques), aide de la page, trois sources de KRI, carte du tableau de bord, preuve des mesures
 * A.8.1, A.8.7, A.8.8 et A.8.24, et source de la vue sécurité 360° des ordinateurs (#837), déclarés
 * ici plutôt que dans les listes communes (voir FeatureRegistry).
 */
final class EndpointComplianceFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    RiskIndicatorSourcesProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider,
    AssetSecuritySourcesProvider
{
    public static function menuPages(): array
    {
        $group = AssetSecuritySection::groups()['configuration'];

        return [
            AssetSecurity::class => [
                EndpointCompliance::class => [
                    'after'          => DiskEncryption::class,
                    'tab_group'      => $group['label'],
                    'tab_group_icon' => $group['icon'],
                    // Module actif dès que la lecture d'Intune ou de Defender est activée.
                    'active'         => EndpointCompliance::isEnabled(),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'endpoint_compliance' => [
                'purpose'   => __(
                    'Reads, in read only, the workstations managed by Microsoft Intune (compliance with your '
                        . 'policies, disk encryption, last synchronisation) and the machines of Microsoft Defender '
                        . 'for Endpoint (sensor state, exposure level, vulnerabilities). Each device is matched with '
                        . 'a GLPI computer by its serial number or its name; the GLPI computers that Intune or '
                        . 'Defender do not know are listed as not managed.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Enable the reading in the configuration (Connectors tab, Microsoft Entra ID block), read now, '
                        . 'then bring the non-compliant or unencrypted workstations back into line, enrol the '
                        . 'unmanaged computers and fix the critical vulnerabilities. Nothing is started or changed '
                        . 'in Intune or Defender.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.8.1, A.8.7, A.8.8 and A.8.24', 'grcmanager'),
            ],
        ];
    }

    public static function riskIndicatorSources(): array
    {
        return [
            'endpoint_non_compliant' => [
                'label'     => __('Workstations not compliant (Intune)', 'grcmanager'),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => ['computer' => READ],
                'global'    => false,
                'compute'   => [EndpointCompliance::class, 'nonCompliant'],
                'after'     => 'virtualization_critical_no_ha',
            ],
            'endpoint_unencrypted' => [
                'label'     => __('Workstations not encrypted (Intune)', 'grcmanager'),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => ['computer' => READ],
                'global'    => false,
                'compute'   => [EndpointCompliance::class, 'unencrypted'],
                'after'     => 'endpoint_non_compliant',
            ],
            'endpoint_critical_vulnerabilities' => [
                'label'     => __('Workstations with a critical vulnerability (Defender for Endpoint)', 'grcmanager'),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => ['computer' => READ],
                'global'    => false,
                'compute'   => [EndpointCompliance::class, 'criticalVulnerabilities'],
                'after'     => 'endpoint_unencrypted',
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        return [
            'grcmanager_endpoint_non_compliant' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Workstations not compliant or not encrypted (Intune)', 'grcmanager'),
                'provider'   => EndpointCompliance::class . '::nonCompliantCard',
                'after'      => 'grcmanager_config_high_failures',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Workstation compliance (Intune, Defender for Endpoint)', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_endpoint_compliance_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return EndpointCompliance::evidence($code);
    }

    public static function assetSecuritySources(): array
    {
        return [
            'endpoint_compliance' => [
                'label'     => __('Workstation compliance', 'grcmanager'),
                'icon'      => 'ti ti-device-laptop',
                'itemtypes' => [Computer::class],
                'weight'    => 2,
                'compute'   => [self::class, 'assetSource'],
                'after'     => 'virtualization',
            ],
        ];
    }

    /**
     * Appareils Intune et Defender rapprochés de l'ordinateur : le plus mauvais état l'emporte.
     * null si aucun appareil lu ne correspond à l'ordinateur.
     *
     * @return array<string, mixed>|null
     */
    public static function assetSource(CommonDBTM $item): ?array
    {
        if (!EndpointCompliance::isEnabled() || !EndpointCompliance::canView()) {
            return null;
        }
        $devices = EndpointCompliance::devicesOf($item);
        if ($devices === []) {
            return null;
        }
        $infos = EndpointCompliance::complianceInfos();
        $statuses = [];
        $facts = [];
        foreach ($devices as $device) {
            $statuses[] = $device['status'];
            if ($device['source'] === Settings::SOURCE_INTUNE) {
                $facts[] = sprintf(
                    __('Intune: %1$s, encryption %2$s', 'grcmanager'),
                    $infos[$device['compliance']]['label'] ?? $device['compliance'],
                    match ($device['encrypted']) {
                        true    => __('on', 'grcmanager'),
                        false   => __('off', 'grcmanager'),
                        default => __('unknown', 'grcmanager'),
                    }
                );
            } else {
                $facts[] = sprintf(
                    __('Defender: exposure %1$s, %2$d vulnerability(ies) including %3$d critical', 'grcmanager'),
                    $device['exposure'] !== '' ? $device['exposure'] : '-',
                    $device['vuln_total'],
                    $device['vuln_critical']
                );
            }
        }
        $status = match (true) {
            in_array(Rules::STATUS_CRITICAL, $statuses, true) => Security360Rules::STATUS_CRITICAL,
            in_array(Rules::STATUS_WARNING, $statuses, true)  => Security360Rules::STATUS_WARNING,
            default                                           => Security360Rules::STATUS_OK,
        };

        return [
            'status'  => $status,
            'summary' => sprintf(
                __('%d device(s) read in Intune or Defender for Endpoint.', 'grcmanager'),
                count($devices)
            ),
            'facts'   => array_slice($facts, 0, 6),
            'url'     => EndpointCompliance::getSearchURL(),
        ];
    }
}
