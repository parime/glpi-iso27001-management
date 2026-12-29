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

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AccountHygiene;
use GlpiPlugin\Grcmanager\AdSecurityAudit;
use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\MfaCoverage;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\PeriodicReview;
use GlpiPlugin\Grcmanager\PrivilegedVault;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\ShareAccess;

/**
 * Issue #1038 : qui a accès à quoi (revues des accès, hygiène des comptes, MFA, partages). Le
 * personnel et la sensibilisation sont dans PeopleSection ; la crise et la continuité dans Assistance
 * (CrisisContinuitySection, lot 4, #1041). Issue #1047 : l'audit de l'Active Directory et d'Entra ID
 * (comptes à privilèges, chemins d'attaque) quitte Parc > Sécurité du parc pour cette rubrique.
 */
final class AccessReviewSection extends AbstractSection
{
    public static function parent(): string
    {
        return AccessReview::class;
    }

    public static function after(): string
    {
        return ProcessingActivity::class;
    }

    public static function title(): string
    {
        return __('Access and accounts', 'grcmanager');
    }

    public static function hub(): bool
    {
        return true;
    }

    public static function description(): string
    {
        return __(
            'Who has access to what: access reviews, periodic reviews, account hygiene, multi-factor '
                . 'authentication, file share permissions and the Active Directory audit.',
            'grcmanager'
        );
    }

    public static function todoSources(): array
    {
        return ['access_review', 'periodic_review'];
    }

    /**
     * Onglet replié « Comptes » (hygiène et activité des comptes), voir Menu::foldTabGroups().
     *
     * @return array{label: string, icon: string}
     */
    public static function accountsTabGroup(): array
    {
        return ['label' => __('Accounts', 'grcmanager'), 'icon' => 'ti ti-users'];
    }

    public static function pages(): array
    {
        return [
            PeriodicReview::class,
            // Issue #1823 : onglet replié « Comptes » avec l'activité d'un compte : 7 onglets au plus.
            AccountHygiene::class => [
                'tab_group'      => self::accountsTabGroup()['label'],
                'tab_group_icon' => self::accountsTabGroup()['icon'],
            ],
            // Issue #852 : couverture de l'authentification multifacteur par compte (A.8.5).
            MfaCoverage::class,
            // Issue #846 : droits d'accès aux partages de fichiers Windows (A.5.15, A.5.18, A.8.3).
            ShareAccess::class,
            // Issue #835, rangé ici par #1047 : audit de sécurité de l'Active Directory et d'Entra ID
            // (rapports PingCastle, chemins d'attaque), qui porte sur les comptes et leurs droits.
            AdSecurityAudit::class => ['from' => AssetSecurity::class],
        ];
    }

    /** Issue #1949 : la barre d'onglets tient sur une ligne à 1280 px de large. */
    public static function tabLabels(): array
    {
        return [
            AccessReview::class    => _x('tab', 'Access reviews', 'grcmanager'),
            MfaCoverage::class     => 'MFA',
            PrivilegedVault::class => _x('tab', 'Privileged accounts', 'grcmanager'),
            PeriodicReview::class  => _x('tab', 'Periodic reviews', 'grcmanager'),
            ShareAccess::class     => _x('tab', 'File shares', 'grcmanager'),
            AdSecurityAudit::class => 'Active Directory',
        ];
    }
}
