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

use GlpiPlugin\Grcmanager\Feature\FeatureRegistry;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\MigrationSnapshot;
use GlpiPlugin\Grcmanager\Install\UninstallBackup;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\Services\DataBackup\SnapshotPolicy;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use GlpiPlugin\Grcmanager\Services\Ui\Fragment;

/**
 * Hooks::DASHBOARD_CARDS callback (registered in setup.php).
 *
 * The nullable, accumulator-merging signature is deliberate from the very first commit of this
 * plugin: the sibling plugin glpi-vulnerability-manager (same author) shipped a bare
 * `array $cards = []` signature first and had to fix it after finding, against a real instance
 * running alongside another plugin also hooking DASHBOARD_CARDS, that Plugin::doHookFunction()
 * chains every registered callback through the same accumulator
 * (`$ret = call_user_func($function, $ret)`, never array_merge()-ing the results itself): a
 * callback that ignores the incoming array and returns only its own cards silently discards every
 * other plugin's contribution whenever it runs later in the chain, and gets discarded itself when
 * it runs earlier. The parameter must accept null, not just default to an empty array: Grid.php
 * calls the very first plugin in the chain as call_user_func($function, null), an explicit null
 * that does NOT fall through to a `array $cards = []` default (PHP only applies a default when
 * the argument is omitted, not when null is passed for a non-nullable type).
 */
