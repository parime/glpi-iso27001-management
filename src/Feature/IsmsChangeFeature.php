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

use GlpiPlugin\Grcmanager\IsmsChange;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Objective;

/**
 * Issue #1864 : planification des modifications du SMSI (exigence 6.3). Sous-page de la rubrique
 * « Non-conformités et amélioration » (classe parente Nonconformity), après les objectifs (6.2) ;
 * aide de la page, carte du tableau de bord et cadre de preuve de l'exigence 6.3, déclarés ici
 * plutôt que dans les listes communes.
 *
 * La rubrique « Organisation du SMSI » a déjà ses sept onglets : la planification des modifications
 * rejoint les objectifs, l'autre volet de la planification (clause 6).
 */
final class IsmsChangeFeature implements
    MenuPagesProvider,
    PageHelpProvider,
    DashboardCardsProvider,
    ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            Nonconformity::class => [
                IsmsChange::class => [
                    'after'            => Objective::class,
                    'card_title'       => IsmsChange::getTypeName(2),
                    'card_description' => __(
                        'Changes to the management system itself, planned and approved, with their impact analysis.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'ismschange' => [
                'purpose'   => __(
                    'Plans the changes to the management system itself: new site, acquisition, change of hosting '
                        . 'provider, reorganisation, new framework, departure of the CISO... For each change: why, '
                        . 'the possible consequences, how security keeps being managed during the change, the '
                        . 'resources, who is responsible and when. Technical changes stay in GLPI changes.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record the change as soon as it is known, have it approved, then tick in the "Impact analysis" '
                        . 'tab the areas it touches (scope, risks, Statement of Applicability, policies, '
                        . 'responsibilities, training, communication): each one becomes an update task. Mark the '
                        . 'change done once every task is closed or justified, then record the review after '
                        . 'implementation. The approvers are set in the configuration of GRC Manager.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clause 6.3; ISO 9001, clause 6.3', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!IsmsChange::canView()) {
            return [];
        }

        return [
            'grcmanager_isms_changes_open' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('ISMS changes in progress', 'grcmanager'),
                'provider'   => IsmsChange::class . '::openCard',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return IsmsChange::getTypeName(2);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_isms_change_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return IsmsChange::evidence($code);
    }
}
