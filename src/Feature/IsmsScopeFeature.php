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
use GlpiPlugin\Grcmanager\IsmsScope;

/**
 * Issue #1863 : périmètre du SMSI (exigence 4.3). Sous-page de la rubrique « Organisation du
 * SMSI » (classe parente ContextItem), repliée avec les exigences des clauses 4 à 10 sous un
 * onglet « Exigences et périmètre » ; aide de la page ; cadre de preuve sur l'exigence 4.3.
 */
final class IsmsScopeFeature implements MenuPagesProvider, PageHelpProvider, ControlEvidenceProvider
{
    public static function menuPages(): array
    {
        return [
            ContextItem::class => [
                IsmsScope::class => [
                    'after'          => IsmsRequirement::class,
                    'tab_group'      => IsmsScope::tabGroup(),
                    'tab_group_icon' => 'ti ti-list-check',
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'ismsscope' => [
                'purpose'   => __(
                    'Describes what the ISMS covers for the active entity: the scope statement, the included '
                        . 'elements (entities, sites, business processes, applications, teams), the exclusions with '
                        . 'their reason, and the interfaces and dependencies with what stays outside.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Write the statement, list the elements, read the draft PDF, then have the scope approved by '
                        . 'management. Review it at least once a year and after each change of organisation. The '
                        . 'author of a revision cannot approve it.',
                    'grcmanager'
                ),
                'reference' => __('ISO 27001, clauses 4.3 and 7.5', 'grcmanager'),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return IsmsScope::getTypeName(1);
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_isms_scope_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return IsmsScope::clauseEvidence($code);
    }
}
