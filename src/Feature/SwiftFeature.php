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
use GlpiPlugin\Grcmanager\Referentials;
use GlpiPlugin\Grcmanager\SwiftRequirement;

/**
 * Issue #1886 : registre Swift CSCF. Sous-page de « Réglementations », dans l'onglet replié « Filières et
 * produits » (7 pages avec elle, la limite), aide de la page, carte du tableau de bord et cadre des
 * mesures de l'Annexe A reliées ; rien n'apparaît tant que le référentiel est désactivé.
 */
final class SwiftFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        $group = CraProductFeature::industryGroup();

        return [Referentials::class => [SwiftRequirement::class => [
            'after'            => CraProduct::class,
            'tab_group'        => $group['label'],
            'tab_group_icon'   => $group['icon'],
            'card_title'       => SwiftRequirement::getTypeName(2),
            'card_description' => __(
                'What Swift expects from the banks and companies connected to its network, and the yearly '
                    . 'attestation to send.',
                'grcmanager'
            ),
        ]]];
    }

    public static function pageHelp(): array
    {
        return ['swiftrequirement' => [
            'purpose'   => __(
                'Follows the security requirements that Swift sets for its users (CSCF) and reminds you of the '
                    . 'attestation to send every year.',
                'grcmanager'
            ),
            'expected'  => __(
                'Open your copy of the CSCF from the Swift website: this page only shows its identifiers. Check '
                    . 'which requirements are mandatory or advisory, then confirm it. Mark the requirements that your '
                    . 'architecture type leaves out as not applicable and say why, then choose a status for the '
                    . 'others. Once the attestation is sent on the Swift portal, note its date here.',
                'grcmanager'
            ),
            'reference' => 'Swift, Customer Security Controls Framework v2026',
        ]];
    }

    public static function dashboardCards(): array
    {
        return SwiftRequirement::canView() ? ['grcmanager_swift_rate' => [
            'widgettype' => ['bigNumber'],
            'label'      => __('Swift CSCF: implementation rate (%)', 'grcmanager'),
            'provider'   => SwiftRequirement::class . '::dashboardCard',
        ]] : [];
    }

    public static function controlEvidenceTitle(): string
    {
        return SwiftRequirement::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_swift_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return SwiftRequirement::evidence($code);
    }
}
