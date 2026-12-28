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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;
use PluginGrcmanagerSecurityIncident;
use Profile as GlpiProfile;
use RulePluginGrcmanagerSecurityIncident;
use Session;

/**
 * Onglet « GRC Manager » des profils GLPI : donner les droits du plugin à un profil.
 *
 * Jusqu'ici, seuls les droits du Super-Admin étaient posés à l'installation ; pour tout autre
 * profil il fallait écrire en base. La matrice est celle du cœur (Profile::displayRightsChoiceMatrix)
 * et le formulaire est envoyé à front/profile.form.php, qui enregistre lui-même les droits avec
 * le contrôle du droit « profile » du cœur.
 */
class Profile extends CommonGLPI
{
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::canManage($item)) {
            return '';
        }

        return self::createTabEntry(__('GRC Manager', 'grcmanager'), 0, null, 'ti ti-shield-check');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem().
        if (!self::canManage($item)) {
            return false;
        }
        $helpdesk = ($item->fields['interface'] ?? '') === 'helpdesk';
        TemplateRenderer::getInstance()->display('@grcmanager/profile_rights.html.twig', [
            'item'     => $item,
            // Issue #1511 : un profil de l'interface simplifiée ne reçoit que le droit de signalement
            // (GLPI retire de sa session tout autre droit du plugin).
            'rights'   => $helpdesk ? self::getHelpdeskRightsMatrix() : self::getRightsMatrix(),
            'helpdesk' => $helpdesk,
            // Issue #1478 : rubriques qui ont leur propre ligne, citées dans l'encadré d'aide.
            'sections' => array_values(SectionRights::all()),
            // Issue #1625 : groupe sécurité réglé dans le plugin, qui ferme le module des incidents à
            // ses non-membres quels que soient les droits cochés ici (vide : aucun groupe).
            'incident_group' => IncidentSecurityGroup::groupId() > 0
                ? \Dropdown::getDropdownName('glpi_groups', IncidentSecurityGroup::groupId())
                : '',
        ]);

        return true;
    }

    /**
     * Lignes de la matrice : le droit commun du SMSI, puis les droits par rubrique (issue #1478), puis
     * les droits dédiés, dont ceux des incidents de sécurité (objet ITIL, avec « voir tous » / « voir
     * les siens »).
     *
     * @return list<array<string, mixed>>
     */
    public static function getRightsMatrix(): array
    {
        // Issue #1531 : les droits d'une norme inactive ne sont pas proposés (ni modifiés).
        return ActiveStandards::filterRightsRows(
            // Issue #1529 : accès à chaque norme, juste après le droit commun et les rubriques.
            array_merge(
                self::generalRows(),
                self::sectionRows(),
                StandardRights::profileRows(),
                self::dedicatedRows()
            )
        );
    }

    /**
     * Issue #1511 : lignes proposées à un profil de l'interface simplifiée.
     *
     * @return list<array<string, mixed>>
     */
    public static function getHelpdeskRightsMatrix(): array
    {
        return [self::reportRiskRow()];
    }

    /**
     * Colonnes des bits propres à certains droits, proposées sur les droits qui les portent : notes
     * de travail des audits (issue #140), décision de mise en production (issue #777).
     *
     * @return array<int, array{short: string, long: string}>
     */
    private static function extraColumns(int $bits): array
    {
        $columns = [
            READNOTE   => ['short' => __('Read notes'), 'long' => __('Read the item\'s notes')],
            UPDATENOTE => ['short' => __('Update notes'), 'long' => __('Update the item\'s notes')],
            ReleaseValidation::DECIDE => [
                'short' => __('Decide on releases', 'grcmanager'),
                'long'  => __('Approve or reject the release of a change (security validation)', 'grcmanager'),
            ],
        ];

        return array_filter($columns, static fn (int $bit): bool => ($bits & $bit) !== 0, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Issue #1478 : une ligne par rubrique qui a son propre droit (SectionRights), juste après le
     * droit commun : lecture, modification, création, corbeille et suppression des écrans de la
     * rubrique.
     *
     * @return list<array<string, mixed>>
     */
    private static function sectionRows(): array
    {
        $rows = [];
        foreach (SectionRights::all() as $field => $label) {
            $rights = [
                READ   => __('Read'),
                UPDATE => __('Update'),
                CREATE => __('Create'),
                DELETE => _x('button', 'Put in trashbin'),
                PURGE  => ['short' => __('Purge'), 'long' => _x('button', 'Delete permanently')],
            ] + self::extraColumns(SectionRights::bits($field));
            $rows[] = ['rights' => $rights, 'label' => $label, 'field' => $field];
        }

        return $rows;
    }

    /**
     * Droit commun du SMSI : toutes les rubriques qui n'ont pas encore leur propre ligne, et les
     * réglages du plugin.
     *
     * @return list<array<string, mixed>>
     */
    private static function generalRows(): array
    {
        return [
            [
                // Droit partagé par tous les objets du SMSI, dont certains ont une corbeille
                // (dérogations) : colonnes posées ici plutôt que reprises d'un objet en particulier.
                'rights'   => [
                    READ   => __('Read'),
                    UPDATE => __('Update'),
                    CREATE => __('Create'),
                    DELETE => _x('button', 'Put in trashbin'),
                    PURGE  => ['short' => __('Purge'), 'long' => _x('button', 'Delete permanently')],
                ] + self::extraColumns(READNOTE | UPDATENOTE),
                // Issue #1531 : nom neutre quand ISO 27001 n'est pas active.
                'label'    => ActiveStandards::commonRightLabel(),
                'field'    => Installer::RIGHT_NAME,
            ],
        ];
    }

    /**
     * Issue #1511 : signalement de risques en libre-service. Lecture : ouvrir « Mes signalements de
     * risques » ; création : en envoyer un. Seule ligne proposée aux profils de l'interface simplifiée.
     *
     * @return array<string, mixed>
     */
    private static function reportRiskRow(): array
    {
        return [
            'rights' => [READ => __('Read'), CREATE => __('Create')],
            'label'  => __('Submit and view own self-service risk reports', 'grcmanager'),
            'field'  => Installer::REPORT_RISK_RIGHT,
        ];
    }

    /**
     * Registres et fonctions à droit dédié (registres sensibles, continuité, RGPD, résultats
     * nominatifs, canal d'alerte, incidents de sécurité).
     *
     * @return list<array<string, mixed>>
     */
    private static function dedicatedRows(): array
    {
        return [
            self::reportRiskRow(),
            [
                // Registres sensibles : vulnérabilités du parc, matrice des flux, audit de l'Active
                // Directory, journal d'audit. Issue #1481 : le registre des risques, ses plans de
                // traitement, l'analyse d'impact et l'effet domino ont le droit de la rubrique
                // « Risques » (SectionRights::RISK), les risques fournisseurs celui de la rubrique
                // « Sécurité des fournisseurs » (SectionRights::SUPPLIER).
                'rights'   => [
                    READ   => __('Read'),
                    UPDATE => __('Update'),
                    CREATE => __('Create'),
                    DELETE => _x('button', 'Put in trashbin'),
                    PURGE  => ['short' => __('Purge'), 'long' => _x('button', 'Delete permanently')],
                ],
                'label'    => __(
                    'Sensitive registers (vulnerabilities, network flows, Active Directory audit)',
                    'grcmanager'
                ),
                'field'    => Installer::SENSITIVE_RIGHT,
            ],
            [
                // Issue #377 : processus métier, leurs dépendances et leur analyse d'impact (BIA).
                'rights'   => [
                    READ   => __('Read'),
                    UPDATE => __('Update'),
                    CREATE => __('Create'),
                    PURGE  => ['short' => __('Purge'), 'long' => _x('button', 'Delete permanently')],
                    // Issue #732 : validation des bilans d'exercice de crise.
                    CrisisExerciseReview::VALIDATE => [
                        'short' => __('Validate exercise reviews', 'grcmanager'),
                        'long'  => __('Validate crisis exercise reviews and return them to draft', 'grcmanager'),
                    ],
                ],
                'label'    => __('Business continuity (business processes, BIA)', 'grcmanager'),
                'field'    => Installer::CONTINUITY_RIGHT,
            ],
            [
                // Issue #375 : registre des traitements de données personnelles (RGPD), pour le DPO.
                'rights'   => [
                    READ   => __('Read'),
                    UPDATE => __('Update'),
                    CREATE => __('Create'),
                    DELETE => _x('button', 'Put in trashbin'),
                    PURGE  => ['short' => __('Purge'), 'long' => _x('button', 'Delete permanently')],
                ],
                'label'    => __('Personal data protection (GDPR record of processing)', 'grcmanager'),
                'field'    => Installer::GDPR_RIGHT,
            ],
            [
                // Issue #1907 : effacement des données GLPI à échéance. Accordé à aucun profil par défaut,
                // Super-Admin compris.
                'rights'   => [
                    RetentionDisposal::EXECUTE => [
                        'short' => __('Purge'), 'long' => _x('button', 'Delete permanently'),
                    ],
                ],
                'label'    => __('Dispose of data past their retention period (GDPR)', 'grcmanager'),
                'field'    => RetentionDisposal::RIGHT,
            ],
            [
                // Issue #1426 : note et résultat de chaque participant des formations. Sans ce droit,
                // seuls les taux agrégés (au-dessus du seuil de répondants) sont visibles.
                'rights'   => [
                    // Même libellé que la colonne « Lecture » des autres lignes (une seule colonne).
                    READ => __('Read'),
                ],
                'label'    => __('Read the results by person (trainings)', 'grcmanager'),
                'field'    => TrainingResultsPrivacy::RIGHT,
            ],
            [
                // Issue #1865 : montants du SMSI (budget, coûts des actions et des mesures). Sans ce
                // droit, la page des ressources ne montre que les effectifs, la charge et les états.
                'rights'   => [
                    READ   => __('Read'),
                    UPDATE => __('Update'),
                ],
                'label'    => __('ISMS budget (amounts of the budget, actions and controls)', 'grcmanager'),
                'field'    => IsmsResources::BUDGET_RIGHT,
            ],
            [
                // Issue #1441 : registre du canal d'alerte anonyme. Accordé à aucun profil par défaut,
                // Super-Admin compris : seulement aux personnes chargées de traiter les signalements.
                'rights'   => [
                    READ   => __('Read'),
                    UPDATE => __('Update'),
                    PURGE  => ['short' => __('Purge'), 'long' => _x('button', 'Delete permanently')],
                ],
                'label'    => __('Alert channel reports (anonymous whistleblowing)', 'grcmanager'),
                'field'    => WhistleblowReport::RIGHTNAME,
            ],
            // Issue #1893 : TLPT (DORA), à la seule équipe chargée du contrôle. Le droit n'existe qu'une fois
            // l'établissement déclaré désigné (configuration du plugin, onglet Référentiels).
            ...(DoraTestingConfig::tlptEnabled() ? [[
                'rights'   => [
                    READ   => __('Read'),
                    UPDATE => __('Update'),
                    CREATE => __('Create'),
                    PURGE  => ['short' => __('Purge'), 'long' => _x('button', 'Delete permanently')],
                ],
                'label'    => __('Threat-led penetration tests (DORA), confidential', 'grcmanager'),
                'field'    => DoraTlpt::RIGHTNAME,
            ]] : []),
            [
                'itemtype' => PluginGrcmanagerSecurityIncident::class,
                'label'    => PluginGrcmanagerSecurityIncident::getTypeName(Session::getPluralNumber()),
                'field'    => Installer::SECURITY_INCIDENT_RIGHT,
            ],
            [
                'itemtype' => RulePluginGrcmanagerSecurityIncident::class,
                'label'    => RulePluginGrcmanagerSecurityIncident::getTypeName(Session::getPluralNumber()),
                'field'    => Installer::SECURITY_INCIDENT_RULE_RIGHT,
            ],
        ];
    }

    /**
     * Droit « profile » du cœur pour lire et enregistrer la matrice, et accès au module GRC : on
     * ne délègue pas des droits sur un module qu'on ne voit pas. Un profil « interface simplifiée »
     * n'a accès à aucun écran du plugin.
     */
    private static function canManage(CommonGLPI $item): bool
    {
        // GlpiProfile : le profil du cœur et son droit « profile », pas cette classe (même nom court).
        // Issue #1511 : aussi les profils de l'interface simplifiée, pour le seul droit de signalement.
        return $item instanceof GlpiProfile && !$item->isNewItem()
            && in_array($item->fields['interface'] ?? '', ['central', 'helpdesk'], true)
            && GlpiProfile::canView()
            && Session::haveRight(Installer::RIGHT_NAME, READ);
    }
}
