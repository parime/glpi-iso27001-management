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

use GlpiPlugin\Grcmanager\CmmcRegister;
use GlpiPlugin\Grcmanager\CraProduct;
use GlpiPlugin\Grcmanager\Nist80053Register;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #1885 : registres du NIST SP 800-53 et du CMMC. Sous-pages de « Réglementations », dans l'onglet
 * replié « Filières et produits » (la barre et le groupe gardent 7 onglets au plus), aide de page et
 * cartes du tableau de bord ; rien n'apparaît tant que leur référentiel est désactivé.
 */
final class UsFederalFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        $group = CraProductFeature::industryGroup();

        return [
            Referentials::class => [
                Nist80053Register::class => [
                    'after'            => CraProduct::class,
                    'tab_group'        => $group['label'],
                    'tab_group_icon'   => $group['icon'],
                    'card_title'       => Nist80053Register::getTypeName(2),
                    'card_description' => __(
                        'The security controls expected by US federal agencies, for the impact baseline you chose.',
                        'grcmanager'
                    ),
                ],
                CmmcRegister::class => [
                    'after'            => Nist80053Register::class,
                    'tab_group'        => $group['label'],
                    'tab_group_icon'   => $group['icon'],
                    'card_title'       => CmmcRegister::getTypeName(2),
                    'card_description' => __(
                        'What the US Department of Defense expects from its contractors and their subcontractors.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'nist80053register' => [
                'purpose'   => __(
                    'Follows the security controls of NIST SP 800-53, asked by US federal agencies. The baseline '
                        . '(LOW, MODERATE or HIGH), chosen in the configuration of the plugin, decides which controls '
                        . 'apply to you. Their text comes from the official file imported by an administrator.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open a family on the left, choose a status for each control and save. Click Assess to write how '
                        . 'the control is met, or why it does not apply, and to attach the evidence. The export gives '
                        . 'the list with its justifications.',
                    'grcmanager'
                ),
                'reference' => __(
                    'NIST SP 800-53 Rev. 5, release 5.2.0; baselines of NIST SP 800-53B',
                    'grcmanager'
                ),
            ],
            'cmmcregister'      => [
                'purpose'   => __(
                    'Prepares the self-assessment of the CMMC, the cybersecurity programme of the US Department of '
                        . 'Defense for its contractors and subcontractors. Level 1 protects contract information, '
                        . 'level 2 protects controlled unclassified information (CUI).',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open a family on the left, choose a status for each requirement and save, then attach the '
                        . 'evidence with Assess. At level 2 the score is computed from your answers. It is only a '
                        . 'help: a person concludes, and nothing is sent to the US administration.',
                    'grcmanager'
                ),
                'reference' => __(
                    '32 CFR part 170 (levels, scoring, action plans); 48 CFR 52.204-21; NIST SP 800-171 Rev. 2',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        $cards = [];
        if (Nist80053Register::canView()) {
            $cards['grcmanager_nist80053_rate'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('NIST SP 800-53: compliance rate (%)', 'grcmanager'),
                'provider'   => Nist80053Register::class . '::rateCard',
            ];
        }
        if (CmmcRegister::canView()) {
            $cards['grcmanager_cmmc_rate'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('CMMC: requirements in place (%)', 'grcmanager'),
                'provider'   => CmmcRegister::class . '::rateCard',
            ];
        }

        return $cards;
    }
}
