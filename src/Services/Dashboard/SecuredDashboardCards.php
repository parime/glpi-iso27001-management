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

namespace GlpiPlugin\Grcmanager\Services\Dashboard;

use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use Session;

/**
 * Point d'entrée de toutes les cartes de tableau de bord du plugin (`provider` dans hook.php).
 *
 * Un tableau de bord GLPI est partagé : une carte ajoutée par un administrateur est affichée à
 * tout utilisateur qui voit ce tableau de bord, sans contrôle de droit propre à la carte. Sans ce
 * filtre, un profil sans aucun droit sur le registre des risques, la SoA ou les incidents en lirait
 * quand même les volumes. Ici, chaque appel vérifie le droit de lecture de l'objet compté ; s'il
 * manque, la carte garde sa forme (pour ne pas casser le rendu) mais perd toutes ses données,
 * voir zeroed().
 */
final class SecuredDashboardCards
{
    /**
     * @param array<int, mixed> $arguments
     * @return array<string, mixed>
     */
    public static function __callStatic(string $name, array $arguments): array
    {
        $provider = self::providerOf($name);

        /** @var array<string, mixed> $card */
        $card = $provider::$name(...$arguments);

        return self::canShow($name) ? $card : self::zeroed($card);
    }

    /**
     * @return class-string
     */
    private static function providerOf(string $name): string
    {
        if (method_exists(DashboardCardService::class, $name)) {
            return DashboardCardService::class;
        }
        if (method_exists(SecurityIncidentCardProvider::class, $name)) {
            return SecurityIncidentCardProvider::class;
        }
        if (method_exists(PilotageCards::class, $name)) {
            // Issue #143 : cartes de pilotage.
            return PilotageCards::class;
        }
        if (method_exists(MySpaceProvider::class, $name)) {
            // Issue #539 : « Mon espace GRC ».
            return MySpaceProvider::class;
        }
        throw new \BadMethodCallException(sprintf('Unknown dashboard card provider "%s".', $name));
    }

    /**
     * Issue #1481 : cartes tirées des mesures de sécurité (SoA) : SoA, mise en œuvre par référentiel,
     * preuves à renouveler, tests de mesures en retard et couverture Wazuh des mesures (issue #368 :
     * proposée seulement si le plugin Wazuh est installé, actif et lisible).
     */
    public static function isControlCard(string $name): bool
    {
        return str_starts_with($name, 'soa')
            || in_array(
                $name,
                ['evidencesToRenewCount', 'overdueControlTests', 'wazuhCoverage', 'complianceByFramework'],
                true
            );
    }

    /**
     * Carte tirée des incidents de sécurité : droit des incidents, et module actif.
     */
    public static function isIncidentCard(string $name): bool
    {
        return method_exists(SecurityIncidentCardProvider::class, $name)
            && !method_exists(DashboardCardService::class, $name)
            || stripos($name, 'securityincident') !== false;
    }

