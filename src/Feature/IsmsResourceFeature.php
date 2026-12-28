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

use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\IsmsResources;

/**
 * Issue #1865 : ressources du SMSI (exigence 7.1). Sous-page de la rubrique « Organisation du SMSI »
 * (classe parente ContextItem), repliée avec les exigences des clauses 4 à 10 sous un onglet
 * « Exigences et périmètre » (barre de 7 onglets au plus) ; aide de la page ; cadre de preuve sur
 * l'exigence 7.1.
 */
final class IsmsResourceFeature implements MenuPagesProvider, PageHelpProvider, ControlEvidenceProvider
{
    /** Onglet replié commun aux exigences du SMSI et aux écrans qui y répondent. */
    public static function tabGroup(): string
    {
        return __('Requirements and scope', 'grcmanager');
    }

    public static function menuPages(): array
    {
        $group = ['tab_group' => self::tabGroup(), 'tab_group_icon' => 'ti ti-list-check'];

        return [
            ContextItem::class => [
                // Déjà déclarée par la rubrique : elle garde sa place et rejoint l'onglet replié.
                IsmsRequirement::class => $group,
                IsmsResources::class   => ['after' => IsmsRequirement::class] + $group,
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'ismsresources' => [
                'purpose'   => __(
                    'Shows whether the means granted to the ISMS cover the work to do: the yearly budget and staff of '
                        . 'the entity, what is spent, committed and still available, and which risk treatment actions '
                        . 'have no cost or no funding yet.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Each year, enter the budget and the staff granted by management. Then give the cost, the effort '
                        . 'and the budget year of each action in the "Resources" tab of its risk, and the running '
                        . 'cost of each control in the "Resources" tab of the control. Costs recorded in a linked '
                        . 'GLPI project are read from the project. Amounts are only shown to people with the "ISMS '
                        . 'budget" right.',
                    'grcmanager'
                ),
                'reference' => __('ISO 27001, clause 7.1', 'grcmanager'),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return IsmsResources::getTypeName(1);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_isms_resource_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return IsmsResources::clauseEvidence($code);
    }
}
