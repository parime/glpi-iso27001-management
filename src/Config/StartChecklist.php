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

namespace GlpiPlugin\Grcmanager\Config;

use Config;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\IsmsRoles;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\SoaScopingRules;
use GlpiPlugin\Grcmanager\Services\Incident\SentinelOneConfig;
use GlpiPlugin\Grcmanager\Services\Lifecycle\EndOfLifeStore;
use GlpiPlugin\Grcmanager\Services\Monitoring\UptimeKumaConfig;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixDefaults;
use GlpiPlugin\Grcmanager\Services\Risk\RiskScale;
use GlpiPlugin\Grcmanager\Services\Setup\StartChecklistRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\SoaScoping;
use Profile;
use Toolbox;

/**
 * Issue #1046 : liste de démarrage de l'administrateur, en tête de l'onglet Général. Chaque étape
 * est lue dans l'existant (réglages, droits, dernières lectures des connecteurs, cadrage de la
 * SoA), sans rien modifier ; le calcul de l'avancement est dans StartChecklistRules.
 *
 * Chaque étape mène à son onglet de configuration. Le cadrage de la SoA est un écran d'usage :
 * l'étape donne son chemin complet dans le menu et un bouton direct (23/11, demande du mainteneur :
 * une étape d'installation sans bouton laissait l'utilisateur chercher l'écran).
 */
final class StartChecklist
{
    /**
     * @return array{
     *     steps: list<array{
     *         key: string, done: bool, label: string, icon: string, url: string, link: string, menu: string
     *     }>,
     *     done: int, total: int, percent: int, complete: bool
     * }
     */
    public static function build(): array
    {
        // Issues #1531 et #1568 : étapes adaptées aux normes actives (pas de SoA sans ISO 27001...).
        $summary = StartChecklistRules::summarize(
            self::state(),
            StartChecklistRules::skippedSteps(ActiveStandards::isActive(StandardRules::ISO27001))
        );
        $texts = self::texts();
        $steps = [];
        foreach ($summary['steps'] as $step) {
            $steps[] = $step + $texts[$step['key']];
        }
        $summary['steps'] = $steps;

        return $summary;
    }

    /**
     * État de chaque étape, lu dans l'existant.
     *
     * @return array<string, bool>
     */
    public static function state(): array
    {
        return [
            'standards'   => ActiveStandards::isConfirmed(),
            'frameworks'  => self::frameworksChosen(),
            'risk_matrix' => self::riskMatrixValidated(),
            'profiles'    => self::profileRightsGiven(),
            'ciso_group'  => AuditTeam::getCisoGroupId() > 0,
            'roles'       => StartChecklistRules::areRolesAssigned(self::roleGroups()),
            'connector'   => self::connectorTested(),
            'soa_scope'   => StartChecklistRules::isSoaScoped(
                SoaScoping::answers(SoaScoping::entity()),
                array_keys(SoaScopingRules::QUESTIONS)
            ),
        ];
    }

    /**
     * Groupe de chaque rôle proposé selon les normes actives (issue #1565).
     *
     * @return array<string, int>
     */
    private static function roleGroups(): array
    {
        $groups = [];
        // Issue #1567, lot 4 : le groupe RSSI, proposé sans ISO 27001 sous un nom neutre, reste facultatif
        // dans la liste de démarrage (étape « Choisir le groupe RSSI » sautée sans la norme).
        $iso27001 = ActiveStandards::isActive(StandardRules::ISO27001);
        foreach (array_keys(IsmsRoles::getRoles()) as $role) {
            if ($role === IsmsRoles::ROLE_CISO && !$iso27001) {
                continue;
            }
            $groups[$role] = IsmsRoles::groupId($role);
        }

        return $groups;
    }

    /** Le choix des référentiels a été enregistré au moins une fois. */
    private static function frameworksChosen(): bool
    {
        $values = Config::getConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [FrameworkConfig::KNOWN_KEY]);