    /**
     * Issue #143 : la carte peut-elle être proposée et affichée à l'utilisateur connecté ? Droit de
     * lecture de ce qu'elle compte, module des incidents actif, et référentiel actif (PR #418).
     * Sert au catalogue des cartes (hook.php) comme à chaque calcul (__callStatic()).
     */
    public static function canShow(string $name): bool
    {
        if (str_starts_with($name, 'mySpace')) {
            // Issue #539 : la carte ne compte que ce qui est confié à l'utilisateur et qu'il peut
            // voir, source par source (MySpaceProvider) : une session suffit.
            return Session::getLoginUserID() !== false;
        }
        if (self::isIncidentCard($name)) {
            return self::incidentCardsAllowed();
        }
        if ($name === 'personnelComplianceRate') {
            // Issue #546 : données des collaborateurs, sous les droits de la liste (lecture du plugin
            // et des utilisateurs).
            return \GlpiPlugin\Grcmanager\PersonnelCompliance::canViewList();
        }
        if ($name === 'competenceCoverageRate') {
            // Issue #774 (lot 2) : compétences des personnes, sous les droits de la matrice (lecture
            // du plugin et des utilisateurs).
            return \GlpiPlugin\Grcmanager\CompetenceMatrix::canView();
        }
        if ($name === 'phishingTrend') {
            // Issue #604, lot 2 : taux agrégés des campagnes, sous le droit de leur page (droit du
            // plugin, entités de la session) ; jamais de nom.
            return \GlpiPlugin\Grcmanager\PhishingCampaign::canView();
        }
        if ($name === 'auditsByStatus') {
            // Issue #1481 : audits par statut, sous le droit des audits.
            return (bool) \GlpiPlugin\Grcmanager\Audit::canView();
        }
        if (in_array($name, ['openNonconformitiesCount', 'overdueCapaCount'], true)) {
            // Issue #1481 : non-conformités et actions correctives, sous le droit de la rubrique
            // « Non-conformités et amélioration ».
            return (bool) \GlpiPlugin\Grcmanager\Nonconformity::canView();
        }
        if (in_array($name, ['policiesPendingReviewCount', 'policiesByStatus'], true)) {
            // Issue #1481 : politiques, sous le droit de la rubrique « Politiques et procédures ».
            return (bool) \GlpiPlugin\Grcmanager\Policy::canView();
        }
        if (self::isControlCard($name)) {
            // Issue #1481 : SoA, preuves des mesures et tests en retard, sous le droit de la rubrique
            // « Mesures de sécurité (SoA) ».
            // Issue #1529 : les cartes de la SoA demandent aussi l'accès au SMSI.
            return (bool) \GlpiPlugin\Grcmanager\Control::canView()
                && (!str_starts_with($name, 'soa') || (bool) \GlpiPlugin\Grcmanager\SoaVersion::canView())
                && ($name !== 'wazuhCoverage' || WazuhEvidenceProvider::isAvailable())
                && self::frameworkAvailable($name, FrameworkConfig::enabled());
        }
        if (str_starts_with($name, 'accessReview')) {
            // Issue #1481 : campagnes de revue des accès, sous le droit de la rubrique « Accès et
            // comptes ».
            return (bool) \GlpiPlugin\Grcmanager\AccessReview::canView();
        }
        if ($name === 'periodicReviewsOverdue') {
            return (bool) \GlpiPlugin\Grcmanager\PeriodicReview::canView();
        }
        if ($name === 'objectivesByStatus') {
            return (bool) \GlpiPlugin\Grcmanager\Objective::canView();
        }
        if ($name === 'managementReviewsByStatus') {
            return (bool) \GlpiPlugin\Grcmanager\ManagementReview::canView();
        }
        if (str_starts_with($name, 'training')) {
            // Issue #1478 : participations, réussites et renouvellements des formations, sous le droit
            // de la rubrique « Personnes et sensibilisation », pas le droit commun du SMSI.
            return \GlpiPlugin\Grcmanager\Training::canView();
        }
        if ($name === 'diskEncryptionRate') {
            // Issue #847 : chiffrement des disques, sous les droits de sa page (droit du plugin et
            // lecture des ordinateurs).
            return \GlpiPlugin\Grcmanager\DiskEncryption::canView();
        }
        if ($name === 'mfaAdminRate') {
            // Issue #852 : couverture MFA, sous les droits de sa page (droit du plugin et lecture des
            // utilisateurs).
            return \GlpiPlugin\Grcmanager\MfaCoverage::canView();
        }
        if ($name === 'patchComplianceRate') {
            // Issue #854 : correctifs de sécurité, sous les droits de leur page (droit du plugin et
            // lecture des ordinateurs).
            return \GlpiPlugin\Grcmanager\PatchCompliance::canView();
        }
        if ($name === 'adSecurityScore') {
            // Issue #835 : audit de sécurité de l'AD, sous le droit de sa page (registre sensible,
            // entités de la session).
            return \GlpiPlugin\Grcmanager\AdSecurityAudit::canView();
        }
        if (str_starts_with($name, 'vulnerabilityRemediation')) {
            // Issue #601 : délais de correction des vulnérabilités du parc, sous les droits de leur
            // page (registre sensible et lecture des logiciels).
            return \GlpiPlugin\Grcmanager\ParkVulnerability::canView();
        }
        if (self::isContinuityCard($name)) {
            // Issue #377 : processus métier, sous leur droit dédié (la carte des processus critiques
            // est sensible), pas le droit général du SMSI.
            return (bool) Session::haveRight('plugin_grcmanager_continuity', READ);
        }
        if (self::isRiskCard($name)) {
            // Issue #1481 : risques, plans de traitement, appétence, indicateurs de risque et tendance
            // mensuelle des risques, sous le droit de la rubrique « Risques » (les actions de
            // traitement en retard suivaient jusque-là le seul droit commun du SMSI).
            return (bool) \GlpiPlugin\Grcmanager\Risk::canView();
        }
        if (self::isSensitiveCard($name)) {
            // Risques fournisseurs, questionnaires et fournisseurs critiques : issue #1481, droit de la
            // rubrique « Sécurité des fournisseurs », pas le seul droit général du SMSI.
            return (bool) \GlpiPlugin\Grcmanager\SupplierRisk::canView();
        }
        $pilotage = self::pilotageCardPage($name);
        if ($pilotage !== null) {
            // Issue #1481 : maturité, cohérence, préparation à la certification et échéances, sous
            // le droit de la rubrique « Pilotage » ; obligations, sous celui de l'organisation.
            return (bool) $pilotage::canView() && self::frameworkAvailable($name, FrameworkConfig::enabled());
        }
        if (!Session::haveRight('plugin_grcmanager', READ)) {
            return false;
        }

        return self::frameworkAvailable($name, FrameworkConfig::enabled());
    }

