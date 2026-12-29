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
use GlpiPlugin\Grcmanager\TisaxRequirement;

/**
 * Issue #1870 : registre TISAX / VDA ISA. Sous-page de « Réglementations », aide de la page, carte du
 * tableau de bord et cadre des mesures de l'Annexe A reliées ; rien n'apparaît tant que le
 * référentiel est désactivé.
 */
final class TisaxFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                TisaxRequirement::class => [
                    'after'            => CraProduct::class,
                    'tab_group'        => CraProductFeature::industryGroup()['label'],
                    'tab_group_icon'   => CraProductFeature::industryGroup()['icon'],
                    'card_title'       => TisaxRequirement::getTypeName(2),
                    'card_description' => __(
                        'The self-assessment asked by car manufacturers and their suppliers: answer each '
                            . 'question, see the gaps and prepare the TISAX assessment.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'tisaxrequirement' => [
                'purpose'   => __(
                    'Follows the self-assessment of the VDA ISA questionnaire, on which TISAX assessments in the '
                        . 'automotive industry are based: your level for each question, the gaps to the target '
                        . 'level and the result of each module.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open the official questionnaire next to this page: it holds the full requirements. Choose your '
                        . 'level for each question and save. Click a number to name an owner, set a due date, '
                        . 'attach the evidence or justify that the question does not apply.',
                    'grcmanager'
                ),
                'reference' => __(
                    'VDA ISA questionnaire, published by the VDA and maintained by the ENX Association',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!TisaxRequirement::canView()) {
            return [];
        }

        return [
            'grcmanager_tisax_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('TISAX: questions at the target level (%)', 'grcmanager'),
                'provider'   => TisaxRequirement::class . '::dashboardCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return TisaxRequirement::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_tisax_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return TisaxRequirement::evidence($code);
    }
}