function plugin_grcmanager_dashboard_cards(?array $cards = null): array
{
    $cards ??= [];

    $group = __('GRC Manager', 'grcmanager');

    $own = [
        'grcmanager_open_risks' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Open risks', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::openRisksCount',
        ],
        'grcmanager_risks_by_level' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Risks by level', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::risksByLevel',
        ],
        'grcmanager_risks_by_category' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Risks by category', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::risksByCategory',
        ],
        'grcmanager_risks_pending_review' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Risks pending review', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::risksPendingReviewCount',
        ],
        // Issue #539 : « Mon espace GRC », ce qui attend l'utilisateur connecté.
        'grcmanager_myspace_count' => [
            'widgettype' => ['bigNumber'],
            'label' => __('My GRC to-dos', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::mySpaceCount',
        ],
        'grcmanager_myspace_list' => [
            'widgettype' => ['articleList'],
            'label' => __('My GRC space', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::mySpaceList',
        ],
        // Issue #145 : preuves expirées ou expirant sous 30 jours.
        'grcmanager_evidences_to_renew' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Expired evidence or evidence to renew', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::evidencesToRenewCount',
        ],
        // Sprint 3 (SoA, clause 6.1.3).
        'grcmanager_soa_reviewed' => [
            'widgettype' => ['bigNumber'],
            'label' => __('SoA controls reviewed', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::soaReviewedCount',
        ],
        'grcmanager_soa_by_applicability' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('SoA controls by applicability', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::soaByApplicability',
        ],
        'grcmanager_soa_by_implementation_status' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('SoA controls by implementation status', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::soaByImplementationStatus',
        ],
        // Sprint 4 (audits internes et CAPA, clause 9.2/10.2).
        'grcmanager_open_nonconformities' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Open non-conformities', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::openNonconformitiesCount',
        ],
        'grcmanager_overdue_capa' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Overdue corrective/preventive actions', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::overdueCapaCount',
        ],
        'grcmanager_audits_by_status' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Internal audits by status', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::auditsByStatus',
        ],
        // Sprint 5 (risques fournisseurs/tiers).
        'grcmanager_supplierrisks_by_level' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Supplier risks by level', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::supplierRisksByLevel',
        ],
        'grcmanager_suppliers_with_high_risk' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Suppliers with at least one open high/critical risk', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::suppliersWithHighRiskCount',
        ],
        // Issue #143 : cartes de pilotage (conformité par référentiel, échéances, revue des accès,
        // délais réglementaires, fournisseurs, revues périodiques).
        'grcmanager_compliance_by_framework' => [
            'widgettype' => ['hbar', 'bar'],
            'label' => __('Implemented controls by framework (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::complianceByFramework',
        ],
        // Issue #610 : mise en œuvre de la SoA par attribut des mesures (ISO/IEC 27002:2022).
        'grcmanager_soa_implementation_by_concept' => [
            'widgettype' => ['hbar', 'bar'],
            'label' => __('Implementation by function (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::soaImplementationByConcept',
        ],
        'grcmanager_soa_implementation_by_type' => [
            'widgettype' => ['hbar', 'bar'],
            'label' => __('Implementation by control type (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::soaImplementationByType',
        ],
        'grcmanager_soa_implementation_by_property' => [
            'widgettype' => ['hbar', 'bar'],
            'label' => __('Implementation by security property (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::soaImplementationByProperty',
        ],
        'grcmanager_upcoming_compliance_deadlines' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Deadlines within 90 days', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::upcomingComplianceDeadlines',
        ],
        // Issue #368 : couverture Wazuh, carte retirée du catalogue si le plugin Wazuh est absent.
        'grcmanager_wazuh_coverage' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Computers covered by Wazuh (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::wazuhCoverage',
        ],
        'grcmanager_access_review_progress' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Access review: % reviewed', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::accessReviewProgress',
        ],
        'grcmanager_security_incident_regulatory_deadlines' => [
            'widgettype' => ['bigNumber'],
            'label' => __('NIS2 / GDPR deadlines at risk', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::securityIncidentRegulatoryDeadlines',
        ],
        'grcmanager_supplier_questionnaire_average' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Average supplier score', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::supplierQuestionnaireAverage',
        ],
        'grcmanager_periodic_reviews_overdue' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Overdue periodic reviews', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::periodicReviewsOverdue',
        ],
        // Issue #380 : mesures dont le test d'efficacité est en retard.
        'grcmanager_overdue_control_tests' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Overdue effectiveness tests', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::overdueControlTests',
        ],
        'grcmanager_critical_suppliers_without_assessment' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Critical suppliers not assessed', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::criticalSuppliersWithoutAssessment',
        ],
        'grcmanager_monthly_trend' => [
            'widgettype' => ['lines', 'areas'],
            'label' => __('Risks and non-conformities by month', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::monthlyTrend',
        ],
        // Issue #601 : délais de correction des vulnérabilités du parc.
        'grcmanager_vulnerability_remediation_compliance' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Vulnerabilities within the remediation deadline (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::vulnerabilityRemediationCompliance',
        ],
        'grcmanager_vulnerability_remediation_overdue' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Vulnerabilities past their remediation deadline', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::vulnerabilityRemediationOverdue',
        ],
        'grcmanager_vulnerability_remediation_mean_time' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Mean time to remediate a vulnerability (days)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::vulnerabilityRemediationMeanTime',
        ],
        'grcmanager_vulnerability_remediation_overdue_by_level' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Overdue vulnerabilities by level', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::vulnerabilityRemediationOverdueByLevel',
        ],
        'grcmanager_vulnerability_remediation_trend' => [
            'widgettype' => ['bars', 'stackedbars', 'lines', 'areas'],
            'label' => __('Vulnerabilities fixed on time and late, by month', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::vulnerabilityRemediationTrend',
        ],
        'grcmanager_access_review_late_reviewers' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Late reviewers (access)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::accessReviewLateReviewers',
        ],
        // Issue #546 : taux de conformité sécurité du personnel (personnes sans écart).
        'grcmanager_personnel_compliance_rate' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Personnel security compliance (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::personnelComplianceRate',
        ],
        // Issue #774 (lot 2) : couverture des compétences exigées par les fonctions du SMSI.
        'grcmanager_competence_coverage_rate' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Coverage of the required competences (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::competenceCoverageRate',
        ],
        // Issue #604, lot 2 : taux des simulations d'hameçonnage d'une campagne à l'autre.
        'grcmanager_phishing_trend' => [
            'widgettype' => ['lines', 'areas', 'bars'],
            'label' => __('Phishing simulations: rates by campaign (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::phishingTrend',
        ],
        // Issue #847 : ordinateurs qui doivent être chiffrés et le sont (%).
        'grcmanager_disk_encryption_rate' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Computers that must be encrypted and are (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::diskEncryptionRate',
        ],
        // Issue #835 : pire score de sécurité de l'Active Directory (PingCastle ou Purple Knight, 0 le meilleur).
        'grcmanager_ad_security_score' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Active Directory security score (PingCastle or Purple Knight, 0 is best)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::adSecurityScore',
        ],
        // Issue #854 : ordinateurs dont les correctifs sont dans les délais (%).
        'grcmanager_patch_compliance_rate' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Computers with security patches on time (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::patchComplianceRate',
        ],
        'grcmanager_training_retake_participants' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Participants to retake', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::trainingRetakeParticipants',
        ],
        'grcmanager_training_pass_rate_by_session' => [
            'widgettype' => ['hbar', 'bar'],
            'label' => __('Pass rate by training session (%)', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::trainingPassRateBySession',
        ],
        // Issue #166 : score de maturité cyber (0 à 100), détail sur la page « Score de maturité ».
        'grcmanager_maturity_score' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Maturity score', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::maturityScore',
        ],
        // Issue #614 : écarts de cohérence du SMSI, détail sur la page « Contrôles de cohérence ».
        'grcmanager_isms_consistency_gaps' => [
            'widgettype' => ['bigNumber'],
            'label' => \GlpiPlugin\Grcmanager\IsmsWording::consistencyGapsCard(),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::ismsConsistencyGaps',
        ],
        // Issue #619 : avancement vers la certification, détail sur la page « Préparation à la certification ».
        'grcmanager_certification_readiness' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Progress towards certification', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::certificationReadinessScore',
        ],
        // Sprint 6 (formations et revues de direction, clauses 7.2/7.3/9.3).
        'grcmanager_training_completion_rate' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Training completion rate', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::trainingCompletionRate',
        ],
        'grcmanager_training_pass_rate' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Pass rate of assessed training sessions', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::trainingPassRate',
        ],
        'grcmanager_training_overdue_renewal' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Participants overdue for training renewal', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::trainingOverdueRenewalCount',
        ],
        'grcmanager_management_reviews_by_status' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Management reviews by status', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::managementReviewsByStatus',
        ],
        // Issue #28 (bibliothèque de politiques de sécurité versionnées, A.5.1).
        'grcmanager_policies_pending_review' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Policies pending review', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::policiesPendingReviewCount',
        ],
        'grcmanager_policies_by_status' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Security policies by status', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::policiesByStatus',
        ],
        // Issue #30 (registre des obligations légales/réglementaires/contractuelles, clause 4.2).
        'grcmanager_obligations_non_compliant' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Non-compliant obligations', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::obligationsNonCompliantCount',
        ],
        'grcmanager_obligations_pending_review' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Obligations pending review', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::obligationsPendingReviewCount',
        ],
        'grcmanager_obligations_by_type' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Obligations by type', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::obligationsByType',
        ],
        'grcmanager_obligations_by_compliance_status' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Obligations by compliance status', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::obligationsByComplianceStatus',
        ],
        // Issue #32 (objectifs ISMS et suivi de KPI dans le temps, clause 6.2).
        'grcmanager_objectives_by_status' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => \GlpiPlugin\Grcmanager\IsmsWording::objectivesByStatus(),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::objectivesByStatus',
        ],
        // Issue #29 (registre des incidents de sécurité de l'information, A.5.24-27).
        'grcmanager_security_incidents_by_status' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Security incidents by status', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::securityIncidentsByStatus',
        ],
        'grcmanager_security_incidents_by_severity' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Security incidents by severity', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::securityIncidentsBySeverity',
        ],
        // Issue #31 (plan d'action de traitement des risques, clause 8.3/6.1.3).
        'grcmanager_overdue_treatment_actions' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Overdue risk treatment actions', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::overdueTreatmentActionsCount',
        ],
        'grcmanager_risks_missing_treatment_plan' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Risks to mitigate/transfer with no treatment plan', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::risksMissingTreatmentPlanCount',
        ],
        // Issue #378 (appétence, tolérance et indicateurs de risque).
        'grcmanager_risks_above_appetite' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Open risks above appetite', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::risksAboveAppetiteCount',
        ],
        'grcmanager_risks_above_tolerance' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Open risks above tolerance', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::risksAboveToleranceCount',
        ],
        'grcmanager_risk_indicators_by_status' => [
            'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
            'label' => __('Risk indicators (KRI) by status', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::riskIndicatorsByStatus',
        ],
        'grcmanager_risk_indicators_red' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Risk indicators (KRI) in the red', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::riskIndicatorsRedCount',
        ],
        'grcmanager_risk_indicators_trend' => [
            'widgettype' => ['lines', 'areas', 'bars', 'stackedbars'],
            'label' => __('Risk indicators (KRI) in the red and orange by month', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::riskIndicatorsTrend',
        ],
        // Issue #377 (processus métier et BIA), sous le droit de la continuité.
        'grcmanager_business_processes_bia_due' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Business processes without a BIA or with an overdue BIA', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::businessProcessesBiaDueCount',
        ],
        'grcmanager_business_processes_recovery_above_rto' => [
            'widgettype' => ['bigNumber'],
            'label' => __('Business processes whose last recovery test exceeded the RTO', 'grcmanager'),
            'group' => $group,
            'provider' => SecuredDashboardCards::class . '::businessProcessesRecoveryAboveRtoCount',
        ],
    ];

    // Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : cartes des incidents,
    // conditionnées par le module ET son propre interrupteur "cartes de tableau de bord" - un
    // administrateur qui désactive l'un ou l'autre ne voit plus jamais une carte vide.
    $moduleFlags = SecurityIncidentModuleConfig::load();
    if ($moduleFlags['securityincident_enabled'] && $moduleFlags['securityincident_dashboard_enabled']) {
        $itilItemtype = \PluginGrcmanagerSecurityIncident::class;
        $itilTable    = $itilItemtype::getTable();
        $itilFilters  = \Glpi\Dashboard\Filter::getAppliableFilters($itilTable);
        $breakdowns   = ['summaryNumbers', 'multipleNumber', 'pie', 'donut', 'halfpie', 'halfdonut', 'bar', 'hbar'];

        // Issue #143 : les quatre premières cartes passaient par le fournisseur générique de GLPI,
        // qui ne vérifie aucun droit du plugin ni le cloisonnement des incidents. Mêmes
        // identifiants (tableaux de bord existants intacts), calcul par SecurityIncidentCardProvider.
        $own += [
            'securityincidents_bn_total' => [
                'widgettype' => ['bigNumber'],
                'itemtype'   => "\{$itilItemtype}",
                'label'      => __('Security incidents', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::incidentsTotal',
                'filters'    => $itilFilters,
            ],
            'securityincidents_bn_open' => [
                'widgettype' => ['bigNumber'],
                'itemtype'   => "\{$itilItemtype}",
                'label'      => _x('security incidents', 'Open', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::open',
                'filters'    => $itilFilters,
            ],
            'securityincidents_by_entity' => [
                'widgettype' => $breakdowns,
                'itemtype'   => "\{$itilItemtype}",
                'label'      => __('Security incidents by entity', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::incidentsByEntity',
                'filters'    => $itilFilters,
            ],
            'securityincidents_by_category' => [
                'widgettype' => $breakdowns,
                'itemtype'   => "\{$itilItemtype}",
                'label'      => __('Security incidents by GLPI category', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::incidentsByItilCategory',
                'filters'    => $itilFilters,
            ],
            // Issue #372 : incidents critiques en cours, répartition par catégorie d'incident,
            // tendance sur 12 mois et notifications réglementaires à suivre.
            'grcmanager_securityincident_open_critical' => [
                'widgettype' => ['bigNumber'],
                'itemtype'   => "\{$itilItemtype}",
                'label'      => __('Open critical security incidents', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::openCritical',
                'filters'    => $itilFilters,
            ],
            'grcmanager_securityincident_by_classification' => [
                'widgettype' => $breakdowns,
                'itemtype'   => "\{$itilItemtype}",
                'label'      => __('Security incidents by incident category', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::byClassification',
                'filters'    => $itilFilters,
            ],
            'grcmanager_securityincident_monthly_trend' => [
                'widgettype' => ['lines', 'areas', 'bars', 'stackedbars'],
                'itemtype'   => "\{$itilItemtype}",
                'label'      => __('Security incidents over 12 months', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::incidentsMonthlyTrend',
                'filters'    => $itilFilters,
            ],
            'grcmanager_securityincident_regulatory_notifications' => [
                'widgettype' => ['articleList'],
                'label'      => __('Regulatory notifications to follow', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::regulatoryNotifications',
            ],
            // Issue #369 : tactiques et techniques MITRE ATT&CK des incidents.
            'grcmanager_securityincident_attack_tactics' => [
                'widgettype' => ['hbar', 'bar', 'multipleNumber', 'pie', 'donut'],
                'label'      => __('Security incidents by MITRE ATT&CK tactic', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::attackTactics',
            ],
            'grcmanager_securityincident_attack_techniques' => [
                'widgettype' => ['hbar', 'bar', 'multipleNumber'],
                'label'      => __('Most frequent MITRE ATT&CK techniques', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::attackTopTechniques',
            ],
            // Issue #370 : tâches de remédiation de l'utilisateur connecté.
            'grcmanager_securityincident_my_remediation_count' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('My open remediation tasks', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::myRemediationTasksCount',
            ],
            'grcmanager_securityincident_my_remediation_list' => [
                'widgettype' => ['articleList'],
                'label'      => __('My remediation tasks', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::myRemediationTasks',
            ],
            // Issue #370 : délais moyens de confinement et de clôture.
            'grcmanager_securityincident_time_to_contain' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Average time to containment (hours)', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::averageTimeToContain',
            ],
            'grcmanager_securityincident_time_to_close' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Average time to closure (hours)', 'grcmanager'),
                'group'      => $group,
                'provider'   => SecuredDashboardCards::class . '::averageTimeToClose',
            ],
            'grcmanager_security_incident_response_time' => [
                'widgettype' => ['bigNumber'],
                'label' => __('Average incident response time (hours)', 'grcmanager'),
                'group' => $group,
                'provider' => SecuredDashboardCards::class . '::securityIncidentResponseTimeHours',
            ],
        ];
    }

    // Cartes des fonctionnalités découvertes (src/Feature/*Feature.php, DashboardCardsProvider) : une
    // nouvelle fonctionnalité ajoute les siennes sans modifier cette liste.
    $own = FeatureRegistry::dashboardCards($own, $group);

    // Issue #1505 (lot 2) : les cartes des objets communs suivent le filtre « Norme ».
    $own = \GlpiPlugin\Grcmanager\Services\Dashboard\StandardDashboardFilter::decorate($own);

    // Issue #143 : seules les cartes que l'utilisateur peut voir sont proposées et calculées.
    return $cards + SecuredDashboardCards::filterCatalog($own);
}

/**
 * Hooks::POST_ITIL_INFO_SECTION callback (registered in setup.php). Renders both accordions
 * absorbed from glpi-security-incidents (ROADMAP.md "Version 2.0") directly in the main ITIL
 * fields panel, exactly where Change/Problem's own native "Analyse"/"Plans" accordions live:
 * "Analyse" (impact/contrôles appliqués/plan de retour arrière, ported unchanged) and
 * "Classification ISO 27001" (catégorie/sévérité/impact C/I/D/cause racine/enseignements tirés/
 * risque lié, the fields merged from the plugin's former lightweight compliance register).
 */
/**
 * Issue #165 : section « Sécurité » dans le panneau principal d'un ticket existant : l'incident de
 * sécurité lié, ou le bouton « Escalader en incident de sécurité » (même action que l'onglet du
 * ticket, front/securityincidentticket.form.php). Rien si le module est désactivé ou sans droit.
 */
function plugin_grcmanager_ticket_security_section(Ticket $ticket): void
{
    global $CFG_GLPI;

    if (
        $ticket->isNewItem()
        || !SecurityIncidentModuleConfig::load()['securityincident_enabled']
        || !PluginGrcmanagerSecurityIncident::canView()
    ) {
        return;
    }

    $incidents = [];
    foreach (\GlpiPlugin\Grcmanager\SecurityIncidentTicket::getIncidentIdsForTicket((int) $ticket->getID()) as $id) {
        $incident = new PluginGrcmanagerSecurityIncident();
        if ($incident->getFromDB($id) && $incident->can($incident->getID(), READ)) {
            $incidents[] = [
                'id'     => $id,
                'name'   => (string) $incident->fields['name'],
                'url'    => PluginGrcmanagerSecurityIncident::getFormURLWithID($id),
                'status' => PluginGrcmanagerSecurityIncident::getStatus((int) $incident->fields['status']),
            ];
        }
    }

    Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/ticket_security_section.html.twig', [
        'incidents'  => $incidents,
        'can_create' => PluginGrcmanagerSecurityIncident::canCreate() && $ticket->can($ticket->getID(), READ),
        'action'     => $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/securityincidentticket.form.php',
        'tickets_id' => (int) $ticket->getID(),
    ]);
}

/**
 * Issue #372 : bandeau des échéances NIS2 / RGPD non encore notifiées, en tête du panneau de
 * l'incident de sécurité (Hooks::PRE_ITIL_INFO_SECTION, setup.php).
 *
 * @param array<string, mixed> $params
 */
function plugin_grcmanager_pre_itil_info_section(array $params): void
{
    $item = $params['item'] ?? null;
    if (!($item instanceof PluginGrcmanagerSecurityIncident) || $item->isNewItem()) {
        return;
    }
    $labels = PluginGrcmanagerSecurityIncident::getRegulatoryLabels();
    $banners = [];
    // Issue #620 : décision motivée de ne pas notifier, inscrite au registre des violations.
    // Issue #600 : DORA et CRA seulement si leur référentiel ou leur option est activé.
    $regulatoryFields = PluginGrcmanagerSecurityIncident::regulatoryFields($item->fields);
    foreach (GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines::banners($regulatoryFields) as $row) {
        $banners[] = $row + ['label' => $labels[$row['key']] ?? $row['key']];
    }
    // Issue #371 : consultation de l'incident, tracée dans le journal d'audit.
    $incidentId = (int) $item->getID();
    // Issue #371 : un administrateur hors du groupe sécurité n'est pas bloqué, mais c'est visible.
    $bypass = GlpiPlugin\Grcmanager\IncidentSecurityGroup::isAdministratorBypass();
    GlpiPlugin\Grcmanager\AuditLog::record(
        'view',
        PluginGrcmanagerSecurityIncident::class,
        $incidentId,
        $incidentId,
        'success',
        $bypass ? ['outside_security_group' => true] : []
    );
    Glpi\Application\View\TemplateRenderer::getInstance()->display('@grcmanager/itil_deadline_banner.html.twig', [
        'banners'   => $banners,
        'reference' => (string) ($item->fields['reference'] ?? ''),
        'severity'  => (string) ($item->fields['severity'] ?? ''),
        'severities' => PluginGrcmanagerSecurityIncident::getSeverities(),
        'category'  => PluginGrcmanagerSecurityIncident::getCategories()[$item->fields['category'] ?? ''] ?? '',
        'source'    => PluginGrcmanagerSecurityIncident::getSources()[$item->fields['source'] ?? ''] ?? '',
        'is_exercise' => (bool) ($item->fields['is_exercise'] ?? false),
        // Issue #370 : frise des phases de réponse.
        'phases'      => GlpiPlugin\Grcmanager\Services\Incident\IncidentPhases::compute($item->fields),
        'phase_labels' => PluginGrcmanagerSecurityIncident::getPhaseLabels(),
        // Issue #372 : compteurs de l'en-tête, vers leurs onglets.
        'counters'     => $item->getHeaderCounters(),
    ]);
}

function plugin_grcmanager_post_itil_info_section(array $params): void
{
    $item = $params['item'] ?? null;
    if ($item instanceof Ticket) {
        plugin_grcmanager_ticket_security_section($item);
        return;
    }
    if (!($item instanceof PluginGrcmanagerSecurityIncident)) {
        return;
    }

    $renderer = Glpi\Application\View\TemplateRenderer::getInstance();
    $rand     = random_int(1, mt_getrandmax());

    $renderer->display('@grcmanager/itil_analysis_section.html.twig', [
        'item' => $item,
        'rand' => $rand,
    ]);

    global $DB;

    $risks = [0 => Dropdown::EMPTY_VALUE];
    foreach ($DB->request(['SELECT' => ['id', 'title'], 'FROM' => \GlpiPlugin\Grcmanager\Risk::getTable()]) as $row) {
        $risks[(int) $row['id']] = $row['title'];
    }

    $renderer->display('@grcmanager/itil_classification_section.html.twig', [
        'item'           => $item,
        'rand'           => $rand,
        'categories'     => PluginGrcmanagerSecurityIncident::getCategories(),
        'severities'     => PluginGrcmanagerSecurityIncident::getSeverities(),
        'sources'        => PluginGrcmanagerSecurityIncident::getSources(),
        'cia_axes'       => PluginGrcmanagerSecurityIncident::getCiaAxisLabels(),
        'risks'          => $risks,
        'risk_type_name' => \GlpiPlugin\Grcmanager\Risk::getTypeName(1),
    ]);

    // Issue #370 : phases de réponse NIST horodatées.
    $renderer->display('@grcmanager/itil_phases_section.html.twig', [
        'item'   => $item,
        'phases' => GlpiPlugin\Grcmanager\Services\Incident\IncidentPhases::compute($item->fields),
        'labels' => PluginGrcmanagerSecurityIncident::getPhaseLabels(),
        'editable' => GlpiPlugin\Grcmanager\Services\Incident\IncidentPhases::EDITABLE,
    ]);

    // Issue #128 : délais de notification réglementaires (NIS2, RGPD). Issue #600 : DORA, CRA.
    $renderer->display('@grcmanager/itil_regulatory_section.html.twig', [
        'item'        => $item,
        'rand'        => $rand,
        'deadlines'   => GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines::compute(
            PluginGrcmanagerSecurityIncident::regulatoryFields($item->fields)
        ),
        'dora_enabled' => \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::isEnabled(
            \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::DORA
        ),
        // Issue #1894 : évaluation guidée du caractère majeur (onglet de l'incident).
        'dora_tab_url' => $item->isNewItem() ? null : \GlpiPlugin\Grcmanager\TabLink::forItem(
            PluginGrcmanagerSecurityIncident::class,
            (int) $item->getID(),
            \GlpiPlugin\Grcmanager\DoraClassification::class
        ),
        'cra_enabled'  => \GlpiPlugin\Grcmanager\Services\Incident\CraReportingConfig::isEnabled(),
        // Issue #617 : critères d'incident important du règlement d'exécution (UE) 2024/2690 (articles 3 à 14).
        'nis2_2690_criteria' => \GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::isEnabled(
            \GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection::NIS2_2690
        ) ? \GlpiPlugin\Grcmanager\Services\Incident\Nis2SignificantIncidentCriteria::describe() : null,
        'nis2_2690_source'   => \GlpiPlugin\Grcmanager\Services\Control\Nis2ImplementingCatalogDefaults::SOURCE_URL,
        'cra_types'    => PluginGrcmanagerSecurityIncident::getCraReportTypes(),
        // Issue #1888 : incident grave d'un système d'IA (null : référentiel ou option désactivé).
        'ai_act'      => \GlpiPlugin\Grcmanager\AiActIncident::sectionData($item),
        // Issue #620 : fiche du registre des violations (droit RGPD), ou proposition de l'y inscrire.
        'breach'      => \GlpiPlugin\Grcmanager\DataBreach::canView()
            ? \GlpiPlugin\Grcmanager\DataBreach::incidentLink($item) : null,
        'labels'      => PluginGrcmanagerSecurityIncident::getRegulatoryLabels(),
        'done_fields' => array_map(
            static fn (array $deadline): string => $deadline[2],
            GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines::DEADLINES
        ),
    ]);
}

/**
 * Issue #128 : supprime les liens ticket <-> incident de sécurité quand l'un des deux est
 * supprimé définitivement (Hooks::ITEM_PURGE, setup.php).
 */
function plugin_grcmanager_purge_security_incident_links(CommonDBTM $item): void
{
    global $DB;

    // Issue #371 : suppression définitive d'un incident, tracée dans le journal d'audit.
    if ($item instanceof PluginGrcmanagerSecurityIncident) {
        plugin_grcmanager_audit_purge($item);
    }

    // Issue #1907 : un ticket supprimé définitivement emporte son exception de conservation.
    \GlpiPlugin\Grcmanager\Services\Retention\RetentionExceptions::forgetItem($item);
    // Issue #375 : un incident ou un ticket supprimé définitivement n'est plus cité par le registre.
    \GlpiPlugin\Grcmanager\ProcessingActivity::forgetItem($item);
    // Issue #620 : la violation reste au registre, sans lien vers l'incident supprimé.
    \GlpiPlugin\Grcmanager\DataBreach::forgetIncident($item);
    // Issue #1507 (lot 6) : le retour client reste au registre, sans lien vers le ticket supprimé.
    \GlpiPlugin\Grcmanager\CustomerFeedback::forgetTicket($item);
    // Issue #1899 : la communication de données reste au registre, sans lien vers le ticket supprimé.
    \GlpiPlugin\Grcmanager\DataDisclosure::forgetTicket($item);

    $field = $item instanceof Ticket ? 'tickets_id' : 'plugin_grcmanager_securityincidents_id';
    if ($DB->tableExists(\GlpiPlugin\Grcmanager\SecurityIncidentTicket::TABLE)) {
        $DB->delete(\GlpiPlugin\Grcmanager\SecurityIncidentTicket::TABLE, [$field => (int) $item->getID()]);
    }
}

/**
 * Hooks::ITEM_CAN sur Document (setup.php), voir \GlpiPlugin\Grcmanager\RestrictedDocument::itemCan().
 */
function plugin_grcmanager_restricted_document_can(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\RestrictedDocument::itemCan($item);
}

/**
 * Hooks::ITEM_ADD sur Document_Item (setup.php), voir
 * \GlpiPlugin\Grcmanager\RestrictedDocument::onDocumentItemAdd().
 */
function plugin_grcmanager_restricted_document_item_add(CommonDBTM $item): void
{
    if ($item instanceof Document_Item) {
        \GlpiPlugin\Grcmanager\RestrictedDocument::onDocumentItemAdd($item);
        // Issue #371 : document joint à un incident, tracé dans le journal d'audit et scellé.
        plugin_grcmanager_audit_add($item);
        \GlpiPlugin\Grcmanager\SecurityIncidentEvidence::onDocumentLinked($item);
    }
}

/**
 * Issue #371 : journal d'audit des incidents de sécurité (hooks ITEM_*, voir setup.php).
 */
function plugin_grcmanager_audit_event(CommonDBTM $item, string $action): void
{
    $incidentId = GlpiPlugin\Grcmanager\Services\Incident\AuditedItems::incidentOf($item);
    if ($incidentId === null) {
        return;
    }
    $isIncident = $item instanceof PluginGrcmanagerSecurityIncident;
    $details = [];
    if ($action === 'update' && $item->updates !== []) {
        $details['fields'] = array_values($item->updates);
    }
    $linkActions = ['create' => 'add_link', 'purge' => 'remove_link'];
    GlpiPlugin\Grcmanager\AuditLog::record(
        $isIncident ? $action : ($linkActions[$action] ?? $action),
        $item::class,
        (int) $item->getID(),
        $incidentId,
        'success',
        $details,
        // Incident supprimé : sa ligne n'est plus en base.
        $isIncident ? (int) ($item->fields['entities_id'] ?? 0) : null
    );
}

function plugin_grcmanager_audit_add(CommonDBTM $item): void
{
    plugin_grcmanager_audit_event($item, 'create');
}

function plugin_grcmanager_audit_update(CommonDBTM $item): void
{
    plugin_grcmanager_audit_event($item, 'update');
}

function plugin_grcmanager_audit_delete(CommonDBTM $item): void
{
    plugin_grcmanager_audit_event($item, 'delete');
}

function plugin_grcmanager_audit_restore(CommonDBTM $item): void
{
    plugin_grcmanager_audit_event($item, 'restore');
}

function plugin_grcmanager_audit_purge(CommonDBTM $item): void
{
    plugin_grcmanager_audit_event($item, 'purge');
    // Issue #375 : un seul rappel de purge par type : les liens du registre des traitements aussi.
    \GlpiPlugin\Grcmanager\ProcessingActivity::forgetItem($item);
    // Issue #371 : document retiré d'un incident, conservé au registre des preuves.
    if ($item instanceof Document_Item) {
        \GlpiPlugin\Grcmanager\SecurityIncidentEvidence::onDocumentUnlinked($item);
    }
}

/**
 * Issue #371 : fichier d'un document remplacé, inscrit à nouveau au registre des preuves.
 */
function plugin_grcmanager_evidence_document_update(CommonDBTM $item): void
{
    if ($item instanceof Document) {
        \GlpiPlugin\Grcmanager\SecurityIncidentEvidence::onDocumentUpdated($item);
    }
}

/**
 * Hooks::ADD_DEFAULT_WHERE (setup.php), voir \GlpiPlugin\Grcmanager\RestrictedDocument::addDefaultWhere().
 *
 * @param array{0: string, 1: array<mixed>} $params
 * @return array{0: string, 1: array<mixed>}
 */
function plugin_grcmanager_restricted_documents_where(array $params): array
{
    // Issue #371 : cloisonnement de la liste des incidents de sécurité.
    if (($params[0] ?? '') === PluginGrcmanagerSecurityIncident::class) {
        return [$params[0], \GlpiPlugin\Grcmanager\SecurityIncidentTeam::restrictSearch((array) $params[1])];
    }

    // Issue #1529 : objets communs filtrés par les normes de la session.
    if (in_array($params[0] ?? '', \GlpiPlugin\Grcmanager\ItemStandard::ITEMTYPES, true)) {
        $itemtype = (string) $params[0];

        return [$itemtype, \GlpiPlugin\Grcmanager\ItemStandard::restrictSearch($itemtype, (array) $params[1])];
    }

    return \GlpiPlugin\Grcmanager\RestrictedDocument::addDefaultWhere($params);
}

/**
 * Hooks::ITEM_PURGE sur Document (setup.php) : le registre ne garde pas de document disparu.
 */
function plugin_grcmanager_forget_restricted_document(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\RestrictedDocument::forget($item);
    // Issue #1907 : et son exception de conservation.
    \GlpiPlugin\Grcmanager\Services\Retention\RetentionExceptions::forgetItem($item);
    // Issue #1896 : ni une ressource de reprise d'un processus métier.
    \GlpiPlugin\Grcmanager\RecoveryResource::forgetItem($item);
    // Issue #1691 : un document confié reste au registre des biens confiés, sans lien.
    \GlpiPlugin\Grcmanager\EntrustedProperty::forgetItem($item);
}

/**
 * Issue #377 : Hooks::ITEM_PURGE sur les éléments liables à un processus métier (setup.php).
 */
function plugin_grcmanager_forget_business_process_item(CommonDBTM $item): void
{
    global $DB;

    $table = \GlpiPlugin\Grcmanager\BusinessProcessItem::getTable();
    if ($DB->tableExists($table)) {
        $DB->delete($table, ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]);
    }
    // Issue #377, troisième étape : un seul rappel de purge par type, et ces types sont tous
    // classables : la classification C/I/D (RTO, RPO) de l'élément disparaît avec lui.
    \GlpiPlugin\Grcmanager\AssetClassification::forgetItem($item);
    // Issue #375 : un seul rappel de purge par type : les liens du registre des traitements aussi.
    \GlpiPlugin\Grcmanager\ProcessingActivity::forgetItem($item);
    // Issue #540 : et les champs DORA d'un fournisseur.
    \GlpiPlugin\Grcmanager\DoraRegister::forgetItem($item);
    // Issue #777 : et la fiche « développement sécurisé » d'une application.
    \GlpiPlugin\Grcmanager\ApplicationSecurity::forgetItem($item);
    // Issue #1688 : et son analyse des menaces.
    \GlpiPlugin\Grcmanager\ThreatModel::forgetItem($item);
    // Issue #622 : et sa fiche « usage autorisé ».
    \GlpiPlugin\Grcmanager\ApprovedApplication::forgetItem($item);
    // Issue #1900 : et ses objectifs, arrêts et plan de capacité de service.
    \GlpiPlugin\Grcmanager\ServiceAssurance::forgetItem($item);
    // Issue #1095 : et ses liens vers les risques généraux (fournisseurs, actifs).
    \GlpiPlugin\Grcmanager\Risk::forgetLinkedItem($item);
    // Issue #1329 : et les données métier qu'il stockait ou traitait (mêmes types d'éléments).
    \GlpiPlugin\Grcmanager\BusinessDataItem::forgetItem($item);
    // Issue #1871 : ni un équipement d'une zone ou d'un conduit IEC 62443.
    \GlpiPlugin\Grcmanager\Iec62443ZoneItem::forgetItem($item);
    // Issue #1873 : ni un élément d'un objet cible d'IT-Grundschutz.
    \GlpiPlugin\Grcmanager\GrundschutzObjectItem::forgetItem($item);
    // Issue #1896 : ni une ressource de reprise d'un processus métier.
    \GlpiPlugin\Grcmanager\RecoveryResource::forgetItem($item);
    // Issue #1507 : et son plan d'étalonnage, ou son lien vers un élément de sortie non conforme.
    plugin_grcmanager_forget_quality_item($item);
}

/**
 * Issue #1826 : Hooks::ITEM_PURGE sur les utilisateurs (setup.php) : son journal de consultation des
 * politiques est supprimé (données personnelles).
 */
function plugin_grcmanager_forget_user(CommonDBTM $item): void
{
    // Issue #1897 : ses réponses aux alertes de crise restent comptées, sans lien avec le compte.
    \GlpiPlugin\Grcmanager\CrisisAlert::forgetUser((int) $item->getID());
    \GlpiPlugin\Grcmanager\PolicyConsultation::purgeUser((int) $item->getID());
    // Issue #1907 : et son exception de conservation.
    \GlpiPlugin\Grcmanager\Services\Retention\RetentionExceptions::forgetItem($item);
    // Issue #1823 : et ses téléchargements de documents notés (journal facultatif).
    \GlpiPlugin\Grcmanager\DocumentDownload::purgeUser((int) $item->getID());
    // Issue #1896 : ni une ressource de reprise d'un processus métier.
    \GlpiPlugin\Grcmanager\RecoveryResource::forgetItem($item);
}

/**
 * Issue #1896 : Hooks::ITEM_PURGE sur les groupes et les lieux (setup.php).
 */
function plugin_grcmanager_forget_recovery_resource(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\RecoveryResource::forgetItem($item);
    // Issue #1873 : ni un lieu d'un objet cible d'IT-Grundschutz.
    \GlpiPlugin\Grcmanager\GrundschutzObjectItem::forgetItem($item);
}

/**
 * Issue #1889 : Hooks::ITEM_PURGE sur les systèmes d'IA (setup.php).
 */
function plugin_grcmanager_forget_ai_system(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\AiSystemImpact::forgetSystem((int) $item->getID());
}

/**
 * Issue #777 : Hooks::ITEM_PURGE sur les changements (setup.php).
 */
function plugin_grcmanager_forget_release_validation(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\ReleaseValidation::forgetItem($item);
}

/**
 * Issue #375 : Hooks::ITEM_PURGE sur les éléments cités par le registre des traitements (setup.php).
 */
function plugin_grcmanager_forget_processing_activity_item(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\ProcessingActivity::forgetItem($item);
    \GlpiPlugin\Grcmanager\DoraRegister::forgetItem($item);
    plugin_grcmanager_forget_quality_item($item);
}

/**
 * Issue #1507 : Hooks::ITEM_PURGE sur les matériels, les fournisseurs et les éléments liables à un
 * élément de sortie non conforme (setup.php) : le plan d'étalonnage et son historique disparaissent
 * avec le matériel, les évaluations qualité avec le fournisseur ; l'élément non conforme reste au
 * registre, sans lien.
 */
function plugin_grcmanager_forget_quality_item(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\CalibrationPlan::forgetAsset($item);
    // Issue #2004 : et la déclaration de sauvegarde de la clé de récupération d'un ordinateur.
    \GlpiPlugin\Grcmanager\DiskEncryption::forgetComputer($item);
    \GlpiPlugin\Grcmanager\NonconformingOutput::forgetItem($item);
    // Issue #1876 : les étapes ISO/IEC 27036 suivies pour un fournisseur partent avec lui.
    \GlpiPlugin\Grcmanager\Iso27036Relationship::forgetSupplier($item);
    // Issue #1507 (lot 7) : et les évaluations qualité d'un fournisseur.
    \GlpiPlugin\Grcmanager\SupplierQualityEvaluation::forgetSupplier($item);
    // Issue #1813 : et sa qualification SecNumCloud.
    \GlpiPlugin\Grcmanager\SupplierSecNumCloud::forgetSupplier($item);
    // Issue #1691 : un bien confié reste au registre, sans lien vers l'élément ou le fournisseur.
    \GlpiPlugin\Grcmanager\EntrustedProperty::forgetItem($item);
    // Issue #1867 : la criticité et les certifications d'un fournisseur partent avec lui.
    \GlpiPlugin\Grcmanager\SupplierCriticality::forgetSupplier($item);
}

/**
 * Issue #1878 : Hooks::PRE_ITEM_PURGE sur les systèmes d'IA (setup.php).
 */
function plugin_grcmanager_forget_ai_system_risks(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\AiSystemRisk::forgetSystem((int) $item->getID());
}

/**
 * Issue #540 : Hooks::ITEM_PURGE sur les contrats (setup.php) : le contrat quitte le registre DORA.
 */
function plugin_grcmanager_forget_dora_item(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\DoraRegister::forgetItem($item);
    \GlpiPlugin\Grcmanager\ProcessingActivity::forgetItem($item);
    plugin_grcmanager_forget_quality_item($item);
}

/**
 * Issue #141 : Hooks::ITEM_ADD sur Ticket (setup.php), voir \GlpiPlugin\Grcmanager\PeriodicReview::onTicketAdd().
 */
function plugin_grcmanager_periodic_review_ticket_add(CommonDBTM $item): void
{
    if ($item instanceof Ticket) {
        \GlpiPlugin\Grcmanager\PeriodicReview::onTicketAdd($item);
    }
}

/**
 * Issue #141 : Hooks::ITEM_UPDATE sur Ticket (setup.php), voir \GlpiPlugin\Grcmanager\PeriodicReview::onTicketUpdate().
 */
function plugin_grcmanager_periodic_review_ticket_update(CommonDBTM $item): void
{
    if ($item instanceof Ticket) {
        \GlpiPlugin\Grcmanager\PeriodicReview::onTicketUpdate($item);
    }
}

/**
 * Issue #862 (lot 3) : un Problème qui passe à Résolu ou Clos repasse en Opérationnel les services
 * affichés qui lui sont liés, si le retour automatique est activé dans les réglages de l'état des
 * services ; les abonnés reçoivent la notification GLPI habituelle.
 */
function plugin_grcmanager_service_status_problem_update(CommonDBTM $item): void
{
    if ($item instanceof Problem) {
        \GlpiPlugin\Grcmanager\ServiceStatus::onProblemUpdate($item);
    }
}

/**
 * Issue #165 : action groupée « Qualifier en incident de sécurité » sur la liste des tickets
 * (Hooks::USE_MASSIVE_ACTION, setup.php), si le module est actif et la personne peut créer un incident.
 *
 * @return array<string, string>
 */
function plugin_grcmanager_MassiveActions(string $itemtype): array
{
    if (
        $itemtype !== Ticket::class
        || !SecurityIncidentModuleConfig::load()['securityincident_enabled']
        || !PluginGrcmanagerSecurityIncident::canCreate()
    ) {
        return [];
    }

    return [
        \GlpiPlugin\Grcmanager\SecurityIncidentTicket::class . MassiveAction::CLASS_ACTION_SEPARATOR . 'qualify'
            => Fragment::text(__('Qualify as a security incident', 'grcmanager'), 'ti-shield-plus'),
    ];
}

/**
 * Issue #610 : filtre de la SoA sur un attribut des mesures (Hooks::AUTO_ADD_WHERE, appelé par la
 * recherche de GLPI pour les types du plugin). Une mesure porte plusieurs valeurs par attribut :
 * « est » cherche la valeur dans la liste stockée, « n'est pas » l'exclut.
 *
 * @return array<string, mixed>|string critères, ou '' pour laisser GLPI traiter l'option
 */
function plugin_grcmanager_addWhere($link, $nott, $itemtype, $ID, $val, $searchtype)
{
    // Issue #1505 (lot 2) : option « Normes » des objets communs.
    $standards = \GlpiPlugin\Grcmanager\ItemStandardSearch::addWhere(
        (string) $itemtype,
        (int) $ID,
        $val,
        (string) $searchtype,
        (bool) $nott
    );
    if ($standards !== null) {
        return $standards;
    }
    if ($itemtype !== \GlpiPlugin\Grcmanager\Control::class) {
        return '';
    }

    return \GlpiPlugin\Grcmanager\Control::attributeSearchCriteria(
        (int) $ID,
        (string) $val,
        (string) $searchtype,
        (bool) $nott
    ) ?? '';
}

/**
 * Issue #1200 : un projet supprimé définitivement n'est plus un élément d'un plan de traitement de
 * risque (Hooks::ITEM_PURGE sur Project, setup.php) ; l'action redevient une action libre.
 */
function plugin_grcmanager_forget_treatment_item(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\RiskTreatmentItem::forgetItem($item);
    // Issue #1690 : un projet supprimé n'est plus lié aux dossiers de conception (ISO 9001, 8.3).
    \GlpiPlugin\Grcmanager\DesignProject::forgetProject($item);
    // Issue #1868 : qualification, visas et liens des tâches de sécurité du projet.
    \GlpiPlugin\Grcmanager\ProjectSecurity::forgetItem($item);
}

/** Issue #2058 : responsables de norme propres à une entité supprimée. */
function plugin_grcmanager_forget_entity(CommonDBTM $item): void
{
    \GlpiPlugin\Grcmanager\StandardManagers::forgetEntity((int) $item->getID());
}

/** Issue #2058 : une adresse générique ne reçoit qu'un message court, quel que soit le modèle choisi. */
function plugin_grcmanager_generic_address_message(QueuedNotification $item): void
{
    \GlpiPlugin\Grcmanager\Services\Notification\GenericAddressMessage::replaceQueued($item);
}

function plugin_grcmanager_install(): bool
{
    $migration = new Migration(PLUGIN_GRCMANAGER_VERSION);

    // Issue #1800 : copie des tables du plugin avant la migration (MariaDB n'annule pas une
    // modification de structure). Après un échec, la copie d'avant l'échec est gardée telle quelle.
    $snapshot = MigrationSnapshot::beforeMigrationTables(PLUGIN_GRCMANAGER_VERSION);
    if ($snapshot['action'] === SnapshotPolicy::ACTION_CREATE) {
        $migration->displayMessage(sprintf(
            __('Copy of the plugin tables made before the migration: %1$d tables, %2$d rows.', 'grcmanager'),
            $snapshot['tables'],
            $snapshot['rows']
        ));
    } elseif ($snapshot['action'] === SnapshotPolicy::ACTION_KEEP) {
        $migration->displayMessage(__(
            'The copy of the plugin tables made before the previous, failed migration attempt is kept unchanged.',
            'grcmanager'
        ));
    }

    $installed = (new Installer())->install($migration);
    if ($installed) {
        MigrationSnapshot::markMigrationTablesDone(PLUGIN_GRCMANAGER_VERSION);
        // Issue #1860 : version des données, que GLPI ne garde pas (il note celle des fichiers dès
        // qu'ils changent, avant la migration).
        MigrationSnapshot::recordDataVersion(PLUGIN_GRCMANAGER_VERSION);
    }

    return $installed;
}

function plugin_grcmanager_uninstall(): bool
{
    // Issue #1800 : export des données avant tout effacement ; une exception arrête la
    // désinstallation si l'export échoue (GLPI ignore la valeur rendue par cette fonction).
    UninstallBackup::exportOrRefuse();

    $migration = new Migration(PLUGIN_GRCMANAGER_VERSION);
    // Issue #1064 : état de la vérification de version gardé dans le cache de GLPI.
    \GlpiPlugin\Grcmanager\PluginVersion::uninstall('grcmanager');

    $uninstalled = (new Installer())->uninstall($migration);
    MigrationSnapshot::dropCopyTablesAfterUninstall();
    MigrationSnapshot::forgetDataVersion();

    return $uninstalled;
}