    /**
     * Issue #1481 : page dont la carte $name suit les droits, pour les cartes du pilotage et des
     * obligations ; null pour les autres.
     *
     * @return class-string<\CommonGLPI>|null
     */
    private static function pilotageCardPage(string $name): ?string
    {
        if (str_starts_with($name, 'obligations')) {
            return \GlpiPlugin\Grcmanager\ComplianceObligation::class;
        }

        return [
            'maturityScore'               => \GlpiPlugin\Grcmanager\Maturity::class,
            'ismsConsistencyGaps'         => \GlpiPlugin\Grcmanager\ConsistencyCheck::class,
            'certificationReadinessScore' => \GlpiPlugin\Grcmanager\CertificationReadiness::class,
            'upcomingComplianceDeadlines' => \GlpiPlugin\Grcmanager\ComplianceEvent::class,
        ][$name] ?? null;
    }

    /**
     * Module et cartes des incidents actifs, et droit de lire au moins une partie des incidents.
     */
    private static function incidentCardsAllowed(): bool
    {
        $flags = SecurityIncidentModuleConfig::load();

        return $flags['securityincident_enabled'] && $flags['securityincident_dashboard_enabled']
            && \PluginGrcmanagerSecurityIncident::canView();
    }

    /** Référentiels dont dépend une carte : elle disparaît quand tous sont désactivés. */
    private const FRAMEWORK_CARDS = [
        'complianceByFramework' => [
            FrameworkSelection::ISO27001, FrameworkSelection::NIS2,
            FrameworkSelection::ANSSI, FrameworkSelection::NIST_CSF, FrameworkSelection::CIS_CONTROLS,
            FrameworkSelection::DORA, FrameworkSelection::ISO27701, FrameworkSelection::ISO22301,
            FrameworkSelection::ISO42001, FrameworkSelection::PCI_DSS, FrameworkSelection::SOC2,
            FrameworkSelection::AI_ACT, FrameworkSelection::HDS,
            FrameworkSelection::MSS, FrameworkSelection::ETSI_319401, FrameworkSelection::SCF,
            FrameworkSelection::NIS2_2690, FrameworkSelection::ISO27017, FrameworkSelection::ISO27018,
            FrameworkSelection::ISO20000,
            FrameworkSelection::SECNUMCLOUD,
            FrameworkSelection::ISO23894,
        ],
    ];

