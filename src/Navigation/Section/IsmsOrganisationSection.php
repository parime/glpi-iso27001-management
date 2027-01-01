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

namespace GlpiPlugin\Grcmanager\Navigation\Section;

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\IsmsCommunication;
use GlpiPlugin\Grcmanager\IsmsRequirement;
use GlpiPlugin\Grcmanager\IsmsScope;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\OfficialContact;
use GlpiPlugin\Grcmanager\PersonnelCompliance;
use GlpiPlugin\Grcmanager\ResponsibilityActivity;
use GlpiPlugin\Grcmanager\ResponsibilityVersion;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1038 : l'organisation du SMSI (clauses 4 à 10) : exigences, contexte, responsabilités,
 * décisions déléguées (#618, jusqu'ici sans entrée de menu), contacts officiels et obligations.
 */
final class IsmsOrganisationSection extends AbstractSection
{
    public static function parent(): string
    {
        return ContextItem::class;
    }

    public static function after(): string
    {
        return PersonnelCompliance::class;
    }

    public static function title(): string
    {
        // Issue #1531 : nom neutre quand ISO 27001 n'est pas active (ISO 9001 seule, par exemple).
        return ActiveStandards::isActive(StandardRules::ISO27001)
            ? __('ISMS organisation', 'grcmanager') : __('Management system organisation', 'grcmanager');
    }

    public static function hub(): bool
    {
        return true;
    }

    public static function description(): string
    {
        return __(
            'How the management system is organised: the requirements of clauses 4 to 10, the context, the '
                . 'responsibilities, the decisions delegated during an absence, the official contacts and the '
                . 'obligations.',
            'grcmanager'
        );
    }

    public static function todoSources(): array
    {
        return ['obligation_review', 'isms_communication'];
    }

    public static function pages(): array
    {
        return [
            // Issue #1863 : repliées avec le périmètre du SMSI sous un onglet « Exigences et périmètre »
            // (barre de 7 onglets au plus).
            IsmsRequirement::class => [
                'tab_group'      => IsmsScope::tabGroup(),
                'tab_group_icon' => 'ti ti-list-check',
            ],
            // Issue #612 : matrice des responsabilités du SMSI (article 5.3, mesure A.5.3).
            // Issue #1415 : repliée avec son approbation sous un onglet « Responsabilités » (barre de 7
            // onglets au plus).
            ResponsibilityActivity::class => [
                'tab_group'      => ResponsibilityVersion::tabGroup(),
                'tab_group_icon' => 'ti ti-users-group',
            ],
            // Issue #618 : décisions prises par un suppléant pendant l'absence du titulaire. Repliées avec
            // les responsabilités : la barre garde 7 onglets, page principale comprise, même avec le
            // centre de confiance et les alertes internes.
            Delegation::class => [
                'tab_group'      => ResponsibilityVersion::tabGroup(),
                'tab_group_icon' => 'ti ti-users-group',
            ],
            // Issue #771 : registre des contacts officiels (A.5.5, A.5.6).
            // Issue #1866 : repliés avec le plan de communication (IsmsCommunicationFeature).
            OfficialContact::class => [
                'tab_group'      => IsmsCommunication::tabGroup(),
                'tab_group_icon' => IsmsCommunication::getIcon(),
            ],
            // Exigences à respecter, elles aussi : dans l'onglet « Exigences et périmètre », à leur place dans la
            // liste (la page de confiance se place après elles).
            ComplianceObligation::class => [
                'tab_group'      => IsmsScope::tabGroup(),
                'tab_group_icon' => 'ti ti-list-check',
            ],
        ];
    }

    /** Issue #1949 : la barre d'onglets tient sur une ligne à 1280 px de large. */
    public static function tabLabels(): array
    {
        return [
            ContextItem::class            => _x('tab', 'Context', 'grcmanager'),
            IsmsCommunication::tabGroup() => _x('tab', 'Communication', 'grcmanager'),
        ];
    }

    /** Issue #2058 : norme dont le responsable est affiché en tête de la rubrique. */
    public static function standards(): array
    {
        return [StandardRules::ISO27001];
    }
}
