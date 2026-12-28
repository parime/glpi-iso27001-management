<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

use GlpiPlugin\Grcmanager\Referentials;
use GlpiPlugin\Grcmanager\RegulatoryChange;

/**
 * Issue #1869 : veille réglementaire (mesure A.5.31, exigence 4.2). Sous-page de la rubrique
 * « Réglementations » ; aide de la page, carte du tableau de bord et cadre de preuve, déclarés ici
 * plutôt que dans les listes communes.
 */
final class RegulatoryWatchFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                RegulatoryChange::class => [
                    'card_title'       => RegulatoryChange::getMenuName(),
                    'card_description' => __(
                        'New and amended laws, standards and guidance: who decides whether they apply, and what '
                            . 'has to be updated.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'regulatorychange' => [
                'purpose'   => __(
                    'Keeps a record of what changes in the laws, regulations and customer requirements: new text, '
                        . 'amendment, implementing act, national transposition, guidance. The obligations '
                        . 'themselves stay in the obligations register.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record each change with its official link and a summary in your own words. The owner decides '
                        . 'whether it is applicable, with the impact or the reason. If it is, tick the actions to '
                        . 'create (obligation, policy, control, Statement of Applicability...), then close the '
                        . 'change once they are done.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clause 4.2 and control A.5.31', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!RegulatoryChange::canView()) {
            return [];
        }

        return [
            'grcmanager_regulatory_changes_to_qualify' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Regulatory changes to qualify', 'grcmanager'),
                'provider'   => RegulatoryChange::class . '::toQualifyCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return RegulatoryChange::getMenuName();
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_regulatory_change_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return RegulatoryChange::evidence($code);
    }
}
