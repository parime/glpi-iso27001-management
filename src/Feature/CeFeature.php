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

use GlpiPlugin\Grcmanager\CeRequirement;
use GlpiPlugin\Grcmanager\Navigation\Section\RegulationSection;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1884 : registre Cyber Essentials. Sous-page de « Réglementations », aide de la page, carte du
 * tableau de bord et cadre des mesures de l'Annexe A reliées ; rien n'apparaît tant que le référentiel
 * est désactivé.
 */
final class CeFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [Referentials::class => [CeRequirement::class => [
            'after'            => RegulationSection::DL125,
            // Registres nationaux repliés sous un même onglet (7 onglets au plus).
            'tab_group'        => __('National implementation', 'grcmanager'),
            'tab_group_icon'   => 'ti ti-flag',
            'card_title'       => CeRequirement::getTypeName(2),
            'card_description' => __(
                'The five basic technical protections expected in the United Kingdom, with the figures GLPI '
                    . 'already has to help you answer.',
                'grcmanager'
            ),
        ]]];
    }

    public static function pageHelp(): array
    {
        return ['cerequirement' => [
            'purpose'   => __(
                'Follows the Cyber Essentials requirements of the British NCSC: firewalls, secure configuration, '
                    . 'security updates, accounts and malware protection. Some British public contracts ask for '
                    . 'this certification.',
                'grcmanager'
            ),
            'expected'  => __(
                'Choose a status for each line and save. Click a code to see the figures already known in GLPI, '
                    . 'name an owner, attach the evidence or justify that the requirement does not apply. The '
                    . 'figures never change a status: you decide. Cloud services and user devices cannot be left '
                    . 'out of the scope.',
                'grcmanager'
            ),
            'reference' => __('NCSC, Cyber Essentials: Requirements for IT Infrastructure v3.3', 'grcmanager'),
        ]];
    }

    public static function dashboardCards(): array
    {
        return CeRequirement::canView() ? ['grcmanager_ce_rate' => [
            'widgettype' => ['bigNumber'],
            'label'      => __('Cyber Essentials: implementation rate (%)', 'grcmanager'),
            'provider'   => CeRequirement::class . '::dashboardCard',
        ]] : [];
    }

    public static function controlEvidenceTitle(): string
    {
        return CeRequirement::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_ce_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return CeRequirement::evidence($code);
    }
}