    /**
     * @param list<string> $enabled référentiels actifs
     */
    public static function frameworkAvailable(string $name, array $enabled): bool
    {
        $needed = self::FRAMEWORK_CARDS[$name] ?? null;
        if ($needed === null) {
            return true;
        }
        // Issue #537 : un référentiel personnalisé actif suffit à la carte de conformité.
        foreach ($enabled as $key) {
            if (CustomFrameworkCatalog::isCustomKey($key)) {
                return true;
            }
        }

        return array_intersect($needed, $enabled) !== [];
    }

    /**
     * Cartes du plugin que l'utilisateur connecté peut voir (catalogue « Ajouter une carte » et
     * rendu) : une carte retirée ici n'est jamais calculée, GLPI affiche à sa place une carte vide.
     *
     * @param array<string, array<string, mixed>> $cards
     * @return array<string, array<string, mixed>>
     */
    public static function filterCatalog(array $cards): array
    {
        $prefix = self::class . '::';
        // Calculé une fois : le catalogue est relu pour chaque carte affichée.
        $incidents = self::incidentCardsAllowed();

        return array_filter($cards, static function (array $card) use ($prefix, $incidents): bool {
            $provider = (string) ($card['provider'] ?? '');
            if (!str_starts_with($provider, $prefix)) {
                return true;
            }
            $name = substr($provider, strlen($prefix));

            return self::isIncidentCard($name) ? $incidents : self::canShow($name);
        });
    }
    /**
     * Issue #377 : carte tirée des processus métier (continuité).
     */
    public static function isContinuityCard(string $name): bool
    {
        return str_starts_with($name, 'businessProcess');
    }

    /**
     * Issue #1481 : carte tirée du registre des risques, de ses actions de traitement ou des
     * indicateurs de risque (rubrique « Risques »), hors risques fournisseurs.
     */
    public static function isRiskCard(string $name): bool
    {
        return preg_match('/supplier/i', $name) !== 1
            && preg_match('/risk|indicators|treatmentaction|^monthlyTrend$/i', $name) === 1;
    }

    /**
     * Carte tirée des registres sensibles : risques, risques fournisseurs, plans de traitement, et
     * tendances / indicateurs qui comptent les risques ouverts. Les cartes des risques sont d'abord
     * gardées par isRiskCard() ; il reste les cartes des fournisseurs, sous le droit de leur rubrique.
     */
    public static function isSensitiveCard(string $name): bool
    {
        return preg_match('/risk|supplier|trend|indicators/i', $name) === 1;
    }

    /**
     * Clés de présentation conservées sur une carte vidée : aucune ne porte de donnée (« date » :
     * heure du calcul, que le widget « articleList » de GLPI lit toujours).
     */
    private const PRESENTATION_KEYS = ['label', 'icon', 'color', 'alt', 'date'];

    /**
     * Carte sans aucune donnée tirée des tables du plugin, quelle que soit la forme du widget
     * (revue de sécurité 2.11.0 : remettre à zéro les seules clés « number » laissait passer les
     * séries d'une courbe et les libellés d'une liste). Liste blanche : seules les clés de
     * présentation sont gardées ; un nombre devient 0, une série ou une liste devient vide.
     *
     * @param array<string, mixed> $card
     * @return array<string, mixed>
     */
    public static function zeroed(array $card): array
    {
        $empty = array_intersect_key($card, array_flip(self::PRESENTATION_KEYS));
        if (array_key_exists('number', $card)) {
            $empty['number'] = 0;
        }
        if (array_key_exists('data', $card)) {
            $data = is_array($card['data']) ? $card['data'] : [];
            $empty['data'] = array_key_exists('labels', $data) || array_key_exists('series', $data)
                ? ['labels' => [], 'series' => []]
                : [];
        }

        return $empty;
    }
}
