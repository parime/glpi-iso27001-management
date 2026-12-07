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
use GlpiPlugin\Grcmanager\Navigation\Section\AssetSecuritySection;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;
use GlpiPlugin\Grcmanager\UptimeKumaMonitoring;
use GlpiPlugin\Grcmanager\Virtualization;

/**
 * Issue #840 : virtualisation lue dans Proxmox VE et vCenter (lecture seule). Onglet de la rubrique
 * Parc > Sécurité du parc (groupe Supervision), aide de la page, trois sources de KRI, preuve des
 * mesures A.5.9 et A.8.14 et source de la vue sécurité 360° des ordinateurs (#837), déclarés ici
 * plutôt que dans les listes communes (voir FeatureRegistry).
 */
final class VirtualizationFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    RiskIndicatorSourcesProvider,
    ControlEvidenceProvider,
    AssetSecuritySourcesProvider
{
    public static function menuPages(): array
    {
        $group = AssetSecuritySection::groups()['monitoring'];

        return [
            AssetSecurity::class => [
                Virtualization::class => [
                    'after'          => UptimeKumaMonitoring::class,
                    'tab_group'      => $group['label'],
                    'tab_group_icon' => $group['icon'],
                    // Module actif dès qu'un hyperviseur est configuré.
                    'active'         => Virtualization::isEnabled(),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'virtualization' => [
                'purpose'   => __(
                    'Reads your Proxmox VE and vCenter servers, in read only: hosts, clusters and virtual machines '
                        . '(VMs) with their state and guest system. Each VM is matched with a GLPI computer, the VMs '
                        . 'missing from GLPI are listed, the old snapshots are reported, and the critical VMs '
                        . 'without high availability or all running on the same host are shown. The native ESX '
                        . 'inventory of GLPI is not replaced.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Set up the connections in the configuration (Connectors tab), read now, then declare the '
                        . 'missing VMs in GLPI, delete or justify the old snapshots, and spread the critical VMs '
                        . 'over several hosts with high availability. Nothing is started or changed in the '
                        . 'hypervisors.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.5.9 and A.8.14', 'grcmanager'),
            ],
        ];
    }

    public static function riskIndicatorSources(): array
    {
        return [
            'virtualization_missing' => [
                'label'     => __('VMs missing from the GLPI inventory (virtualization)', 'grcmanager'),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => ['computer' => READ],
                'global'    => false,
                'compute'   => [Virtualization::class, 'missingVms'],
                'after'     => 'uptimekuma_exposed_without_monitor',
            ],
            'virtualization_old_snapshots' => [
                'label'     => __('VMs with an old snapshot (virtualization)', 'grcmanager'),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => ['computer' => READ],
                'global'    => false,
                'compute'   => [Virtualization::class, 'oldSnapshots'],
                'after'     => 'virtualization_missing',
            ],
            'virtualization_critical_no_ha' => [
                'label'     => __('Critical VMs without high availability (virtualization)', 'grcmanager'),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => ['computer' => READ],
                'global'    => false,
                'compute'   => [Virtualization::class, 'criticalWithoutHa'],
                'after'     => 'virtualization_old_snapshots',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Virtualization (Proxmox VE, vCenter)', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_virtualization_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return Virtualization::evidence($code);
    }

    public static function assetSecuritySources(): array
    {
        return [
            'virtualization' => [
                'label'     => __('Virtualization', 'grcmanager'),
                'icon'      => 'ti ti-server-2',
                'itemtypes' => [Computer::class],
                'weight'    => 1,
                'compute'   => [self::class, 'assetSource'],
                'after'     => 'uptime_kuma',
            ],
        ];
    }

    /**
     * VM rapprochées de l'ordinateur : critique sans haute disponibilité (critique), instantané
     * ancien (attention), sinon en ordre. null si l'ordinateur n'est pas une VM lue.
     *
     * @return array<string, mixed>|null
     */
    public static function assetSource(CommonDBTM $item): ?array
    {
        if (!Virtualization::isEnabled() || !Virtualization::canView()) {
            return null;
        }
        $vms = Virtualization::vmsOf($item);
        if ($vms === []) {
            return null;
        }
        $noHa = 0;
        $old = 0;
        $facts = [];
        foreach ($vms as $vm) {
            $noHa += $vm['critical'] && $vm['ha'] !== Rules::HA_PROTECTED ? 1 : 0;
            $old += $vm['snapshot_old'] ? 1 : 0;
            $facts[] = sprintf(__('%1$s: VM on host %2$s', 'grcmanager'), (string) $vm['name'], (string) $vm['host']);
        }
        $status = match (true) {
            $noHa > 0 => Security360Rules::STATUS_CRITICAL,
            $old > 0  => Security360Rules::STATUS_WARNING,
            default   => Security360Rules::STATUS_OK,
        };

        return [
            'status'  => $status,
            'summary' => sprintf(
                __('%1$d VM(s), %2$d critical without high availability, %3$d with an old snapshot.', 'grcmanager'),
                count($vms),
                $noHa,
                $old
            ),
            'facts'   => array_slice($facts, 0, 6),
            'url'     => Virtualization::getSearchURL(),
        ];
    }
}