        return trim((string) ($values[FrameworkConfig::KNOWN_KEY] ?? '')) !== '' && FrameworkConfig::enabled() !== [];
    }

    private static function riskMatrixValidated(): bool
    {
        return StartChecklistRules::isMatrixValidated(
            RiskMatrixConfig::validatedAt(),
            RiskMatrixConfig::load(),
            RiskScale::normalizeMatrix(RiskMatrixDefaults::forSize(RiskScale::DEFAULT_SIZE), RiskScale::DEFAULT_SIZE),
            RiskMatrixConfig::size(),
            RiskScale::DEFAULT_SIZE,
            RiskMatrixConfig::labels()
        );
    }

    /**
     * Le droit du plugin est donné à au moins un profil autre que Super-Admin (qui le reçoit à
     * l'installation).
     */
    private static function profileRightsGiven(): bool
    {
        global $DB;

        $superAdmins = [];
        $profiles = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => Profile::getTable(),
            'WHERE'  => ['name' => 'Super-Admin'],
        ]);
        foreach ($profiles as $row) {
            $superAdmins[] = (int) $row['id'];
        }
        $where = ['name' => Installer::RIGHT_NAME, 'rights' => ['>', 0]];
        if ($superAdmins !== []) {
            $where['NOT'] = ['profiles_id' => $superAdmins];
        }

        return countElementsInTable('glpi_profilerights', $where) > 0;
    }

    /** Au moins un connecteur a une lecture réussie. */
    private static function connectorTested(): bool
    {
        $reads = [];
        $sentinelOne = SentinelOneConfig::lastRun();
        if ($sentinelOne !== null) {
            $errors = array_filter(array_map(
                static fn (array $step): string => (string) $step['error'],
                $sentinelOne['steps']
            ));
            $reads[] = ['date' => (string) $sentinelOne['date'], 'error' => implode(' ', $errors)];
        }
        foreach ([ZabbixConfig::lastRead(), UptimeKumaConfig::lastRead(), CodeSecurityConfig::lastRead()] as $read) {
            $reads[] = ['date' => $read['date'], 'error' => $read['error']];
        }
        $reads[] = ['date' => (string) EndOfLifeStore::sourceState()['last_success'], 'error' => ''];

        return StartChecklistRules::hasSuccessfulRead($reads);
    }

    /**
     * Libellé, icône et lien de chaque étape ; « menu » : nom de l'écran d'usage, cité sans lien.
     * L'aide de chaque étape est dans le gabarit (clé de l'étape).
     *
     * @return array<string, array{label: string, icon: string, url: string, link: string, menu: string}>
     */
    private static function texts(): array
    {
        $open = __('Open the setting', 'grcmanager');

        return [
            // Issue #1568 : le choix se fait dans la liste même (cases du réglage « Normes actives ») ;
            // une fois confirmé, le bouton mène à l'encadré pour le modifier.
            'standards' => [
                'label' => __('Choose the standards to manage', 'grcmanager'),
                'icon'  => 'ti-certificate',
                'url'   => ConfigTabs::anchorUrl(Block\ActiveStandardsBlock::ANCHOR),
                'link'  => $open,
                'menu'  => '',
            ],
            'frameworks' => [
                'label' => __('Choose the frameworks', 'grcmanager'),
                'icon'  => 'ti-books',
                'url'   => ConfigTabs::url('frameworks'),
                'link'  => $open,
                'menu'  => '',
            ],
            'risk_matrix' => [
                'label' => __('Validate the risk matrix', 'grcmanager'),
                'icon'  => 'ti-grid-dots',
                'url'   => ConfigTabs::anchorUrl('grc-risk-matrix-config'),
                'link'  => $open,
                'menu'  => '',
            ],
            'profiles' => [
                'label' => __('Give the rights to a profile', 'grcmanager'),
                'icon'  => 'ti-user-check',
                'url'   => Toolbox::getItemTypeSearchURL(Profile::class),
                'link'  => __('Open the profiles', 'grcmanager'),
                'menu'  => '',
            ],
            'ciso_group' => [
                'label' => __('Choose the CISO group', 'grcmanager'),
                'icon'  => 'ti-users-group',
                'url'   => ConfigTabs::anchorUrl(Block\IsmsRolesBlock::ANCHOR),
                'link'  => $open,
                'menu'  => '',
            ],
            'roles' => [
                'label' => __('Choose the group of each role', 'grcmanager'),
                'icon'  => 'ti-users-group',
                'url'   => ConfigTabs::anchorUrl(Block\IsmsRolesBlock::ANCHOR),
                'link'  => $open,
                'menu'  => '',
            ],
            'connector' => [
                'label' => __('Test at least one connector', 'grcmanager'),
                'icon'  => 'ti-plug-connected',
                'url'   => ConfigTabs::url('connectors'),
                'link'  => $open,
                'menu'  => '',
            ],
            'soa_scope' => [
                'label' => __('Scope the Statement of Applicability', 'grcmanager'),
                'menu'  => sprintf(
                    '%s > %s > %s',
                    __('GRC & Compliance', 'grcmanager'),
                    __('Security controls (SoA)', 'grcmanager'),
                    SoaScoping::getTypeName()
                ),
                'icon'  => 'ti-checklist',
                // Bouton direct vers l'écran (demande du mainteneur, 23/11) : étape d'installation
                // guidée, pas une porte d'entrée générale vers l'exploitation.
                'url'   => SoaScoping::getSearchURL(),
                'link'  => __('Open the screen', 'grcmanager'),
            ],
        ];
    }
}
