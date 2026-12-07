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
use GlpiPlugin\Grcmanager\ExternalAttackSurface;
use GlpiPlugin\Grcmanager\MailDomainSecurity;
use GlpiPlugin\Grcmanager\Navigation\Section\AssetSecuritySection;

/**
 * Issue #856 : surface d'attaque externe passive. Écran dans Parc > Sécurité du parc, groupe
 * « Sauvegardes et réseau », après la sécurité de la messagerie et des domaines ; aide de la page
 * et preuve des mesures A.5.9, A.8.20 et A.8.22, déclarées ici plutôt que dans les listes communes.
 */
final class ExternalAttackSurfaceFeature implements MenuPagesProvider, PageHelpProvider, ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        $group = AssetSecuritySection::groups()['network'];

        return [
            AssetSecurity::class => [
                ExternalAttackSurface::class => [
                    'after'          => MailDomainSecurity::class,
                    'tab_group'      => $group['label'],
                    'tab_group_icon' => $group['icon'],
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'attacksurface' => [
                'purpose'   => __(
                    'Shows what your organisation publishes on the Internet, including what the team may have '
                        . 'forgotten: the subdomains found in the public certificate transparency logs and the '
                        . 'exposed services of an export already made with Shodan or Censys. Each name is compared '
                        . 'with the GLPI inventory (computers, network devices, applications, domain records, '
                        . 'certificates), the network flows published on the Internet, the Traefik routes of the '
                        . 'Docker inventory and the Uptime Kuma monitors. A name unknown to the inventory is '
                        . 'reported.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Have an administrator enable the search and the watched domains (Configuration, Connectors '
                        . 'tab), click "Search now", then handle the names unknown to the inventory: declare the '
                        . 'application, declare its publication in the network flows, or mark the name as reviewed. '
                        . 'Nothing is launched and nothing is changed automatically; Shodan and Censys are never '
                        . 'queried.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.5.9, A.8.20 and A.8.22', 'grcmanager'),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('External attack surface', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_attack_surface_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return ExternalAttackSurface::evidence($code);
    }
}
