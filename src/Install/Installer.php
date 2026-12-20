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

namespace GlpiPlugin\Grcmanager\Install;

use CronTask;
use DBConnection;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\CrisisExerciseReview;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetComplianceEvent;
use GlpiPlugin\Grcmanager\NotificationTargetEvidence;
use GlpiPlugin\Grcmanager\NotificationTargetTraining;
use GlpiPlugin\Grcmanager\NotificationTargetWaiver;
use GlpiPlugin\Grcmanager\ReleaseValidation;
use GlpiPlugin\Grcmanager\Services\Audit\CertificationAuditRules;
use GlpiPlugin\Grcmanager\Services\Clause\IsmsClauseCatalog;
use GlpiPlugin\Grcmanager\Services\Control\ControlAttributeCatalog;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService;
use GlpiPlugin\Grcmanager\Services\DefaultSearchColumns;
use GlpiPlugin\Grcmanager\Services\Incident\LegacySecurityIncidentMigrator;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use GlpiPlugin\Grcmanager\Services\Notification\MoCatalog;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationHtml;
use GlpiPlugin\Grcmanager\Services\Notification\NotificationTemplateDefaults;
use GlpiPlugin\Grcmanager\Services\Cve\NvdConfigDefaults;
use GlpiPlugin\Grcmanager\Services\Review\PeriodicReviewCatalog;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixDefaults;
use GlpiPlugin\Grcmanager\Waiver;
use Migration;
use Notification;
use NotificationTemplate;
use PluginGrcmanagerSecurityIncident;
use ProfileRight;

/**
 * Handles plugin install/uninstall. Kept out of hook.php so it can evolve (and be
 * integration-tested) without touching the GLPI entry point.
 *
 * NOTE: relies on GLPI core classes (Migration, ProfileRight, DBConnection, global $DB) that are
 * only available inside a running GLPI instance, same exclusion rationale as the sibling plugin
 * glpi-vulnerability-manager, see phpstan.neon.dist.
 */
final class Installer
{
    public const RIGHT_NAME = 'plugin_grcmanager';

    // Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : droits dédiés de l'objet
    // ITIL fusionné, distincts de RIGHT_NAME ci-dessus - voir le commentaire dans install().
    public const SECURITY_INCIDENT_RIGHT = 'plugin_grcmanager_securityincident';

    public const SECURITY_INCIDENT_RULE_RIGHT = 'rule_grcmanager_securityincident';

    // Registres sensibles (registre des risques et risques fournisseurs, plans de traitement,
    // vulnérabilités du parc, matrice des flux réseau) : la « carte au trésor » d'un attaquant,
    // séparée du droit général du SMSI pour ne la donner qu'au RSSI et aux propriétaires de risques.
    public const SENSITIVE_RIGHT = 'plugin_grcmanager_sensitive';

    // Issue #1511 : signalement de risques en libre-service (lecture : ses propres signalements ;
    // création : en déposer un). Créé une seule fois par Install\ReportedRiskTables, avec lecture et
    // création pour chaque profil existant (rien ne change pour personne), puis réglé par profil.
    public const REPORT_RISK_RIGHT = 'plugin_grcmanager_report_risk';

    // Issue #375 : registre des traitements de données personnelles (RGPD). Droit à part des
    // registres sensibles : le DPO n'a pas à voir les risques ni la matrice des flux, et le RSSI
    // n'a pas d'office accès à la description des traitements.
    public const GDPR_RIGHT = 'plugin_grcmanager_gdpr';

    // Issue #377 : continuité d'activité (processus métier et analyses d'impact sur l'activité).
    // Droit distinct pour le responsable du plan de continuité ; à sa création, il reprend pour
    // chaque profil la valeur du droit des registres sensibles (la carte des processus critiques et
    // de leurs dépendances en est un).
    public const CONTINUITY_RIGHT = 'plugin_grcmanager_continuity';

    // Table-name derivation confirmed against a real GLPI 11 instance by the sibling plugins of
    // this same author (glpi-vulnerability-manager, assetsign-glpi): the class-name suffix is
    // lowercased and concatenated as one block (no underscore inserted at camelCase boundaries).
    private const RISKS_TABLE = 'glpi_plugin_grcmanager_risks';

    // Sprint 2 (matrice de risque administrable), same derivation rule.
    private const RISK_MATRIX_CONFIG_TABLE = 'glpi_plugin_grcmanager_riskmatrixconfig';

    // Enrichissement CVE via NVD : réglages administrables (interrupteur, seuil d'alerte CVSS),
    // même schéma mono-ligne (id=1) que RISK_MATRIX_CONFIG_TABLE ci-dessus.
    private const NVD_CONFIG_TABLE = 'glpi_plugin_grcmanager_nvdconfig';

    // Cache d'enrichissement NVD, une ligne par CVE (pas par référence d'incident : plusieurs
    // incidents peuvent citer la même CVE, les données NVD ne dépendent que de l'identifiant),
    // voir GlpiPlugin\Grcmanager\Services\Cve\NvdCveEnrichmentService.
    private const CVE_ENRICHMENTS_TABLE = 'glpi_plugin_grcmanager_cveenrichments';

    // Corrélation CPE des CVE avec le parc GLPI : catalogue de correspondance produit (cf.
    // ROADMAP.md, \GlpiPlugin\Grcmanager\CanonicalProduct et ses deux tables satellites ci-dessous).
    private const CANONICAL_PRODUCTS_TABLE = 'glpi_plugin_grcmanager_canonicalproducts';

    private const CPE_REFERENCES_TABLE = 'glpi_plugin_grcmanager_cpereferences';

    private const PRODUCT_ALIASES_TABLE = 'glpi_plugin_grcmanager_productaliases';

    // Sprint 3 (Déclaration d'Applicabilité / SoA, clause 6.1.3), same derivation rule.
    private const CONTROLS_TABLE = 'glpi_plugin_grcmanager_controls';

    // Issue #113 (exigences du SMSI, articles 4 à 10), same table-name derivation rule.
    private const ISMS_REQUIREMENTS_TABLE = 'glpi_plugin_grcmanager_ismsrequirements';

    // Issue #112 (approbation de la SoA par la direction) : versions figées + approbateurs.
    private const SOA_VERSIONS_TABLE = 'glpi_plugin_grcmanager_soaversions';
    private const SOA_VERSIONS_USERS_TABLE = 'glpi_plugin_grcmanager_soaversions_users';

    // Many-to-many link table, `<left>_<right>` naming after the `glpi_plugin_grcmanager_` prefix
    // (both sides already lowercased+concatenated class-name suffixes), matching GLPI core's own
    // `Left_Right` relation-table convention (e.g. glpi_documents_items).
    private const CONTROLS_RISKS_TABLE = 'glpi_plugin_grcmanager_controls_risks';
    // Issue #609 : mesures compensatoires d'une exclusion, autres mesures de la même SoA.
    private const CONTROLS_COMPENSATIONS_TABLE = 'glpi_plugin_grcmanager_controls_compensations';

    // Sprint 4 (audits internes et CAPA, clause 9.2/10.2), same table-name derivation rule.
    private const AUDITS_TABLE = 'glpi_plugin_grcmanager_audits';
    private const NONCONFORMITIES_TABLE = 'glpi_plugin_grcmanager_nonconformities';
    private const AUDITS_CONTROLS_TABLE = 'glpi_plugin_grcmanager_audits_controls';
    // Issue #538 : demandes de preuves d'un audit, pièces fournies et accès de l'auditeur.
    private const AUDIT_EVIDENCE_REQUESTS_TABLE = 'glpi_plugin_grcmanager_auditevidencerequests';
    private const AUDIT_EVIDENCE_PIECES_TABLE = 'glpi_plugin_grcmanager_auditevidencepieces';
    private const AUDITOR_ACCESSES_TABLE = 'glpi_plugin_grcmanager_auditoraccesses';
    // Issue #606 : grille d'audit interne (lignes, preuves examinées) et modèles de grille.
    private const AUDIT_CHECKLIST_ITEMS_TABLE = 'glpi_plugin_grcmanager_auditchecklistitems';
    private const AUDIT_CHECKLIST_DOCUMENTS_TABLE = 'glpi_plugin_grcmanager_auditchecklistitems_documents';
    private const AUDIT_CHECKLIST_TEMPLATES_TABLE = 'glpi_plugin_grcmanager_auditchecklisttemplates';
    private const AUDIT_CHECKLIST_TEMPLATE_ITEMS_TABLE = 'glpi_plugin_grcmanager_auditchecklisttemplateitems';

    // Sprint 5 (risques fournisseurs/tiers), same table-name derivation rule.
    private const SUPPLIER_RISKS_TABLE = 'glpi_plugin_grcmanager_supplierrisks';

    // Sprint 6 (formations et revues de direction, clauses 7.2/7.3/9.3), same table-name
    // derivation rule.
    private const TRAININGS_TABLE = 'glpi_plugin_grcmanager_trainings';
    private const TRAININGS_USERS_TABLE = 'glpi_plugin_grcmanager_trainings_users';

    // Issue #126 (revue périodique des accès), même dérivation de nom de table.
    private const ACCESS_REVIEWS_TABLE = 'glpi_plugin_grcmanager_accessreviews';
    private const ACCESS_REVIEWS_USERS_TABLE = 'glpi_plugin_grcmanager_accessreviews_users';
    private const MANAGEMENT_REVIEWS_TABLE = 'glpi_plugin_grcmanager_managementreviews';
    private const MANAGEMENT_REVIEWS_USERS_TABLE = 'glpi_plugin_grcmanager_managementreviews_users';

    // Issue #25 (lien registre de risques <-> actifs GLPI/CMDB), même dérivation de nom de table.
    private const RISKS_ITEMS_TABLE = 'glpi_plugin_grcmanager_risks_items';

    // Issue #26 (classification Confidentialité/Intégrité/Disponibilité des actifs), même
    // dérivation de nom de table (suffixe de classe en minuscules, sans underscore ajouté à la
    // frontière camelCase) que toutes les autres tables ci-dessus.
    private const ASSET_CLASSIFICATIONS_TABLE = 'glpi_plugin_grcmanager_assetclassifications';

    // Issue #28 (bibliothèque de politiques de sécurité versionnées, A.5.1), même dérivation de
    // nom de table que toutes les autres tables ci-dessus.
    private const POLICIES_TABLE = 'glpi_plugin_grcmanager_policies';
    // Issue #535 : public cible des politiques, campagnes de prise de connaissance et confirmations.
    // Issue #601 : délais de correction des vulnérabilités du parc, et CVE couvertes par une dérogation.
    private const PARK_CVE_REMEDIATIONS_TABLE = 'glpi_plugin_grcmanager_parkcveremediations';
    // Issue #704 : fin de vie des logiciels, systèmes et firmwares (endoflife.date).
    private const ENDOFLIFE_CYCLES_TABLE = 'glpi_plugin_grcmanager_endoflifecycles';
    private const ENDOFLIFE_MAPPINGS_TABLE = 'glpi_plugin_grcmanager_endoflifemappings';
    // Issue #542 : actions décidées en revue de direction, et dossiers préparatoires générés.
    private const MANAGEMENT_REVIEW_ACTIONS_TABLE = 'glpi_plugin_grcmanager_managementreviewactions';
    private const MANAGEMENT_REVIEW_DOSSIERS_TABLE = 'glpi_plugin_grcmanager_managementreviewdossiers';
    private const WAIVERS_CVES_TABLE = 'glpi_plugin_grcmanager_waivers_cves';
    private const POLICY_AUDIENCES_TABLE = 'glpi_plugin_grcmanager_policyaudiences';
    private const POLICY_CAMPAIGNS_TABLE = 'glpi_plugin_grcmanager_policycampaigns';
    private const POLICY_CAMPAIGNS_USERS_TABLE = 'glpi_plugin_grcmanager_policycampaigns_users';
    // Issue #611 : versions soumises à approbation, réponses des approbateurs, approbateurs désignés.
    private const POLICY_VERSIONS_TABLE = 'glpi_plugin_grcmanager_policyversions';
    private const POLICY_VERSIONS_USERS_TABLE = 'glpi_plugin_grcmanager_policyversions_users';
    private const POLICY_APPROVERS_TABLE = 'glpi_plugin_grcmanager_policyapprovers';
    // Issue #540 : registre d'informations DORA (champs propres à DORA des fournisseurs, contrats et
    // processus métier de GLPI, fonctions soutenues et chaîne de sous-traitance).
    private const DORA_PROVIDERS_TABLE = 'glpi_plugin_grcmanager_doraproviders';
    private const DORA_ARRANGEMENTS_TABLE = 'glpi_plugin_grcmanager_doraarrangements';
    private const DORA_ARRANGEMENT_FUNCTIONS_TABLE = 'glpi_plugin_grcmanager_doraarrangements_functions';
    private const DORA_SUBCONTRACTORS_TABLE = 'glpi_plugin_grcmanager_dorasubcontractors';
    private const DORA_FUNCTIONS_TABLE = 'glpi_plugin_grcmanager_dorafunctions';
    // Issue #620 : registre des violations de données personnelles (RGPD, article 33.5) et traitements
    // concernés.
    private const DATA_BREACHES_TABLE = 'glpi_plugin_grcmanager_databreaches';
    private const DATA_BREACHES_ACTIVITIES_TABLE = 'glpi_plugin_grcmanager_databreaches_processingactivities';

    // Issue #30 (registre des obligations légales/réglementaires/contractuelles), même dérivation
    // de nom de table que toutes les autres tables ci-dessus.
    private const COMPLIANCE_OBLIGATIONS_TABLE = 'glpi_plugin_grcmanager_complianceobligations';

    // Issue #32 (objectifs ISMS et suivi de KPI dans le temps, clause 6.2), même dérivation de nom
    // de table que toutes les autres ci-dessus.
    private const OBJECTIVES_TABLE = 'glpi_plugin_grcmanager_objectives';
    private const OBJECTIVE_MEASUREMENTS_TABLE = 'glpi_plugin_grcmanager_objectivemeasurements';
    private const MANAGEMENT_REVIEWS_OBJECTIVES_TABLE
        = 'glpi_plugin_grcmanager_managementreviews_objectives';

    // Issue #29 (registre des incidents de sécurité de l'information, A.5.24-27). Absorption de
    // glpi-security-incidents (ROADMAP.md "Version 2.0") : ce nom de table reste inchangé, mais son
    // schéma change du tout au tout (objet ITIL complet au lieu d'un simple registre CommonDBTM) -
    // voir la migration légère->fusionnée dans install() ci-dessous, qui renomme l'ancien contenu
    // vers SECURITY_INCIDENTS_LEGACY_TABLE avant de recréer celui-ci avec le nouveau schéma.
    private const SECURITY_INCIDENTS_TABLE = 'glpi_plugin_grcmanager_securityincidents';

    private const SECURITY_INCIDENTS_LEGACY_TABLE = 'glpi_plugin_grcmanager_securityincidents_legacy';

    private const SECURITY_INCIDENTS_USERS_TABLE = 'glpi_plugin_grcmanager_securityincidents_users';

    private const SECURITY_INCIDENTS_GROUPS_TABLE = 'glpi_plugin_grcmanager_securityincidents_groups';

    private const SECURITY_INCIDENTS_SUPPLIERS_TABLE
        = 'glpi_plugin_grcmanager_securityincidents_suppliers';

    private const SECURITY_INCIDENTS_ITEMS_TABLE = 'glpi_plugin_grcmanager_securityincidents_items';

    // Issue #128 : tickets GLPI qualifiés en incident de sécurité.
    private const SECURITY_INCIDENTS_TICKETS_TABLE = 'glpi_plugin_grcmanager_securityincidents_tickets';

    private const SECURITY_INCIDENT_TASKS_TABLE = 'glpi_plugin_grcmanager_securityincidenttasks';

    private const SECURITY_INCIDENT_CVES_TABLE = 'glpi_plugin_grcmanager_securityincidentcves';

    private const SECURITY_INCIDENT_COSTS_TABLE = 'glpi_plugin_grcmanager_securityincidentcosts';

    // Issue #369 : indicateurs de compromission des incidents.
    private const SECURITY_INCIDENT_IOCS_TABLE = 'glpi_plugin_grcmanager_securityincidentiocs';

    // Issue #369 : techniques MITRE ATT&CK observées sur les incidents.
    private const SECURITY_INCIDENT_TECHNIQUES_TABLE = 'glpi_plugin_grcmanager_securityincidenttechniques';

    // Issue #370 : journal des actions d'investigation et de remédiation.
    private const SECURITY_INCIDENT_ACTIONS_TABLE = 'glpi_plugin_grcmanager_securityincidentactions';

    // Issue #370 : procédures de remédiation, leurs étapes et les tâches copiées sur les incidents.
    private const PLAYBOOKS_TABLE = 'glpi_plugin_grcmanager_playbooks';
    // Issue #371 : journal d'audit chaîné, conservé à la désinstallation (valeur probante).
    private const AUDIT_LOGS_TABLE = 'glpi_plugin_grcmanager_auditlogs';
    // Issue #371 : équipe d'intervention des incidents.
    private const SECURITY_INCIDENT_TEAMS_TABLE = 'glpi_plugin_grcmanager_securityincidentteams';
    // Issue #371 : registre des preuves des incidents (empreintes SHA-256 des documents joints).
    private const SECURITY_INCIDENT_EVIDENCES_TABLE = 'glpi_plugin_grcmanager_securityincidentevidences';
    // Issue #370 : imports CSV d'EDR / XDR (lignes brutes) et identifiants d'alerte déjà importés.
    private const SECURITY_INCIDENT_EDR_IMPORTS_TABLE = 'glpi_plugin_grcmanager_securityincidentedrimports';
    private const SECURITY_INCIDENT_EDR_ALERTS_TABLE = 'glpi_plugin_grcmanager_securityincidentedralerts';
    // Issue #707 : connecteur SentinelOne (propositions d'incidents, agents, vulnérabilités applicatives).
    private const SENTINELONE_ALERTS_TABLE = 'glpi_plugin_grcmanager_sentinelonealerts';
    private const SENTINELONE_AGENTS_TABLE = 'glpi_plugin_grcmanager_sentineloneagents';
    private const SENTINELONE_VULNERABILITIES_TABLE = 'glpi_plugin_grcmanager_sentinelonevulnerabilities';
    private const PLAYBOOK_STEPS_TABLE = 'glpi_plugin_grcmanager_playbooksteps';
    private const SECURITY_INCIDENT_PLAYBOOK_TASKS_TABLE = 'glpi_plugin_grcmanager_securityincidentplaybooktasks';

    // Raccourci (ne reflète pas le nom de classe complet) : le nom par défaut que GLPI dériverait
    // (glpi_plugin_grcmanager_securityincidenttemplates_predefinedfields, etc. pour les 4 tables
    // satellites) dépasse la limite de 64 caractères de MySQL pour un identifiant : voir le
    // docblock de PluginGrcmanagerSecurityIncidentTemplate::getTable().
    private const SECURITY_INCIDENT_TEMPLATES_TABLE = 'glpi_plugin_grcmanager_secincidenttemplates';

    private const SECURITY_INCIDENT_TEMPLATES_PREDEFINED_FIELDS_TABLE
        = 'glpi_plugin_grcmanager_secincidenttemplates_predefinedfields';

    private const SECURITY_INCIDENT_TEMPLATES_HIDDEN_FIELDS_TABLE
        = 'glpi_plugin_grcmanager_secincidenttemplates_hiddenfields';

    private const SECURITY_INCIDENT_TEMPLATES_MANDATORY_FIELDS_TABLE
        = 'glpi_plugin_grcmanager_secincidenttemplates_mandatoryfields';

    private const SECURITY_INCIDENT_TEMPLATES_READONLY_FIELDS_TABLE
        = 'glpi_plugin_grcmanager_secincidenttemplates_readonlyfields';

    // Issue #31 (plan d'action de traitement des risques, clause 8.3/6.1.3), même dérivation de nom
    // de table que toutes les autres ci-dessus.
    private const RISK_TREATMENT_ACTIONS_TABLE = 'glpi_plugin_grcmanager_risktreatmentactions';

    // Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : interrupteurs
    // module/CVE/modèles/tableau de bord, une seule ligne singleton (id=1), même convention que
    // RISK_MATRIX_CONFIG_TABLE ci-dessus (voir SecurityIncidentModuleConfig). Ne pilote jamais de
    // DDL - seulement l'enregistrement des hooks/menus/onglets à l'exécution.
    private const SECURITY_INCIDENT_CONFIG_TABLE = 'glpi_plugin_grcmanager_securityincidentconfig';
    // Issue #145 : validité des documents de preuve, voir \GlpiPlugin\Grcmanager\Evidence.
    private const EVIDENCES_TABLE = 'glpi_plugin_grcmanager_evidences';
    // Voir \\GlpiPlugin\Grcmanager\RestrictedDocument::TABLE.
    private const RESTRICTED_DOCUMENTS_TABLE = 'glpi_plugin_grcmanager_restricteddocuments';
    // Issue #140 : équipe d'audit (auditeurs supplémentaires, audités), voir \GlpiPlugin\Grcmanager\AuditTeam.
    private const AUDITS_USERS_TABLE = 'glpi_plugin_grcmanager_audits_users';
    // Issue #140 : téléchargements des documents restreints, voir \GlpiPlugin\Grcmanager\DocumentAccess.
    private const DOCUMENT_ACCESSES_TABLE = 'glpi_plugin_grcmanager_documentaccesses';
    // Issue #141 : revues périodiques du SMSI, voir \GlpiPlugin\Grcmanager\PeriodicReview.
    private const PERIODIC_REVIEWS_TABLE = 'glpi_plugin_grcmanager_periodicreviews';
    // Issue #144 : matrice des flux réseau, voir \GlpiPlugin\Grcmanager\NetworkFlow.
    private const NETWORK_FLOWS_TABLE = 'glpi_plugin_grcmanager_networkflows';
    // Issue #183 : expositions à des fuites de données, voir \GlpiPlugin\Grcmanager\BreachExposure.
    private const BREACH_EXPOSURES_TABLE = 'glpi_plugin_grcmanager_breachexposures';
    // Issue #485 : rapports périodiques des vulnérabilités du parc envoyés par e-mail.
    private const VULNERABILITY_DIGESTS_TABLE = 'glpi_plugin_grcmanager_vulnerabilitydigests';
    // Issue #761 : alertes envoyées au responsable de la préparation à la certification.
    private const READINESS_ALERTS_TABLE = 'glpi_plugin_grcmanager_readinessalerts';
    // Issue #774, lot 3 : alertes des écarts de compétence sans formation planifiée.
    private const COMPETENCE_GAP_ALERTS_TABLE = 'glpi_plugin_grcmanager_competencegapalerts';
    /** Classes créées directement dans src/ (sans ancien nom) : nettoyées à la désinstallation. */
    private const SRC_ONLY_CLASSES = [
        \GlpiPlugin\Grcmanager\BreachExposure::class,
        \GlpiPlugin\Grcmanager\NotificationTargetBreachExposure::class,
        // Issue #485 : rapport des vulnérabilités du parc par e-mail.
        \GlpiPlugin\Grcmanager\VulnerabilityDigest::class,
        \GlpiPlugin\Grcmanager\NotificationTargetVulnerabilityDigest::class,
        // Issue #761 : alertes de la préparation à la certification.
        \GlpiPlugin\Grcmanager\ReadinessAlert::class,
        \GlpiPlugin\Grcmanager\NotificationTargetReadinessAlert::class,
        // Issue #774, lot 3 : écarts de compétence sans formation planifiée.
        \GlpiPlugin\Grcmanager\CompetenceGapAlert::class,
        \GlpiPlugin\Grcmanager\NotificationTargetCompetenceGapAlert::class,
        // Issue #371 : alertes d'accès au module des incidents.
        \GlpiPlugin\Grcmanager\IncidentAccessWatch::class,
        \GlpiPlugin\Grcmanager\NotificationTargetIncidentAccessWatch::class,
        // Issue #375 : registre des activités de traitement (RGPD).
        \GlpiPlugin\Grcmanager\ProcessingActivity::class,
        \GlpiPlugin\Grcmanager\DataSubjectRequest::class,
        // Issue #620 : registre des violations de données personnelles.
        \GlpiPlugin\Grcmanager\DataBreach::class,
        // Issue #378 : indicateurs de risque et leurs relevés.
        \GlpiPlugin\Grcmanager\RiskIndicator::class,
        \GlpiPlugin\Grcmanager\RiskIndicatorValue::class,
        \GlpiPlugin\Grcmanager\RiskAppetite::class,
        // Issue #376 : études EBIOS Risk Manager.
        \GlpiPlugin\Grcmanager\EbiosStudy::class,
        // Issue #377 : processus métier, leurs dépendances et leur BIA.
        \GlpiPlugin\Grcmanager\BusinessProcess::class,
        \GlpiPlugin\Grcmanager\BusinessProcessItem::class,
        \GlpiPlugin\Grcmanager\BusinessImpact::class,
        // Issue #377, deuxième étape : dépendances entre processus et risques liés.
        \GlpiPlugin\Grcmanager\BusinessProcessLink::class,
        \GlpiPlugin\Grcmanager\BusinessProcessRisk::class,
        // Issue #377, troisième étape : temps de reprise mesurés (stratégie de reprise).
        \GlpiPlugin\Grcmanager\BusinessProcessRecovery::class,
        // Issue #380 : tests d'efficacité des mesures.
        \GlpiPlugin\Grcmanager\ControlTest::class,
        // Issue #375 : analyse d'impact (historisée) ; issue #376 : éléments des études EBIOS RM.
        \GlpiPlugin\Grcmanager\Dpia::class,
        \GlpiPlugin\Grcmanager\EbiosValue::class,
        \GlpiPlugin\Grcmanager\EbiosSupport::class,
        \GlpiPlugin\Grcmanager\EbiosFearedEvent::class,
        \GlpiPlugin\Grcmanager\EbiosRiskSource::class,
        \GlpiPlugin\Grcmanager\EbiosStakeholder::class,
        \GlpiPlugin\Grcmanager\EbiosStrategicScenario::class,
        \GlpiPlugin\Grcmanager\EbiosOperationalScenario::class,
        // Issue #380, deuxième étape : rappel des tests d'efficacité.
        \GlpiPlugin\Grcmanager\NotificationTargetControl::class,
        // Issue #378, deuxième étape : alertes des indicateurs de risque.
        \GlpiPlugin\Grcmanager\NotificationTargetRiskIndicator::class,
        // Issue #377, quatrième étape : rappels des BIA à revoir et des tests de reprise.
        \GlpiPlugin\Grcmanager\NotificationTargetBusinessProcess::class,
        // Issue #540 : registre d'informations DORA des prestataires TIC.
        \GlpiPlugin\Grcmanager\DoraProvider::class,
        \GlpiPlugin\Grcmanager\DoraArrangement::class,
        \GlpiPlugin\Grcmanager\DoraFunction::class,
        // Issue #608 : contexte de l'organisation (enjeux et parties intéressées).
        \GlpiPlugin\Grcmanager\ContextItem::class,
        \GlpiPlugin\Grcmanager\NotificationTargetContextItem::class,
        // Issue #771 : registre des contacts officiels (onglet des incidents et des violations).
        \GlpiPlugin\Grcmanager\OfficialContact::class,
        // Issue #775 : registre des procédures d'exploitation (A.5.37).
        \GlpiPlugin\Grcmanager\OperatingProcedure::class,
        // Issue #779 : conformité des licences logicielles (page de synthèse, sans table).
        \GlpiPlugin\Grcmanager\SoftwareLicenseCompliance::class,
        // Issue #782 : fin de garantie du matériel (carte de la page du parc, sans table).
        \GlpiPlugin\Grcmanager\HardwareWarranty::class,
        // Issue #703 : registre NIS2 Italia - ACN.
        \GlpiPlugin\Grcmanager\AcnRequirement::class,
        // Issue #612 : matrice des responsabilités du SMSI et ses exports archivés.
        \GlpiPlugin\Grcmanager\ResponsibilityActivity::class,
        \GlpiPlugin\Grcmanager\ResponsibilityExport::class,
        // Issue #778 : évaluations de la sécurité physique des sites, rappel de réévaluation.
        ...PhysicalSecurityTables::CLASSES,
        // Issue #774 : compétences (fonctions du SMSI, compétences, déclarations, exports archivés).
        ...CompetenceTables::CLASSES,
        // Issue #616 : communication de crise (modèles, listes de diffusion, communications faites).
        ...CrisisCommunicationTables::CLASSES,
        // Issue #776 : scénarios de crise sécurité de l'information du PCA (A.5.29).
        ...CrisisScenarioTables::CLASSES,
        // Issue #604 : simulations d'hameçonnage (campagnes, résultats par personne).
        ...PhishingTables::CLASSES,
        // Issue #777 : développement sécurisé (fiche des applications, validation des mises en production).
        ...SecureDevelopmentTables::CLASSES,
        // Issue #599 : registre ReCyF (NIS2 France).
        ...RecyfTables::CLASSES,
        // Issue #771, lot 2 : prises de contact tracées avec les contacts officiels.
        ...OfficialContactTables::CLASSES,
        // Issue #808 : classes historisées oubliées, dont les journaux restaient après la
        // désinstallation (fiche de conformité des collaborateurs #546, fiches réflexes, actions
        // de la revue de direction), et deux cibles de notification absentes de la liste.
        \GlpiPlugin\Grcmanager\PersonnelCompliance::class,
        \GlpiPlugin\Grcmanager\NotificationTargetPersonnelCompliance::class,
        \GlpiPlugin\Grcmanager\Playbook::class,
        \GlpiPlugin\Grcmanager\ManagementReviewAction::class,
        \GlpiPlugin\Grcmanager\NotificationTargetAuditEvidenceRequest::class,
        \GlpiPlugin\Grcmanager\NotificationTargetPolicyVersion::class,
    ];
    // Issue #703 : registre NIS2 Italia - ACN, voir \GlpiPlugin\Grcmanager\AcnRequirement.
    private const ACN_ENTITIES_TABLE = 'glpi_plugin_grcmanager_acnentities';
    private const ACN_REQUIREMENTS_TABLE = 'glpi_plugin_grcmanager_acnrequirements';
    private const ACN_REQUIREMENTS_LINKS_TABLE = 'glpi_plugin_grcmanager_acnrequirements_items';
    // Issue #608 : contexte de l'organisation, voir \GlpiPlugin\Grcmanager\ContextItem.
    private const CONTEXT_ITEMS_TABLE = 'glpi_plugin_grcmanager_contextitems';
    private const CONTEXT_ITEMS_LINKS_TABLE = 'glpi_plugin_grcmanager_contextitems_items';
    // Issue #612 : matrice des responsabilités, voir \GlpiPlugin\Grcmanager\ResponsibilityActivity.
    private const RESPONSIBILITY_ACTIVITIES_TABLE = 'glpi_plugin_grcmanager_responsibilityactivities';
    private const RESPONSIBILITY_ASSIGNMENTS_TABLE = 'glpi_plugin_grcmanager_responsibilityassignments';
    private const RESPONSIBILITY_EXPORTS_TABLE = 'glpi_plugin_grcmanager_responsibilityexports';
    // Issue #375 : registre des activités de traitement (RGPD, article 30) et éléments GLPI cités,
    // voir \GlpiPlugin\Grcmanager\ProcessingActivity.
    private const PROCESSING_ACTIVITIES_TABLE = 'glpi_plugin_grcmanager_processingactivities';
    private const PROCESSING_ACTIVITIES_ITEMS_TABLE = 'glpi_plugin_grcmanager_processingactivities_items';
    // Issue #142 : evenements du calendrier de conformite, voir \GlpiPlugin\Grcmanager\ComplianceEvent.
    private const COMPLIANCE_EVENTS_TABLE = 'glpi_plugin_grcmanager_complianceevents';
    // Issue #664 : jetons dédiés au lien d'abonnement du calendrier, voir \GlpiPlugin\Grcmanager\CalendarToken.
    private const CALENDAR_TOKENS_TABLE = 'glpi_plugin_grcmanager_calendartokens';
    // Issue #546 : fiche de conformité sécurité d'un collaborateur, voir \GlpiPlugin\Grcmanager\PersonnelCompliance.
    private const PERSONNEL_COMPLIANCES_TABLE = 'glpi_plugin_grcmanager_personnelcompliances';
    // Issue #160 : vulnérabilités du parc, voir GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync.
    private const IGNORED_SOFTWARES_TABLE = 'glpi_plugin_grcmanager_ignoredsoftwares';
    private const PARK_VERSION_CHECKS_TABLE = 'glpi_plugin_grcmanager_parkversionchecks';
    private const PARK_CVES_TABLE = 'glpi_plugin_grcmanager_parkcves';
    private const CVE_SIGNALS_TABLE = 'glpi_plugin_grcmanager_cvesignals';
    // Issue #160, phase 2 : ticket ouvert par produit du catalogue (logiciel à mettre à jour).
    private const CERTFR_NOTICES_TABLE = 'glpi_plugin_grcmanager_certfrnotices';
    // Issue #166 : score de maturité enregistré chaque mois.
    private const MATURITY_SNAPSHOTS_TABLE = 'glpi_plugin_grcmanager_maturitysnapshots';
    /** Issue #614 : résumé mensuel des contrôles de cohérence, par personne et entité active. */
    private const CONSISTENCY_SNAPSHOTS_TABLE = 'glpi_plugin_grcmanager_consistencysnapshots';
    // Issue #171 : liens cause → conséquence entre risques et incidents (effet domino).
    private const CAUSAL_LINKS_TABLE = 'glpi_plugin_grcmanager_causallinks';
    private const CERTFR_NOTIFIED_TABLE = 'glpi_plugin_grcmanager_certfrnotices_supplierrisks';
    private const PARK_CVE_TICKETS_TABLE = 'glpi_plugin_grcmanager_parkcvetickets';
    // Issue #178 : risques types importés depuis le catalogue, voir \GlpiPlugin\Grcmanager\RiskCatalog.
    private const RISK_CATALOG_IMPORTS_TABLE = 'glpi_plugin_grcmanager_riskcatalogimports';
    // Issue #170 : dérogations de sécurité, voir GlpiPlugin\Grcmanager\Waiver.
    private const WAIVERS_TABLE = 'glpi_plugin_grcmanager_waivers';
    private const WAIVERS_ITEMS_TABLE = 'glpi_plugin_grcmanager_waivers_items';
    // Issue #164 : règles de couverture des preuves, voir \GlpiPlugin\Grcmanager\CoverageRule.
    private const COVERAGE_RULES_TABLE = 'glpi_plugin_grcmanager_coveragerules';
    // Issue #168 : exercices de crise et leurs étapes chronométrées.
    // Issue #377 : registre des processus métier, leurs dépendances et leur BIA.
    // Issue #376 : études EBIOS Risk Manager et éléments de leurs ateliers.
    // Issue #375 : analyse d'impact (AIPD) d'une fiche du registre des traitements.
    private const DPIAS_TABLE = 'glpi_plugin_grcmanager_dpias';
    // Issue #375 : demandes d'exercice des droits.
    private const DATA_SUBJECT_REQUESTS_TABLE = 'glpi_plugin_grcmanager_datasubjectrequests';
    private const EBIOS_STUDIES_TABLE = 'glpi_plugin_grcmanager_ebiosstudies';
    private const EBIOS_VALUES_TABLE = 'glpi_plugin_grcmanager_ebiosvalues';
    private const EBIOS_FEARED_EVENTS_TABLE = 'glpi_plugin_grcmanager_ebiosfearedevents';
    private const EBIOS_SUPPORTS_TABLE = 'glpi_plugin_grcmanager_ebiossupports';
    private const EBIOS_RISK_SOURCES_TABLE = 'glpi_plugin_grcmanager_ebiosrisksources';
    private const EBIOS_STAKEHOLDERS_TABLE = 'glpi_plugin_grcmanager_ebiosstakeholders';
    private const EBIOS_STRATEGIC_SCENARIOS_TABLE = 'glpi_plugin_grcmanager_ebiosstrategicscenarios';
    private const EBIOS_OPERATIONAL_SCENARIOS_TABLE = 'glpi_plugin_grcmanager_ebiosoperationalscenarios';
    private const BUSINESS_PROCESSES_TABLE = 'glpi_plugin_grcmanager_businessprocesses';
    private const BUSINESS_PROCESSES_ITEMS_TABLE = 'glpi_plugin_grcmanager_businessprocesses_items';
    private const BUSINESS_IMPACTS_TABLE = 'glpi_plugin_grcmanager_businessimpacts';
    // Issue #377, deuxième étape : dépendances entre processus métier et risques qui les menacent.
    private const BUSINESS_PROCESS_LINKS_TABLE = 'glpi_plugin_grcmanager_businessprocesses_businessprocesses';
    private const BUSINESS_PROCESS_RISKS_TABLE = 'glpi_plugin_grcmanager_businessprocesses_risks';
    // Issue #377, troisième étape : temps de reprise mesurés d'un processus (test, exercice de crise).
    private const BUSINESS_PROCESS_RECOVERIES_TABLE = 'glpi_plugin_grcmanager_businessprocessrecoveries';
    private const CRISIS_EXERCISES_TABLE = 'glpi_plugin_grcmanager_crisisexercises';
    private const CRISIS_EXERCISE_STEPS_TABLE = 'glpi_plugin_grcmanager_crisisexercisesteps';
    // Issue #185 : éléments rétablis pendant une crise (temps de reprise mesuré face au RTO).
    private const CRISIS_RECOVERIES_TABLE = 'glpi_plugin_grcmanager_crisisrecoveries';
    // Issue #732 : bilan d'un exercice de crise (objectifs évalués, constats, validation tracée).
    private const CRISIS_EXERCISE_OBJECTIVES_TABLE = 'glpi_plugin_grcmanager_crisisexerciseobjectives';
    private const CRISIS_EXERCISE_FINDINGS_TABLE = 'glpi_plugin_grcmanager_crisisexercisefindings';
    private const CRISIS_EXERCISE_REVIEWS_TABLE = 'glpi_plugin_grcmanager_crisisexercisereviews';
    // Issue #162 : ticket de mise en conformité ouvert par contrôle technique et par entité.
    private const COMPLIANCE_AUDIT_TICKETS_TABLE = 'glpi_plugin_grcmanager_complianceaudittickets';
    // Issue #378 : appétence et tolérance au risque, indicateurs de risque (KRI) et leurs relevés.
    private const RISK_APPETITES_TABLE = 'glpi_plugin_grcmanager_riskappetites';
    private const RISK_INDICATORS_TABLE = 'glpi_plugin_grcmanager_riskindicators';
    private const RISK_INDICATOR_VALUES_TABLE = 'glpi_plugin_grcmanager_riskindicatorvalues';
    // Issue #380 : tests d'efficacité des mesures, voir \GlpiPlugin\Grcmanager\ControlTest.
    private const CONTROL_TESTS_TABLE = 'glpi_plugin_grcmanager_controltests';
    // Issue #607 : échantillons tirés dans GLPI pour un test d'efficacité, et leurs éléments.
    private const CONTROL_TEST_SAMPLES_TABLE = 'glpi_plugin_grcmanager_controltestsamples';
    private const CONTROL_TEST_SAMPLE_ITEMS_TABLE = 'glpi_plugin_grcmanager_controltestsampleitems';
    // Issue #537 : référentiels personnalisés importés et leurs exigences.
    private const CUSTOM_FRAMEWORKS_TABLE = 'glpi_plugin_grcmanager_customframeworks';
    private const CUSTOM_REQUIREMENTS_TABLE = 'glpi_plugin_grcmanager_customrequirements';
    // Issue #773 : programme d'audit interne (ISO 19011) : processus audités, justifications
    // d'indépendance des auditeurs, remise du rapport à la direction.
    private const AUDITS_PROCESSES_TABLE = 'glpi_plugin_grcmanager_audits_processes';
    private const AUDIT_INDEPENDENCE_WAIVERS_TABLE = 'glpi_plugin_grcmanager_auditindependencewaivers';
    private const AUDIT_REPORT_DELIVERIES_TABLE = 'glpi_plugin_grcmanager_auditreportdeliveries';

    /**
     * Création et mise à jour du schéma. Les ordres DDL passent par $DB->doQuery(), qui lève une
     * RuntimeException en cas d'erreur : GLPI arrête alors proprement l'installation et
     * l'administrateur peut la relancer (toutes les créations sont idempotentes). Plus de
     * « or die($DB->error()) », qui coupait la migration en affichant l'erreur brute.
     */
    public function install(Migration $migration): bool
    {
        global $DB;

        $migration->setVersion(PLUGIN_GRCMANAGER_VERSION);

        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

        if (!$DB->tableExists(self::RISKS_TABLE)) {
            $query = "CREATE TABLE `" . self::RISKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `description` text,
                `category` varchar(32) NOT NULL DEFAULT 'process'
                    COMMENT 'people, process, physical, third_party, technical',
                `probability` varchar(16) NOT NULL DEFAULT 'possible'
                    COMMENT 'rare, possible, probable, certain',
                `impact` varchar(16) NOT NULL DEFAULT 'medium'
                    COMMENT 'low, medium, high, critical',
                `risk_level` varchar(16) NOT NULL DEFAULT 'medium'
                    COMMENT 'Derived from probability x impact, see RiskScoringService, never entered manually',
                `computed_score` decimal(5,2) NOT NULL DEFAULT 0,
                `treatment` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'accept, mitigate, transfer, avoid, empty = no decision yet',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risk owner',
                `justification` text,
                `review_date` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'identified'
                    COMMENT 'identified, in_treatment, accepted, closed',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `category` (`category`),
                KEY `risk_level` (`risk_level`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Sprint 2 (TECH_DEBT.md "Matrice de risque fixe, non administrable") : matrice
        // probabilité x impact administrable depuis front/config.php (RiskMatrixConfig), une
        // seule ligne singleton (id=1), seedée avec exactement la grille fixe du Sprint 1
        // (RiskMatrixDefaults::MATRIX) pour qu'une installation existante ne voie aucun changement
        // tant qu'un administrateur ne modifie pas la matrice.
        if (!$DB->tableExists(self::RISK_MATRIX_CONFIG_TABLE)) {
            $query = "CREATE TABLE `" . self::RISK_MATRIX_CONFIG_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `matrix` text COMMENT 'JSON - grille probabilite x impact -> niveau de risque',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);

            $DB->insert(self::RISK_MATRIX_CONFIG_TABLE, [
                'matrix'   => json_encode(RiskMatrixDefaults::MATRIX),
                'date_mod' => date('Y-m-d H:i:s'),
            ]);
        }

        // Issue #706 : taille de la matrice (4x4 ou 5x5). Une installation existante reste en 4x4 :
        // seule la validation d'une correspondance par l'administrateur (front/riskscale.php) la
        // change. La table disparaît à la désinstallation (dropTable ci-dessous), colonne comprise.
        if (!$DB->fieldExists(self::RISK_MATRIX_CONFIG_TABLE, 'scale_size')) {
            $migration->addField(self::RISK_MATRIX_CONFIG_TABLE, 'scale_size', 'integer', [
                'value'   => 4,
                'after'   => 'id',
                'comment' => 'Taille de la matrice : 4 (4x4) ou 5 (5x5)',
            ]);
            $migration->migrationOneTable(self::RISK_MATRIX_CONFIG_TABLE);
        }

        // Issue #706, lot 2 : libellés personnalisés des niveaux de probabilité et d'impact (JSON).
        // Vide pour toute installation existante : les libellés par défaut, traduits, s'appliquent.
        if (!$DB->fieldExists(self::RISK_MATRIX_CONFIG_TABLE, 'scale_labels')) {
            $migration->addField(self::RISK_MATRIX_CONFIG_TABLE, 'scale_labels', 'text', [
                'after'   => 'matrix',
                'comment' => 'JSON - libelles personnalises des niveaux de probabilite et d impact',
            ]);
            $migration->migrationOneTable(self::RISK_MATRIX_CONFIG_TABLE);
        }

        // Enrichissement CVE via NVD (cf. ROADMAP.md) : mêmes deux réglages que
        // NvdConfigDefaults, seedés ici pour qu'une instance existante ne voie aucun changement de
        // comportement tant qu'un administrateur n'active pas l'enrichissement (voir
        // GlpiPlugin\Grcmanager\Services\Cve\NvdConfig, front/config.php).
        if (!$DB->tableExists(self::NVD_CONFIG_TABLE)) {
            $query = "CREATE TABLE `" . self::NVD_CONFIG_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `enable_nvd_enrichment` tinyint NOT NULL DEFAULT 0,
                `cvss_alert_threshold` decimal(3,1) NOT NULL DEFAULT 7.0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);

            $DB->insert(self::NVD_CONFIG_TABLE, [
                'enable_nvd_enrichment' => (int) NvdConfigDefaults::ENABLE_NVD_ENRICHMENT,
                'cvss_alert_threshold'  => NvdConfigDefaults::CVSS_ALERT_THRESHOLD,
                'date_mod'              => date('Y-m-d H:i:s'),
            ]);
        }

        // Cache d'enrichissement NVD lui-même (une ligne par CVE, jamais par référence
        // d'incident) : `fetch_status` distingue explicitement "pas encore tenté"
        // (pending), "récupéré avec succès" (ok), "NVD ne connaît pas cet identifiant"
        // (not_found) et "l'appel a échoué" (error) - jamais un blanc silencieux qui
        // masquerait laquelle de ces situations s'est produite (voir
        // NvdCveEnrichmentService, même principe que EnvironmentalData chez le plugin
        // jumeau assetsign-glpi : ne jamais inventer une donnée absente).
        if (!$DB->tableExists(self::CVE_ENRICHMENTS_TABLE)) {
            $query = "CREATE TABLE `" . self::CVE_ENRICHMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `cve_id` varchar(20) NOT NULL,
                `cvss_score` decimal(3,1) DEFAULT NULL,
                `cvss_vector` varchar(255) DEFAULT NULL,
                `severity` varchar(20) DEFAULT NULL,
                `description` text,
                `patch_links` text COMMENT 'JSON - liste de {url, tag}',
                `affected_cpes` mediumtext COMMENT 'JSON - liste de CPE affectes (cf. NvdCveParser)',
                `published_at` timestamp NULL DEFAULT NULL,
                `fetched_at` timestamp NULL DEFAULT NULL,
                `fetch_status` varchar(20) NOT NULL DEFAULT 'pending',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_cve` (`cve_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        } elseif (!$DB->fieldExists(self::CVE_ENRICHMENTS_TABLE, 'affected_cpes')) {
            // Corrélation CPE avec le parc (cf. ROADMAP.md) : ajoutée après la première version de
            // cette table (enrichissement NVD seul) - une instance déjà installée doit recevoir la
            // colonne sans perdre les données déjà enrichies.
            $migration->addField(
                self::CVE_ENRICHMENTS_TABLE,
                'affected_cpes',
                'mediumtext',
                ['after' => 'patch_links', 'comment' => 'JSON - liste de CPE affectes (cf. NvdCveParser)']
            );
            $migration->migrationOneTable(self::CVE_ENRICHMENTS_TABLE);
        } else {
            // Élargit une colonne déjà créée en `text` par une version antérieure de cette
            // migration (limite 64 Ko) vers `mediumtext` (16 Mo) : une CVE très largement diffusée
            // (ex. Log4Shell, CVE-2021-44228) référence des centaines de CPE affectés chez de
            // nombreux éditeurs downstream dans sa réponse NVD réelle, dépassant `text` de manière
            // confirmée en conditions réelles (erreur SQL 1406 "Data too long"). `changeField` est
            // sans risque à rappeler même si la colonne est déjà au bon type (ALTER TABLE... vers
            // le même type, opération idempotente côté MySQL).
            $migration->changeField(
                self::CVE_ENRICHMENTS_TABLE,
                'affected_cpes',
                'affected_cpes',
                'mediumtext',
                ['comment' => 'JSON - liste de CPE affectes (cf. NvdCveParser)']
            );
            $migration->migrationOneTable(self::CVE_ENRICHMENTS_TABLE);
        }

        // Corrélation CPE des CVE avec le parc GLPI (cf. ROADMAP.md) : catalogue de correspondance
        // produit, voir \GlpiPlugin\Grcmanager\CanonicalProduct/CpeReference/ProductAlias et
        // GlpiPlugin\Grcmanager\Services\Cve\InventoryCveMatcher. Le produit canonique est le seul
        // des trois avec une entree de menu ; les deux tables satellites sont gerees en ligne sur
        // son propre formulaire, meme convention que OBJECTIVE_MEASUREMENTS_TABLE ci-dessus (pas
        // d'entree de menu pour une simple table enfant).
        if (!$DB->tableExists(self::CANONICAL_PRODUCTS_TABLE)) {
            $query = "CREATE TABLE `" . self::CANONICAL_PRODUCTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `manufacturer` varchar(255) NOT NULL,
                `product` varchar(255) NOT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_product` (`manufacturer`, `product`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::CPE_REFERENCES_TABLE)) {
            $query = "CREATE TABLE `" . self::CPE_REFERENCES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `cpe` varchar(255) NOT NULL,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_cpe` (`cpe`),
                KEY `canonicalproducts_id` (`plugin_grcmanager_canonicalproducts_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::PRODUCT_ALIASES_TABLE)) {
            $query = "CREATE TABLE `" . self::PRODUCT_ALIASES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `alias` varchar(255) NOT NULL,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_alias` (`alias`),
                KEY `canonicalproducts_id` (`plugin_grcmanager_canonicalproducts_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Sprint 3 (SoA, clause 6.1.3) : les 93 mesures Annexe A ISO/IEC 27001:2022, une ligne par
        // mesure. Seule la donnée stable (code, thème) est seedée, jamais l'intitulé traduit (voir
        // \GlpiPlugin\Grcmanager\Control::getControlTitles()), sur le même principe que les enums
        // catégorie/probabilité/impact du registre de risques.
        if (!$DB->tableExists(self::CONTROLS_TABLE)) {
            $query = "CREATE TABLE `" . self::CONTROLS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `code` varchar(8) NOT NULL COMMENT 'Identifiant ISO/IEC 27001:2022 Annexe A, ex. A.5.1',
                `theme` varchar(32) NOT NULL
                    COMMENT 'organizational, people, physical, technological',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, no, partial',
                `justification` text
                    COMMENT 'Obligatoire si applicability != yes, voir GlpiPlugin\\Grcmanager\\Control',
                `implementation_status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, implemented, verified',
                `is_reviewed` tinyint NOT NULL DEFAULT 0
                    COMMENT 'Mis a 1 des la premiere sauvegarde explicite via le formulaire',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_code` (`code`),
                KEY `theme` (`theme`),
                KEY `applicability` (`applicability`),
                KEY `implementation_status` (`implementation_status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #380 : plan de test d'efficacité de chaque mesure (fréquence en mois, 0 = aucun
        // plan ; méthode ; responsable), ajouté aux mesures existantes sans toucher à leurs données.
        if (!$DB->fieldExists(self::CONTROLS_TABLE, 'test_frequency_months')) {
            $migration->addField(self::CONTROLS_TABLE, 'test_frequency_months', 'integer', [
                'value' => 0,
                'after' => 'is_reviewed',
            ]);
            $migration->addField(self::CONTROLS_TABLE, 'test_method', 'string', [
                'value'   => '',
                'comment' => 'inspection, sampling, technical, interview',
                'after'   => 'test_frequency_months',
            ]);
            $migration->addField(self::CONTROLS_TABLE, 'users_id_tester', 'fkey', ['after' => 'test_method']);
            $migration->addKey(self::CONTROLS_TABLE, 'users_id_tester', 'users_id_tester');
            $migration->migrationOneTable(self::CONTROLS_TABLE);
        }
        // Issue #380, deuxième étape : dernier rappel envoyé (échéance et état, voir
        // \GlpiPlugin\Grcmanager\ControlTestReminder), pour ne prévenir qu'une fois par échéance.
        if (!$DB->fieldExists(self::CONTROLS_TABLE, 'test_reminder_key')) {
            $migration->addField(self::CONTROLS_TABLE, 'test_reminder_key', 'string', [
                'value'   => '',
                'comment' => 'Echeance et etat du dernier rappel envoye, ex. 2026-11-30|due_soon',
                'after'   => 'users_id_tester',
            ]);
            $migration->migrationOneTable(self::CONTROLS_TABLE);
        }

        // Issue #610 : attributs des mesures (type, propriétés, concepts, capacités, domaines), une
        // colonne par attribut, valeurs séparées par des virgules ; remplis par
        // seedControlAttributes() sans toucher aux statuts de la SoA.
        $attributeAfter = 'test_reminder_key';
        foreach (ControlAttributeCatalog::attributes() as $attribute) {
            if (!$DB->fieldExists(self::CONTROLS_TABLE, $attribute)) {
                $migration->addField(self::CONTROLS_TABLE, $attribute, 'string', [
                    'value' => '',
                    'after' => $attributeAfter,
                ]);
            }
            $attributeAfter = $attribute;
        }
        $migration->migrationOneTable(self::CONTROLS_TABLE);

        $this->installSoaSelectionFields($migration, $attributeAfter, $keySign, $charset, $collation);

        // Issue #380 : tests d'efficacité des mesures, une ligne par test (voir
        // \GlpiPlugin\Grcmanager\ControlTest). Preuve = document joint à la mesure ; non-conformité
        // ouverte par un test inefficace.
        if (!$DB->tableExists(self::CONTROL_TESTS_TABLE)) {
            $query = "CREATE TABLE `" . self::CONTROL_TESTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL DEFAULT 0,
                `test_date` date DEFAULT NULL,
                `method` varchar(16) NOT NULL DEFAULT 'inspection'
                    COMMENT 'inspection, sampling, technical, interview',
                `result` varchar(16) NOT NULL DEFAULT '' COMMENT 'effective, partial, ineffective',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Testeur',
                `comment` text,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Preuve, jointe a la mesure',
                `next_test_date` date DEFAULT NULL,
                `plugin_grcmanager_nonconformities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_controls_id` (`plugin_grcmanager_controls_id`),
                KEY `test_date` (`test_date`),
                KEY `result` (`result`),
                KEY `users_id` (`users_id`),
                KEY `documents_id` (`documents_id`),
                KEY `next_test_date` (`next_test_date`),
                KEY `plugin_grcmanager_nonconformities_id` (`plugin_grcmanager_nonconformities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #537 : référentiels personnalisés importés depuis un fichier CSV (voir
        // \GlpiPlugin\Grcmanager\CustomFramework). Une exigence absente d'une nouvelle version est
        // marquée retirée (is_removed), jamais supprimée : son statut et son commentaire restent.
        if (!$DB->tableExists(self::CUSTOM_FRAMEWORKS_TABLE)) {
            $query = "CREATE TABLE `" . self::CUSTOM_FRAMEWORKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `version` varchar(255) NOT NULL DEFAULT '',
                `source` varchar(255) NOT NULL DEFAULT '' COMMENT 'Origine du referentiel (fichier, emetteur)',
                `comment` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur du dernier import',
                `date_import` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `name` (`name`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::CUSTOM_REQUIREMENTS_TABLE)) {
            $query = "CREATE TABLE `" . self::CUSTOM_REQUIREMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_customframeworks_id` int {$keySign} NOT NULL DEFAULT 0,
                `code` varchar(50) NOT NULL DEFAULT '',
                `theme` varchar(255) NOT NULL DEFAULT '',
                `title` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `annex_a` text COMMENT 'Codes de l Annexe A separes par une virgule',
                `rank` int NOT NULL DEFAULT 0,
                `is_removed` tinyint NOT NULL DEFAULT 0,
                `date_removed` timestamp NULL DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'vide (non evaluee), compliant, partial, non_compliant, not_applicable',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_customframeworks_id`, `code`),
                KEY `is_removed` (`is_removed`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #113 : une ligne par sous-article des articles 4 à 10 (numéro seul, titres courts
        // résolus par \GlpiPlugin\Grcmanager\IsmsRequirement::getClauseTitles(), jamais stockés), seedée par
        // seedClauses() ci-dessous ; preuves = Documents GLPI liés (Document_Item).
        // Issue #112 : une ligne par version figée de la SoA soumise à approbation (PDF = Document
        // GLPI lié, `pdf_sha256` = empreinte du fichier, `fingerprint` = empreinte du contenu, voir
        // SoaApprovalLogic), une ligne par approbateur désigné et sa réponse.
        if (!$DB->tableExists(self::SOA_VERSIONS_TABLE)) {
            $query = "CREATE TABLE `" . self::SOA_VERSIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `version` int NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT 'pending'
                    COMMENT 'pending, approved, rejected, obsolete',
                `fingerprint` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du contenu de la SoA',
                `pdf_sha256` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du PDF fige',
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Demandeur',
                `comment` text,
                `date_answered` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_version` (`version`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `documents_id` (`documents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SOA_VERSIONS_USERS_TABLE)) {
            $query = "CREATE TABLE `" . self::SOA_VERSIONS_USERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_soaversions_id` int {$keySign} NOT NULL,
                `users_id` int {$keySign} NOT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, rejected',
                `comment` text,
                `date_answered` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link` (`plugin_grcmanager_soaversions_id`, `users_id`),
                KEY `soaversions_id` (`plugin_grcmanager_soaversions_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::ISMS_REQUIREMENTS_TABLE)) {
            $query = "CREATE TABLE `" . self::ISMS_REQUIREMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `code` varchar(8) NOT NULL COMMENT 'Sous-article ISO/IEC 27001:2022, ex. 6.1.2',
                `clause` varchar(2) NOT NULL COMMENT 'Article de premier niveau, 4 a 10',
                `status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, compliant',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_code` (`code`),
                KEY `clause` (`clause`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Many-to-many : risque(s) du registre justifiant ou pilotant la mise en oeuvre d'une
        // mesure Annexe A (voir \GlpiPlugin\Grcmanager\Control::getLinkedRisks()/syncLinkedRisks()).
        if (!$DB->tableExists(self::CONTROLS_RISKS_TABLE)) {
            $query = "CREATE TABLE `" . self::CONTROLS_RISKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link` (`plugin_grcmanager_controls_id`, `plugin_grcmanager_risks_id`),
                KEY `controls_id` (`plugin_grcmanager_controls_id`),
                KEY `risks_id` (`plugin_grcmanager_risks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Sprint 4 (audits internes, clause 9.2) : un audit peut couvrir un ou plusieurs contrôles
        // Annexe A (lien many-to-many, voir \GlpiPlugin\Grcmanager\Audit::getLinkedControls()/
        // syncLinkedControls()) et/ou une ou plusieurs catégories de risque (liste séparée par des
        // virgules, résolue via \GlpiPlugin\Grcmanager\Risk::getCategories(), jamais une seconde
        // définition de cette énumération).
        if (!$DB->tableExists(self::AUDITS_TABLE)) {
            $query = "CREATE TABLE `" . self::AUDITS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `scope` text,
                `planned_date` date DEFAULT NULL,
                `actual_date` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auditeur',
                `users_id_responsible` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `status` varchar(16) NOT NULL DEFAULT 'planned'
                    COMMENT 'planned, in_progress, completed, cancelled',
                `conclusion` text,
                `risk_categories` varchar(255) NOT NULL DEFAULT ''
                    COMMENT 'Liste de categories GlpiPlugin\\Grcmanager\\Risk separees par des virgules',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `users_id_responsible` (`users_id_responsible`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #140 : responsable de l'audit, membre de droit de l'équipe d'audit.
        if (!$DB->fieldExists(self::AUDITS_TABLE, 'users_id_responsible')) {
            $migration->addField(self::AUDITS_TABLE, 'users_id_responsible', 'fkey', ['after' => 'users_id']);
            $migration->addKey(self::AUDITS_TABLE, 'users_id_responsible');
        }
        // Issue #140 : équipe d'audit. Rôle « auditor » (auditeur supplémentaire) ou « auditee »
        // (audité, lecture seule des documents de l'audit).
        if (!$DB->tableExists(self::AUDITS_USERS_TABLE)) {
            $query = "CREATE TABLE `" . self::AUDITS_USERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `role` varchar(16) NOT NULL DEFAULT 'auditor' COMMENT 'auditor, auditee',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_audits_id`, `users_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Many-to-many : contrôle(s) Annexe A dans le périmètre d'un audit (voir
        // \GlpiPlugin\Grcmanager\Audit::getLinkedControls()/syncLinkedControls()), même convention que
        // CONTROLS_RISKS_TABLE ci-dessus.
        if (!$DB->tableExists(self::AUDITS_CONTROLS_TABLE)) {
            $query = "CREATE TABLE `" . self::AUDITS_CONTROLS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link` (`plugin_grcmanager_audits_id`, `plugin_grcmanager_controls_id`),
                KEY `audits_id` (`plugin_grcmanager_audits_id`),
                KEY `controls_id` (`plugin_grcmanager_controls_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Sprint 4 (non-conformités et CAPA, clause 10.2) : un constat (finding) rattaché à un
        // audit, avec le cycle complet cause racine -> action corrective -> action préventive ->
        // clôture vérifiée que la clause 10.2 impose. `plugin_grcmanager_audits_id` n'est pas une
        // vraie clé étrangère GLPI (pas de ON DELETE CASCADE natif ici), résolue par
        // \GlpiPlugin\Grcmanager\Nonconformity elle-même, même simplification assumée que le lien
        // contrôle <-> risque du Sprint 3 (voir TECH_DEBT.md).
        if (!$DB->tableExists(self::NONCONFORMITIES_TABLE)) {
            $query = "CREATE TABLE `" . self::NONCONFORMITIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `description` text,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `finding_type` varchar(16) NOT NULL DEFAULT 'nonconformity'
                    COMMENT 'nonconformity, observation (issue #27, deux axes independants de severity)',
                `severity` varchar(16) NOT NULL DEFAULT 'minor' COMMENT 'minor, major, critical',
                `root_cause` text,
                `corrective_action` text,
                `preventive_action` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `due_date` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'open'
                    COMMENT 'open, in_progress, closed, verified',
                `closure_verification_date` date DEFAULT NULL,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Issue #163 : incident de sécurité à l origine du plan d action',
                `cve_id` varchar(255) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_audits_id` (`plugin_grcmanager_audits_id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `finding_type` (`finding_type`),
                KEY `severity` (`severity`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #27 (distinguer non-conformité et observation/remarque, vocabulaire ISO 19011) :
        // deuxième axe independant de `severity` (voir TECH_DEBT.md Sprint 4, résolu, et le
        // docblock de \GlpiPlugin\Grcmanager\Nonconformity). `finding_type` est deja dans le CREATE TABLE
        // ci-dessus pour une installation neuve ; ce bloc gere le meme ajout pour une installation
        // existante d'avant l'issue #27, premiere migration de champ de ce fichier (v1.0 n'avait
        // encore jamais eu besoin d'en ajouter une sur une table deja creee), suivant exactement la
        // meme convention idempotente fieldExists/addField/migrationOneTable que le plugin jumeau
        // assetsign-glpi (src/GlpiPlugin/Assetsign/Config.php). Type 'string' (pas un fragment SQL
        // brut comme 'varchar(16)') delibere : Migration::fieldFormat() ne sait appliquer un
        // DEFAULT que pour ses types nommes reconnus (string/bool/integer/...), un fragment SQL
        // brut passe tel quel sans jamais honorer l'option 'value' ci-dessous (verifie en conditions
        // reelles contre GLPI 11). VARCHAR(255) plutot que VARCHAR(16) comme dans le CREATE TABLE
        // ci-dessus : largeur suffisante, l'essentiel est que la valeur par defaut 'nonconformity'
        // soit reellement appliquee (MySQL retro-remplit alors chaque ligne existante avec ce
        // defaut lors de l'ADD COLUMN NOT NULL DEFAULT, jamais laissee a NULL) pour ne jamais
        // reclasser silencieusement en simple observation un constat d'audit deja existant.
        if (!$DB->fieldExists(self::NONCONFORMITIES_TABLE, 'finding_type')) {
            $migration->addField(
                self::NONCONFORMITIES_TABLE,
                'finding_type',
                'string',
                [
                    'value'   => 'nonconformity',
                    'comment' => 'nonconformity, observation (issue #27, deux axes independants de severity)',
                    'after'   => 'plugin_grcmanager_audits_id',
                ]
            );
            $migration->addKey(self::NONCONFORMITIES_TABLE, 'finding_type', 'finding_type');
            $migration->migrationOneTable(self::NONCONFORMITIES_TABLE);
        }

        // Issue #163 : plan d'action proposé à partir d'une CVE d'incident.
        if (!$DB->fieldExists(self::NONCONFORMITIES_TABLE, 'plugin_grcmanager_securityincidents_id')) {
            $migration->addField(self::NONCONFORMITIES_TABLE, 'plugin_grcmanager_securityincidents_id', 'fkey', [
                'after' => 'closure_verification_date',
            ]);
            $migration->addField(self::NONCONFORMITIES_TABLE, 'cve_id', 'string', [
                'value' => '',
                'after' => 'plugin_grcmanager_securityincidents_id',
            ]);
            $migration->addKey(
                self::NONCONFORMITIES_TABLE,
                'plugin_grcmanager_securityincidents_id',
                'plugin_grcmanager_securityincidents_id'
            );
            $migration->migrationOneTable(self::NONCONFORMITIES_TABLE);
        }

        // Issue #772 : audits de certification et constats de l'organisme.
        $this->migrateCertificationAudits($migration);

        // Issue #773, lot 2 : objectifs et critères de chaque audit (ISO 27001 9.2.2 b, ISO 19011).
        $this->migrateAuditObjectivesAndCriteria($migration);

        // Issue #761 : un enregistrement par alerte envoyée (étapes signalées, pour ne pas les
        // répéter). Les réglages vivent dans le contexte de configuration du plugin.
        if (!$DB->tableExists(self::READINESS_ALERTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::READINESS_ALERTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable prévenu',
                `target_date` date DEFAULT NULL,
                `steps` text COMMENT 'JSON, étapes signalées (clé, échéance, état)',
                `is_sent` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `target_date` (`target_date`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        // Issue #774, lot 3 : un enregistrement par alerte envoyée (écarts signalés, pour ne pas les
        // répéter).
        if (!$DB->tableExists(self::COMPETENCE_GAP_ALERTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::COMPETENCE_GAP_ALERTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable prévenu',
                `gaps` text COMMENT 'JSON, écarts signalés (personne, compétence, niveau, formations)',
                `total` int NOT NULL DEFAULT 0 COMMENT 'Écarts sans formation planifiée à l envoi',
                `is_sent` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        // Sprint 5 (risques fournisseurs/tiers) : même structure que RISKS_TABLE ci-dessus (mêmes
        // colonnes de notation/traitement, voir GlpiPlugin\Grcmanager\Traits\RiskAssessmentTrait),
        // avec en plus `suppliers_id`, une vraie clé étrangère vers le `Supplier` natif de GLPI
        // (`glpi_suppliers`), jamais un concept fournisseur parallèle propre à ce plugin.
        if (!$DB->tableExists(self::SUPPLIER_RISKS_TABLE)) {
            $query = "CREATE TABLE `" . self::SUPPLIER_RISKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'glpi_suppliers.id',
                `title` varchar(255) NOT NULL,
                `description` text,
                `category` varchar(32) NOT NULL DEFAULT 'third_party'
                    COMMENT 'people, process, physical, third_party, technical',
                `probability` varchar(16) NOT NULL DEFAULT 'possible'
                    COMMENT 'rare, possible, probable, certain',
                `impact` varchar(16) NOT NULL DEFAULT 'medium'
                    COMMENT 'low, medium, high, critical',
                `risk_level` varchar(16) NOT NULL DEFAULT 'medium'
                    COMMENT 'Derived from probability x impact, see RiskAssessmentTrait, never entered manually',
                `computed_score` decimal(5,2) NOT NULL DEFAULT 0,
                `treatment` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'accept, mitigate, transfer, avoid, empty = no decision yet',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risk owner',
                `justification` text,
                `review_date` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'identified'
                    COMMENT 'identified, in_treatment, accepted, closed',
                `questionnaire_answers` text COMMENT 'Issue #127 : question => yes/partial/no/na',
                `questionnaire_score` int DEFAULT NULL COMMENT 'Issue #127 : %, NULL = pas encore rempli',
                `questionnaire_date` timestamp NULL DEFAULT NULL,
                `questionnaire_users_id` int {$keySign} NOT NULL DEFAULT 0,
                `review_tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Issue #127 : ticket de réévaluation',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `category` (`category`),
                KEY `risk_level` (`risk_level`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Sprint 6 (suivi des formations de sensibilisation, clauses 7.2/7.3) : une ligne par
        // session/campagne de formation. `renewal_period_months` = 0 signifie qu'aucun
        // renouvellement periodique n'est requis (voir \GlpiPlugin\Grcmanager\Training::getOverdueParticipants()).
        if (!$DB->tableExists(self::TRAININGS_TABLE)) {
            $query = "CREATE TABLE `" . self::TRAININGS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `description` text,
                `format` varchar(16) NOT NULL DEFAULT 'in_person'
                    COMMENT 'in_person, e_learning, other',
                `target_audience` varchar(255) NOT NULL DEFAULT '' COMMENT 'Texte libre',
                `date_delivered` date DEFAULT NULL,
                `is_mandatory` tinyint NOT NULL DEFAULT 1,
                `renewal_period_months` int NOT NULL DEFAULT 0
                    COMMENT '0 = pas de renouvellement requis',
                `plugin_grcmanager_trainings_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Formation principale de cette session, 0 = formation principale',
                `users_id_trainer` int {$keySign} NOT NULL DEFAULT 0,
                `location` varchar(255) DEFAULT NULL COMMENT 'Lieu ou lien de la session',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `format` (`format`),
                KEY `plugin_grcmanager_trainings_id` (`plugin_grcmanager_trainings_id`),
                KEY `users_id_trainer` (`users_id_trainer`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Many-to-many + suivi individuel : un participant (vrai `User` natif de GLPI) par ligne,
        // avec son propre statut/date de realisation (pas seulement un lien, contrairement aux
        // liens controle<->risque/audit<->controle des Sprints 3-4 : un auditeur ISO 27001 doit
        // pouvoir voir qui a precisement termine quelle formation et quand, pas seulement un
        // decompte agrege), voir \GlpiPlugin\Grcmanager\Training::syncParticipants()/getParticipants().
        if (!$DB->tableExists(self::TRAININGS_USERS_TABLE)) {
            $query = "CREATE TABLE `" . self::TRAININGS_USERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_trainings_id` int {$keySign} NOT NULL,
                `users_id` int {$keySign} NOT NULL,
                `completion_status` varchar(16) NOT NULL DEFAULT 'pending'
                    COMMENT 'pending, completed, exempted',
                `completion_date` date DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link` (`plugin_grcmanager_trainings_id`, `users_id`),
                KEY `trainings_id` (`plugin_grcmanager_trainings_id`),
                KEY `users_id` (`users_id`),
                KEY `completion_status` (`completion_status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #126 : campagnes de revue des accès et leurs lignes (un compte par ligne, profils et
        // groupes figés au lancement, décision du responsable et ticket éventuel).
        if (!$DB->tableExists(self::ACCESS_REVIEWS_TABLE)) {
            $query = "CREATE TABLE `" . self::ACCESS_REVIEWS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `frequency` varchar(16) NOT NULL DEFAULT 'annual' COMMENT 'quarterly, semiannual, annual',
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, open, closed',
                `date_start` date DEFAULT NULL,
                `due_date` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Pilote de la campagne',
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Mesure de la SoA',
                `comment` text,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Rapport PDF de clôture',
                `date_launch` timestamp NULL DEFAULT NULL,
                `date_close` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `status` (`status`),
                KEY `plugin_grcmanager_controls_id` (`plugin_grcmanager_controls_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::ACCESS_REVIEWS_USERS_TABLE)) {
            $query = "CREATE TABLE `" . self::ACCESS_REVIEWS_USERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_accessreviews_id` int {$keySign} NOT NULL,
                `users_id` int {$keySign} NOT NULL COMMENT 'Compte revu',
                `reviewers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable qui revoit',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Groupe du responsable, 0 sinon',
                `reviewer_source` varchar(16) NOT NULL DEFAULT 'owner' COMMENT 'supervisor, group, owner',
                `profiles` text COMMENT 'JSON : profils et entités au lancement',
                `user_groups` text COMMENT 'JSON : groupes au lancement',
                `decision` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending, keep, modify, remove',
                `comment` text,
                `decided_by` int {$keySign} NOT NULL DEFAULT 0,
                `date_decision` timestamp NULL DEFAULT NULL,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_reminder` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_line` (`plugin_grcmanager_accessreviews_id`, `users_id`),
                KEY `reviewers_id` (`reviewers_id`),
                KEY `decision` (`decision`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #866 : suggestion « garder / retirer / à examiner » de chaque ligne et ses règles.
        AccessReviewSuggestionFields::install($migration);

        // Indicateur manquant identifié lors de l'audit complet du plugin (recherche des bonnes
        // pratiques KPI ISO 27001:2022) : `completion_status` (pending/completed/exempted) ne
        // distingue pas une formation suivie d'une formation réellement réussie - une formation
        // avec évaluation (quiz, test pratique...) peut être "completed" sans que le participant
        // ait démontré la compétence visée. Colonne ajoutée séparément de `completion_status`
        // (pas un remplacement) : les deux axes sont indépendants, une formation peut très bien
        // n'avoir aucune évaluation associée (`not_applicable`, valeur par défaut - n'affecte
        // aucune ligne existante) auquel cas seul `completion_status` compte. Ajoutée après coup
        // sur une table déjà existante, gardée par `fieldExists()` - premier usage réel de ce
        // patron dans ce fichier (jusqu'ici seulement anticipé en commentaire).
        if (!$DB->fieldExists(self::TRAININGS_USERS_TABLE, 'assessment_result')) {
            $migration->addField(
                self::TRAININGS_USERS_TABLE,
                'assessment_result',
                'string',
                [
                    'value'   => 'not_applicable',
                    'comment' => 'not_applicable, passed, failed',
                    'after'   => 'completion_status',
                ]
            );
            $migration->addKey(self::TRAININGS_USERS_TABLE, 'assessment_result');
        }

        // Issue #139 : note de chaque participant et seuil de réussite de la formation. Avec une
        // note maximale et un seuil renseignés, le résultat (réussie / à repasser) est calculé
        // depuis la note.
        if (!$DB->fieldExists(self::TRAININGS_TABLE, 'max_score')) {
            $migration->addField(self::TRAININGS_TABLE, 'max_score', 'integer', [
                'value'   => 0,
                'comment' => 'Note maximale du quiz, 0 = pas de note',
                'after'   => 'renewal_period_months',
            ]);
            $migration->addField(self::TRAININGS_TABLE, 'pass_threshold', 'integer', [
                'value'   => 0,
                'comment' => 'Seuil de réussite en %, 0 = pas de seuil',
                'after'   => 'max_score',
            ]);
            $migration->migrationOneTable(self::TRAININGS_TABLE);
        }
        if (!$DB->fieldExists(self::TRAININGS_USERS_TABLE, 'score')) {
            $migration->addField(self::TRAININGS_USERS_TABLE, 'score', 'decimal(6,2) DEFAULT NULL', [
                'after' => 'assessment_result',
            ]);
            $migration->migrationOneTable(self::TRAININGS_USERS_TABLE);
        }
        // Issue #139 : copie de quiz corrigée du participant (document restreint au participant, au
        // formateur et au groupe RSSI, voir \GlpiPlugin\Grcmanager\TrainingQuiz).
        if (!$DB->fieldExists(self::TRAININGS_USERS_TABLE, 'documents_id')) {
            $migration->addField(self::TRAININGS_USERS_TABLE, 'documents_id', 'fkey', ['after' => 'score']);
            $migration->addKey(self::TRAININGS_USERS_TABLE, 'documents_id');
            $migration->migrationOneTable(self::TRAININGS_USERS_TABLE);
        }
        // Issue #139 : une formation peut avoir plusieurs sessions (chaque session est une ligne
        // rattachée à sa formation principale), avec son formateur et son lieu ou lien.
        if (!$DB->fieldExists(self::TRAININGS_TABLE, 'plugin_grcmanager_trainings_id')) {
            $migration->addField(self::TRAININGS_TABLE, 'plugin_grcmanager_trainings_id', 'fkey', [
                'after' => 'renewal_period_months',
            ]);
            $migration->addKey(self::TRAININGS_TABLE, 'plugin_grcmanager_trainings_id');
        }
        if (!$DB->fieldExists(self::TRAININGS_TABLE, 'users_id_trainer')) {
            $migration->addField(self::TRAININGS_TABLE, 'users_id_trainer', 'fkey', [
                'after' => 'plugin_grcmanager_trainings_id',
            ]);
            $migration->addKey(self::TRAININGS_TABLE, 'users_id_trainer');
        }
        if (!$DB->fieldExists(self::TRAININGS_TABLE, 'location')) {
            $migration->addField(self::TRAININGS_TABLE, 'location', 'string', ['after' => 'users_id_trainer']);
        }
        $migration->migrationOneTable(self::TRAININGS_TABLE);

        // Sprint 6 (revues de direction, clause 9.3) : une ligne par revue de direction realisee ou
        // planifiee, avec l'ordre du jour et les decisions/actions en texte libre (pas un lien
        // fort vers le mecanisme CAPA existant, voir \GlpiPlugin\Grcmanager\ManagementReview pour le
        // raisonnement, et TECH_DEBT.md).
        if (!$DB->tableExists(self::MANAGEMENT_REVIEWS_TABLE)) {
            $query = "CREATE TABLE `" . self::MANAGEMENT_REVIEWS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'planned' COMMENT 'planned, completed',
                `review_date` date DEFAULT NULL,
                `agenda` text,
                `decisions` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Many-to-many : participants (vrais `User` natifs de GLPI) d'une revue de direction, meme
        // convention "lien simple en acces direct $DB" que AUDITS_CONTROLS_TABLE ci-dessus (voir
        // \GlpiPlugin\Grcmanager\ManagementReview::getAttendees()/syncAttendees()).
        if (!$DB->tableExists(self::MANAGEMENT_REVIEWS_USERS_TABLE)) {
            $query = "CREATE TABLE `" . self::MANAGEMENT_REVIEWS_USERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_managementreviews_id` int {$keySign} NOT NULL,
                `users_id` int {$keySign} NOT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link` (`plugin_grcmanager_managementreviews_id`, `users_id`),
                KEY `reviews_id` (`plugin_grcmanager_managementreviews_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #25 (lien registre de risques <-> actifs GLPI/CMDB) : table de liaison
        // POLYMORPHE (itemtype/items_id), pas une deuxième colonne d'ID fixe comme
        // CONTROLS_RISKS_TABLE/AUDITS_CONTROLS_TABLE ci-dessus (deux itemtypes fixes, propres à ce
        // plugin) : la cible ici est n'importe quel itemtype GLPI géré (Computer, actif
        // personnalisé...), exactement le même modèle que les tables de liaison polymorphes du
        // cœur GLPI lui-même (ex. glpi_documents_items). Un risque peut avoir zéro ligne ici (reste
        // un risque purement organisationnel, ex. "processus de recrutement", voir l'issue) : ce
        // n'est pas une relation obligatoire, contrairement à `users_id` (propriétaire) sur
        // RISKS_TABLE ci-dessus qui, elle, est bien une colonne directe (relation 1-vers-1
        // implicite avec un `User`, toujours renseignée). Voir
        // \GlpiPlugin\Grcmanager\Risk::getLinkedAssets()/syncLinkedAssets()/getRisksLinkedToItem().
        if (!$DB->tableExists(self::RISKS_ITEMS_TABLE)) {
            $query = "CREATE TABLE `" . self::RISKS_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL,
                `itemtype` varchar(100) NOT NULL,
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link` (`plugin_grcmanager_risks_id`, `itemtype`, `items_id`),
                KEY `risks_id` (`plugin_grcmanager_risks_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #26 (classification C/I/D des actifs, ISO/IEC 27001:2022 A.5.9/A.5.12/A.8.2) :
        // registre INDÉPENDANT du lien risque <-> actif de l'issue #25 ci-dessus (RISKS_ITEMS_TABLE)
        // - une classification est une propriété de l'actif lui-même, pas d'un risque particulier
        // qui le mentionne, voir \GlpiPlugin\Grcmanager\AssetClassification. Clé composite unique
        // itemtype/items_id (une seule ligne par actif réel, jamais deux classifications
        // concurrentes pour le même actif), même modèle polymorphe que RISKS_ITEMS_TABLE mais SANS
        // second membre de relation (`plugin_grcmanager_risks_id`) : ici l'actif EST l'entité
        // classifiée, pas un lien entre deux entités. Les trois axes sont chacun un varchar
        // optionnel avec défaut '' ("non classifié sur cet axe"), même convention que
        // `\GlpiPlugin\Grcmanager\Risk.treatment` ci-dessus ("empty = no decision yet") : une
        // classification partielle (un seul axe renseigné) est un état valide, pas une exigence
        // tout-ou-rien (voir ClassificationLevels::isClassified()).
        if (!$DB->tableExists(self::ASSET_CLASSIFICATIONS_TABLE)) {
            $query = "CREATE TABLE `" . self::ASSET_CLASSIFICATIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `itemtype` varchar(100) NOT NULL,
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `confidentiality` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'low, medium, high, empty = not classified on this axis',
                `integrity` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'low, medium, high, empty = not classified on this axis',
                `availability` varchar(16) NOT NULL DEFAULT ''
                    COMMENT 'low, medium, high, empty = not classified on this axis',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #28 (bibliothèque de politiques de sécurité versionnées, A.5.1/A.5.1.1/A.5.1.2) :
        // une ligne par politique (charte informatique, politique de mots de passe, PCA...), avec
        // le cycle de vie brouillon -> approuvée -> archivée (voir
        // GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle) et le rappel de revue périodique
        // sur `next_review_date` (voir PolicyReviewReminderService, calqué sur
        // ReviewReminderService du registre de risques). Le document lui-même (PDF, Word...) n'est
        // PAS stocké ici : attaché via le mécanisme natif GLPI Document/Document_Item (voir
        // setup.php, $CFG_GLPI['document_types'], et \GlpiPlugin\Grcmanager\Policy::defineTabs()).
        if (!$DB->tableExists(self::POLICIES_TABLE)) {
            $query = "CREATE TABLE `" . self::POLICIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `version` varchar(16) NOT NULL DEFAULT '1.0',
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, approved, archived',
                `approval_date` date DEFAULT NULL,
                `next_review_date` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Policy owner',
                `description` text,
                `is_it_charter` tinyint NOT NULL DEFAULT 0 COMMENT 'Charte informatique signee via assetsign',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #283 : la politique « Charte informatique », référence de version pour les campagnes
        // de charte d'assetsign (qui lit cette colonne, avec status et approval_date).
        if (!$DB->fieldExists(self::POLICIES_TABLE, 'is_it_charter')) {
            $migration->addField(
                self::POLICIES_TABLE,
                'is_it_charter',
                'bool',
                ['value' => 0, 'after' => 'description']
            );
        }

        // Issue #535 : délai de réponse des campagnes de prise de connaissance, en jours.
        if (!$DB->fieldExists(self::POLICIES_TABLE, 'acknowledgement_days')) {
            $migration->addField(
                self::POLICIES_TABLE,
                'acknowledgement_days',
                'integer',
                ['value' => 30, 'after' => 'is_it_charter']
            );
        }
        // Issue #775 : procédures d'exploitation documentées (A.5.37). Une procédure est un document
        // de la bibliothèque de catégorie « operating_procedure », avec son domaine (sauvegarde,
        // restauration...) ; les documents existants restent des politiques.
        if (!$DB->fieldExists(self::POLICIES_TABLE, 'category')) {
            $migration->addField(self::POLICIES_TABLE, 'category', 'string', [
                'value' => 'policy', 'after' => 'title',
            ]);
            $migration->addField(self::POLICIES_TABLE, 'procedure_domain', "varchar(64) NOT NULL DEFAULT ''", [
                'after' => 'category',
            ]);
            $migration->addKey(self::POLICIES_TABLE, 'category');
            $migration->migrationOneTable(self::POLICIES_TABLE);
        }
        // Issue #775, lot 2 : revue périodique tracée d'une procédure (date, personne), même quand
        // elle ne change pas de version.
        if (!$DB->fieldExists(self::POLICIES_TABLE, 'last_review_date')) {
            $migration->addField(self::POLICIES_TABLE, 'last_review_date', 'date', ['after' => 'next_review_date']);
            $migration->addField(self::POLICIES_TABLE, 'users_id_lastreviewer', 'fkey', [
                'after' => 'last_review_date',
            ]);
            $migration->addKey(self::POLICIES_TABLE, 'users_id_lastreviewer');
            $migration->migrationOneTable(self::POLICIES_TABLE);
        }
        $this->installPolicyAcknowledgementTables($keySign, $charset, $collation);
        $this->installPolicyApprovalTables($migration, $keySign, $charset, $collation);
        $this->installAuditEvidenceRequestTables($keySign, $charset, $collation);
        $this->installAuditChecklistTables($keySign, $charset, $collation);
        $this->installDoraRegisterTables($keySign, $charset, $collation);
        $this->installDataBreachTables($keySign, $charset, $collation);
        $this->installContextTables($migration, $keySign, $charset, $collation);
        $this->installResponsibilityTables($keySign, $charset, $collation);
        // Issue #778 : sécurité physique des sites (A.7.1 à A.7.14), grille, zones et rappel annuel.
        PhysicalSecurityTables::install($keySign, $charset, $collation);
        // Issue #774 : compétences requises par fonction, acquises et écarts (article 7.2).
        CompetenceTables::install($keySign, $charset, $collation);
        CompetenceTables::migrate($migration);
        // Issue #616 : communication de crise, et modèles fournis (une seule fois, bibliothèque vide).
        CrisisCommunicationTables::install($keySign, $charset, $collation);
        CrisisCommunicationTables::migrate($migration);
        \GlpiPlugin\Grcmanager\CrisisMessageTemplate::seedDefaults();
        // Issue #604 : campagnes de simulation d'hameçonnage et résultats importés (7.3, A.6.3).
        PhishingTables::install($keySign, $charset, $collation);
        PhishingTables::migrate($migration);
        // Issue #777 : développement sécurisé (fiche des applications, validation des mises en production).
        SecureDevelopmentTables::install($keySign, $charset, $collation);
        SecureDevelopmentTables::upgrade($migration);
        RecyfTables::install($keySign, $charset, $collation);
        // Issue #771, lot 2 : prises de contact tracées avec les contacts officiels.
        OfficialContactTables::install($keySign, $charset, $collation);
        OfficialContactTables::migrate($migration);
        // Tables des fonctionnalités découvertes (src/Install/*Tables.php qui implémentent
        // FeatureTables, ordre alphabétique) : dossiers de preuves (#868), chiffrement des disques
        // (#847), couverture MFA (#852), fin de vie constructeur (#782), conformité de configuration
        // (#781), couverture de la journalisation (#853), et chaque nouvelle fonctionnalité.
        FeatureTablesRegistry::install($keySign, $charset, $collation, $migration);
        $this->installAcnTables($keySign, $charset, $collation);
        $this->installParkRemediationTables($keySign, $charset, $collation);
        $this->installSentinelOneTables($keySign, $charset, $collation);
        $this->installEndOfLifeTables($keySign, $charset, $collation);
        $this->installManagementReviewDossierTables($keySign, $charset, $collation);
        // Issue #776 : scénarios de crise sécurité de l'information (ajoutés à la demande, par entité).
        CrisisScenarioTables::install($keySign, $charset, $collation);
        $this->installAuditProgrammeTables($keySign, $charset, $collation);
        $this->installControlTestSampleTables($migration, $keySign, $charset, $collation);

        // Issue #30 (registre des obligations légales/réglementaires/contractuelles, clause 4.2
        // ISO 27001 "parties intéressées et leurs exigences", Annexe A A.5.31-36) : lien optionnel
        // zéro-ou-un vers un risque du registre en colonne DIRECTE (`plugin_grcmanager_risks_id`),
        // pas une table de liaison many-to-many comme CONTROLS_RISKS_TABLE ci-dessus - voir le
        // docblock de \GlpiPlugin\Grcmanager\ComplianceObligation pour le raisonnement complet (cardinalité
        // plus simple que le lien risque <-> actifs CMDB de l'issue #25, même choix déjà fait pour
        // `users_id`/propriétaire sur chaque autre registre de ce plugin).
        if (!$DB->tableExists(self::COMPLIANCE_OBLIGATIONS_TABLE)) {
            $query = "CREATE TABLE `" . self::COMPLIANCE_OBLIGATIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `type` varchar(16) NOT NULL DEFAULT 'legal'
                    COMMENT 'legal, regulatory, contractual',
                `reference_source` varchar(255) NOT NULL DEFAULT ''
                    COMMENT 'Ex. RGPD, Contrat client Acme SA, Loi n°...',
                `compliance_status` varchar(24) NOT NULL DEFAULT 'not_assessed'
                    COMMENT 'compliant, partially_compliant, non_compliant, not_assessed',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Owner',
                `review_date` date DEFAULT NULL,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Lien optionnel zero-ou-un vers un risque, 0 = aucun',
                `description` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `type` (`type`),
                KEY `compliance_status` (`compliance_status`),
                KEY `users_id` (`users_id`),
                KEY `review_date` (`review_date`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #32 (objectifs ISMS et suivi de KPI dans le temps, clause 6.2) : `target_value` et
        // `target_description` sont deux colonnes INDÉPENDANTES et toutes deux nullables plutôt
        // qu'une seule colonne numérique obligatoire : certains objectifs ont une vraie cible
        // chiffrée ("réduire de 20%"), d'autres sont purement qualitatifs ("obtenir la
        // certification ISO 27001") et n'ont rien de sensé à mettre dans une colonne numérique
        // obligatoire (voir \GlpiPlugin\Grcmanager\Objective::hasNumericTarget() et
        // GlpiPlugin\Grcmanager\Services\Objective\ObjectiveMeasurementValidator, qui utilisent
        // cette même distinction pour savoir si une mesure doit obligatoirement porter une valeur
        // chiffrée).
        if (!$DB->tableExists(self::OBJECTIVES_TABLE)) {
            $query = "CREATE TABLE `" . self::OBJECTIVES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `title` varchar(255) NOT NULL,
                `description` text,
                `target_value` decimal(10,2) DEFAULT NULL
                    COMMENT 'Cible numerique, NULL si objectif purement qualitatif',
                `target_description` text
                    COMMENT 'Cible qualitative en texte libre, en complement ou a la place de target_value',
                `target_date` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Proprietaire de l''objectif',
                `status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, on_track, at_risk, achieved, missed',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Historique de mesures manuel (issue #32) : une ligne par point de mesure dans le temps
        // ("à cette date, nous en sommes à X"), volontairement PAS auto-calculé depuis d'autres
        // données du plugin (ex. décompte de non-conformités) pour cette première version, même
        // philosophie "version minimale et testée" que le reste de ce plugin (voir TECH_DEBT.md
        // Sprint 2). `plugin_grcmanager_objectives_id` n'est pas une vraie clé étrangère GLPI
        // (pas de ON DELETE CASCADE natif ici), même simplification assumée que
        // `\GlpiPlugin\Grcmanager\Nonconformity.plugin_grcmanager_audits_id` (TECH_DEBT.md Sprint 4).
        // `value` nullable : une mesure sur un objectif purement qualitatif peut n'avoir aucune
        // valeur chiffrée, voir ObjectiveMeasurementValidator ci-dessus.
        // Issue #145 : une ligne par (élément du plugin, document rattaché) qui porte une date de
        // validité. Entité reprise de l'élément porteur (restriction d'entité de la liste).
        if (!$DB->tableExists(self::EVIDENCES_TABLE)) {
            $query = "CREATE TABLE `" . self::EVIDENCES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `itemtype` varchar(100) NOT NULL,
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `valid_until` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du renouvellement',
                `date_notified` timestamp NULL DEFAULT NULL,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket de renouvellement ouvert a expiration',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`itemtype`, `items_id`, `documents_id`),
                KEY `documents_id` (`documents_id`),
                KEY `entities_id` (`entities_id`),
                KEY `valid_until` (`valid_until`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #140 : qui a téléchargé quel document restreint, et quand.
        if (!$DB->tableExists(self::DOCUMENT_ACCESSES_TABLE)) {
            $query = "CREATE TABLE `" . self::DOCUMENT_ACCESSES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_access` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `item` (`itemtype`, `items_id`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Revue de sécurité 2.11.0 : rapports générés lisibles par la seule audience de leur
        // objet source (\GlpiPlugin\Grcmanager\RestrictedDocument).
        if (!$DB->tableExists(self::RESTRICTED_DOCUMENTS_TABLE)) {
            $query = "CREATE TABLE `" . self::RESTRICTED_DOCUMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL,
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `documents_id` (`documents_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #141 : une ligne par revue du catalogue (PeriodicReviewCatalog), créée inactive ici
        // et à chaque mise à jour du plugin (nouvelles revues du catalogue) : l'écran ne crée rien.
        // Issue #144 : un flux relie une source et une destination (actif GLPI et/ou libellé libre :
        // réseau, zone, adresse). Registre global, comme les autres registres du plugin.
        // Issue #142 : evenements dates du calendrier de conformite (audit de certification, pentest,
        // exercice de crise...). Registre global, comme les autres registres du plugin.
        if (!$DB->tableExists(self::COMPLIANCE_EVENTS_TABLE)) {
            $query = "CREATE TABLE `" . self::COMPLIANCE_EVENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `event_type` varchar(32) NOT NULL DEFAULT 'other' COMMENT 'Voir ComplianceCalendarRules',
                `date_begin` timestamp NULL DEFAULT NULL,
                `date_end` timestamp NULL DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'planned' COMMENT 'planned, done, cancelled',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Prestataire',
                `scope` text,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `date_begin` (`date_begin`),
                KEY `users_id` (`users_id`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #142, phase 2 : date du rappel envoyé au responsable avant l'événement.
        if (!$DB->fieldExists(self::COMPLIANCE_EVENTS_TABLE, 'date_notified')) {
            $migration->addField(self::COMPLIANCE_EVENTS_TABLE, 'date_notified', 'timestamp', ['after' => 'comment']);
            $migration->migrationOneTable(self::COMPLIANCE_EVENTS_TABLE);
        }
        // Issue #664 : jeton dédié au lien d'abonnement du calendrier (un par utilisateur), à la
        // place du jeton personnel GLPI qui ouvrait aussi l'API. Seule l'empreinte SHA-256 du secret
        // est conservée ; les anciens liens (jeton personnel) sont refusés par le flux.
        if (!$DB->tableExists(self::CALENDAR_TOKENS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CALENDAR_TOKENS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `token_hash` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du secret, jamais le secret',
                `date_expiration` timestamp NULL DEFAULT NULL,
                `date_last_use` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        // Issue #546 : éléments propres à la fiche de conformité d'un collaborateur (vérification
        // préalable à l'embauche, engagement de confidentialité), statut et dates seulement ; la
        // pièce justificative reste chez les RH. Une ligne par personne, créée à la première saisie.
        if (!$DB->tableExists(self::PERSONNEL_COMPLIANCES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::PERSONNEL_COMPLIANCES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `screening_status` varchar(16) NOT NULL DEFAULT '' COMMENT 'vide, done, not_applicable',
                `screening_date` date DEFAULT NULL,
                `nda_date` date DEFAULT NULL COMMENT 'Engagement de confidentialite signe le',
                `nda_version` varchar(64) NOT NULL DEFAULT '' COMMENT 'Version du modele signe',
                `date_notified` timestamp NULL DEFAULT NULL COMMENT 'Derniere notification au responsable',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::NETWORK_FLOWS_TABLE)) {
            $query = "CREATE TABLE `" . self::NETWORK_FLOWS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `flow_type` varchar(32) NOT NULL DEFAULT 'internal' COMMENT 'Voir NetworkFlowRules::TYPES',
                `source_itemtype` varchar(100) NOT NULL DEFAULT '',
                `source_items_id` int {$keySign} NOT NULL DEFAULT 0,
                `source_label` varchar(255) NOT NULL DEFAULT '',
                `destination_itemtype` varchar(100) NOT NULL DEFAULT '',
                `destination_items_id` int {$keySign} NOT NULL DEFAULT 0,
                `destination_label` varchar(255) NOT NULL DEFAULT '',
                `protocol` varchar(16) NOT NULL DEFAULT 'tcp' COMMENT 'tcp, udp, tcp_udp, icmp, ipsec, any',
                `ports` varchar(255) NOT NULL DEFAULT 'any' COMMENT 'Forme canonique : 80,443,8000-8100 ou any',
                `justification` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Propriétaire du flux',
                `date_end` date DEFAULT NULL,
                `is_active` tinyint NOT NULL DEFAULT 1,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `flow_type` (`flow_type`),
                KEY `users_id` (`users_id`),
                KEY `date_end` (`date_end`),
                KEY `is_active` (`is_active`),
                KEY `source_item` (`source_itemtype`, `source_items_id`),
                KEY `destination_item` (`destination_itemtype`, `destination_items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #183 : une ligne par utilisateur (ou adresse sans utilisateur) et par fuite. Minimisation :
        // jamais de mot de passe (Have I Been Pwned n'en fournit pas), adresse seulement sans utilisateur.
        if (!$DB->tableExists(self::BREACH_EXPOSURES_TABLE)) {
            $query = "CREATE TABLE `" . self::BREACH_EXPOSURES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `email` varchar(255) NOT NULL DEFAULT '' COMMENT 'Seulement si aucun utilisateur GLPI',
                `breach_name` varchar(255) NOT NULL DEFAULT '',
                `breach_title` varchar(255) NOT NULL DEFAULT '',
                `breach_domain` varchar(255) NOT NULL DEFAULT '',
                `breach_date` timestamp NULL DEFAULT NULL,
                `added_date` timestamp NULL DEFAULT NULL,
                `data_classes` text COMMENT 'Catégories de données exposées (JSON)',
                `is_verified` tinyint NOT NULL DEFAULT 0,
                `is_spam_list` tinyint NOT NULL DEFAULT 0,
                `status` varchar(32) NOT NULL DEFAULT 'new',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `exposure` (`users_id`, `email`, `breach_name`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #485 : un enregistrement par rapport envoyé (comptes, et clés des vulnérabilités
        // signalées, pour marquer les nouvelles au rapport suivant).
        if (!$DB->tableExists(self::VULNERABILITY_DIGESTS_TABLE)) {
            $query = "CREATE TABLE `" . self::VULNERABILITY_DIGESTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `urgency` varchar(16) NOT NULL DEFAULT 'ok' COMMENT 'urgent, high, watch, ok',
                `exploited` int NOT NULL DEFAULT 0,
                `likely` int NOT NULL DEFAULT 0,
                `critical` int NOT NULL DEFAULT 0,
                `high` int NOT NULL DEFAULT 0,
                `machines` int NOT NULL DEFAULT 0,
                `new_count` int NOT NULL DEFAULT 0,
                `cve_keys` mediumtext COMMENT 'JSON, CVE#produit signalées',
                `is_sent` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `date_creation` (`date_creation`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #375 : registre des activités de traitement (RGPD, article 30). Une fiche par
        // traitement, rattachée à une entité ; listes à choix multiples en JSON (clés du catalogue
        // de ProcessingActivityRules). Aucune donnée personnelle des personnes concernées n'y est
        // stockée, seulement la description du traitement.
        if (!$DB->tableExists(self::PROCESSING_ACTIVITIES_TABLE)) {
            $query = "CREATE TABLE `" . self::PROCESSING_ACTIVITIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `reference` varchar(64) NOT NULL DEFAULT '',
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, active, archived',
                `role` varchar(32) NOT NULL DEFAULT 'controller'
                    COMMENT 'controller, joint_controller, processor',
                `controller_name` varchar(255) NOT NULL DEFAULT '',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable métier du traitement',
                `purpose` text,
                `sub_purposes` text,
                `legal_basis` varchar(32) NOT NULL DEFAULT '' COMMENT 'Article 6.1, vide = non déterminée',
                `legal_basis_detail` varchar(255) NOT NULL DEFAULT '',
                `data_subjects` text COMMENT 'JSON - catégories de personnes concernées',
                `data_categories` text COMMENT 'JSON - catégories de données',
                `sensitive_data` text COMMENT 'JSON - données sensibles (articles 9, 10, 87)',
                `data_details` text,
                `recipients` text,
                `transfers_outside_eu` tinyint NOT NULL DEFAULT 0,
                `transfer_countries` varchar(255) NOT NULL DEFAULT '',
                `transfer_safeguards` varchar(32) NOT NULL DEFAULT ''
                    COMMENT 'adequacy, scc, bcr, derogation, other',
                `transfer_documentation` text,
                `retention_period` text,
                `security_measures` text,
                `dpia_status` varchar(16) NOT NULL DEFAULT 'not_assessed'
                    COMMENT 'not_assessed, not_required, required, done',
                `last_review_date` date DEFAULT NULL,
                `comment` text,
                `is_deleted` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `is_deleted` (`is_deleted`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::PROCESSING_ACTIVITIES_ITEMS_TABLE)) {
            $query = "CREATE TABLE `" . self::PROCESSING_ACTIVITIES_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_processingactivities_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #164 : couverture des preuves (type d'actif × catégorie de document requise).
        if (!$DB->tableExists(self::COVERAGE_RULES_TABLE)) {
            $query = "CREATE TABLE `" . self::COVERAGE_RULES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `itemtype` varchar(255) NOT NULL DEFAULT '',
                `types_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Sous-type facultatif',
                `documentcategories_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ismsrequirements_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_active` tinyint NOT NULL DEFAULT 1,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `controls_id` (`plugin_grcmanager_controls_id`),
                KEY `ismsrequirements_id` (`plugin_grcmanager_ismsrequirements_id`),
                KEY `is_active` (`is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Séparation des tâches (revue 2.11.0, remarque « Quality ») : demandeur d'une dérogation,
        // qui ne peut pas l'approuver. Inconnu (0) pour les dérogations antérieures.
        if ($DB->tableExists(self::WAIVERS_TABLE) && !$DB->fieldExists(self::WAIVERS_TABLE, 'users_id_requester')) {
            $migration->addField(self::WAIVERS_TABLE, 'users_id_requester', 'fkey', ['after' => 'users_id']);
        }
        // Issue #170 : dérogations de sécurité (exception temporaire à une politique ou à une mesure).
        if (!$DB->tableExists(self::WAIVERS_TABLE)) {
            $query = "CREATE TABLE `" . self::WAIVERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `status` varchar(16) NOT NULL DEFAULT 'requested'
                    COMMENT 'requested, approved, rejected, closed',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable qui accepte le risque',
                `users_id_requester` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Demandeur (jamais approbateur)',
                `users_id_approver` int {$keySign} NOT NULL DEFAULT 0,
                `date_approval` timestamp NULL DEFAULT NULL,
                `date_begin` date DEFAULT NULL,
                `date_end` date DEFAULT NULL,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_policies_id` int {$keySign} NOT NULL DEFAULT 0,
                `description` text COMMENT 'Justification',
                `compensating_measures` text,
                `date_notified` timestamp NULL DEFAULT NULL,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ticket de réévaluation',
                `is_deleted` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `date_end` (`date_end`),
                KEY `controls_id` (`plugin_grcmanager_controls_id`),
                KEY `policies_id` (`plugin_grcmanager_policies_id`),
                KEY `is_deleted` (`is_deleted`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::WAIVERS_ITEMS_TABLE)) {
            $query = "CREATE TABLE `" . self::WAIVERS_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_waivers_id` int {$keySign} NOT NULL,
                `itemtype` varchar(255) NOT NULL,
                `items_id` int {$keySign} NOT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link` (`plugin_grcmanager_waivers_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #178 : risque créé pour chaque risque type du catalogue (un import par clé).
        if (!$DB->tableExists(self::RISK_CATALOG_IMPORTS_TABLE)) {
            $query = "CREATE TABLE `" . self::RISK_CATALOG_IMPORTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `catalog_key` varchar(64) NOT NULL,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_key` (`catalog_key`),
                KEY `risks_id` (`plugin_grcmanager_risks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #160 : logiciels du parc écartés de la veille (sans enjeu de sécurité).
        if (!$DB->tableExists(self::IGNORED_SOFTWARES_TABLE)) {
            $query = "CREATE TABLE `" . self::IGNORED_SOFTWARES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #160 : dernière interrogation de NVD pour une version installée d'un produit.
        if (!$DB->tableExists(self::PARK_VERSION_CHECKS_TABLE)) {
            $query = "CREATE TABLE `" . self::PARK_VERSION_CHECKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL,
                `version` varchar(100) NOT NULL,
                `status` varchar(20) NOT NULL DEFAULT 'ok' COMMENT 'ok ou error',
                `cve_count` int NOT NULL DEFAULT 0,
                `checked_at` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_version` (`plugin_grcmanager_canonicalproducts_id`, `version`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #160 : CVE touchant une version installée (réponse de NVD à la dernière vérification).
        // Issue #1292 : `origin` dit d'où vient la ligne (NVD ou enregistrement CVE de la CNA) ; les
        // installations plus anciennes la reçoivent par ParkCveSourcesTables::migrate().
        // Issue #1620 : `platforms`, systèmes visés ; ajoutée aux anciennes par ParkCvePlatformTables.
        if (!$DB->tableExists(self::PARK_CVES_TABLE)) {
            $query = "CREATE TABLE `" . self::PARK_CVES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL,
                `version` varchar(100) NOT NULL,
                `cve_id` varchar(20) NOT NULL,
                `origin` varchar(255) NOT NULL DEFAULT 'nvd' COMMENT 'nvd ou cna (enregistrement CVE)',
                `platforms` varchar(64) NOT NULL DEFAULT '' COMMENT 'Systemes vises (target_sw), vide : tous',
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_cve` (`plugin_grcmanager_canonicalproducts_id`, `version`, `cve_id`),
                KEY `cve_id` (`cve_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #160, phase 2 : un ticket par produit, et l'état connu au dernier suivi.
        if (!$DB->tableExists(self::PARK_CVE_TICKETS_TABLE)) {
            $query = "CREATE TABLE `" . self::PARK_CVE_TICKETS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `machines` int NOT NULL DEFAULT 0,
                `is_kev` tinyint NOT NULL DEFAULT 0,
                `resolved_notified` tinyint NOT NULL DEFAULT 0,
                `reported_cves` mediumtext NULL COMMENT 'JSON - CVE deja signalees sur le ticket',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_canonicalproducts_id`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #177, phase 2 : objectifs de reprise (heures, 0 : non défini) sur la classification.
        if (!$DB->fieldExists(self::ASSET_CLASSIFICATIONS_TABLE, 'rto_hours')) {
            $migration->addField(self::ASSET_CLASSIFICATIONS_TABLE, 'rto_hours', 'integer', ['value' => 0]);
            $migration->addField(self::ASSET_CLASSIFICATIONS_TABLE, 'rpo_hours', 'integer', ['value' => 0]);
            $migration->migrationOneTable(self::ASSET_CLASSIFICATIONS_TABLE);
        }

        // Issue #166 : score de maturité, un enregistrement par mois.
        if (!$DB->tableExists(self::MATURITY_SNAPSHOTS_TABLE)) {
            $query = "CREATE TABLE `" . self::MATURITY_SNAPSHOTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `month` char(7) NOT NULL,
                `score` int NOT NULL DEFAULT 0,
                `level` int NOT NULL DEFAULT 1,
                `details` text,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `month` (`month`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #143 : indicateurs du mois (risques et non-conformités ouverts) pour la tendance.
        if (!$DB->fieldExists(self::MATURITY_SNAPSHOTS_TABLE, 'indicators')) {
            $migration->addField(self::MATURITY_SNAPSHOTS_TABLE, 'indicators', 'text', ['after' => 'details']);
            $migration->migrationOneTable(self::MATURITY_SNAPSHOTS_TABLE);
        }

        // Issue #614 : contrôles de cohérence du SMSI, tendance mensuelle (score et nombre d'écarts
        // par règle, jamais les éléments eux-mêmes), par personne et entité active : les écarts
        // dépendent de ce que chacun peut lire.
        if (!$DB->tableExists(self::CONSISTENCY_SNAPSHOTS_TABLE)) {
            $query = "CREATE TABLE `" . self::CONSISTENCY_SNAPSHOTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `month` char(7) NOT NULL,
                `score` int DEFAULT NULL,
                `gaps` int NOT NULL DEFAULT 0,
                `details` text,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`users_id`, `entities_id`, `month`),
                KEY `entities_id` (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #171 : effet domino, un lien par couple cause → conséquence.
        if (!$DB->tableExists(self::CAUSAL_LINKS_TABLE)) {
            $query = "CREATE TABLE `" . self::CAUSAL_LINKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `itemtype_cause` varchar(100) NOT NULL,
                `items_id_cause` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype_effect` varchar(100) NOT NULL,
                `items_id_effect` int {$keySign} NOT NULL DEFAULT 0,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`itemtype_cause`, `items_id_cause`, `itemtype_effect`, `items_id_effect`),
                KEY `effect` (`itemtype_effect`, `items_id_effect`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #167 : avis et alertes du CERT-FR, et avis déjà signalés par risque fournisseur.
        if (!$DB->tableExists(self::CERTFR_NOTICES_TABLE)) {
            $query = "CREATE TABLE `" . self::CERTFR_NOTICES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `ref` varchar(32) NOT NULL,
                `kind` varchar(10) NOT NULL DEFAULT 'avis',
                `title` varchar(255) NOT NULL DEFAULT '',
                `link` varchar(255) NOT NULL DEFAULT '',
                `summary` text,
                `published` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `ref` (`ref`),
                KEY `published` (`published`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::CERTFR_NOTIFIED_TABLE)) {
            $query = "CREATE TABLE `" . self::CERTFR_NOTIFIED_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_certfrnotices_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_supplierrisks_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_certfrnotices_id`, `plugin_grcmanager_supplierrisks_id`),
                KEY `plugin_grcmanager_supplierrisks_id` (`plugin_grcmanager_supplierrisks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #160 : signaux d'exploitation par CVE (CISA KEV, FIRST EPSS).
        if (!$DB->tableExists(self::CVE_SIGNALS_TABLE)) {
            $query = "CREATE TABLE `" . self::CVE_SIGNALS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `cve_id` varchar(20) NOT NULL,
                `is_kev` tinyint NOT NULL DEFAULT 0,
                `kev_date_added` date DEFAULT NULL,
                `kev_due_date` date DEFAULT NULL,
                `kev_ransomware` tinyint NOT NULL DEFAULT 0,
                `epss` decimal(6,5) DEFAULT NULL,
                `epss_percentile` decimal(6,5) DEFAULT NULL,
                `epss_date` date DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_cve` (`cve_id`),
                KEY `is_kev` (`is_kev`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::PERIODIC_REVIEWS_TABLE)) {
            $query = "CREATE TABLE `" . self::PERIODIC_REVIEWS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `review_key` varchar(64) NOT NULL,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_active` tinyint NOT NULL DEFAULT 0,
                `frequency_months` int NOT NULL DEFAULT 12,
                `users_id_assign` int {$keySign} NOT NULL DEFAULT 0,
                `groups_id_assign` int {$keySign} NOT NULL DEFAULT 0,
                `tickettemplates_id` int {$keySign} NOT NULL DEFAULT 0,
                `ticketrecurrents_id` int {$keySign} NOT NULL DEFAULT 0,
                `last_tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Dernier ticket créé par la revue',
                `last_review_date` date DEFAULT NULL COMMENT 'Résolution du dernier ticket',
                `date_activation` date DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `review_key` (`review_key`),
                KEY `tickettemplates_id` (`tickettemplates_id`),
                KEY `last_tickets_id` (`last_tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        $existingReviews = [];
        foreach ($DB->request(['SELECT' => ['review_key'], 'FROM' => self::PERIODIC_REVIEWS_TABLE]) as $row) {
            $existingReviews[] = $row['review_key'];
        }
        foreach (PeriodicReviewCatalog::keys() as $reviewKey) {
            if (!in_array($reviewKey, $existingReviews, true)) {
                $DB->insert(self::PERIODIC_REVIEWS_TABLE, [
                    'review_key'       => $reviewKey,
                    'frequency_months' => PeriodicReviewCatalog::defaultMonths($reviewKey),
                    'date_creation'    => date('Y-m-d H:i:s'),
                ]);
            }
        }

        if (!$DB->tableExists(self::OBJECTIVE_MEASUREMENTS_TABLE)) {
            $query = "CREATE TABLE `" . self::OBJECTIVE_MEASUREMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_objectives_id` int {$keySign} NOT NULL,
                `measurement_date` date DEFAULT NULL,
                `value` decimal(10,2) DEFAULT NULL
                    COMMENT 'Valeur mesuree, NULL si objectif qualitatif sans indicateur chiffre',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `objectives_id` (`plugin_grcmanager_objectives_id`),
                KEY `measurement_date` (`measurement_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Many-to-many : objectif(s) ISMS abordés lors d'une revue de direction (issue #32, lien
        // léger demandé par l'issue elle-même : "le comité de direction voit une trajectoire...
        // lors des revues de direction, qui référencent déjà ces objectifs"), même convention
        // "lien simple en accès direct $DB" que CONTROLS_RISKS_TABLE/MANAGEMENT_REVIEWS_USERS_TABLE
        // ci-dessus (voir \GlpiPlugin\Grcmanager\ManagementReview::getLinkedObjectives()/
        // syncLinkedObjectives()).
        $this->installRiskAppetiteTables($migration);

        if (!$DB->tableExists(self::MANAGEMENT_REVIEWS_OBJECTIVES_TABLE)) {
            $query = "CREATE TABLE `" . self::MANAGEMENT_REVIEWS_OBJECTIVES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_managementreviews_id` int {$keySign} NOT NULL,
                `plugin_grcmanager_objectives_id` int {$keySign} NOT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link`
                    (`plugin_grcmanager_managementreviews_id`, `plugin_grcmanager_objectives_id`),
                KEY `reviews_id` (`plugin_grcmanager_managementreviews_id`),
                KEY `objectives_id` (`plugin_grcmanager_objectives_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Issue #29 (registre des incidents de sécurité de l'information, ISO/IEC 27001:2022
        // Annexe A A.5.24-27). Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") :
        // ce qui était un simple registre CommonDBTM devient l'objet ITIL complet porté depuis ce
        // plugin jumeau (acteurs, workflow, tâches, notifications, CVE), avec les champs de
        // classification ISO ci-dessus FUSIONNÉS dessus (`category`/`severity`/`cia_impact`/
        // `root_cause`/`lessons_learned`/`plugin_grcmanager_risks_id`) plutôt que gardés sur un
        // second enregistrement séparé : un seul incident, jamais deux saisies à faire concorder.
        // `linked_itemtype`/`linked_items_id` (référence légère vers un Ticket/Problem) disparaît :
        // le lien polymorphe hérité de CommonITILObject (SECURITY_INCIDENTS_ITEMS_TABLE ci-dessous,
        // qui accepte n'importe quel itemtype) couvre déjà ce besoin, pas la peine de deux
        // mécanismes de liaison qui se chevauchent.
        //
        // Le nom de table ne change pas, mais son schéma si : le contenu existant (sous l'ancien
        // schéma CommonDBTM) est d'abord renommé vers SECURITY_INCIDENTS_LEGACY_TABLE avant de
        // recréer la table sous son nom canonique avec le nouveau schéma : voir la migration de
        // données après la création des tables satellites ci-dessous. `incident_date` n'existe que
        // dans l'ancien schéma, donc sa présence sert de marqueur fiable pour détecter qu'une
        // migration est nécessaire (idempotent : une fois migré et la table legacy supprimée, ce
        // marqueur n'existe plus jamais).
        $hasLegacySecurityIncidents = $DB->tableExists(self::SECURITY_INCIDENTS_TABLE)
            && $DB->fieldExists(self::SECURITY_INCIDENTS_TABLE, 'incident_date');

        if ($hasLegacySecurityIncidents) {
            $migration->renameTable(self::SECURITY_INCIDENTS_TABLE, self::SECURITY_INCIDENTS_LEGACY_TABLE);
        }

        // Colonnes calquées sur `glpi_changes` (le plus proche analogue natif), lues directement
        // depuis un vrai schéma GLPI 11 par le plugin absorbé plutôt que devinées : voir son propre
        // Installer.php d'origine.
        if (!$DB->tableExists(self::SECURITY_INCIDENTS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) DEFAULT NULL,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `is_deleted` tinyint NOT NULL DEFAULT 0,
                `status` int NOT NULL DEFAULT 1,
                `content` longtext,
                `date_mod` timestamp NULL DEFAULT NULL,
                `date` timestamp NULL DEFAULT NULL,
                `solvedate` timestamp NULL DEFAULT NULL,
                `closedate` timestamp NULL DEFAULT NULL,
                `time_to_resolve` timestamp NULL DEFAULT NULL,
                `users_id_recipient` int {$keySign} NOT NULL DEFAULT 0,
                `users_id_lastupdater` int {$keySign} NOT NULL DEFAULT 0,
                `urgency` int NOT NULL DEFAULT 1,
                `impact` int NOT NULL DEFAULT 1,
                `priority` int NOT NULL DEFAULT 1,
                `itilcategories_id` int {$keySign} NOT NULL DEFAULT 0,
                `impact_content` longtext,
                `control_list_content` longtext,
                `rollback_plan_content` longtext,
                `actiontime` int NOT NULL DEFAULT 0,
                `begin_waiting_date` timestamp NULL DEFAULT NULL,
                `waiting_duration` int NOT NULL DEFAULT 0,
                `close_delay_stat` int NOT NULL DEFAULT 0,
                `solve_delay_stat` int NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `locations_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_secincidenttemplates_id` int {$keySign} NOT NULL DEFAULT 0,
                `category` varchar(32) NOT NULL DEFAULT 'other'
                    COMMENT 'data_breach, malware, unauthorized_access, availability, other',
                `severity` varchar(16) NOT NULL DEFAULT 'minor' COMMENT 'minor, major, critical',
                `cia_impact` varchar(64) NOT NULL DEFAULT ''
                    COMMENT 'Axes confidentiality/integrity/availability separes par des virgules, vide = non evalue',
                `root_cause` text,
                `lessons_learned` text,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Lien optionnel zero-ou-un vers un risque, 0 = aucun',
                `nis2_applicable` tinyint NOT NULL DEFAULT 0,
                `personal_data_breach` tinyint NOT NULL DEFAULT 0,
                `nis2_early_warning_at` timestamp NULL DEFAULT NULL,
                `nis2_notification_at` timestamp NULL DEFAULT NULL,
                `nis2_final_report_at` timestamp NULL DEFAULT NULL,
                `gdpr_notification_at` timestamp NULL DEFAULT NULL,
                `regulatory_alerts` text COMMENT 'Alertes deja envoyees, echeance:statut (issue #128)',
                `is_exercise` tinyint NOT NULL DEFAULT 0 COMMENT 'Incident fictif d exercice de crise (issue #168)',
                `reference` varchar(20) NOT NULL DEFAULT '' COMMENT 'SEC-AAAA-NNNN (issue #372)',
                `source` varchar(32) NOT NULL DEFAULT '' COMMENT 'user, ticket, edr, siem, partner, authority, other',
                `external_id` varchar(255) NOT NULL DEFAULT '' COMMENT 'Identifiant EDR, SIEM...',
                `acknowledged_at` timestamp NULL DEFAULT NULL COMMENT 'Phases NIST (issue #370)',
                `contained_at` timestamp NULL DEFAULT NULL,
                `eradicated_at` timestamp NULL DEFAULT NULL,
                `recovered_at` timestamp NULL DEFAULT NULL,
                `dora_major` tinyint NOT NULL DEFAULT 0 COMMENT 'Incident TIC majeur DORA (issue #600)',
                `dora_classified_at` timestamp NULL DEFAULT NULL,
                `dora_initial_at` timestamp NULL DEFAULT NULL,
                `dora_intermediate_at` timestamp NULL DEFAULT NULL,
                `dora_final_at` timestamp NULL DEFAULT NULL,
                `cra_report_type` varchar(16) NOT NULL DEFAULT '' COMMENT 'vulnerability, incident (CRA, issue #600)',
                `cra_product` varchar(255) NOT NULL DEFAULT '',
                `cra_fix_available_at` timestamp NULL DEFAULT NULL,
                `cra_early_warning_at` timestamp NULL DEFAULT NULL,
                `cra_notification_at` timestamp NULL DEFAULT NULL,
                `cra_final_report_at` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `is_deleted` (`is_deleted`),
                KEY `status` (`status`),
                KEY `itilcategories_id` (`itilcategories_id`),
                KEY `date` (`date`),
                KEY `plugin_grcmanager_secincidenttemplates_id` (`plugin_grcmanager_secincidenttemplates_id`),
                KEY `category` (`category`),
                KEY `severity` (`severity`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENTS_USERS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENTS_USERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `type` int NOT NULL DEFAULT 1,
                `use_notification` tinyint NOT NULL DEFAULT 0,
                `alternative_email` varchar(255) DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `users_id` (`users_id`),
                KEY `type` (`type`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENTS_GROUPS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENTS_GROUPS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `groups_id` int {$keySign} NOT NULL DEFAULT 0,
                `type` int NOT NULL DEFAULT 1,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `groups_id` (`groups_id`),
                KEY `type` (`type`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENTS_SUPPLIERS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENTS_SUPPLIERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `type` int NOT NULL DEFAULT 1,
                `use_notification` tinyint NOT NULL DEFAULT 0,
                `alternative_email` varchar(255) DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `type` (`type`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENTS_ITEMS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENTS_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) DEFAULT NULL,
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `item` (`itemtype`,`items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENT_TASKS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_TASKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `uuid` varchar(255) DEFAULT NULL,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `taskcategories_id` int {$keySign} NOT NULL DEFAULT 0,
                `state` int NOT NULL DEFAULT 0,
                `date` timestamp NULL DEFAULT NULL,
                `begin` timestamp NULL DEFAULT NULL,
                `end` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id_editor` int {$keySign} NOT NULL DEFAULT 0,
                `users_id_tech` int {$keySign} NOT NULL DEFAULT 0,
                `groups_id_tech` int {$keySign} NOT NULL DEFAULT 0,
                `content` longtext,
                `actiontime` int NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `tasktemplates_id` int {$keySign} NOT NULL DEFAULT 0,
                `timeline_position` tinyint NOT NULL DEFAULT 0,
                `is_private` tinyint NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `users_id` (`users_id`),
                KEY `users_id_tech` (`users_id_tech`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENT_CVES_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_CVES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `epss_alerted` int NOT NULL DEFAULT 0,
                `kev_alerted` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_securityincidents_id`,`cve_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #172 : EPSS (en %) et passage KEV déjà signalés sur l'incident, pour ne pas répéter.
        if (!$DB->fieldExists(self::SECURITY_INCIDENT_CVES_TABLE, 'epss_alerted')) {
            $migration->addField(self::SECURITY_INCIDENT_CVES_TABLE, 'epss_alerted', 'integer', [
                'after' => 'cve_id',
            ]);
            $migration->addField(self::SECURITY_INCIDENT_CVES_TABLE, 'kev_alerted', 'bool', [
                'after' => 'epss_alerted',
            ]);
            $migration->migrationOneTable(self::SECURITY_INCIDENT_CVES_TABLE);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENT_IOCS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_IOCS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `type` varchar(16) NOT NULL DEFAULT '',
                `value` text,
                `ioc_hash` char(64) NOT NULL DEFAULT '',
                `verdict` varchar(16) NOT NULL DEFAULT '',
                `comment` text,
                `first_seen` timestamp NULL DEFAULT NULL,
                `last_seen` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_securityincidents_id`,`ioc_hash`),
                KEY `ioc_hash` (`ioc_hash`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENT_TECHNIQUES_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_TECHNIQUES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `technique` varchar(16) NOT NULL DEFAULT '' COMMENT 'T1566, T1003.001',
                `tactic` varchar(8) NOT NULL DEFAULT '' COMMENT 'TA0001',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_securityincidents_id`,`technique`,`tactic`),
                KEY `technique` (`technique`),
                KEY `tactic` (`tactic`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENT_ACTIONS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_ACTIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `date` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Intervenant',
                `target` varchar(255) NOT NULL DEFAULT '' COMMENT 'Poste, serveur, compte...',
                `tool` varchar(32) NOT NULL DEFAULT 'other',
                `command` text,
                `finding` text,
                `result` varchar(16) NOT NULL DEFAULT 'to_check' COMMENT 'success, partial, failure, to_check',
                `plugin_grcmanager_securityincidentiocs_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Detection liee',
                `tasks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Tache de remediation liee',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `date` (`date`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENT_EDR_IMPORTS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_EDR_IMPORTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `file_sha256` char(64) NOT NULL DEFAULT '',
                `row_count` int NOT NULL DEFAULT 0,
                `raw` longtext COMMENT 'En-tetes et lignes du fichier, jamais modifies',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::SECURITY_INCIDENT_EDR_ALERTS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_EDR_ALERTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `alert_id` varchar(255) NOT NULL DEFAULT '',
                PRIMARY KEY (`id`),
                KEY `alert_id` (`alert_id`(191)),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::AUDIT_LOGS_TABLE)) {
            $query = "CREATE TABLE `" . self::AUDIT_LOGS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `date` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id_real` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Utilisateur reel si Prendre l identite',
                `profiles_id` int {$keySign} NOT NULL DEFAULT 0,
                `action` varchar(32) NOT NULL DEFAULT '',
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `ip` varchar(45) NOT NULL DEFAULT '',
                `result` varchar(16) NOT NULL DEFAULT 'success',
                `details` text,
                `prev_hash` char(64) NOT NULL DEFAULT '',
                `hash` char(64) NOT NULL DEFAULT '',
                PRIMARY KEY (`id`),
                KEY `date` (`date`),
                KEY `users_id` (`users_id`),
                KEY `action` (`action`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::SECURITY_INCIDENT_EVIDENCES_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_EVIDENCES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `file_name` varchar(255) NOT NULL DEFAULT '',
                `sha256` char(64) NOT NULL DEFAULT '',
                `size` bigint NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT 'present' COMMENT 'present, removed, replaced',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_removed` timestamp NULL DEFAULT NULL,
                `last_check` timestamp NULL DEFAULT NULL,
                `last_result` varchar(16) NOT NULL DEFAULT '' COMMENT 'ok, modified, missing',
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `documents_id` (`documents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::SECURITY_INCIDENT_TEAMS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_TEAMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `role` varchar(16) NOT NULL DEFAULT 'responder' COMMENT 'responder, observer',
                `users_id_added` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_securityincidents_id`,`users_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::PLAYBOOKS_TABLE)) {
            $query = "CREATE TABLE `" . self::PLAYBOOKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `category` varchar(32) NOT NULL DEFAULT '' COMMENT 'Categorie d incident proposee en premier',
                `description` text,
                `is_active` tinyint NOT NULL DEFAULT 1,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `category` (`category`),
                KEY `is_active` (`is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::PLAYBOOK_STEPS_TABLE)) {
            $query = "CREATE TABLE `" . self::PLAYBOOK_STEPS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_playbooks_id` int {$keySign} NOT NULL DEFAULT 0,
                `rank` int NOT NULL DEFAULT 0,
                `phase` varchar(32) NOT NULL DEFAULT 'containment',
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `is_mandatory` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_playbooks_id` (`plugin_grcmanager_playbooks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::SECURITY_INCIDENT_PLAYBOOK_TASKS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_PLAYBOOK_TASKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_playbooks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 = tache propre',
                `plugin_grcmanager_playbooksteps_id` int {$keySign} NOT NULL DEFAULT 0,
                `rank` int NOT NULL DEFAULT 0,
                `phase` varchar(32) NOT NULL DEFAULT 'post_incident',
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `is_mandatory` tinyint NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT 'todo' COMMENT 'todo, in_progress, done, not_applicable',
                `report` text COMMENT 'Compte rendu',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Assignee',
                `users_id_done` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Realisee par',
                `date_done` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Les cinq procédures fournies, une seule fois (bibliothèque vide).
        \GlpiPlugin\Grcmanager\Playbook::seedDefaults();

        // Issue #377 : processus métier (responsable, criticité GLPI, DMIA, RTO, RPO), éléments GLPI
        // dont ils dépendent et analyse d'impact sur l'activité par durée d'interruption.
        if (!$DB->tableExists(self::DATA_SUBJECT_REQUESTS_TABLE)) {
            $query = "CREATE TABLE `" . self::DATA_SUBJECT_REQUESTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `request_type` varchar(16) NOT NULL DEFAULT 'access'
                    COMMENT 'access, rectification, erasure, restriction, portability, objection',
                `status` varchar(16) NOT NULL DEFAULT 'received'
                    COMMENT 'received, identity_check, in_progress, answered, refused',
                `requester` varchar(255) NOT NULL DEFAULT '',
                `date_received` date DEFAULT NULL,
                `date_due` date DEFAULT NULL COMMENT 'Calculee, article 12.3 du RGPD',
                `is_extended` tinyint NOT NULL DEFAULT 0,
                `extension_reason` text,
                `date_answered` date DEFAULT NULL,
                `response` text,
                `refusal_reason` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `comment` text,
                `is_deleted` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `status` (`status`),
                KEY `date_due` (`date_due`),
                KEY `users_id` (`users_id`),
                KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`),
                KEY `tickets_id` (`tickets_id`),
                KEY `is_deleted` (`is_deleted`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::DPIAS_TABLE)) {
            $query = "CREATE TABLE `" . self::DPIAS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, approved',
                `criteria` text COMMENT 'JSON, criteres WP248',
                `risk_assessment` text COMMENT 'JSON, cotation avant et apres mesures',
                `description` text,
                `necessity` text,
                `measures` text,
                `data_subjects_views` text,
                `dpo_opinion` text,
                `users_id_dpo` int {$keySign} NOT NULL DEFAULT 0,
                `date_dpo_opinion` timestamp NULL DEFAULT NULL,
                `users_id_approval` int {$keySign} NOT NULL DEFAULT 0,
                `date_approval` timestamp NULL DEFAULT NULL,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::EBIOS_STUDIES_TABLE)) {
            $query = "CREATE TABLE `" . self::EBIOS_STUDIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `scope` text COMMENT 'Cadre et perimetre de l etude',
                `status` varchar(16) NOT NULL DEFAULT 'draft',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::EBIOS_VALUES_TABLE)) {
            $query = "CREATE TABLE `" . self::EBIOS_VALUES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ebiosstudies_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ebiosstudies_id` (`plugin_grcmanager_ebiosstudies_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::EBIOS_FEARED_EVENTS_TABLE)) {
            $query = "CREATE TABLE `" . self::EBIOS_FEARED_EVENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ebiosstudies_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ebiosvalues_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `impacts` text,
                `severity` tinyint NOT NULL DEFAULT 2 COMMENT 'G1 a G4',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ebiosstudies_id` (`plugin_grcmanager_ebiosstudies_id`),
                KEY `plugin_grcmanager_ebiosvalues_id` (`plugin_grcmanager_ebiosvalues_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::EBIOS_SUPPORTS_TABLE)) {
            $query = "CREATE TABLE `" . self::EBIOS_SUPPORTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ebiosstudies_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ebiosvalues_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ebiosstudies_id` (`plugin_grcmanager_ebiosstudies_id`),
                KEY `plugin_grcmanager_ebiosvalues_id` (`plugin_grcmanager_ebiosvalues_id`),
                KEY `item` (`itemtype`,`items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::EBIOS_RISK_SOURCES_TABLE)) {
            $query = "CREATE TABLE `" . self::EBIOS_RISK_SOURCES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ebiosstudies_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Source de risque',
                `objective` varchar(255) NOT NULL DEFAULT '' COMMENT 'Objectif vise',
                `motivation` tinyint NOT NULL DEFAULT 2,
                `resources` tinyint NOT NULL DEFAULT 2,
                `activity` tinyint NOT NULL DEFAULT 2,
                `is_retained` tinyint NOT NULL DEFAULT 1,
                `justification` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ebiosstudies_id` (`plugin_grcmanager_ebiosstudies_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::EBIOS_STAKEHOLDERS_TABLE)) {
            $query = "CREATE TABLE `" . self::EBIOS_STAKEHOLDERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ebiosstudies_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `category` varchar(16) NOT NULL DEFAULT 'supplier',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `dependence` tinyint NOT NULL DEFAULT 2,
                `penetration` tinyint NOT NULL DEFAULT 2,
                `maturity` tinyint NOT NULL DEFAULT 2,
                `trust` tinyint NOT NULL DEFAULT 2,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ebiosstudies_id` (`plugin_grcmanager_ebiosstudies_id`),
                KEY `suppliers_id` (`suppliers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::EBIOS_STRATEGIC_SCENARIOS_TABLE)) {
            $query = "CREATE TABLE `" . self::EBIOS_STRATEGIC_SCENARIOS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ebiosstudies_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ebiosrisksources_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ebiosfearedevents_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ebiosstakeholders_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 : directe',
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `measures` text COMMENT 'Mesures prevues sur ce chemin d attaque',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ebiosstudies_id` (`plugin_grcmanager_ebiosstudies_id`),
                KEY `plugin_grcmanager_ebiosrisksources_id` (`plugin_grcmanager_ebiosrisksources_id`),
                KEY `plugin_grcmanager_ebiosfearedevents_id` (`plugin_grcmanager_ebiosfearedevents_id`),
                KEY `plugin_grcmanager_ebiosstakeholders_id` (`plugin_grcmanager_ebiosstakeholders_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::EBIOS_OPERATIONAL_SCENARIOS_TABLE)) {
            $query = "CREATE TABLE `" . self::EBIOS_OPERATIONAL_SCENARIOS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_ebiosstudies_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ebiosstrategicscenarios_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_ebiossupports_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `attack_sequence` text,
                `likelihood` tinyint NOT NULL DEFAULT 2 COMMENT 'V1 a V4',
                `treatment` varchar(16) NOT NULL DEFAULT '' COMMENT 'Decision de l atelier 5',
                `justification` text,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Risque cree dans le registre',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_ebiosstudies_id` (`plugin_grcmanager_ebiosstudies_id`),
                KEY `plugin_grcmanager_ebiosstrategicscenarios_id` (`plugin_grcmanager_ebiosstrategicscenarios_id`),
                KEY `plugin_grcmanager_ebiossupports_id` (`plugin_grcmanager_ebiossupports_id`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        } elseif (!$DB->fieldExists(self::EBIOS_OPERATIONAL_SCENARIOS_TABLE, 'plugin_grcmanager_risks_id')) {
            // Instance créée entre les ateliers 4 et 5 (branche de développement).
            $migration->addField(self::EBIOS_OPERATIONAL_SCENARIOS_TABLE, 'treatment', 'string', ['value' => '']);
            $migration->addField(self::EBIOS_OPERATIONAL_SCENARIOS_TABLE, 'justification', 'text');
            $migration->addField(self::EBIOS_OPERATIONAL_SCENARIOS_TABLE, 'plugin_grcmanager_risks_id', 'fkey');
            $migration->addKey(self::EBIOS_OPERATIONAL_SCENARIOS_TABLE, 'plugin_grcmanager_risks_id');
        }
        if (!$DB->tableExists(self::BUSINESS_PROCESSES_TABLE)) {
            $query = "CREATE TABLE `" . self::BUSINESS_PROCESSES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable du processus',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Service responsable',
                `businesscriticities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Criticite (intitule du coeur)',
                `mtpd_hours` int NOT NULL DEFAULT 0 COMMENT 'DMIA / MTPD en heures, 0 = non definie',
                `rto_hours` int NOT NULL DEFAULT 0 COMMENT 'RTO en heures, 0 = non defini',
                `rpo_hours` int NOT NULL DEFAULT 0 COMMENT 'RPO en heures, 0 = non defini',
                `bia_date` date DEFAULT NULL COMMENT 'Date de la derniere BIA',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`),
                KEY `users_id` (`users_id`),
                KEY `groups_id` (`groups_id`),
                KEY `businesscriticities_id` (`businesscriticities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #1644 : catégorie du processus, ajoutée aussi à une table créée juste au-dessus
        // (le registre des fonctionnalités passe avant cette création à la première installation).
        BusinessProcessCategoryTables::migrate($migration);
        if (!$DB->tableExists(self::BUSINESS_PROCESSES_ITEMS_TABLE)) {
            $query = "CREATE TABLE `" . self::BUSINESS_PROCESSES_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `comment` varchar(255) NOT NULL DEFAULT '' COMMENT 'Role de l element pour le processus',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_businessprocesses_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::BUSINESS_IMPACTS_TABLE)) {
            $query = "CREATE TABLE `" . self::BUSINESS_IMPACTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `horizon_hours` int NOT NULL DEFAULT 0 COMMENT 'Duree d interruption evaluee',
                `financial` tinyint NOT NULL DEFAULT 0 COMMENT '0 non evalue a 4 critique',
                `legal` tinyint NOT NULL DEFAULT 0,
                `reputation` tinyint NOT NULL DEFAULT 0,
                `operational` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_businessprocesses_id`, `horizon_hours`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #377, deuxième étape : tables nouvelles, créées aussi à la mise à jour (aucune donnée
        // existante à reprendre).
        if (!$DB->tableExists(self::BUSINESS_PROCESS_LINKS_TABLE)) {
            $query = "CREATE TABLE `" . self::BUSINESS_PROCESS_LINKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Processus qui depend',
                `plugin_grcmanager_businessprocesses_id_upstream` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Processus dont il depend',
                `comment` varchar(255) NOT NULL DEFAULT '' COMMENT 'Role du processus amont',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (
                    `plugin_grcmanager_businessprocesses_id`, `plugin_grcmanager_businessprocesses_id_upstream`
                ),
                KEY `upstream` (`plugin_grcmanager_businessprocesses_id_upstream`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::BUSINESS_PROCESS_RISKS_TABLE)) {
            $query = "CREATE TABLE `" . self::BUSINESS_PROCESS_RISKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0,
                `comment` varchar(255) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_businessprocesses_id`, `plugin_grcmanager_risks_id`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #377, troisième étape : stratégie de reprise du processus (ajoutée aux processus
        // existants sans toucher à leurs données) et temps de reprise mesurés à chaque test.
        if (!$DB->fieldExists(self::BUSINESS_PROCESSES_TABLE, 'degraded_mode')) {
            $migration->addField(self::BUSINESS_PROCESSES_TABLE, 'degraded_mode', 'text', ['after' => 'bia_date']);
            $migration->addField(
                self::BUSINESS_PROCESSES_TABLE,
                'backup_solution',
                'text',
                ['after' => 'degraded_mode']
            );
            $migration->addField(
                self::BUSINESS_PROCESSES_TABLE,
                'recovery_procedure',
                'text',
                ['after' => 'backup_solution']
            );
            $migration->migrationOneTable(self::BUSINESS_PROCESSES_TABLE);
        }
        if (!$DB->tableExists(self::BUSINESS_PROCESS_RECOVERIES_TABLE)) {
            $query = "CREATE TABLE `" . self::BUSINESS_PROCESS_RECOVERIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_crisisexercises_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Exercice de crise du test, 0 = test hors exercice',
                `test_date` date DEFAULT NULL,
                `measured_minutes` int NOT NULL DEFAULT 0 COMMENT 'Temps de reprise mesure, en minutes',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `comment` varchar(255) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_businessprocesses_id` (`plugin_grcmanager_businessprocesses_id`),
                KEY `plugin_grcmanager_crisisexercises_id` (`plugin_grcmanager_crisisexercises_id`),
                KEY `test_date` (`test_date`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #377, quatrième étape : dernier rappel envoyé pour la BIA à revoir et pour le test de
        // reprise à refaire (échéance et état, voir \GlpiPlugin\Grcmanager\BusinessProcessReminder).
        // À la mise à jour, les échéances déjà proches ou passées sont tenues pour rappelées : pas de
        // rafale de rappels sur des échéances anciennes, que le tableau de bord signale déjà.
        if (!$DB->fieldExists(self::BUSINESS_PROCESSES_TABLE, 'bia_reminder_key')) {
            $migration->addField(self::BUSINESS_PROCESSES_TABLE, 'bia_reminder_key', 'string', [
                'value'   => '',
                'comment' => 'Echeance et etat du dernier rappel de BIA, ex. 2027-03-31|due_soon',
                'after'   => 'bia_date',
            ]);
            $migration->addField(self::BUSINESS_PROCESSES_TABLE, 'recovery_reminder_key', 'string', [
                'value'   => '',
                'comment' => 'Echeance et etat du dernier rappel de test de reprise',
                'after'   => 'bia_reminder_key',
            ]);
            $migration->migrationOneTable(self::BUSINESS_PROCESSES_TABLE);
            \GlpiPlugin\Grcmanager\BusinessProcessReminder::run(date('Y-m-d'), false);
        }
        // Issue #733 : exercices de reprise. Type d'exercice, perte de données mesurée (RPO mesuré, NULL :
        // non mesurée) et élément concerné de chaque test ; fréquence de test propre au processus
        // (0 : fréquence de la revue périodique). Un processus jamais testé est désormais rappelé : à la
        // mise à jour, l'état actuel est tenu pour rappelé (pas de rafale de rappels).
        foreach (
            [
                'exercise_type'        => "varchar(64) NOT NULL DEFAULT '' COMMENT 'Type d exercice'",
                'measured_rpo_minutes' => "int DEFAULT NULL COMMENT 'Perte de donnees en minutes, NULL = non mesuree'",
                'itemtype'             => "varchar(100) NOT NULL DEFAULT '' COMMENT 'Element teste, facultatif'",
                'items_id'             => "int {$keySign} NOT NULL DEFAULT 0",
            ] as $field => $definition
        ) {
            if (!$DB->fieldExists(self::BUSINESS_PROCESS_RECOVERIES_TABLE, $field, false)) {
                $DB->doQuery(
                    'ALTER TABLE `' . self::BUSINESS_PROCESS_RECOVERIES_TABLE . '` ADD `' . $field . '` ' . $definition
                );
            }
        }
        $migration->addKey(self::BUSINESS_PROCESS_RECOVERIES_TABLE, ['itemtype', 'items_id'], 'item');
        $migration->migrationOneTable(self::BUSINESS_PROCESS_RECOVERIES_TABLE);
        if (!$DB->fieldExists(self::BUSINESS_PROCESSES_TABLE, 'recovery_test_months', false)) {
            $DB->doQuery(
                'ALTER TABLE `' . self::BUSINESS_PROCESSES_TABLE . '` ADD `recovery_test_months` int NOT NULL DEFAULT 0'
                    . " COMMENT 'Frequence de test de reprise en mois, 0 = revue periodique'"
            );
            \GlpiPlugin\Grcmanager\BusinessProcessReminder::run(date('Y-m-d'), false);
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENT_COSTS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_COSTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) DEFAULT NULL,
                `comment` text,
                `begin_date` date DEFAULT NULL,
                `end_date` date DEFAULT NULL,
                `actiontime` int NOT NULL DEFAULT 0,
                `cost_time` decimal(20,4) NOT NULL DEFAULT 0.0000,
                `cost_fixed` decimal(20,4) NOT NULL DEFAULT 0.0000,
                `cost_material` decimal(20,4) NOT NULL DEFAULT 0.0000,
                `budgets_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `entities_id` (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // GLPI 12 : CommonITILCost lit aussi date_creation, date_mod, users_id et
        // users_id_lastupdater (comme glpi_ticketcosts) ; sans elles, l'onglet « Coûts » d'un
        // incident de sécurité échouait (HTTP 500). Ajoutées aussi sur GLPI 11, sans effet.
        $costFields = [
            'date_creation'        => ['timestamp', ['null' => true]],
            'date_mod'             => ['timestamp', ['null' => true]],
            'users_id'             => ['fkey', []],
            'users_id_lastupdater' => ['fkey', []],
        ];
        foreach ($costFields as $field => [$type, $options]) {
            if (!$DB->fieldExists(self::SECURITY_INCIDENT_COSTS_TABLE, $field)) {
                $migration->addField(self::SECURITY_INCIDENT_COSTS_TABLE, $field, $type, $options);
            }
        }

        if (!$DB->tableExists(self::SECURITY_INCIDENT_TEMPLATES_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_TEMPLATES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) DEFAULT NULL,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `comment` text,
                `allowed_statuses` varchar(255) DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        foreach (
            [
            self::SECURITY_INCIDENT_TEMPLATES_PREDEFINED_FIELDS_TABLE => true,
            self::SECURITY_INCIDENT_TEMPLATES_HIDDEN_FIELDS_TABLE => false,
            self::SECURITY_INCIDENT_TEMPLATES_MANDATORY_FIELDS_TABLE => false,
            self::SECURITY_INCIDENT_TEMPLATES_READONLY_FIELDS_TABLE => false,
            ] as $table => $hasValueColumn
        ) {
            if ($DB->tableExists($table)) {
                continue;
            }

            $valueColumn = $hasValueColumn ? "`value` longtext,\n                " : '';
            $query = "CREATE TABLE `{$table}` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `securityincidenttemplates_id` int {$keySign} NOT NULL DEFAULT 0,
                `num` int NOT NULL DEFAULT 0,
                {$valueColumn}PRIMARY KEY (`id`),
                KEY `securityincidenttemplates_id` (`securityincidenttemplates_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Colonnes requises par convention GLPI core (dérivées de strtolower(static::class) pour
        // un objet ITIL avec gestion de modèles) : CommonITILObject::getITILTemplateToUse() /
        // Entity::getUsedConfig() vont chercher ces colonnes par ce nom exact : confirmé sur le
        // plugin absorbé avant fusion, pas une supposition. Même forme que les colonnes natives
        // changetemplates_strategy/_id.
        if (!$DB->fieldExists('glpi_entities', 'plugingrcmanagersecurityincidenttemplates_strategy')) {
            $migration->addField(
                'glpi_entities',
                'plugingrcmanagersecurityincidenttemplates_strategy',
                'integer',
                ['value' => -2, 'after' => 'entities_id']
            );
        }
        if (!$DB->fieldExists('glpi_entities', 'plugingrcmanagersecurityincidenttemplates_id')) {
            $migration->addField(
                'glpi_entities',
                'plugingrcmanagersecurityincidenttemplates_id',
                'fkey',
                ['value' => 0, 'after' => 'plugingrcmanagersecurityincidenttemplates_strategy']
            );
        }
        if (!$DB->fieldExists('glpi_itilcategories', 'plugingrcmanagersecurityincidenttemplates_id')) {
            $migration->addField(
                'glpi_itilcategories',
                'plugingrcmanagersecurityincidenttemplates_id',
                'fkey',
                ['value' => 0, 'after' => 'problemtemplates_id']
            );
            $migration->addKey('glpi_itilcategories', 'plugingrcmanagersecurityincidenttemplates_id');
        }
        if (!$DB->fieldExists('glpi_profiles', 'plugingrcmanagersecurityincidenttemplates_id')) {
            $migration->addField(
                'glpi_profiles',
                'plugingrcmanagersecurityincidenttemplates_id',
                'fkey',
                ['value' => 0, 'after' => 'problemtemplates_id']
            );
            $migration->addKey('glpi_profiles', 'plugingrcmanagersecurityincidenttemplates_id');
        }

        $this->migrateSecurityIncidentTemplateReferences($migration);

        // Issue #128 : délais de notification réglementaires (NIS2, RGPD) et qualification d'un
        // ticket en incident de sécurité. Sans 'after' : la mise à jour depuis une version
        // antérieure doit fonctionner quel que soit l'ordre des colonnes existantes.
        foreach (['nis2_applicable', 'personal_data_breach'] as $flag) {
            if (!$DB->fieldExists(self::SECURITY_INCIDENTS_TABLE, $flag)) {
                $migration->addField(self::SECURITY_INCIDENTS_TABLE, $flag, 'bool', ['value' => 0]);
            }
        }
        // Issue #127 : questionnaire de sécurité fournisseur et ticket de réévaluation.
        $questionnaireFields = [
            'questionnaire_answers'  => ['text', []],
            'questionnaire_score'    => ['integer', ['null' => true, 'value' => null]],
            'questionnaire_date'     => ['timestamp', ['null' => true]],
            'questionnaire_users_id' => ['fkey', []],
            'review_tickets_id'      => ['fkey', []],
        ];
        foreach ($questionnaireFields as $field => [$type, $options]) {
            if (!$DB->fieldExists(self::SUPPLIER_RISKS_TABLE, $field)) {
                $migration->addField(self::SUPPLIER_RISKS_TABLE, $field, $type, $options);
            }
        }

        $doneFields = ['nis2_early_warning_at', 'nis2_notification_at', 'nis2_final_report_at', 'gdpr_notification_at'];
        foreach ($doneFields as $doneField) {
            if (!$DB->fieldExists(self::SECURITY_INCIDENTS_TABLE, $doneField)) {
                $migration->addField(self::SECURITY_INCIDENTS_TABLE, $doneField, 'timestamp', ['null' => true]);
            }
        }
        if (!$DB->fieldExists(self::SECURITY_INCIDENTS_TABLE, 'regulatory_alerts')) {
            $migration->addField(self::SECURITY_INCIDENTS_TABLE, 'regulatory_alerts', 'text');
        }
        if (!$DB->fieldExists(self::SECURITY_INCIDENTS_TABLE, 'is_exercise')) {
            $migration->addField(self::SECURITY_INCIDENTS_TABLE, 'is_exercise', 'bool', ['value' => 0]);
        }
        // Issue #372 : référence lisible SEC-AAAA-NNNN, source et identifiant externe. Colonnes
        // ajoutées immédiatement : les incidents existants sont numérotés juste après.
        $incidentColumns = [
            'reference'   => "varchar(20) NOT NULL DEFAULT ''",
            'source'      => "varchar(32) NOT NULL DEFAULT ''",
            'external_id' => "varchar(255) NOT NULL DEFAULT ''",
            // Issue #370 : phases de réponse NIST horodatées.
            'acknowledged_at' => 'timestamp NULL DEFAULT NULL',
            'contained_at'    => 'timestamp NULL DEFAULT NULL',
            'eradicated_at'   => 'timestamp NULL DEFAULT NULL',
            'recovered_at'    => 'timestamp NULL DEFAULT NULL',
            // Issue #600 : délais de notification DORA (incident TIC majeur) et CRA (produit
            // comportant des éléments numériques), avec leurs points de départ propres.
            'dora_major'           => 'tinyint NOT NULL DEFAULT 0',
            'dora_classified_at'   => 'timestamp NULL DEFAULT NULL',
            'dora_initial_at'      => 'timestamp NULL DEFAULT NULL',
            'dora_intermediate_at' => 'timestamp NULL DEFAULT NULL',
            'dora_final_at'        => 'timestamp NULL DEFAULT NULL',
            'cra_report_type'      => "varchar(16) NOT NULL DEFAULT ''",
            'cra_product'          => "varchar(255) NOT NULL DEFAULT ''",
            'cra_fix_available_at' => 'timestamp NULL DEFAULT NULL',
            'cra_early_warning_at' => 'timestamp NULL DEFAULT NULL',
            'cra_notification_at'  => 'timestamp NULL DEFAULT NULL',
            'cra_final_report_at'  => 'timestamp NULL DEFAULT NULL',
        ];
        foreach ($incidentColumns as $field => $definition) {
            if (!$DB->fieldExists(self::SECURITY_INCIDENTS_TABLE, $field, false)) {
                $DB->doQuery(
                    'ALTER TABLE `' . self::SECURITY_INCIDENTS_TABLE . '` ADD `' . $field . '` ' . $definition
                );
            }
        }
        \PluginGrcmanagerSecurityIncident::backfillReferences();

        // Issue #168 : un exercice = un incident fictif, ses étapes = des tâches de l'incident.
        if (!$DB->tableExists(self::CRISIS_EXERCISES_TABLE)) {
            $query = "CREATE TABLE `" . self::CRISIS_EXERCISES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `scenario` varchar(50) NOT NULL DEFAULT '',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `started_at` timestamp NULL DEFAULT NULL,
                `ended_at` timestamp NULL DEFAULT NULL,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::CRISIS_EXERCISE_STEPS_TABLE)) {
            $query = "CREATE TABLE `" . self::CRISIS_EXERCISE_STEPS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_crisisexercises_id` int {$keySign} NOT NULL DEFAULT 0,
                `step` varchar(50) NOT NULL DEFAULT '',
                `rank` int NOT NULL DEFAULT 0,
                `target_minutes` int NOT NULL DEFAULT 0,
                `plugin_grcmanager_securityincidenttasks_id` int {$keySign} NOT NULL DEFAULT 0,
                `done_at` timestamp NULL DEFAULT NULL,
                `users_id_done` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_crisisexercises_id` (`plugin_grcmanager_crisisexercises_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::COMPLIANCE_AUDIT_TICKETS_TABLE)) {
            $query = "CREATE TABLE `" . self::COMPLIANCE_AUDIT_TICKETS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `check_key` varchar(50) NOT NULL DEFAULT '',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `check_key` (`check_key`, `entities_id`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        if (!$DB->tableExists(self::CRISIS_RECOVERIES_TABLE)) {
            $query = "CREATE TABLE `" . self::CRISIS_RECOVERIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_crisisexercises_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `restored_at` timestamp NULL DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_crisisexercises_id`, `itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }
        // Issue #732 : bilan après exercice. Objectifs définis au lancement et évalués à la clôture,
        // constats (écarts) avec leur gravité et l'action d'amélioration créée à la demande, journal
        // des validations et retours en brouillon ; l'état courant est porté par l'exercice.
        if (!$DB->tableExists(self::CRISIS_EXERCISE_OBJECTIVES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CRISIS_EXERCISE_OBJECTIVES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_crisisexercises_id` int {$keySign} NOT NULL DEFAULT 0,
                `rank` int NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `outcome` varchar(16) NOT NULL DEFAULT '' COMMENT 'met, partial, not_met ; vide : non evalue',
                `comment` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_crisisexercises_id` (`plugin_grcmanager_crisisexercises_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::CRISIS_EXERCISE_FINDINGS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CRISIS_EXERCISE_FINDINGS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_crisisexercises_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `description` text,
                `severity` varchar(16) NOT NULL DEFAULT 'minor' COMMENT 'minor, major, critical',
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'action d amelioration creee a la demande',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_crisisexercises_id` (`plugin_grcmanager_crisisexercises_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::CRISIS_EXERCISE_REVIEWS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CRISIS_EXERCISE_REVIEWS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_crisisexercises_id` int {$keySign} NOT NULL DEFAULT 0,
                `action` varchar(16) NOT NULL DEFAULT '' COMMENT 'validated, reopened',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date` timestamp NULL DEFAULT NULL,
                `comment` text,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_crisisexercises_id` (`plugin_grcmanager_crisisexercises_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        foreach (
            [
                'validated_at'       => 'timestamp NULL DEFAULT NULL',
                'users_id_validator' => "int {$keySign} NOT NULL DEFAULT 0",
                // Issue #733 : type d'exercice (sur table, fonctionnel, restauration, grandeur nature...).
                'exercise_type'      => "varchar(64) NOT NULL DEFAULT ''",
            ] as $field => $definition
        ) {
            if (!$DB->fieldExists(self::CRISIS_EXERCISES_TABLE, $field, false)) {
                $DB->doQuery('ALTER TABLE `' . self::CRISIS_EXERCISES_TABLE . '` ADD `' . $field . '` ' . $definition);
            }
        }
        if (!$DB->tableExists(self::SECURITY_INCIDENTS_TICKETS_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENTS_TICKETS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_securityincidents_id`, `tickets_id`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        $migration->executeMigration();

        // Issue #293 : noms de classe stockés en base pour les classes passées dans src/.
        ItemtypeRenames::migrate($migration);

        // Migration légère->fusionnée (voir le commentaire au-dessus de la création de
        // SECURITY_INCIDENTS_TABLE) : ne s'exécute qu'une seule fois, tant que la table renommée
        // existe encore - une fois migrée et supprimée ci-dessous, ce bloc devient un no-op
        // permanent (idempotent par construction, pas besoin d'un indicateur de version séparé).
        if ($hasLegacySecurityIncidents && $DB->tableExists(self::SECURITY_INCIDENTS_LEGACY_TABLE)) {
            $this->migrateLegacySecurityIncidents();
        }
        $this->restrictGeneratedReports();
        $this->restrictAuditDocuments();

        // Issue #31 (plan d'action de traitement des risques, clause 8.3/6.1.3) : PLUSIEURS
        // actions concrètes par risque (contrairement au CAPA d'une non-conformité, qui n'a
        // qu'une action corrective ET une action préventive fixes, voir NONCONFORMITIES_TABLE
        // ci-dessus) - véritable table enfant one-to-many, comme OBJECTIVE_MEASUREMENTS_TABLE
        // ci-dessus, pas un simple lien polymorphe comme RISKS_ITEMS_TABLE (chaque action porte
        // ses propres données : description, responsable, échéance, statut, date de réalisation).
        // `plugin_grcmanager_risks_id` n'est pas une vraie clé étrangère GLPI (pas de ON DELETE
        // CASCADE natif ici), même simplification assumée que
        // `\GlpiPlugin\Grcmanager\ObjectiveMeasurement.plugin_grcmanager_objectives_id` ci-dessus, mais
        // voir \GlpiPlugin\Grcmanager\Risk::post_purgeItem() pour le nettoyage explicite ajouté malgré
        // tout (coût marginal nul, ce hook existe déjà pour RISKS_ITEMS_TABLE).
        if (!$DB->tableExists(self::RISK_TREATMENT_ACTIONS_TABLE)) {
            $query = "CREATE TABLE `" . self::RISK_TREATMENT_ACTIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL,
                `description` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de l''action',
                `due_date` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'planned'
                    COMMENT 'planned, in_progress, done',
                `completion_date` date DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `risks_id` (`plugin_grcmanager_risks_id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);
        }

        // Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : interrupteurs
        // module/CVE/modèles/tableau de bord, une seule ligne singleton (id=1) seedée avec tous
        // les indicateurs activés : même convention que RISK_MATRIX_CONFIG_TABLE ci-dessus (voir
        // SecurityIncidentModuleConfig). Tous activés par défaut : sur une install existante, ce
        // toggle ne fait que permettre de DÉSACTIVER une fonctionnalité, jamais l'inverse.
        if (!$DB->tableExists(self::SECURITY_INCIDENT_CONFIG_TABLE)) {
            $query = "CREATE TABLE `" . self::SECURITY_INCIDENT_CONFIG_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `securityincident_enabled` tinyint NOT NULL DEFAULT 1,
                `securityincident_cve_enabled` tinyint NOT NULL DEFAULT 1,
                `securityincident_templates_enabled` tinyint NOT NULL DEFAULT 1,
                `securityincident_dashboard_enabled` tinyint NOT NULL DEFAULT 1,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";

            $DB->doQuery($query);

            $DB->insert(self::SECURITY_INCIDENT_CONFIG_TABLE, array_merge(
                array_map(static fn (bool $v): int => (int) $v, SecurityIncidentModuleConfig::DEFAULTS),
                ['date_mod' => date('Y-m-d H:i:s')]
            ));
        }

        // Issue #371 : instantané des accès au module, comparé chaque jour (IncidentAccessWatch).
        if (!$DB->fieldExists(self::SECURITY_INCIDENT_CONFIG_TABLE, 'access_snapshot', false)) {
            $DB->doQuery('ALTER TABLE `' . self::SECURITY_INCIDENT_CONFIG_TABLE . '` ADD `access_snapshot` longtext');
        }
        // Issue #371 : groupe sécurité optionnel (0 = aucun : les droits de profil suffisent).
        if (!$DB->fieldExists(self::SECURITY_INCIDENT_CONFIG_TABLE, 'security_groups_id', false)) {
            $DB->doQuery(
                'ALTER TABLE `' . self::SECURITY_INCIDENT_CONFIG_TABLE . '` ADD `security_groups_id` int '
                . $keySign . ' NOT NULL DEFAULT 0'
            );
        }

        $this->migrateEntityPerimeters($migration);
        $this->seedControls();
        $this->seedControlAttributes();
        $this->seedClauses();

        $this->seedSecurityIncidentNotifications();

        $this->seedPluginNotifications();
        $this->migrateNotificationTemplateLanguages();
        $this->addRemediationToVulnerabilityDigest();
        $this->migrateResponsibleTargets();

        // Issue #538 : relance des personnes qui doivent fournir une preuve d'audit, une semaine
        // avant l'échéance puis chaque semaine de retard (une notification, rien d'autre).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\AuditEvidenceRequest',
            'auditevidencereminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Relance les personnes qui doivent fournir une preuve d\'audit avant l\'echeance',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #535 : relance hebdomadaire des personnes en retard de prise de connaissance d'une
        // politique (une notification, jamais une sanction).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\PolicyAcknowledgement',
            'policyacknowledgementreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Relance les personnes qui n\'ont pas pris connaissance d\'une politique a l\'echeance',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #546 : prévient chaque responsable des écarts de conformité de ses collaborateurs.
        // Désactivée à l'installation : l'administrateur l'active une fois les fiches renseignées,
        // pour ne pas envoyer d'un coup une notification par personne encore sans fiche.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\PersonnelCompliance',
            'personnelcompliancereminder',
            7 * DAY_TIMESTAMP,
            [
                'comment' => 'Previent les responsables des ecarts de conformite securite de leurs collaborateurs',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );

        // Issue #604, lot 2 : suppression des résultats individuels d'hameçonnage au-delà de la durée
        // de conservation réglée (sans effet tant qu'aucune durée n'est réglée ; taux gardés).
        CronTask::Register(
            \GlpiPlugin\Grcmanager\PhishingCampaign::class,
            'phishingretention',
            DAY_TIMESTAMP,
            [
                'comment' => 'Supprime les resultats individuels d hameconnage au-dela de la duree de conservation',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #126 : relance hebdomadaire des responsables en retard sur une revue des accès.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\AccessReview',
            'accessreviewreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Relance les responsables qui n\'ont pas terminé une revue des accès échue',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Sprint 2 (rappels de date de revue) : évalue chaque jour les risques dont la date de
        // revue est dépassée ou approche, et déclenche la notification GLPI seedée ci-dessus (voir
        // \GlpiPlugin\Grcmanager\Risk::cronReviewreminder(), src/Services/Risk/ReviewReminderService.php).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\Risk',
            'reviewreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Notifie le propriétaire de chaque risque dont la date de revue est '
                    . 'dépassée ou approche',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Enrichissement CVE via NVD : rattrape les CVE jamais enrichies avec succès (pending/
        // error/not_found - y compris une CVE ajoutée avant que l'admin n'active la
        // fonctionnalité) et rafraîchit celles dont la dernière récupération date de plus de 7
        // jours (une CVE encore "en cours d'analyse" chez NVD peut recevoir son score plus tard,
        // voir NvdCveEnrichmentService::refreshDue()). No-op silencieux si l'enrichissement est
        // désactivé (voir \GlpiPlugin\Grcmanager\SecurityIncidentCve::cronRefreshNvdData()).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\SecurityIncidentCve',
            'refreshnvddata',
            DAY_TIMESTAMP,
            [
                'comment' => 'Récupère/rafraîchit le score CVSS, la sévérité et les liens de '
                    . 'correctif de chaque CVE suivie, depuis le NVD',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #371 : surveillance quotidienne des accès au module des incidents de sécurité.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\IncidentAccessWatch',
            'accesswatch',
            DAY_TIMESTAMP,
            [
                'comment' => 'Signale au groupe RSSI les changements d accès au module des incidents',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #707 : connecteur SentinelOne (lecture seule), DÉSACTIVÉ à l'installation : il est
        // activé avec le connecteur dans la configuration du plugin. Un réglage existant est gardé
        // (Register ne modifie pas une tâche déjà enregistrée).
        CronTask::Register(
            \GlpiPlugin\Grcmanager\SentinelOneAlert::class,
            'sentinelone',
            HOUR_TIMESTAMP,
            [
                'comment' => 'Lit les nouvelles menaces, alertes et vulnerabilites de SentinelOne (lecture seule)',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );

        // Issue #836 : lecture de Zabbix (lecture seule), DÉSACTIVÉE à l'installation : elle est
        // activée depuis la page « Supervision Zabbix ». Un réglage existant est gardé.
        CronTask::Register(
            \GlpiPlugin\Grcmanager\ZabbixMonitoring::class,
            'zabbix',
            DAY_TIMESTAMP,
            [
                'comment' => 'Lit les hotes, problemes et disponibilites de Zabbix (lecture seule)',
                'mode'    => CronTask::MODE_EXTERNAL,
                'state'   => CronTask::STATE_DISABLE,
            ]
        );

        // Issue #183 : surveillance des fuites de données (Have I Been Pwned). Sans effet tant
        // qu'elle n'est pas activée avec une clé d'API dans la configuration du plugin.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\BreachExposure',
            'breachmonitor',
            DAY_TIMESTAMP,
            [
                'comment' => 'Vérifie les adresses professionnelles auprès de Have I Been Pwned',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Sprint 5 (risques fournisseurs/tiers) : même mécanisme de rappel de revue que le
        // registre générique ci-dessus (voir GlpiPlugin\Grcmanager\Services\Risk\ReviewReminderService,
        // partagée par les deux tâches Cron), mais une tâche dédiée : le modèle de tâche Cron de
        // GLPI enregistre/déclenche un point d'entrée statique par itemtype, une seule tâche ne
        // peut donc pas couvrir les deux tables elle-même (voir
        // \GlpiPlugin\Grcmanager\SupplierRisk::cronReviewreminder()).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\SupplierRisk',
            'reviewreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Notifie le propriétaire de chaque risque fournisseur dont la date de '
                    . 'revue est dépassée ou approche',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #30 (obligations légales/réglementaires/contractuelles) : même mécanisme de
        // rappel de revue que les deux registres de risques ci-dessus (ReviewReminderService
        // généralisé par cette issue avec un $excludeCriteria vide, voir
        // \GlpiPlugin\Grcmanager\ComplianceObligation::cronReviewreminder()).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\ComplianceObligation',
            'reviewreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Notifie le propriétaire de chaque obligation dont la date de revue '
                    . 'est dépassée ou approche',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #608 : même rappel de revue pour les enjeux et les parties intéressées.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\ContextItem',
            'reviewreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Notifie le propriétaire de chaque enjeu ou partie intéressée dont la date '
                    . 'de revue est dépassée ou approche',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #771 : relance des contacts officiels non vérifiés depuis 12 mois.
        CronTask::Register(
            \GlpiPlugin\Grcmanager\OfficialContact::class,
            'contactverification',
            DAY_TIMESTAMP,
            [
                'comment' => 'Relance le propriétaire de chaque contact officiel non vérifié depuis 12 mois',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Sprint 4 (CAPA en retard) : évalue chaque jour les non-conformités dont l'échéance est
        // dépassée et qui ne sont ni clôturées ni vérifiées, et déclenche la notification GLPI
        // seedée ci-dessus (voir \GlpiPlugin\Grcmanager\Nonconformity::cronOverduecapa(),
        // src/Services/Capa/OverdueCapaService.php).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\Nonconformity',
            'overduecapa',
            DAY_TIMESTAMP,
            [
                'comment' => 'Notifie le responsable de chaque action corrective/préventive dont '
                    . 'l\'échéance est dépassée',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Sprint 6 (formations, clauses 7.2/7.3) : évalue chaque jour les formations ayant au
        // moins un participant en retard de renouvellement, et déclenche la notification GLPI
        // seedée ci-dessus (voir \GlpiPlugin\Grcmanager\Training::cronRenewaldue(),
        // src/Services/Training/TrainingRenewalService.php).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\Training',
            'renewaldue',
            DAY_TIMESTAMP,
            [
                'comment' => 'Notifie chaque participant en retard de renouvellement pour une '
                    . 'formation',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #28 (bibliothèque de politiques de sécurité versionnées, A.5.1) : évalue chaque
        // jour les politiques dont la prochaine date de revue est dépassée ou approche, et
        // déclenche la notification GLPI seedée ci-dessus (voir
        // \GlpiPlugin\Grcmanager\Policy::cronReviewreminder(),
        // src/Services/Policy/PolicyReviewReminderService.php).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\Policy',
            'reviewreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Notifie le propriétaire de chaque politique de sécurité dont la '
                    . 'prochaine date de revue est dépassée ou approche',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #128 : délais de notification réglementaires (NIS2, RGPD) des incidents de
        // sécurité : suivi sur l'incident quand une échéance approche ou est dépassée (voir
        // PluginGrcmanagerSecurityIncident::cronRegulatorydeadlines()).
        CronTask::Register(
            'PluginGrcmanagerSecurityIncident',
            'regulatorydeadlines',
            HOUR_TIMESTAMP,
            [
                'comment' => 'Signale par un suivi les délais de notification NIS2 / RGPD proches ou dépassés',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #31 (plan d'action de traitement des risques, clause 8.3/6.1.3) : évalue chaque
        // jour les actions de traitement dont l'échéance est dépassée et qui ne sont pas encore
        // réalisées, et déclenche la notification GLPI seedée ci-dessus (voir
        // \GlpiPlugin\Grcmanager\RiskTreatmentAction::cronOverduetreatmentaction(),
        // src/Services/Risk/OverdueTreatmentActionService.php).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\RiskTreatmentAction',
            'overduetreatmentaction',
            DAY_TIMESTAMP,
            [
                'comment' => 'Notifie le responsable de chaque action de traitement de risque dont '
                    . 'l\'échéance est dépassée',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #166 : score de maturité du mois, enregistré chaque jour pour l'historique.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\Maturity',
            'maturitysnapshot',
            DAY_TIMESTAMP,
            [
                'comment' => 'Enregistre le score de maturité du mois pour l\'historique de la revue de direction',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #170 : rappel avant la fin d'une dérogation, puis ticket de réévaluation.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\Waiver',
            'waiverreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Prévient le responsable avant la fin d\'une dérogation, puis ouvre un '
                    . 'ticket de réévaluation',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #142, phase 2 : rappel au responsable 15 jours avant un événement de conformité.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\ComplianceEvent',
            'complianceeventreminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Prévient le responsable 15 jours avant un événement du calendrier de conformité',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #160 : vulnérabilités du parc. Toutes les heures, quelques versions installées
        // vérifiées auprès de NVD (limite publique de 5 requêtes par 30 s), puis CISA KEV et
        // FIRST EPSS. Sans effet tant que l'enrichissement NVD n'est pas activé.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\ParkVulnerability',
            'parkvulnerabilitysync',
            HOUR_TIMESTAMP,
            [
                'comment' => 'Vérifie les versions installées des logiciels surveillés auprès de NVD, '
                    . 'CISA KEV et FIRST EPSS',
                'mode'    => CronTask::MODE_EXTERNAL,
                'param'   => 20,
            ]
        );

        // Issue #704 : fin de vie des logiciels, systèmes et firmwares. Une fois par jour, les
        // cycles de vie des produits en service sont relus sur endoflife.date (sans effet tant que
        // la source n'est pas activée dans la configuration).
        CronTask::Register(
            \GlpiPlugin\Grcmanager\EndOfLife::class,
            \GlpiPlugin\Grcmanager\EndOfLife::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Relit la fin de support des logiciels, systemes et firmwares sur endoflife.date',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #485 : rapport des vulnérabilités du parc par e-mail. Tâche quotidienne : le rapport
        // part selon la fréquence choisie dans la configuration (désactivé par défaut).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\VulnerabilityDigest',
            'vulnerabilitydigest',
            DAY_TIMESTAMP,
            [
                'comment' => 'Envoie le rapport des vulnérabilités du parc selon la fréquence choisie',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #761 : alerte au responsable quand une étape de la préparation à la certification
        // approche ou dépasse son échéance conseillée (aucune modification automatique).
        CronTask::Register(
            \GlpiPlugin\Grcmanager\ReadinessAlert::class,
            \GlpiPlugin\Grcmanager\ReadinessAlert::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Prévient le responsable quand une étape de la préparation à la certification '
                    . 'risque d\'être en retard',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #774, lot 3 : prévient le responsable des écarts de compétence sans formation
        // planifiée, une fois par écart (aucune inscription ni session créée).
        CronTask::Register(
            \GlpiPlugin\Grcmanager\CompetenceGapAlert::class,
            \GlpiPlugin\Grcmanager\CompetenceGapAlert::CRON_NAME,
            WEEK_TIMESTAMP,
            [
                'comment' => 'Prévient le responsable des écarts de compétence sans formation planifiée',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #145 : rappel avant l'expiration d'une preuve, puis ticket de renouvellement
        // (\GlpiPlugin\Grcmanager\Evidence::cronEvidencereminder()).
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\Evidence',
            'evidencereminder',
            DAY_TIMESTAMP,
            [
                'comment' => 'Prévient le responsable avant l\'expiration d\'une preuve, puis ouvre '
                    . 'un ticket de renouvellement',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #380, deuxième étape : rappel des tests d'efficacité en retard ou proches de
        // l'échéance, et retrait de l'état « Vérifié » quand le dernier test est échu
        // (\GlpiPlugin\Grcmanager\ControlTest::cronControltestreminder()).
        CronTask::Register(
            \GlpiPlugin\Grcmanager\ControlTest::class,
            \GlpiPlugin\Grcmanager\ControlTestReminder::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Rappelle les tests d\'efficacité en retard ou proches de l\'échéance et '
                    . 'retire l\'état « Vérifié » quand le dernier test est échu',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // Issue #377, quatrième étape : rappel des BIA à revoir et des tests de reprise à refaire
        // (\GlpiPlugin\Grcmanager\BusinessProcess::cronBusinessprocessreminder()).
        CronTask::Register(
            \GlpiPlugin\Grcmanager\BusinessProcess::class,
            \GlpiPlugin\Grcmanager\BusinessProcessReminder::CRON_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Rappelle les analyses d\'impact (BIA) à revoir et les tests de reprise à refaire',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        // ProfileRight::addProfileRights() is NOT idempotent, it does a raw INSERT with no
        // existence check, so it throws a duplicate-key error on any second call, guarded here
        // the same way the sibling plugin glpi-vulnerability-manager guards its own equivalent
        // call (see its Installer.php).
        if ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::RIGHT_NAME]])->count() === 0) {
            ProfileRight::addProfileRights([self::RIGHT_NAME]);
        }
        // Registres sensibles : à sa création, le droit reprend pour chaque profil la valeur du droit
        // général (READ à PURGE) ; rien ne change pour personne tant que l'administrateur ne le
        // restreint pas dans l'onglet GRC Manager des profils.
        $sensitiveRows = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::SENSITIVE_RIGHT]]);
        if ($sensitiveRows->count() === 0) {
            ProfileRight::addProfileRights([self::SENSITIVE_RIGHT]);
            foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::RIGHT_NAME]]) as $row) {
                $DB->update(
                    'glpi_profilerights',
                    ['rights' => (int) $row['rights'] & ALLSTANDARDRIGHT],
                    ['profiles_id' => (int) $row['profiles_id'], 'name' => self::SENSITIVE_RIGHT]
                );
            }
        }

        // Issue #377 : droit de la continuité d'activité. À sa création, il reprend pour chaque profil
        // la valeur du droit des registres sensibles : personne n'obtient un accès qu'il n'avait pas.
        $continuityRows = $DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::CONTINUITY_RIGHT]]);
        if ($continuityRows->count() === 0) {
            ProfileRight::addProfileRights([self::CONTINUITY_RIGHT]);
            $sensitiveRights = $DB->request([
                'FROM'  => 'glpi_profilerights',
                'WHERE' => ['name' => self::SENSITIVE_RIGHT],
            ]);
            foreach ($sensitiveRights as $row) {
                $DB->update(
                    'glpi_profilerights',
                    ['rights' => (int) $row['rights'] & ALLSTANDARDRIGHT],
                    ['profiles_id' => (int) $row['profiles_id'], 'name' => self::CONTINUITY_RIGHT]
                );
            }
        }

        // addProfileRights() above inserts every profile at rights=0 (GLPI core's own default),
        // an admin is expected to grant it explicitly per profile via Administration > Profils,
        // except Super-Admin which always gets full rights so the plugin is usable right after
        // install without a second manual step, same lesson learned live on the sibling plugins
        // of this same author (glpi-vulnerability-manager, assetsign-glpi, Configuration-glpi-auto).
        foreach ($DB->request(['FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Super-Admin']]) as $profileRow) {
            // Issue #140 : notes de travail (onglet Notes de l'audit), en plus des droits standards.
            ProfileRight::updateProfileRights(
                (int) $profileRow['id'],
                [
                    // Issue #777 : décision de mise en production (DSI ou RSSI), droit dédié.
                    self::RIGHT_NAME      => ALLSTANDARDRIGHT | READNOTE | UPDATENOTE | ReleaseValidation::DECIDE,
                    self::SENSITIVE_RIGHT => ALLSTANDARDRIGHT,
                    // Issue #732 : validation des bilans d'exercice de crise, droit dédié.
                    self::CONTINUITY_RIGHT => ALLSTANDARDRIGHT | CrisisExerciseReview::VALIDATE,
                ]
            );
        }

        // Issue #375 : registre des traitements (RGPD). À sa création, aucun profil ne l'a, sauf le
        // Super-Admin : l'administrateur le donne au DPO dans l'onglet GRC Manager des profils. Une
        // mise à jour ne touche jamais aux droits déjà réglés.
        if ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => self::GDPR_RIGHT]])->count() === 0) {
            ProfileRight::addProfileRights([self::GDPR_RIGHT]);
            foreach ($DB->request(['FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Super-Admin']]) as $profileRow) {
                ProfileRight::updateProfileRights((int) $profileRow['id'], [self::GDPR_RIGHT => ALLSTANDARDRIGHT]);
            }
        }

        // Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : contrairement au reste
        // de ce plugin (un seul droit plat ci-dessus), l'objet ITIL fusionné garde ses propres
        // droits dédiés - un vrai objet ITIL a besoin d'une vraie granularité de visibilité (un
        // technicien voit ses incidents assignés sans forcément tout voir) que RIGHT_NAME seul ne
        // permet pas. `rule_grcmanager_securityincident` est requis par convention core (voir
        // RulePluginGrcmanagerSecurityIncidentCollection) même si aucune règle n'est encore
        // administrée par défaut.
        foreach ([self::SECURITY_INCIDENT_RIGHT, self::SECURITY_INCIDENT_RULE_RIGHT] as $right) {
            if ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => $right]])->count() === 0) {
                ProfileRight::addProfileRights([$right]);
            }
        }

        // ALLSTANDARDRIGHT seul (READ/UPDATE/CREATE/DELETE/PURGE = 31) ne suffit pas pour un objet
        // ITIL : PluginGrcmanagerSecurityIncident::getRights() ajoute READALL (bit distinct de
        // READ/READMY qu'il remplace) en plus du jeu standard - même écart déjà rencontré sur le
        // plugin absorbé avant fusion (Super-Admin recevait un vrai 403 sur un incident dont il
        // n'était pas acteur).
        foreach ($DB->request(['FROM' => 'glpi_profiles', 'WHERE' => ['name' => 'Super-Admin']]) as $profileRow) {
            ProfileRight::updateProfileRights((int) $profileRow['id'], [
                self::SECURITY_INCIDENT_RIGHT => ALLSTANDARDRIGHT | PluginGrcmanagerSecurityIncident::READALL,
                self::SECURITY_INCIDENT_RULE_RIGHT => ALLSTANDARDRIGHT,
            ]);
        }

        $this->seedDisplayPreferences();
        // Issue #772, lot 2 : colonne « Type d'audit » dans la liste des audits des instances
        // existantes, tant que leurs colonnes par défaut sont celles d'origine.
        $this->upgradeDisplayPreferences('GlpiPlugin\\Grcmanager\\Audit', [9, 1, 2, 3, 4, 5, 6]);
        // Issue #1644 : colonne « Catégorie de processus » dans la liste des processus métier.
        $this->upgradeDisplayPreferences('GlpiPlugin\\Grcmanager\\BusinessProcess', [1, 80, 3, 5, 6, 7, 8, 9]);

        // Sprint 7 (tableaux de bord, consolidation) : tableau de bord natif GLPI prêt à l'emploi,
        // voir DefaultDashboardService pour le détail (idempotent comme le reste de cette
        // méthode : upsert sur une clé fixe, jamais dupliqué au réinstall).
        DefaultDashboardService::seed();

        $migration->executeMigration();

        return true;
    }

    /**
     * Notifications du plugin (une par type d'objet et événement, voir
     * NotificationTemplateDefaults::definitions()) : modèle, traductions, notification et cibles,
     * créés une seule fois. Une notification déjà présente (éventuellement modifiée par un
     * administrateur) n'est jamais réécrite ; migrateNotificationTemplateLanguages() complète les
     * langues des modèles existants.
     *
     * Issue #582 : traduction par défaut en anglais (comme les modèles de GLPI) et une traduction par
     * langue du plugin ; nom et commentaire du modèle dans la langue par défaut de l'instance (un
     * modèle n'a qu'un nom dans GLPI).
     */
    private function seedPluginNotifications(): void
    {
        global $DB;

        $names = MoCatalog::translator(self::instanceLanguage());
        foreach (NotificationTemplateDefaults::definitions() as $key => $definition) {
            $where = ['itemtype' => $definition['itemtype'], 'event' => $definition['event']];
            if ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => $where])->count() > 0) {
                continue;
            }

            $name = NotificationTemplateDefaults::NAME_PREFIX . $names($definition['name']);
            $templateId = (int) (new NotificationTemplate())->add([
                'name'     => $name,
                'itemtype' => $definition['itemtype'],
                'comment'  => $definition['comment'] === '' ? '' : $names($definition['comment']),
            ]);
            foreach (array_merge([''], NotificationTemplateDefaults::LANGUAGES) as $language) {
                $this->insertTemplateTranslation($key, $templateId, $language);
            }

            $notification = [
                'name'         => $name,
                'entities_id'  => 0,
                'is_recursive' => 1,
                'itemtype'     => $definition['itemtype'],
                'event'        => $definition['event'],
                'is_active'    => 1,
            ];
            if ($definition['notification_comment'] !== '') {
                $notification['comment'] = $names($definition['notification_comment']);
            }
            $notificationId = (new Notification())->add($notification);
            $DB->insert('glpi_notifications_notificationtemplates', [
                'notifications_id'         => $notificationId,
                'mode'                     => 'mailing',
                'notificationtemplates_id' => $templateId,
            ]);
            foreach ($definition['targets'] as $target) {
                $DB->insert('glpi_notificationtargets', [
                    'notifications_id' => $notificationId,
                    'type'             => Notification::USER_TYPE,
                    'items_id'         => $target,
                ]);
            }
        }
    }

    /**
     * Issue #582 : les modèles créés par les versions précédentes n'avaient qu'une traduction par
     * défaut, en français. Pour chaque modèle du plugin :
     * - traduction par défaut d'origine (texte français reconnu mot pour mot, voir
     *   NotificationTemplateDefaults::LEGACY_FR) : remplacée par l'anglais ;
     * - traduction par défaut modifiée par l'administrateur : conservée telle quelle, et aucune
     *   traduction française n'est ajoutée (les destinataires francophones gardent son texte) ;
     * - langues manquantes ajoutées ; une traduction déjà présente n'est jamais modifiée ;
     * - nom et commentaire d'origine (français) traduits dans la langue de l'instance, un nom
     *   modifié est conservé.
     * Idempotent : un modèle déjà migré ne change plus.
     */
    private function migrateNotificationTemplateLanguages(): void
    {
        global $DB;

        $names = MoCatalog::translator(self::instanceLanguage());
        foreach (NotificationTemplateDefaults::definitions() as $key => $definition) {
            $name = NotificationTemplateDefaults::NAME_PREFIX . $names($definition['name']);
            $templateIds = [];
            $notifications = $DB->request([
                'FROM'  => 'glpi_notifications',
                'WHERE' => ['itemtype' => $definition['itemtype'], 'event' => $definition['event']],
            ]);
            foreach ($notifications as $notification) {
                $changes = [];
                if ($notification['name'] === $definition['legacy_name'] && $name !== $definition['legacy_name']) {
                    $changes['name'] = $name;
                }
                if (
                    $definition['legacy_notification_comment'] !== ''
                    && $notification['comment'] === $definition['legacy_notification_comment']
                ) {
                    $changes['comment'] = $names($definition['notification_comment']);
                }
                if ($changes !== []) {
                    $DB->update('glpi_notifications', $changes, ['id' => $notification['id']]);
                }
                $links = $DB->request([
                    'SELECT' => 'notificationtemplates_id',
                    'FROM'   => 'glpi_notifications_notificationtemplates',
                    'WHERE'  => ['notifications_id' => $notification['id']],
                ]);
                foreach ($links as $link) {
                    $templateIds[(int) $link['notificationtemplates_id']] = true;
                }
            }

            foreach (array_keys($templateIds) as $templateId) {
                $template = $DB->request([
                    'FROM'  => 'glpi_notificationtemplates',
                    'WHERE' => ['id' => $templateId, 'itemtype' => $definition['itemtype']],
                ])->current();
                if (!is_array($template)) {
                    continue;
                }
                $changes = [];
                if ($template['name'] === $definition['legacy_name'] && $name !== $definition['legacy_name']) {
                    $changes['name'] = $name;
                }
                if ($definition['legacy_comment'] !== '' && $template['comment'] === $definition['legacy_comment']) {
                    $changes['comment'] = $names($definition['comment']);
                }
                if ($changes !== []) {
                    $DB->update('glpi_notificationtemplates', $changes, ['id' => $templateId]);
                }
                $this->completeTemplateLanguages($key, $templateId);
            }
        }
    }

    private function completeTemplateLanguages(string $key, int $templateId): void
    {
        global $DB;

        $rows = [];
        $translations = $DB->request([
            'FROM'  => 'glpi_notificationtemplatetranslations',
            'WHERE' => ['notificationtemplates_id' => $templateId],
            'ORDER' => 'id',
        ]);
        foreach ($translations as $row) {
            $rows[(string) $row['language']] ??= $row;
        }

        $english = NotificationTemplateDefaults::build($key, MoCatalog::translator(''));
        $customDefault = false;
        if (!isset($rows[''])) {
            $this->insertTemplateTranslation($key, $templateId, '');
        } elseif (
            NotificationTemplateDefaults::sameContent(
                $rows[''],
                NotificationTemplateDefaults::build($key, NotificationTemplateDefaults::legacyTranslator())
            )
        ) {
            $DB->update('glpi_notificationtemplatetranslations', $english, ['id' => $rows['']['id']]);
        } elseif (!NotificationTemplateDefaults::sameContent($rows[''], $english)) {
            $customDefault = true;
        }

        foreach (NotificationTemplateDefaults::LANGUAGES as $language) {
            if (isset($rows[$language]) || ($customDefault && str_starts_with($language, 'fr'))) {
                continue;
            }
            $this->insertTemplateTranslation($key, $templateId, $language);
        }
    }

    private function insertTemplateTranslation(string $key, int $templateId, string $language): void
    {
        global $DB;

        $DB->insert('glpi_notificationtemplatetranslations', [
            'notificationtemplates_id' => $templateId,
            'language'                 => $language,
        ] + NotificationTemplateDefaults::build($key, MoCatalog::translator($language)));
    }

    /** Langue par défaut de l'instance (Configuration générale), pour les noms des modèles. */
    private static function instanceLanguage(): string
    {
        global $CFG_GLPI;

        return (string) ($CFG_GLPI['language'] ?? 'en_GB');
    }

    /**
     * Without this, `NotificationEvent::raiseEvent('new'|'update'|'solved'|'closed', $this)`
     * (called from `PluginGrcmanagerSecurityIncident::post_addItem()`/`post_updateItem()`) finds no
     * active `Notification` row to fire and silently does nothing. One shared `NotificationTemplate`
     * for all four events (same pattern as GLPI core's own native `Change` notifications) and four
     * `Notification` rows. Target `items_id`/`type` values (1, 3, 21, and 1/2/3/4/21 for "update")
     * are copied verbatim from a real GLPI 11 install's own `glpi_notificationtargets` rows for
     * `Change` - ported unchanged from the absorbed plugin's own Installer.php.
     */
    private function seedSecurityIncidentNotifications(): void
    {
        $itemtype = PluginGrcmanagerSecurityIncident::class;
        $tag      = strtolower($itemtype);

        $template = new NotificationTemplate();
        if (!$template->getFromDBByCrit(['itemtype' => $itemtype, 'name' => 'Security incident'])) {
            $templateId = $template->add([
                'name'    => 'Security incident',
                'itemtype' => $itemtype,
                'comment' => 'Seeded at install by the absorbed glpi-security-incidents module.',
            ]);

            (new \NotificationTemplateTranslation())->add([
                'notificationtemplates_id' => $templateId,
                'language'                 => '',
                'subject'                  => "##{$tag}.action## ##{$tag}.title##",
                'content_text'             => "##{$tag}.action## ##{$tag}.title##\n\n"
                    . "##{$tag}.url##\n\n"
                    . "##{$tag}.content##",
                'content_html'             => NotificationHtml::render([
                    NotificationHtml::lines(["##{$tag}.action## ##{$tag}.title##"]),
                    NotificationHtml::link("##{$tag}.url##", "##{$tag}.url##"),
                    NotificationHtml::lines(["##{$tag}.content##"]),
                ]),
            ]);
        } else {
            $templateId = (int) $template->getID();
        }

        $eventsAndTargets = [
            'new'    => [1, 3, 21],
            'update' => [1, 2, 3, 4, 21],
            'solved' => [1, 3, 21],
            'closed' => [1, 3, 21],
        ];

        foreach ($eventsAndTargets as $event => $targetItemsIds) {
            $notification = new Notification();
            if ($notification->getFromDBByCrit(['itemtype' => $itemtype, 'event' => $event])) {
                // Issue #363 : nom d'origine avec un tiret cadratin, renommé seulement s'il n'a pas
                // été modifié par l'administrateur.
                if ($notification->fields['name'] === "Security incident \u{2014} " . $event) {
                    $notification->update(['id' => $notification->getID(), 'name' => 'Security incident - ' . $event]);
                }
                continue;
            }

            $notificationId = $notification->add([
                'name'         => 'Security incident - ' . $event,
                'entities_id'  => 0,
                'is_recursive' => 1,
                'is_active'    => 1,
                'itemtype'     => $itemtype,
                'event'        => $event,
            ]);

            (new \Notification_NotificationTemplate())->add([
                'notifications_id'         => $notificationId,
                'notificationtemplates_id' => $templateId,
                'mode'                     => 'mailing',
            ]);

            foreach ($targetItemsIds as $targetItemsId) {
                (new \NotificationTarget())->add([
                    'notifications_id' => $notificationId,
                    'items_id'         => $targetItemsId,
                    'type'             => Notification::USER_TYPE,
                ]);
            }
        }
    }

    /**
     * Revue de sécurité 2.11.0 : la cible « Responsable » des rappels de preuve, d'événement de
     * conformité et de dérogation valait 1, l'identifiant de l'administrateur global dans GLPI ;
     * le rappel partait à l'adresse de l'administrateur. Les notifications installées par les
     * versions précédentes passent au nouvel identifiant. Idempotent.
     */
    private function migrateResponsibleTargets(): void
    {
        global $DB;

        $targets = [
            Evidence::class        => NotificationTargetEvidence::TARGET_RESPONSIBLE,
            ComplianceEvent::class => NotificationTargetComplianceEvent::TARGET_RESPONSIBLE,
            Waiver::class          => NotificationTargetWaiver::TARGET_RESPONSIBLE,
        ];
        foreach ($targets as $itemtype => $targetId) {
            $notifications = array_column(iterator_to_array($DB->request([
                'SELECT' => 'id',
                'FROM'   => 'glpi_notifications',
                'WHERE'  => ['itemtype' => $itemtype],
            ]), false), 'id');
            if ($notifications === []) {
                continue;
            }
            $DB->update('glpi_notificationtargets', ['items_id' => $targetId], [
                'notifications_id' => $notifications,
                'type'             => Notification::USER_TYPE,
                'items_id'         => Notification::GLOBAL_ADMINISTRATOR,
            ]);
        }

        // Rappel de formation installé sans aucune cible par les versions précédentes : on lui
        // donne les participants en retard, sauf si un administrateur a déjà choisi des cibles.
        $trainingNotifications = $DB->request([
            'SELECT' => 'id',
            'FROM'   => 'glpi_notifications',
            'WHERE'  => ['itemtype' => 'GlpiPlugin\\Grcmanager\\Training', 'event' => 'training_renewal_due'],
        ]);
        foreach ($trainingNotifications as $row) {
            if (countElementsInTable('glpi_notificationtargets', ['notifications_id' => (int) $row['id']]) === 0) {
                $DB->insert('glpi_notificationtargets', [
                    'notifications_id' => (int) $row['id'],
                    'type'             => Notification::USER_TYPE,
                    'items_id'         => NotificationTargetTraining::TARGET_OVERDUE_PARTICIPANTS,
                ]);
            }
        }
    }

    /**
     * Revue de sécurité 2.11.0 : la désinstallation retire aussi les lignes des tables du cœur
     * rattachées aux objets du plugin (suivis et solutions des incidents, liens de documents,
     * notes, historique, recherches enregistrées, règles des incidents). Suivis, solutions, liens
     * et règles passent par leur classe, pour que leurs propres nettoyages s'exécutent.
     */
    /**
     * Issue #538 : demandes de preuves d'un audit (mesure ou exigence, responsable, échéance,
     * statut), pièces fournies pour chaque demande (document déposé ou preuve existante de la
     * mesure, soumise ou en préparation) et accès en lecture d'un auditeur à un seul audit, limité
     * dans le temps.
     */
    /**
     * Issue #609 : motifs de sélection (NULL tant que personne ne les a renseignés : le formulaire
     * propose alors ceux déduits des risques et obligations liés) et détail d'une exclusion de la
     * SoA, avec la table des mesures compensatoires. Colonnes ajoutées vides : la justification et
     * les statuts ne bougent pas, et l'empreinte d'une SoA déjà approuvée reste la même
     * (SoaApprovalLogic::fingerprint()). Rejouable.
     */
    private function installSoaSelectionFields(
        Migration $migration,
        string $after,
        string $keySign,
        string $charset,
        string $collation
    ): void {
        global $DB;

        $selectionFields = [
            'selection_reasons'     => [
                'varchar(255) DEFAULT NULL',
                'risk_assessment, legal, contractual, stakeholder, best_practice',
            ],
            'exclusion_category'    => [
                "varchar(32) NOT NULL DEFAULT ''",
                'activity_absent, certified_provider, out_of_scope',
            ],
            'compensating_measures' => ['text', 'Mesures compensatoires d une exclusion, texte libre'],
            'residual_risk'         => ["varchar(16) NOT NULL DEFAULT ''", 'low, medium, high, critical'],
        ];
        foreach ($selectionFields as $field => [$type, $comment]) {
            if (!$DB->fieldExists(self::CONTROLS_TABLE, $field)) {
                $migration->addField(self::CONTROLS_TABLE, $field, $type, [
                    'comment' => $comment,
                    'after'   => $after,
                ]);
            }
            $after = $field;
        }
        $migration->migrationOneTable(self::CONTROLS_TABLE);

        if (!$DB->tableExists(self::CONTROLS_COMPENSATIONS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CONTROLS_COMPENSATIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL COMMENT 'Mesure exclue',
                `plugin_grcmanager_controls_id_compensating` int {$keySign} NOT NULL
                    COMMENT 'Mesure compensatoire, dans la meme SoA',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link`
                    (`plugin_grcmanager_controls_id`, `plugin_grcmanager_controls_id_compensating`),
                KEY `controls_id` (`plugin_grcmanager_controls_id`),
                KEY `controls_id_compensating` (`plugin_grcmanager_controls_id_compensating`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    private function installAuditEvidenceRequestTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::AUDIT_EVIDENCE_REQUESTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIT_EVIDENCE_REQUESTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 = exigence libre',
                `reference` varchar(255) NOT NULL DEFAULT '' COMMENT 'Reference de la liste de l auditeur',
                `description` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne qui fournit les pieces',
                `users_id_requester` int {$keySign} NOT NULL DEFAULT 0,
                `due_date` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'requested'
                    COMMENT 'requested, submitted, to_complete, accepted',
                `submission_comment` text,
                `review_comment` text COMMENT 'Motif du renvoi a completer',
                `users_id_reviewer` int {$keySign} NOT NULL DEFAULT 0,
                `date_submitted` timestamp NULL DEFAULT NULL COMMENT 'Premiere soumission',
                `date_last_submission` timestamp NULL DEFAULT NULL,
                `date_review` timestamp NULL DEFAULT NULL,
                `date_reminder` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_audits_id` (`plugin_grcmanager_audits_id`),
                KEY `plugin_grcmanager_controls_id` (`plugin_grcmanager_controls_id`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`),
                KEY `due_date` (`due_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::AUDIT_EVIDENCE_PIECES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIT_EVIDENCE_PIECES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_auditevidencerequests_id` int {$keySign} NOT NULL DEFAULT 0,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `origin` varchar(16) NOT NULL DEFAULT 'upload' COMMENT 'upload, existing',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Ajoutee par',
                `is_submitted` tinyint NOT NULL DEFAULT 0 COMMENT 'Visible de l auditeur une fois soumise',
                `date_submitted` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_auditevidencerequests_id`, `documents_id`),
                KEY `documents_id` (`documents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::AUDITOR_ACCESSES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDITOR_ACCESSES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auditeur interne ou externe',
                `date_begin` date DEFAULT NULL,
                `date_end` date DEFAULT NULL,
                `users_id_grantor` int {$keySign} NOT NULL DEFAULT 0,
                `date_revoked` timestamp NULL DEFAULT NULL,
                `users_id_revoker` int {$keySign} NOT NULL DEFAULT 0,
                `date_last_visit` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_audits_id` (`plugin_grcmanager_audits_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #606 : grille d'audit interne. Une ligne par exigence auditée (article du SMSI, mesure de
     * l'Annexe A, exigence d'un référentiel personnalisé ou point libre), avec la question, l'audité,
     * les preuves examinées (texte et documents de l'audit), le résultat et le constat lié ; modèles
     * de grille réutilisables d'un audit à l'autre. Tables nouvelles, créées aussi à la mise à jour.
     */
    private function installAuditChecklistTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::AUDIT_CHECKLIST_ITEMS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIT_CHECKLIST_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `ref_type` varchar(16) NOT NULL DEFAULT 'free' COMMENT 'clause, control, custom, free',
                `items_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Exigence, mesure ou exigence de referentiel',
                `code` varchar(50) NOT NULL DEFAULT '' COMMENT 'Numero de l exigence (ex. 9.2.2, A.5.15)',
                `label` varchar(255) NOT NULL DEFAULT '' COMMENT 'Intitule (referentiel personnalise, point libre)',
                `question` text,
                `users_id_auditee` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Personne interrogee',
                `evidence` text COMMENT 'Preuves examinees',
                `result` varchar(16) NOT NULL DEFAULT 'not_audited'
                    COMMENT 'compliant, nc_minor, nc_major, observation, improvement, not_audited',
                `comment` text,
                `plugin_grcmanager_nonconformities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Constat lie',
                `rank` int NOT NULL DEFAULT 0,
                `users_id_lastupdater` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_audits_id` (`plugin_grcmanager_audits_id`),
                KEY `ref` (`ref_type`, `code`),
                KEY `items_id` (`items_id`),
                KEY `result` (`result`),
                KEY `users_id_auditee` (`users_id_auditee`),
                KEY `plugin_grcmanager_nonconformities_id` (`plugin_grcmanager_nonconformities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::AUDIT_CHECKLIST_DOCUMENTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIT_CHECKLIST_DOCUMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_auditchecklistitems_id` int {$keySign} NOT NULL DEFAULT 0,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_auditchecklistitems_id`, `documents_id`),
                KEY `documents_id` (`documents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::AUDIT_CHECKLIST_TEMPLATES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIT_CHECKLIST_TEMPLATES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `name` varchar(255) NOT NULL DEFAULT '',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::AUDIT_CHECKLIST_TEMPLATE_ITEMS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIT_CHECKLIST_TEMPLATE_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_auditchecklisttemplates_id` int {$keySign} NOT NULL DEFAULT 0,
                `ref_type` varchar(16) NOT NULL DEFAULT 'free' COMMENT 'clause, control, custom, free',
                `items_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Exigence de referentiel personnalise',
                `code` varchar(50) NOT NULL DEFAULT '',
                `label` varchar(255) NOT NULL DEFAULT '',
                `question` text,
                `rank` int NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_auditchecklisttemplates_id` (`plugin_grcmanager_auditchecklisttemplates_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #540 : registre d'informations DORA. Champs propres à DORA rattachés aux objets de GLPI
     * sans les dupliquer : fournisseur (prestataire TIC, B_05.01), contrat (accord contractuel,
     * B_02.01, B_02.02, B_07.01), processus métier (fonction, B_06.01) ; fonctions soutenues par un
     * accord et chaîne de sous-traitance (B_05.02). Tables nouvelles, créées aussi à la mise à jour.
     */
    private function installDoraRegisterTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::DORA_PROVIDERS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::DORA_PROVIDERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0,
                `code` varchar(64) NOT NULL DEFAULT '' COMMENT 'LEI, EUID ou code national (B_05.01.0010)',
                `code_type` varchar(8) NOT NULL DEFAULT '' COMMENT 'LEI, EUID, CRN, VAT, PNR, NIN',
                `code_country` char(2) NOT NULL DEFAULT '' COMMENT 'Pays d emission d un code national',
                `additional_code` varchar(64) NOT NULL DEFAULT '',
                `additional_code_type` varchar(8) NOT NULL DEFAULT '',
                `legal_name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Vide = nom du fournisseur',
                `latin_name` varchar(255) NOT NULL DEFAULT '',
                `person_type` tinyint NOT NULL DEFAULT 1 COMMENT '1 personne morale, 2 personne physique',
                `hq_country` char(2) NOT NULL DEFAULT '',
                `currency` char(3) NOT NULL DEFAULT '' COMMENT 'Vide = devise du registre',
                `annual_cost` decimal(20,2) DEFAULT NULL COMMENT 'Vide = somme de ses accords',
                `parent_code` varchar(64) NOT NULL DEFAULT '' COMMENT 'Vide = hors groupe',
                `parent_code_type` varchar(8) NOT NULL DEFAULT '',
                `parent_code_country` char(2) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `suppliers_id` (`suppliers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::DORA_ARRANGEMENTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::DORA_ARRANGEMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `contracts_id` int {$keySign} NOT NULL DEFAULT 0,
                `reference` varchar(255) NOT NULL DEFAULT '' COMMENT 'Vide = numero du contrat',
                `arrangement_type` tinyint NOT NULL DEFAULT 0,
                `overarching_reference` varchar(255) NOT NULL DEFAULT '',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 = fournisseur unique du contrat',
                `service_types` varchar(255) NOT NULL DEFAULT '' COMMENT 'S01 a S19, separes par des virgules',
                `currency` char(3) NOT NULL DEFAULT '' COMMENT 'Vide = devise du registre',
                `annual_cost` decimal(20,2) DEFAULT NULL COMMENT 'Vide = couts du contrat sur un an',
                `termination_reason` tinyint NOT NULL DEFAULT 0,
                `notice_entity_days` int DEFAULT NULL,
                `notice_provider_days` int DEFAULT NULL,
                `governing_law_country` char(2) NOT NULL DEFAULT '',
                `provision_country` char(2) NOT NULL DEFAULT '',
                `data_storage` tinyint NOT NULL DEFAULT 0 COMMENT '1 oui, 2 non',
                `storage_countries` varchar(255) NOT NULL DEFAULT '',
                `processing_countries` varchar(255) NOT NULL DEFAULT '',
                `data_sensitivity` tinyint NOT NULL DEFAULT 0,
                `reliance` tinyint NOT NULL DEFAULT 0,
                `substitutability` tinyint NOT NULL DEFAULT 0,
                `non_substitutable_reason` tinyint NOT NULL DEFAULT 0,
                `last_audit_date` date DEFAULT NULL,
                `exit_plan` tinyint NOT NULL DEFAULT 0 COMMENT '1 oui, 2 non',
                `reintegration` tinyint NOT NULL DEFAULT 0,
                `discontinuing_impact` tinyint NOT NULL DEFAULT 0,
                `alternatives` tinyint NOT NULL DEFAULT 0 COMMENT '1 oui, 2 non, 7 non evalue',
                `alternative_providers` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `contracts_id` (`contracts_id`),
                KEY `suppliers_id` (`suppliers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::DORA_ARRANGEMENT_FUNCTIONS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::DORA_ARRANGEMENT_FUNCTIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `contracts_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`contracts_id`, `plugin_grcmanager_businessprocesses_id`),
                KEY `plugin_grcmanager_businessprocesses_id` (`plugin_grcmanager_businessprocesses_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::DORA_SUBCONTRACTORS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::DORA_SUBCONTRACTORS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `contracts_id` int {$keySign} NOT NULL DEFAULT 0,
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Sous-traitant',
                `suppliers_id_recipient` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Qui lui sous-traite, 0 = prestataire direct',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`contracts_id`, `suppliers_id`),
                KEY `suppliers_id` (`suppliers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::DORA_FUNCTIONS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::DORA_FUNCTIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_businessprocesses_id` int {$keySign} NOT NULL DEFAULT 0,
                `licensed_activity` varchar(255) NOT NULL DEFAULT '',
                `criticality` tinyint NOT NULL DEFAULT 0 COMMENT '1 oui, 2 non, 3 non evaluee',
                `criticality_reasons` varchar(300) NOT NULL DEFAULT '',
                `assessment_date` date DEFAULT NULL COMMENT 'Vide = date de la BIA',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `plugin_grcmanager_businessprocesses_id` (`plugin_grcmanager_businessprocesses_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #620 : registre des violations de données personnelles (RGPD, article 33.5). Une fiche par
     * violation, liée au besoin à l'incident de sécurité (0 = aucun) et aux traitements concernés.
     */
    private function installDataBreachTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::DATA_BREACHES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::DATA_BREACHES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `name` varchar(255) NOT NULL DEFAULT '',
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT '0 = aucun',
                `date_start` timestamp NULL DEFAULT NULL,
                `date_awareness` timestamp NULL DEFAULT NULL COMMENT 'Point de depart des 72 h (article 33.1)',
                `description` text,
                `nature` varchar(100) NOT NULL DEFAULT '[]'
                    COMMENT 'JSON : confidentiality, integrity, availability',
                `data_subjects` text COMMENT 'JSON, categories du registre des traitements',
                `subjects_count` int DEFAULT NULL COMMENT 'Nombre approximatif, NULL = inconnu',
                `data_categories` text COMMENT 'JSON, categories du registre des traitements',
                `records_count` int DEFAULT NULL COMMENT 'Nombre approximatif, NULL = inconnu',
                `data_details` text,
                `consequences` text,
                `risk_level` varchar(16) NOT NULL DEFAULT '' COMMENT 'unlikely, risk, high, vide = non evalue',
                `measures_taken` text,
                `measures_planned` text,
                `authority_decision` varchar(16) NOT NULL DEFAULT 'pending'
                    COMMENT 'pending, notified, not_notified',
                `authority_reason` text COMMENT 'Obligatoire si not_notified (article 33.5)',
                `authority_name` varchar(255) NOT NULL DEFAULT '',
                `date_notified` timestamp NULL DEFAULT NULL,
                `authority_reference` varchar(255) NOT NULL DEFAULT '',
                `delay_reason` text COMMENT 'Obligatoire si notifiee apres 72 h',
                `subjects_decision` varchar(16) NOT NULL DEFAULT 'pending'
                    COMMENT 'pending, informed, not_informed (article 34)',
                `subjects_reason` text,
                `date_subjects_informed` date DEFAULT NULL,
                `subjects_means` varchar(255) NOT NULL DEFAULT '',
                `dpo_opinion` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `comment` text,
                `is_deleted` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `plugin_grcmanager_securityincidents_id` (`plugin_grcmanager_securityincidents_id`),
                KEY `authority_decision` (`authority_decision`),
                KEY `date_awareness` (`date_awareness`),
                KEY `users_id` (`users_id`),
                KEY `is_deleted` (`is_deleted`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::DATA_BREACHES_ACTIVITIES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::DATA_BREACHES_ACTIVITIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_databreaches_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_processingactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_databreaches_id`, `plugin_grcmanager_processingactivities_id`),
                KEY `plugin_grcmanager_processingactivities_id` (`plugin_grcmanager_processingactivities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #612 : matrice des responsabilités du SMSI (article 5.3, mesure A.5.3). Les activités
     * par défaut ne sont proposées qu'à la création de la table : une mise à jour ne touche jamais
     * aux activités existantes ni ne fait revenir une activité supprimée.
     */
    private function installResponsibilityTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::RESPONSIBILITY_ACTIVITIES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::RESPONSIBILITY_ACTIVITIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `default_key` varchar(64) NOT NULL DEFAULT '' COMMENT 'Activite proposee par defaut, vide sinon',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Vide : libelle traduit de l''activite par defaut',
                `is_sensitive` tinyint NOT NULL DEFAULT 0 COMMENT 'Separation des taches verifiee',
                `control_codes` varchar(255) NOT NULL DEFAULT '' COMMENT 'Mesures de l''Annexe A (A.5.3,...)',
                `ranking` int NOT NULL DEFAULT 0,
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `default_key` (`default_key`),
                KEY `ranking` (`ranking`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
            \GlpiPlugin\Grcmanager\ResponsibilityActivity::addDefaults(0, []);
        }
        if (!$DB->tableExists(self::RESPONSIBILITY_ASSIGNMENTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::RESPONSIBILITY_ASSIGNMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_responsibilityactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'User ou Group',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `role` varchar(16) NOT NULL DEFAULT 'responsible' COMMENT 'responsible, accountable, consulted...',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_responsibilityactivities_id`, `itemtype`, `items_id`, `role`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::RESPONSIBILITY_EXPORTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::RESPONSIBILITY_EXPORTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'PDF archive',
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `documents_id` (`documents_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #608 : contexte de l'organisation (ISO 27001, articles 4.1 et 4.2). Enjeux et parties
     * intéressées dans une même table (`kind`), liens vers les risques, obligations et mesures.
     */
    private function installContextTables(
        Migration $migration,
        string $keySign,
        string $charset,
        string $collation
    ): void {
        global $DB;

        if (!$DB->tableExists(self::CONTEXT_ITEMS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CONTEXT_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `kind` varchar(16) NOT NULL DEFAULT 'issue' COMMENT 'issue, party',
                `name` varchar(255) NOT NULL DEFAULT '',
                `nature` varchar(16) NOT NULL DEFAULT 'internal' COMMENT 'internal, external (enjeux)',
                `category` varchar(32) NOT NULL DEFAULT 'other' COMMENT 'Categorie de l''enjeu, dont climate_change',
                `effect` text COMMENT 'Effet de l''enjeu sur le SMSI',
                `party_type` varchar(32) NOT NULL DEFAULT 'other' COMMENT 'Type de partie interessee',
                `suppliers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Fournisseur GLPI, 0 = aucun',
                `groups_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Groupe GLPI, 0 = aucun',
                `expectations` text COMMENT 'Besoins et attentes de la partie',
                `requirements` text COMMENT 'Exigences retenues par le SMSI',
                `relevance` varchar(16) NOT NULL DEFAULT 'to_assess' COMMENT 'to_assess, retained, not_retained',
                `justification` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Proprietaire',
                `review_date` date DEFAULT NULL,
                `last_review_date` date DEFAULT NULL COMMENT 'Derniere revue enregistree',
                `users_id_lastreviewer` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la derniere revue',
                `comment` text,
                `is_deleted` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `is_recursive` (`is_recursive`),
                KEY `kind` (`kind`),
                KEY `category` (`category`),
                KEY `suppliers_id` (`suppliers_id`),
                KEY `groups_id` (`groups_id`),
                KEY `users_id` (`users_id`),
                KEY `review_date` (`review_date`),
                KEY `users_id_lastreviewer` (`users_id_lastreviewer`),
                KEY `is_deleted` (`is_deleted`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        // Issue #608, lot 2 : revue périodique tracée (date et auteur de la dernière revue).
        if (!$DB->fieldExists(self::CONTEXT_ITEMS_TABLE, 'last_review_date')) {
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'last_review_date', 'date', ['after' => 'review_date']);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'users_id_lastreviewer', 'fkey', [
                'after' => 'last_review_date',
            ]);
            $migration->addKey(self::CONTEXT_ITEMS_TABLE, 'users_id_lastreviewer');
            $migration->migrationOneTable(self::CONTEXT_ITEMS_TABLE);
        }
        // Issue #771 : registre des contacts officiels (A.5.5, A.5.6). Une partie intéressée marquée
        // « contact officiel » porte ses coordonnées, qui la contacte, quand, dans quel délai, et la
        // date de dernière vérification. Pas de table à part : la partie existe déjà dans le contexte.
        if (!$DB->fieldExists(self::CONTEXT_ITEMS_TABLE, 'is_official_contact')) {
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'is_official_contact', 'bool', [
                'after' => 'groups_id',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'contact_category', 'string', [
                'after' => 'is_official_contact', 'value' => '',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'contact_details', 'text', [
                'after' => 'contact_category',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'users_id_internal', 'fkey', [
                'after' => 'contact_details',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'groups_id_internal', 'fkey', [
                'after' => 'users_id_internal',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'when_to_contact', 'text', [
                'after' => 'groups_id_internal',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'contact_delay', 'string', [
                'after' => 'when_to_contact', 'value' => '',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'on_security_incident', 'bool', [
                'after' => 'contact_delay',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'on_data_breach', 'bool', [
                'after' => 'on_security_incident',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'contact_verified_date', 'date', [
                'after' => 'on_data_breach',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'users_id_contactverifier', 'fkey', [
                'after' => 'contact_verified_date',
            ]);
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'contact_reminder_date', 'timestamp', [
                'after' => 'users_id_contactverifier',
            ]);
            foreach (
                [
                    'is_official_contact', 'users_id_internal', 'groups_id_internal', 'contact_verified_date',
                    'users_id_contactverifier',
                ] as $key
            ) {
                $migration->addKey(self::CONTEXT_ITEMS_TABLE, $key);
            }
            $migration->migrationOneTable(self::CONTEXT_ITEMS_TABLE);
        }
        // Issue #771, lot 2 : délai chiffré en heures (72 pour une violation de données), qui donne
        // l'échéance de prévenance depuis un incident ou une violation. 0 : pas de délai chiffré.
        if (!$DB->fieldExists(self::CONTEXT_ITEMS_TABLE, 'contact_delay_hours')) {
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'contact_delay_hours', 'integer', [
                'after' => 'contact_delay', 'value' => 0,
            ]);
            $migration->migrationOneTable(self::CONTEXT_ITEMS_TABLE);
        }
        // Issue #771, lot 3 : catégories d'incident pour lesquelles prévenir le contact (JSON, vide :
        // tous les incidents), pour proposer les contacts selon le type de l'incident.
        if (!$DB->fieldExists(self::CONTEXT_ITEMS_TABLE, 'contact_incident_categories')) {
            $migration->addField(self::CONTEXT_ITEMS_TABLE, 'contact_incident_categories', 'text', [
                'after' => 'on_data_breach',
            ]);
            $migration->migrationOneTable(self::CONTEXT_ITEMS_TABLE);
        }
        if (!$DB->tableExists(self::CONTEXT_ITEMS_LINKS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CONTEXT_ITEMS_LINKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_contextitems_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Risque, obligation ou mesure',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_contextitems_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #703 : registre NIS2 Italia - ACN. Catégorie (importante ou essentielle) réglée par entité
     * GLPI, un point par exigence des allegati 1 et 2 pour chaque entité réglée, et liens des points
     * vers les politiques du plugin.
     */
    private function installAcnTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ACN_ENTITIES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::ACN_ENTITIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `category` varchar(16) NOT NULL DEFAULT '' COMMENT 'important, essential',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `entities_id` (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::ACN_REQUIREMENTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::ACN_REQUIREMENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 1,
                `code` varchar(16) NOT NULL DEFAULT '' COMMENT 'Misura del Framework nazionale, ex. DE.CM-01',
                `point` int NOT NULL DEFAULT 0 COMMENT 'Punto della misura',
                `applicability` varchar(16) NOT NULL DEFAULT 'yes' COMMENT 'yes, partial, no',
                `justification` text,
                `implementation_status` varchar(16) NOT NULL DEFAULT 'not_started'
                    COMMENT 'not_started, in_progress, implemented, verified',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsabile',
                `due_date` date DEFAULT NULL,
                `approval_date` date DEFAULT NULL COMMENT 'Approvazione degli organi di amministrazione',
                `approval_reference` varchar(255) NOT NULL DEFAULT '' COMMENT 'Delibera, verbale...',
                `comment` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`entities_id`, `code`, `point`),
                KEY `is_recursive` (`is_recursive`),
                KEY `implementation_status` (`implementation_status`),
                KEY `users_id` (`users_id`),
                KEY `due_date` (`due_date`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::ACN_REQUIREMENTS_LINKS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::ACN_REQUIREMENTS_LINKS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_acnrequirements_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Politique',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_acnrequirements_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #535 : public cible d'une politique (groupes, profils, entités), campagnes de prise de
     * connaissance (une par version approuvée) et confirmation de chaque personne du public.
     */
    private function installPolicyAcknowledgementTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::POLICY_AUDIENCES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::POLICY_AUDIENCES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_policies_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'Group, Profile, Entity',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0 COMMENT 'Entite : sous-entites comprises',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_policies_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::POLICY_CAMPAIGNS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::POLICY_CAMPAIGNS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_policies_id` int {$keySign} NOT NULL DEFAULT 0,
                `version` varchar(16) NOT NULL DEFAULT '',
                `status` varchar(16) NOT NULL DEFAULT 'open' COMMENT 'open, closed',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Lancee par',
                `date_launch` timestamp NULL DEFAULT NULL,
                `due_date` date DEFAULT NULL,
                `date_close` timestamp NULL DEFAULT NULL,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Rapport archive a la cloture',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_policies_id` (`plugin_grcmanager_policies_id`),
                KEY `status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::POLICY_CAMPAIGNS_USERS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::POLICY_CAMPAIGNS_USERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_policycampaigns_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite ou la personne est comptee',
                `date_acknowledged` timestamp NULL DEFAULT NULL,
                `date_reminder` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_policycampaigns_id`, `users_id`),
                KEY `users_id` (`users_id`),
                KEY `entities_id` (`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #611 : approbation des politiques par la direction. Une ligne par version soumise
     * (PDF figé = Document GLPI lié, `pdf_sha256` = empreinte du fichier, `fingerprint` = empreinte
     * du contenu, voir PolicyApprovalRules), une ligne par approbateur et sa réponse, les
     * approbateurs désignés de chaque politique, et la règle de validation de la politique
     * (`approval_quorum` : -1 = règle de la configuration, 0 = tous, N = au moins N).
     *
     * Les politiques déjà approuvées gardent leur statut : une version « approuvée avant le
     * circuit » (`is_legacy`, sans empreinte) les distingue (PolicyVersion::markLegacyApproved()).
     */
    private function installPolicyApprovalTables(
        Migration $migration,
        string $keySign,
        string $charset,
        string $collation
    ): void {
        global $DB;

        if (!$DB->tableExists(self::POLICY_VERSIONS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::POLICY_VERSIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_policies_id` int {$keySign} NOT NULL DEFAULT 0,
                `version` varchar(16) NOT NULL DEFAULT '' COMMENT 'Numero de version de la politique',
                `revision` int NOT NULL DEFAULT 0 COMMENT 'Numero de la demande pour cette politique',
                `status` varchar(16) NOT NULL DEFAULT 'pending'
                    COMMENT 'pending, approved, rejected, withdrawn',
                `quorum` int NOT NULL DEFAULT 0 COMMENT '0 = tous, N = au moins N approbations',
                `is_legacy` tinyint NOT NULL DEFAULT 0 COMMENT 'Approuvee avant le circuit, sans empreinte',
                `fingerprint` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du contenu de la politique',
                `pdf_sha256` char(64) NOT NULL DEFAULT '' COMMENT 'SHA-256 du PDF fige',
                `documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'PDF fige',
                `record_documents_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Proces-verbal d approbation',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Demandeur',
                `comment` text,
                `date_answered` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_policies_id` (`plugin_grcmanager_policies_id`),
                KEY `status` (`status`),
                KEY `users_id` (`users_id`),
                KEY `documents_id` (`documents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::POLICY_VERSIONS_USERS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::POLICY_VERSIONS_USERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_policyversions_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, rejected',
                `comment` text,
                `date_answered` timestamp NULL DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity_link` (`plugin_grcmanager_policyversions_id`, `users_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::POLICY_APPROVERS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::POLICY_APPROVERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_policies_id` int {$keySign} NOT NULL DEFAULT 0,
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'User, Group',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_policies_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->fieldExists(self::POLICIES_TABLE, 'approval_quorum')) {
            $migration->addField(
                self::POLICIES_TABLE,
                'approval_quorum',
                'integer',
                ['value' => -1, 'after' => 'acknowledgement_days']
            );
            $migration->migrationOneTable(self::POLICIES_TABLE);
        }
        \GlpiPlugin\Grcmanager\PolicyVersion::markLegacyApproved();
    }

    /**
     * Issue #601 : suivi des délais de correction de chaque vulnérabilité du parc (couple CVE et
     * produit du catalogue) : première détection, conservée même quand NVD est interrogé de nouveau,
     * niveau, échéance connue avant un changement de niveau, date de correction. Et les CVE couvertes
     * par une dérogation de sécurité.
     */
    /**
     * Issue #707 : connecteur SentinelOne en lecture seule. Propositions d'incidents (menaces et
     * alertes à vérifier), agents de la console rapprochés des ordinateurs, vulnérabilités
     * applicatives. Création seulement si absentes : rejouable.
     */
    private function installSentinelOneTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::SENTINELONE_ALERTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::SENTINELONE_ALERTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `external_id` varchar(64) NOT NULL DEFAULT '' COMMENT 'Identifiant SentinelOne (anti-doublon)',
                `kind` varchar(10) NOT NULL DEFAULT 'threat' COMMENT 'threat ou alert',
                `name` varchar(255) NOT NULL DEFAULT '',
                `detected_at` timestamp NULL DEFAULT NULL,
                `severity` varchar(10) NOT NULL DEFAULT 'minor',
                `hostname` varchar(255) NOT NULL DEFAULT '',
                `username` varchar(255) NOT NULL DEFAULT '',
                `agent_id` varchar(64) NOT NULL DEFAULT '',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0,
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_recursive` tinyint NOT NULL DEFAULT 0,
                `data` longtext COMMENT 'Champs lus dans l API (JSON), jamais modifies',
                `status` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending, imported, ignored',
                `plugin_grcmanager_securityincidents_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Qui a importe ou ecarte',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `external_id` (`external_id`),
                KEY `status` (`status`),
                KEY `entities_id` (`entities_id`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::SENTINELONE_AGENTS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::SENTINELONE_AGENTS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `agent_id` varchar(64) NOT NULL DEFAULT '',
                `uuid` varchar(64) NOT NULL DEFAULT '',
                `computer_name` varchar(255) NOT NULL DEFAULT '',
                `serial` varchar(255) NOT NULL DEFAULT '',
                `os` varchar(255) NOT NULL DEFAULT '',
                `is_active` tinyint NOT NULL DEFAULT 0,
                `last_active` timestamp NULL DEFAULT NULL,
                `computers_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Par numero de serie ou nom exact',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `agent_id` (`agent_id`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::SENTINELONE_VULNERABILITIES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::SENTINELONE_VULNERABILITIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `unicity` char(40) NOT NULL DEFAULT '' COMMENT 'SHA-1 de CVE, poste, application, version',
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `endpoint_id` varchar(64) NOT NULL DEFAULT '',
                `endpoint_name` varchar(255) NOT NULL DEFAULT '',
                `application` varchar(255) NOT NULL DEFAULT '',
                `version` varchar(100) NOT NULL DEFAULT '',
                `score` decimal(3,1) DEFAULT NULL,
                `severity` varchar(20) NOT NULL DEFAULT '',
                `computers_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`unicity`),
                KEY `cve_id` (`cve_id`),
                KEY `computers_id` (`computers_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    private function installParkRemediationTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::PARK_CVE_REMEDIATIONS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::PARK_CVE_REMEDIATIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_canonicalproducts_id` int {$keySign} NOT NULL DEFAULT 0,
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `date_first_seen` date DEFAULT NULL COMMENT 'Premiere detection, jamais modifiee',
                `date_start` date DEFAULT NULL COMMENT 'Debut du delai (premiere detection ou reapparition)',
                `date_last_seen` date DEFAULT NULL,
                `date_fixed` date DEFAULT NULL COMMENT 'Disparue du parc ce jour-la',
                `level` varchar(10) NOT NULL DEFAULT 'medium' COMMENT 'kev, critical, high, medium, low',
                `is_critical` tinyint NOT NULL DEFAULT 0 COMMENT 'Actif de classification C/I/D elevee',
                `date_level` date DEFAULT NULL COMMENT 'Niveau actuel constate depuis',
                `previous_due` date DEFAULT NULL COMMENT 'Echeance connue avant le dernier changement de niveau',
                `entities` text COMMENT 'Entites des machines touchees (JSON)',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_canonicalproducts_id`, `cve_id`),
                KEY `cve_id` (`cve_id`),
                KEY `date_fixed` (`date_fixed`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::WAIVERS_CVES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::WAIVERS_CVES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_waivers_id` int {$keySign} NOT NULL DEFAULT 0,
                `cve_id` varchar(20) NOT NULL DEFAULT '',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_waivers_id`, `cve_id`),
                KEY `cve_id` (`cve_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #704 : cache des cycles de vie lus sur endoflife.date (un produit par ligne) et
     * correspondances manuelles entre un nom de GLPI et un produit. Idempotent.
     */
    /**
     * Issue #607 : échantillon tiré dans GLPI pour un test d'efficacité (population, critères,
     * période couverte, taille, méthode et graine du tirage, auteur et date), liste figée des
     * éléments tirés avec leur résultat ; relecture du test par une seconde personne. Tables et
     * colonnes nouvelles, créées aussi à la mise à jour sans toucher aux tests existants.
     */
    private function installControlTestSampleTables(
        Migration $migration,
        string $keySign,
        string $charset,
        string $collation
    ): void {
        global $DB;

        if (!$DB->tableExists(self::CONTROL_TEST_SAMPLES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CONTROL_TEST_SAMPLES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_controls_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_controltests_id` int {$keySign} NOT NULL DEFAULT 0
                    COMMENT 'Test enregistre depuis l echantillon, 0 tant qu il est ouvert',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Question posee sur chaque element',
                `itemtype` varchar(100) NOT NULL DEFAULT '' COMMENT 'User, Computer, Ticket, Change',
                `criteria` text COMMENT 'Criteres de la population (JSON)',
                `period_start` date DEFAULT NULL,
                `period_end` date DEFAULT NULL,
                `population_count` int NOT NULL DEFAULT 0,
                `sample_size` int NOT NULL DEFAULT 0,
                `operating_frequency` varchar(16) NOT NULL DEFAULT '',
                `draw_method` varchar(32) NOT NULL DEFAULT '',
                `seed` varchar(64) NOT NULL DEFAULT '',
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur du tirage',
                `date_draw` timestamp NULL DEFAULT NULL,
                `proposed_result` varchar(16) NOT NULL DEFAULT '',
                `result_justification` text,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_controls_id` (`plugin_grcmanager_controls_id`),
                KEY `plugin_grcmanager_controltests_id` (`plugin_grcmanager_controltests_id`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::CONTROL_TEST_SAMPLE_ITEMS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::CONTROL_TEST_SAMPLE_ITEMS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_controltestsamples_id` int {$keySign} NOT NULL DEFAULT 0,
                `rank` int NOT NULL DEFAULT 0 COMMENT 'Ordre du tirage',
                `itemtype` varchar(100) NOT NULL DEFAULT '',
                `items_id` int {$keySign} NOT NULL DEFAULT 0,
                `label` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom de l element au tirage',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Entite de l element au tirage',
                `result` varchar(16) NOT NULL DEFAULT '' COMMENT 'compliant, noncompliant, na',
                `comment` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Derniere personne a l avoir evalue',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_controltestsamples_id`, `itemtype`, `items_id`),
                KEY `item` (`itemtype`, `items_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->fieldExists(self::CONTROL_TESTS_TABLE, 'review_status')) {
            $migration->addField(self::CONTROL_TESTS_TABLE, 'users_id_recorder', 'fkey', ['after' => 'users_id']);
            $migration->addField(self::CONTROL_TESTS_TABLE, 'review_status', 'string', [
                'value'   => '',
                'comment' => 'vide (pas de relecture), pending, approved, returned',
                'after'   => 'plugin_grcmanager_nonconformities_id',
            ]);
            $migration->addField(self::CONTROL_TESTS_TABLE, 'users_id_reviewer', 'fkey', ['after' => 'review_status']);
            $migration->addField(
                self::CONTROL_TESTS_TABLE,
                'review_date',
                'timestamp',
                ['after' => 'users_id_reviewer']
            );
            $migration->addField(self::CONTROL_TESTS_TABLE, 'review_comment', 'text', ['after' => 'review_date']);
            $migration->addKey(self::CONTROL_TESTS_TABLE, 'review_status', 'review_status');
            $migration->addKey(self::CONTROL_TESTS_TABLE, 'users_id_reviewer', 'users_id_reviewer');
            $migration->migrationOneTable(self::CONTROL_TESTS_TABLE);
        }
    }

    /**
     * Issue #542 : actions décidées en revue de direction (suivies jusqu'à leur réalisation, reprises
     * par le dossier de la revue suivante, 9.3.2 a) et dossiers préparatoires générés (PDF archivé
     * sur la revue, période couverte et empreinte SHA-256).
     */
    /**
     * Issue #773 : programme d'audit interne selon l'ISO 19011. Processus (activités de la matrice
     * des responsabilités) visés par un audit, justification de chaque conflit d'indépendance
     * d'un auditeur, remise du rapport à la direction (date et destinataire, 9.3.2 d 3).
     */
    private function installAuditProgrammeTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::AUDITS_PROCESSES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDITS_PROCESSES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `plugin_grcmanager_responsibilityactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_audits_id`, `plugin_grcmanager_responsibilityactivities_id`),
                KEY `activities_id` (`plugin_grcmanager_responsibilityactivities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::AUDIT_INDEPENDENCE_WAIVERS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIT_INDEPENDENCE_WAIVERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auditeur en conflit',
                `plugin_grcmanager_responsibilityactivities_id` int {$keySign} NOT NULL DEFAULT 0,
                `justification` text,
                `users_id_author` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la justification',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_audits_id`, `users_id`,
                    `plugin_grcmanager_responsibilityactivities_id`),
                KEY `activities_id` (`plugin_grcmanager_responsibilityactivities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::AUDIT_REPORT_DELIVERIES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::AUDIT_REPORT_DELIVERIES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_audits_id` int {$keySign} NOT NULL DEFAULT 0,
                `delivery_date` date DEFAULT NULL,
                `users_id_recipient` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Destinataire (direction)',
                `comment` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la saisie',
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`plugin_grcmanager_audits_id`),
                KEY `users_id_recipient` (`users_id_recipient`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    private function installManagementReviewDossierTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::MANAGEMENT_REVIEW_ACTIONS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::MANAGEMENT_REVIEW_ACTIONS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_managementreviews_id` int {$keySign} NOT NULL DEFAULT 0,
                `description` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable de l''action',
                `due_date` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'planned' COMMENT 'planned, in_progress, done',
                `completion_date` date DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `reviews_id` (`plugin_grcmanager_managementreviews_id`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`),
                KEY `due_date` (`due_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::MANAGEMENT_REVIEW_DOSSIERS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::MANAGEMENT_REVIEW_DOSSIERS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_managementreviews_id` int {$keySign} NOT NULL DEFAULT 0,
                `documents_id` int {$keySign} NOT NULL DEFAULT 0,
                `sha256` varchar(64) NOT NULL DEFAULT '' COMMENT 'Empreinte du PDF archive',
                `period_start` date DEFAULT NULL,
                `period_end` date DEFAULT NULL,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Auteur de la generation',
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `reviews_id` (`plugin_grcmanager_managementreviews_id`),
                KEY `documents_id` (`documents_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    private function installEndOfLifeTables(string $keySign, string $charset, string $collation): void
    {
        global $DB;

        if (!$DB->tableExists(self::ENDOFLIFE_CYCLES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::ENDOFLIFE_CYCLES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `product` varchar(64) NOT NULL DEFAULT '' COMMENT 'Identifiant endoflife.date',
                `cycles` longtext COMMENT 'Cycles valides (JSON)',
                `error` varchar(32) NOT NULL DEFAULT '' COMMENT 'Derniere erreur de lecture',
                `date_checked` timestamp NULL DEFAULT NULL COMMENT 'Dernier essai',
                `date_success` timestamp NULL DEFAULT NULL COMMENT 'Derniere lecture reussie',
                PRIMARY KEY (`id`),
                UNIQUE KEY `product` (`product`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
        if (!$DB->tableExists(self::ENDOFLIFE_MAPPINGS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::ENDOFLIFE_MAPPINGS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `kind` varchar(16) NOT NULL DEFAULT 'software' COMMENT 'software, os, firmware',
                `name` varchar(255) NOT NULL DEFAULT '' COMMENT 'Nom exact dans GLPI',
                `product` varchar(64) NOT NULL DEFAULT '' COMMENT 'Produit endoflife.date, vide : ne pas suivre',
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `unicity` (`kind`, `name`),
                KEY `product` (`product`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }
    }

    /**
     * Issue #601 : le rapport des vulnérabilités par e-mail gagne une section « délais de
     * correction » (balise ##vulndigest.remediation##, vide tant que la politique est désactivée).
     * Les traductions existantes ne sont jamais réécrites (migrateNotificationTemplateLanguages()) :
     * la balise est seulement insérée après celle des rançongiciels, dans chaque traduction qui ne
     * l'a pas encore, y compris un texte modifié par l'administrateur. Idempotent.
     */
    private function addRemediationToVulnerabilityDigest(): void
    {
        global $DB;

        $templates = [];
        foreach (
            $DB->request([
                'SELECT' => 'notificationtemplates_id',
                'FROM'   => 'glpi_notifications_notificationtemplates',
                'WHERE'  => ['notifications_id' => new \Glpi\DBAL\QuerySubQuery([
                    'SELECT' => 'id',
                    'FROM'   => 'glpi_notifications',
                    'WHERE'  => ['itemtype' => \GlpiPlugin\Grcmanager\VulnerabilityDigest::class],
                ])],
            ]) as $link
        ) {
            $templates[] = (int) $link['notificationtemplates_id'];
        }
        if ($templates === []) {
            return;
        }
        foreach (
            $DB->request([
                'FROM'  => 'glpi_notificationtemplatetranslations',
                'WHERE' => ['notificationtemplates_id' => $templates],
            ]) as $row
        ) {
            $changes = NotificationTemplateDefaults::withRemediation(
                (string) $row['content_text'],
                (string) $row['content_html']
            );
            if ($changes !== null) {
                $DB->update('glpi_notificationtemplatetranslations', $changes, ['id' => $row['id']]);
            }
        }
    }

    /**
     * Issue #378 : appétence et tolérance par catégorie de risque, indicateurs de risque (KRI) et
     * leur historique, signature de l'acceptation formelle d'un risque. Création ou ajout des
     * colonnes manquantes : une mise à jour garde les données existantes.
     */
    private function installRiskAppetiteTables(Migration $migration): void
    {
        global $DB;

        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $keySign   = DBConnection::getDefaultPrimaryKeySignOption();

        if (!$DB->tableExists(self::RISK_APPETITES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::RISK_APPETITES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `category` varchar(32) NOT NULL COMMENT 'Categorie du registre des risques',
                `appetite_level` varchar(16) NOT NULL DEFAULT '' COMMENT 'low, medium, high, critical',
                `tolerance_level` varchar(16) NOT NULL DEFAULT '' COMMENT 'Vide = appetite_level',
                `statement` text,
                `users_id_approval` int {$keySign} NOT NULL DEFAULT 0,
                `is_direction_approval` tinyint NOT NULL DEFAULT 0,
                `date_approval` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `category` (`category`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::RISK_INDICATORS_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::RISK_INDICATORS_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `name` varchar(255) NOT NULL DEFAULT '',
                `entities_id` int {$keySign} NOT NULL DEFAULT 0,
                `description` text,
                `category` varchar(32) NOT NULL DEFAULT '',
                `plugin_grcmanager_risks_id` int {$keySign} NOT NULL DEFAULT 0,
                `users_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Responsable',
                `source` varchar(40) NOT NULL DEFAULT 'manual',
                `unit` varchar(32) NOT NULL DEFAULT '',
                `direction` varchar(20) NOT NULL DEFAULT 'higher_is_worse',
                `threshold_warning` decimal(14,2) DEFAULT NULL,
                `threshold_critical` decimal(14,2) DEFAULT NULL,
                `last_value` decimal(14,2) DEFAULT NULL,
                `last_value_date` date DEFAULT NULL,
                `status` varchar(16) NOT NULL DEFAULT 'none' COMMENT 'green, orange, red, none',
                `tickets_id` int {$keySign} NOT NULL DEFAULT 0 COMMENT 'Dernier ticket ouvert au rouge',
                `alert_status` varchar(16) NOT NULL DEFAULT '' COMMENT 'Derniere alerte envoyee : orange, red ou vide',
                `is_active` tinyint NOT NULL DEFAULT 1,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `entities_id` (`entities_id`),
                KEY `plugin_grcmanager_risks_id` (`plugin_grcmanager_risks_id`),
                KEY `users_id` (`users_id`),
                KEY `status` (`status`),
                KEY `tickets_id` (`tickets_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        if (!$DB->tableExists(self::RISK_INDICATOR_VALUES_TABLE)) {
            $DB->doQuery("CREATE TABLE `" . self::RISK_INDICATOR_VALUES_TABLE . "` (
                `id` int {$keySign} NOT NULL AUTO_INCREMENT,
                `plugin_grcmanager_riskindicators_id` int {$keySign} NOT NULL DEFAULT 0,
                `value_date` date DEFAULT NULL,
                `value` decimal(14,2) NOT NULL DEFAULT 0,
                `status` varchar(16) NOT NULL DEFAULT 'none',
                `comment` text,
                `users_id` int {$keySign} NOT NULL DEFAULT 0,
                `is_automatic` tinyint NOT NULL DEFAULT 0,
                `date_creation` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `plugin_grcmanager_riskindicators_id` (`plugin_grcmanager_riskindicators_id`),
                KEY `value_date` (`value_date`),
                KEY `users_id` (`users_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}");
        }

        // Signature de l'acceptation formelle d'un risque au-dessus de l'appétence.
        if (!$DB->fieldExists(self::RISKS_TABLE, 'users_id_acceptance')) {
            $migration->addField(self::RISKS_TABLE, 'users_id_acceptance', 'fkey', ['after' => 'justification']);
            $migration->addField(self::RISKS_TABLE, 'date_acceptance', 'timestamp', ['after' => 'users_id_acceptance']);
            $migration->addKey(self::RISKS_TABLE, 'users_id_acceptance');
            $migration->migrationOneTable(self::RISKS_TABLE);
        }
        // Issue #378, quatrième étape : risque résiduel, après traitement (vide : non évalué).
        if (!$DB->fieldExists(self::RISKS_TABLE, 'residual_level')) {
            $migration->addField(self::RISKS_TABLE, 'residual_probability', 'string', [
                'value' => '',
                'after' => 'impact',
            ]);
            $migration->addField(self::RISKS_TABLE, 'residual_impact', 'string', [
                'value' => '',
                'after' => 'residual_probability',
            ]);
            $migration->addField(self::RISKS_TABLE, 'residual_level', 'string', [
                'value'   => '',
                'after'   => 'residual_impact',
                'comment' => 'Calcule depuis residual_probability x residual_impact',
            ]);
            $migration->addKey(self::RISKS_TABLE, 'residual_level');
            $migration->migrationOneTable(self::RISKS_TABLE);
        }
        // Issue #378, troisième étape : acceptation signée par un membre du groupe Direction (au-delà de la
        // tolérance, seule la direction peut accepter), et appétence approuvée par la direction.
        if (!$DB->fieldExists(self::RISKS_TABLE, 'is_direction_acceptance')) {
            $migration->addField(self::RISKS_TABLE, 'is_direction_acceptance', 'bool', ['after' => 'date_acceptance']);
            $migration->migrationOneTable(self::RISKS_TABLE);
        }
        // Issue #602 : référence du risque dans le registre tenu en tableur, clé de l'import CSV
        // (un nouvel import met à jour le risque au lieu d'en créer un second).
        if (!$DB->fieldExists(self::RISKS_TABLE, 'external_ref')) {
            $migration->addField(self::RISKS_TABLE, 'external_ref', 'string', ['value' => '', 'after' => 'id']);
            $migration->addKey(self::RISKS_TABLE, 'external_ref');
            $migration->migrationOneTable(self::RISKS_TABLE);
        }
        if (
            $DB->tableExists(self::RISK_APPETITES_TABLE)
            && !$DB->fieldExists(self::RISK_APPETITES_TABLE, 'is_direction_approval')
        ) {
            $migration->addField(self::RISK_APPETITES_TABLE, 'is_direction_approval', 'bool', [
                'after' => 'users_id_approval',
            ]);
            $migration->migrationOneTable(self::RISK_APPETITES_TABLE);
        }

        // Issue #378, deuxième étape : dernière alerte envoyée pour un KRI (\GlpiPlugin\Grcmanager\KriAlert),
        // pour ne prévenir qu'une fois par changement d'état. À la mise à jour, un KRI déjà au rouge
        // est tenu pour prévenu (niveau d'alerte par défaut) : pas de rafale d'alertes anciennes.
        if (!$DB->fieldExists(self::RISK_INDICATORS_TABLE, 'alert_status')) {
            $migration->addField(self::RISK_INDICATORS_TABLE, 'alert_status', 'string', [
                'value'   => '',
                'comment' => 'Derniere alerte envoyee : orange, red ou vide',
                'after'   => 'tickets_id',
            ]);
            $migration->migrationOneTable(self::RISK_INDICATORS_TABLE);
            $DB->update(self::RISK_INDICATORS_TABLE, ['alert_status' => 'red'], ['status' => 'red']);
        }

        // Relevé quotidien des KRI à source automatique.
        CronTask::Register(
            'GlpiPlugin\\Grcmanager\\RiskIndicator',
            'riskindicatormeasure',
            DAY_TIMESTAMP,
            [
                'comment' => 'Relève chaque jour les indicateurs de risque (KRI) à source automatique',
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );
    }

    private function purgeCoreRows(): void
    {
        global $DB;

        // Types du plugin : anciens noms PluginGrcmanagerX et classes passées dans src/ (#293),
        // listées exactement (un LIKE sur « GlpiPlugin\Grcmanager\ » dépendrait de l'échappement
        // de l'antislash, caractère d'échappement de LIKE).
        $byItemtype = static fn (string $column): array => ['OR' => [
            [$column => ['LIKE', 'PluginGrcmanager%']],
            [$column => array_merge(
                array_values(ItemtypeRenames::MAP),
                self::SRC_ONLY_CLASSES,
                FeatureTablesRegistry::pluginClasses()
            )],
        ]];
        // Rapports générés (audit, revue des accès, post-incident, crise) : sans le plugin, plus
        // rien ne limiterait leur lecture à l'audience de l'objet source, qui disparaît.
        if ($DB->tableExists(self::RESTRICTED_DOCUMENTS_TABLE)) {
            foreach ($DB->request(['SELECT' => 'documents_id', 'FROM' => self::RESTRICTED_DOCUMENTS_TABLE]) as $row) {
                (new \Document())->delete(['id' => (int) $row['documents_id']], true);
            }
        }
        // QueuedNotification : messages en attente d'envoi sur un objet du plugin (incident…).
        $classes = [
            \ITILFollowup::class, \ITILSolution::class, \Document_Item::class, \Item_Ticket::class,
            \QueuedNotification::class,
        ];
        foreach ($classes as $class) {
            (new $class())->deleteByCriteria($byItemtype('itemtype'), true);
        }
        (new \Rule())->deleteByCriteria(['sub_type' => ['LIKE', 'RulePluginGrcmanager%']], true);
        $DB->delete('glpi_notepads', $byItemtype('itemtype'));
        $DB->delete('glpi_savedsearches', $byItemtype('itemtype'));
        // Réglages du plugin (groupe RSSI, dates de synchronisation KEV et CERT-FR…).
        $DB->delete('glpi_configs', ['context' => 'plugin:grcmanager']);
        $DB->delete('glpi_logs', ['OR' => [$byItemtype('itemtype'), $byItemtype('itemtype_link')]]);
    }

    /**
     * Issue #140 : documents déjà joints à un audit, ou à un constat d'audit, avant que leur
     * accès ne soit réservé à l'équipe de l'audit. Ils passent au registre des documents
     * restreints, avec l'audit pour source. Idempotent : un document déjà au registre est ignoré.
     */
    private function restrictAuditDocuments(): void
    {
        global $DB;

        $rows = $DB->request([
            'SELECT'    => [
                'glpi_documents_items.documents_id',
                'glpi_documents_items.itemtype',
                'glpi_documents_items.items_id',
            ],
            'FROM'      => 'glpi_documents_items',
            'LEFT JOIN' => [
                self::RESTRICTED_DOCUMENTS_TABLE => ['FKEY' => [
                    self::RESTRICTED_DOCUMENTS_TABLE => 'documents_id',
                    'glpi_documents_items'           => 'documents_id',
                ]],
            ],
            'WHERE'     => [
                'glpi_documents_items.itemtype'          => [Audit::class, Nonconformity::class],
                self::RESTRICTED_DOCUMENTS_TABLE . '.id' => null,
            ],
        ]);
        foreach ($rows as $row) {
            $auditId = (int) $row['items_id'];
            if ($row['itemtype'] === Nonconformity::class) {
                $finding = $DB->request([
                    'SELECT' => 'plugin_grcmanager_audits_id',
                    'FROM'   => self::NONCONFORMITIES_TABLE,
                    'WHERE'  => ['id' => $auditId],
                ])->current();
                $auditId = (int) ($finding['plugin_grcmanager_audits_id'] ?? 0);
            }
            if ($auditId > 0) {
                $DB->updateOrInsert(
                    self::RESTRICTED_DOCUMENTS_TABLE,
                    ['itemtype' => Audit::class, 'items_id' => $auditId],
                    ['documents_id' => (int) $row['documents_id']]
                );
            }
        }
    }

    /**
     * Revue de sécurité 2.11.0 : rapports déjà générés par une version antérieure. Ils étaient
     * récursifs et, pour la revue des accès et les crises réelles, liés aux mesures globales de
     * la SoA. Ils passent au registre des documents restreints, non récursifs, sans ces liens
     * (seuls les rapports d'exercice, sur un incident fictif, restent liés aux mesures).
     * Idempotent : un document déjà au registre est ignoré.
     */
    private function restrictGeneratedReports(): void
    {
        global $DB;

        $sources = [
            'rapport-audit-%'           => ['GlpiPlugin\\Grcmanager\\Audit', false],
            'revue-acces-%'             => ['GlpiPlugin\\Grcmanager\\AccessReview', true],
            'rapport-post-incident-%'   => [PluginGrcmanagerSecurityIncident::class, true],
            'rapport-cellule-crise-%'   => [PluginGrcmanagerSecurityIncident::class, true],
            'rapport-exercice-crise-%'  => [PluginGrcmanagerSecurityIncident::class, false],
            'soa-version-%'             => ['GlpiPlugin\\Grcmanager\\SoaVersion', false],
        ];
        foreach ($sources as $pattern => [$itemtype, $unlinkControls]) {
            $rows = $DB->request([
                'SELECT'     => ['glpi_documents.id AS documents_id', 'glpi_documents_items.items_id'],
                'FROM'       => 'glpi_documents',
                'INNER JOIN' => [
                    'glpi_documents_items' => ['FKEY' => [
                        'glpi_documents_items' => 'documents_id',
                        'glpi_documents'       => 'id',
                    ]],
                ],
                'LEFT JOIN'  => [
                    self::RESTRICTED_DOCUMENTS_TABLE => ['FKEY' => [
                        self::RESTRICTED_DOCUMENTS_TABLE => 'documents_id',
                        'glpi_documents'                 => 'id',
                    ]],
                ],
                'WHERE'      => [
                    'glpi_documents.filename'        => ['LIKE', $pattern],
                    'glpi_documents_items.itemtype'  => $itemtype,
                    self::RESTRICTED_DOCUMENTS_TABLE . '.id' => null,
                ],
            ]);
            foreach ($rows as $row) {
                $documentsId = (int) $row['documents_id'];
                $DB->insert(self::RESTRICTED_DOCUMENTS_TABLE, [
                    'documents_id' => $documentsId,
                    'itemtype'     => $itemtype,
                    'items_id'     => (int) $row['items_id'],
                ]);
                $DB->update('glpi_documents', ['is_recursive' => 0], ['id' => $documentsId]);
                if ($unlinkControls) {
                    $DB->delete('glpi_documents_items', [
                        'documents_id' => $documentsId,
                        'itemtype'     => 'GlpiPlugin\\Grcmanager\\Control',
                    ]);
                }
            }
        }
    }

    /**
     * Migrates every row of the former lightweight CommonDBTM register (renamed to
     * SECURITY_INCIDENTS_LEGACY_TABLE just before the new ITIL-object table was created: see the
     * caller) into the new merged schema, then drops the now-empty legacy table. Runs at most once
     * per instance: the legacy table only exists on an upgrade from a pre-absorption version, and
     * is gone for good after this method returns.
     *
     * The actual field mapping (including the status-vocabulary conversion) lives in
     * `LegacySecurityIncidentMigrator::mapRow()` - a pure, GLPI-independent, unit-tested class -
     * so the trickiest part of this migration is verified without needing a live DB. `users_id`
     * (the old register's single "responsable" field) becomes an ASSIGN actor on the new object;
     * `linked_itemtype`/`linked_items_id` (if set) becomes a row in SECURITY_INCIDENTS_ITEMS_TABLE,
     * the polymorphic link mechanism that supersedes it.
     */
    /**
     * Issue #773, lot 2 : objectifs et critères d'audit (référentiel, politiques, procédures) de
     * chaque audit, à côté du périmètre existant. Rejouable : colonnes ajoutées si absentes.
     */
    private function migrateAuditObjectivesAndCriteria(Migration $migration): void
    {
        global $DB;

        $changed = false;
        foreach (['objectives' => 'title', 'criteria' => 'scope'] as $field => $after) {
            if (!$DB->fieldExists(self::AUDITS_TABLE, $field)) {
                $migration->addField(self::AUDITS_TABLE, $field, 'text', ['after' => $after]);
                $changed = true;
            }
        }
        if ($changed) {
            $migration->migrationOneTable(self::AUDITS_TABLE);
        }
    }

    /**
     * Issue #772 : type d'audit (interne, ou externe mené par l'organisme de certification) et
     * références des constats de l'organisme. Rejouable, sans perte : la valeur par défaut
     * « internal » est appliquée par MariaDB à chaque audit existant lors de l'ajout de la colonne,
     * et un type vide ou inconnu redevient « internal ». L'organisme est un fournisseur GLPI, le
     * site un lieu GLPI : aucun objet parallèle.
     */
    private function migrateCertificationAudits(Migration $migration): void
    {
        global $DB;

        $auditFields = [
            'audit_type'             => ['string', ['value' => 'internal', 'after' => 'title',
                'comment' => 'internal, initial, surveillance_1, surveillance_2, renewal (issue #772)']],
            'suppliers_id'           => ['fkey', ['after' => 'audit_type',
                'comment' => 'Organisme de certification (glpi_suppliers.id)']],
            'lead_auditor'           => ['string', ['value' => '', 'after' => 'suppliers_id',
                'comment' => 'Auditeur responsable de l organisme']],
            'certification_standard' => ['string', ['value' => '', 'after' => 'lead_auditor',
                'comment' => 'Referentiel et edition, ex. ISO/IEC 27001:2022']],
            // Lot 3 : réception du rapport de l'organisme et délais qu'il fixe.
            'body_report_date'       => ['date', ['after' => 'certification_standard',
                'comment' => 'Reception du rapport de l organisme']],
            'body_response_due_date' => ['date', ['after' => 'body_report_date',
                'comment' => 'Delai d envoi du plan d actions a l organisme']],
            'body_evidence_due_date' => ['date', ['after' => 'body_response_due_date',
                'comment' => 'Delai d envoi des preuves de levee a l organisme']],
        ];
        $changed = false;
        foreach ($auditFields as $field => [$type, $options]) {
            if (!$DB->fieldExists(self::AUDITS_TABLE, $field)) {
                $migration->addField(self::AUDITS_TABLE, $field, $type, $options);
                $changed = true;
            }
        }
        if ($changed) {
            $migration->addKey(self::AUDITS_TABLE, 'audit_type', 'audit_type');
            $migration->addKey(self::AUDITS_TABLE, 'suppliers_id', 'suppliers_id');
            $migration->migrationOneTable(self::AUDITS_TABLE);
        }
        $DB->update(
            self::AUDITS_TABLE,
            ['audit_type' => CertificationAuditRules::TYPE_INTERNAL],
            ['NOT' => ['audit_type' => CertificationAuditRules::AUDIT_TYPES]]
        );

        $findingFields = [
            'body_reference'        => ['string', ['value' => '', 'after' => 'finding_type',
                'comment' => 'Reference du constat chez l organisme, ex. GVE-36']],
            'audited_process'       => ['string', ['value' => '', 'after' => 'body_reference']],
            'requirement_reference' => ['string', ['value' => '', 'after' => 'audited_process',
                'comment' => 'Clause ou mesure, ex. 9.2 ou A.8.8']],
            'locations_id'          => ['fkey', ['after' => 'requirement_reference', 'comment' => 'Site']],
            // Lot 3 : réponse à l'organisme (correction, envoi du plan d'actions et des preuves,
            // décision de l'organisme sur le plan).
            'correction'            => ['text', ['after' => 'locations_id',
                'comment' => 'Correction immediate du constat']],
            'body_response_date'    => ['date', ['after' => 'correction',
                'comment' => 'Envoi du plan d actions a l organisme']],
            'body_decision'         => ['string', ['value' => '', 'after' => 'body_response_date',
                'comment' => 'vide (en attente), accepted, to_complete']],
            'body_feedback'         => ['text', ['after' => 'body_decision',
                'comment' => 'Retour de l organisme sur le plan d actions']],
            'body_evidence_date'    => ['date', ['after' => 'body_feedback',
                'comment' => 'Envoi des preuves de levee a l organisme']],
        ];
        $changed = false;
        foreach ($findingFields as $field => [$type, $options]) {
            if (!$DB->fieldExists(self::NONCONFORMITIES_TABLE, $field)) {
                $migration->addField(self::NONCONFORMITIES_TABLE, $field, $type, $options);
                $changed = true;
            }
        }
        if ($changed) {
            $migration->addKey(self::NONCONFORMITIES_TABLE, 'locations_id', 'locations_id');
            $migration->migrationOneTable(self::NONCONFORMITIES_TABLE);
        }
    }

    private function migrateLegacySecurityIncidents(): void
    {
        global $DB;

        foreach ($DB->request(['FROM' => self::SECURITY_INCIDENTS_LEGACY_TABLE]) as $row) {
            $fields = LegacySecurityIncidentMigrator::mapRow($row);
            $fields['date_creation'] ??= date('Y-m-d H:i:s');

            $newId = $DB->insert(self::SECURITY_INCIDENTS_TABLE, $fields) ? $DB->insertId() : 0;

            if ($newId === 0) {
                continue;
            }

            if (LegacySecurityIncidentMigrator::hasResponsibleUser($row)) {
                $DB->insert(self::SECURITY_INCIDENTS_USERS_TABLE, [
                    'plugin_grcmanager_securityincidents_id' => $newId,
                    'users_id'                                => (int) $row['users_id'],
                    'type'                                     => \CommonITILActor::ASSIGN,
                ]);
            }

            if (LegacySecurityIncidentMigrator::hasLinkedItem($row)) {
                $DB->insert(self::SECURITY_INCIDENTS_ITEMS_TABLE, [
                    'plugin_grcmanager_securityincidents_id' => $newId,
                    'itemtype'                                 => $row['linked_itemtype'],
                    'items_id'                                 => (int) $row['linked_items_id'],
                ]);
            }
        }

        $DB->doQuery('DROP TABLE IF EXISTS `' . self::SECURITY_INCIDENTS_LEGACY_TABLE . '`');
    }

    /**
     * Idempotent like seedSource() on the sibling plugin glpi-vulnerability-manager (same author,
     * same guard shape): each of the 93 controls is looked up by its unique `code` before
     * inserting, so re-running install() (upgrade path, `plugin:install --force`) never duplicates
     * a row nor overwrites an admin's own applicability/justification/status edits on an existing
     * one.
     */
    /**
     * Issue #536 : périmètres multiples. Risques, mesures de la SoA et versions approuvées de la
     * SoA rattachés à une entité GLPI. Toutes les lignes existantes vont dans l'entité racine (0) :
     * la SoA et ses versions en récursif (communes aux sous-entités, comme avant), les risques
     * dans la seule entité racine (un administrateur de la racine les voit tous ; il les range
     * ensuite dans leurs entités). Rejouable : chaque étape vérifie l'état de la table.
     */
    private function migrateEntityPerimeters(Migration $migration): void
    {
        global $DB;

        // Lot 2 : actions de traitement, audits et non-conformités, hors des sous-entités comme
        // les risques. Les non-conformités qui reçoivent la colonne maintenant prennent ensuite
        // l'entité de leur audit ou de leur incident (assignLegacyFindings()).
        $tables = [
            self::RISKS_TABLE                  => 0,
            self::CONTROLS_TABLE               => 1,
            self::SOA_VERSIONS_TABLE           => 1,
            self::RISK_TREATMENT_ACTIONS_TABLE => 0,
            self::AUDITS_TABLE                 => 0,
            self::NONCONFORMITIES_TABLE        => 0,
            // Lot 3 : les registres opérationnels (risques fournisseurs, dérogations, flux réseau,
            // études EBIOS) restent dans l'entité racine seule, comme les risques ; les registres de
            // pilotage (formations, revues de direction, objectifs, obligations) gardent leur
            // visibilité d'avant dans les sous-entités (récursifs).
            self::SUPPLIER_RISKS_TABLE         => 0,
            self::WAIVERS_TABLE                => 0,
            self::NETWORK_FLOWS_TABLE          => 0,
            self::EBIOS_STUDIES_TABLE          => 0,
            self::TRAININGS_TABLE              => 1,
            self::MANAGEMENT_REVIEWS_TABLE     => 1,
            self::OBJECTIVES_TABLE             => 1,
            self::COMPLIANCE_OBLIGATIONS_TABLE => 1,
        ];
        $legacyFindings = !$DB->fieldExists(self::NONCONFORMITIES_TABLE, 'entities_id');
        foreach ($tables as $table => $recursive) {
            if (!$DB->tableExists($table)) {
                continue;
            }
            if (!$DB->fieldExists($table, 'entities_id')) {
                $migration->addField($table, 'entities_id', 'fkey', ['after' => 'id', 'value' => 0]);
            }
            if (!$DB->fieldExists($table, 'is_recursive')) {
                $migration->addField($table, 'is_recursive', 'bool', ['after' => 'entities_id', 'value' => $recursive]);
            }
            $migration->addKey($table, 'entities_id', 'entities_id');
            $migration->addKey($table, 'is_recursive', 'is_recursive');
            $migration->migrationOneTable($table);
        }

        // Un code de mesure (A.5.1...) et un numéro de version sont uniques par entité, non plus
        // dans toute l'instance : chaque entité qui tient sa SoA a ses 93 mesures et ses versions.
        $uniqueKeys = [
            self::CONTROLS_TABLE     => ['unicity_code', ['code', 'entities_id']],
            self::SOA_VERSIONS_TABLE => ['unicity_version', ['entities_id', 'version']],
        ];
        foreach ($uniqueKeys as $table => [$name, $columns]) {
            if ($this->indexColumns($table, $name) === $columns) {
                continue;
            }
            if ($this->indexColumns($table, $name) !== []) {
                $migration->dropKey($table, $name);
                $migration->migrationOneTable($table);
            }
            $migration->addKey($table, $columns, $name, 'UNIQUE');
            $migration->migrationOneTable($table);
        }

        if ($legacyFindings) {
            $this->assignLegacyFindings();
        }
        $this->alignTreatmentActions();
    }

    /**
     * Issue #536, lot 2 : une action de traitement appartient à l'entité de son risque. Rejouable :
     * seules les actions qui s'en écartent sont mises à jour (entité et visibilité, rien d'autre).
     */
    private function alignTreatmentActions(): void
    {
        global $DB;

        foreach (
            $DB->request([
                'SELECT'     => ['a.id', 'r.entities_id', 'r.is_recursive'],
                'FROM'       => self::RISK_TREATMENT_ACTIONS_TABLE . ' AS a',
                'INNER JOIN' => [
                    self::RISKS_TABLE . ' AS r' => ['FKEY' => ['a' => 'plugin_grcmanager_risks_id', 'r' => 'id']],
                ],
                'WHERE'      => [
                    'OR' => [
                        new \Glpi\DBAL\QueryExpression('a.entities_id <> r.entities_id'),
                        new \Glpi\DBAL\QueryExpression('a.is_recursive <> r.is_recursive'),
                    ],
                ],
            ]) as $row
        ) {
            $DB->update(self::RISK_TREATMENT_ACTIONS_TABLE, [
                'entities_id'  => (int) $row['entities_id'],
                'is_recursive' => (int) $row['is_recursive'],
            ], ['id' => (int) $row['id']]);
        }
    }

    /**
     * Issue #536, lot 2 : à l'ajout de la colonne, une non-conformité prend l'entité de son audit,
     * sinon celle de l'incident de sécurité à son origine ; si les deux existent et diffèrent, ou
     * sans origine, elle reste dans l'entité racine. Ni statut, ni responsable ne changent.
     */
    private function assignLegacyFindings(): void
    {
        global $DB;

        $entityOf = static function (string $table, int $id) use ($DB): ?int {
            if ($id <= 0 || !$DB->tableExists($table) || !$DB->fieldExists($table, 'entities_id')) {
                return null;
            }
            $row = $DB->request(['SELECT' => ['entities_id'], 'FROM' => $table, 'WHERE' => ['id' => $id]])->current();

            return $row === null ? null : (int) $row['entities_id'];
        };
        foreach (
            $DB->request([
                'SELECT' => ['id', 'plugin_grcmanager_audits_id', 'plugin_grcmanager_securityincidents_id'],
                'FROM'   => self::NONCONFORMITIES_TABLE,
                'WHERE'  => ['entities_id' => 0],
            ]) as $row
        ) {
            $candidates = array_values(array_unique(array_filter([
                $entityOf(self::AUDITS_TABLE, (int) $row['plugin_grcmanager_audits_id']),
                $entityOf(self::SECURITY_INCIDENTS_TABLE, (int) $row['plugin_grcmanager_securityincidents_id']),
            ], static fn (?int $entity): bool => $entity !== null)));
            if (count($candidates) === 1 && $candidates[0] > 0) {
                $DB->update(self::NONCONFORMITIES_TABLE, ['entities_id' => $candidates[0]], ['id' => (int) $row['id']]);
            }
        }
    }

    /**
     * Colonnes d'un index, dans l'ordre ; liste vide si l'index n'existe pas.
     *
     * @return list<string>
     */
    private function indexColumns(string $table, string $name): array
    {
        global $DB;

        $columns = [];
        foreach (
            $DB->request([
                'SELECT' => ['COLUMN_NAME'],
                'FROM'   => 'information_schema.STATISTICS',
                'WHERE'  => [
                    'TABLE_SCHEMA' => $DB->dbdefault,
                    'TABLE_NAME'   => $table,
                    'INDEX_NAME'   => $name,
                ],
                'ORDER'  => 'SEQ_IN_INDEX',
            ]) as $row
        ) {
            $columns[] = (string) $row['COLUMN_NAME'];
        }

        return $columns;
    }

    private function seedControls(): void
    {
        global $DB;

        // Issue #536 : le catalogue semé est la SoA commune, dans l'entité racine et visible des
        // sous-entités ; une entité qui tient sa propre SoA en a une copie (EntityPerimeter).
        foreach (ControlCatalogDefaults::CONTROLS as $code => $theme) {
            $exists = $DB->request([
                'FROM'  => self::CONTROLS_TABLE,
                'WHERE' => ['code' => $code, 'entities_id' => 0],
            ])->count() > 0;

            if ($exists) {
                continue;
            }

            $DB->insert(self::CONTROLS_TABLE, [
                'entities_id'           => 0,
                'is_recursive'          => 1,
                'code'                  => $code,
                'theme'                 => $theme,
                'applicability'         => 'yes',
                'implementation_status' => 'not_started',
                'is_reviewed'           => 0,
                'date_creation'         => date('Y-m-d H:i:s'),
                'date_mod'              => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Issue #610 : attributs livrés de chaque mesure, dans toutes les SoA (commune et d'entité).
     * Rejouable : seule une mesure dont aucun attribut n'est renseigné est complétée, pour ne jamais
     * écraser ce qu'un administrateur a modifié ; applicabilité, état et justification ne sont pas
     * touchés.
     */
    private function seedControlAttributes(): void
    {
        global $DB;

        $empty = [];
        foreach (ControlAttributeCatalog::attributes() as $attribute) {
            $empty[] = ['OR' => [[$attribute => null], [$attribute => '']]];
        }
        foreach (
            $DB->request([
                'SELECT' => ['id', 'code'],
                'FROM'   => self::CONTROLS_TABLE,
                'WHERE'  => $empty,
            ]) as $row
        ) {
            $defaults = ControlAttributeCatalog::defaultsFor((string) $row['code']);
            if ($defaults !== []) {
                $DB->update(self::CONTROLS_TABLE, $defaults, ['id' => (int) $row['id']]);
            }
        }
    }

    /**
     * Issue #113 : même garde idempotente que seedControls() (recherche par `code` avant
     * insertion), une mise à jour du plugin n'écrase jamais le statut/responsable/commentaire saisis.
     */
    private function seedClauses(): void
    {
        global $DB;

        foreach (IsmsClauseCatalog::SUBCLAUSES as $code => $subclause) {
            $exists = $DB->request([
                'FROM'  => self::ISMS_REQUIREMENTS_TABLE,
                'WHERE' => ['code' => (string) $code],
            ])->count() > 0;

            if ($exists) {
                continue;
            }

            $DB->insert(self::ISMS_REQUIREMENTS_TABLE, [
                'code'          => (string) $code,
                'clause'        => $subclause['clause'],
                'status'        => IsmsClauseCatalog::STATUS_NOT_STARTED,
                'date_creation' => date('Y-m-d H:i:s'),
                'date_mod'      => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function seedDisplayPreferences(): void
    {
        global $DB;

        foreach (DefaultSearchColumns::COLUMNS as $itemtype => $columns) {
            $alreadySeeded = $DB->request([
                'FROM' => 'glpi_displaypreferences',
                'WHERE' => ['itemtype' => $itemtype, 'users_id' => 0],
            ])->count() > 0;

            if ($alreadySeeded) {
                continue;
            }

            foreach ($columns as $index => $searchOptionId) {
                $DB->insert('glpi_displaypreferences', [
                    'itemtype' => $itemtype,
                    'num' => $searchOptionId,
                    'rank' => $index + 1,
                    'users_id' => 0,
                    'interface' => 'central',
                ]);
            }
        }
    }

    /**
     * Remplace les colonnes par défaut (users_id = 0) d'une liste par celles de
     * DefaultSearchColumns, seulement si elles sont encore exactement $previous : un choix de
     * l'administrateur n'est jamais écrasé. Rejouable : une fois à jour, plus rien ne change.
     *
     * @param list<int> $previous colonnes par défaut de la version précédente, dans l'ordre
     */
    private function upgradeDisplayPreferences(string $itemtype, array $previous): void
    {
        global $DB;

        $where = ['itemtype' => $itemtype, 'users_id' => 0, 'interface' => 'central'];
        $current = [];
        foreach ($DB->request(['FROM' => 'glpi_displaypreferences', 'WHERE' => $where, 'ORDER' => 'rank']) as $row) {
            $current[] = (int) $row['num'];
        }
        if ($current !== $previous) {
            return;
        }
        $DB->delete('glpi_displaypreferences', $where);
        foreach (DefaultSearchColumns::COLUMNS[$itemtype] as $index => $searchOptionId) {
            $DB->insert('glpi_displaypreferences', $where + ['num' => $searchOptionId, 'rank' => $index + 1]);
        }
    }

    public function uninstall(Migration $migration): bool
    {
        global $DB;

        ProfileRight::deleteProfileRights([
            self::RIGHT_NAME, self::SENSITIVE_RIGHT, self::CONTINUITY_RIGHT, self::GDPR_RIGHT,
        ]);
        ProfileRight::deleteProfileRights([self::SECURITY_INCIDENT_RIGHT, self::SECURITY_INCIDENT_RULE_RIGHT]);

        $DB->delete('glpi_displaypreferences', ['itemtype' => array_keys(DefaultSearchColumns::COLUMNS)]);

        // Sprint 2 (rappels de date de revue) : même règle que le plugin jumeau
        // glpi-vulnerability-manager (voir son propre Installer::uninstall()), supprime toutes
        // les tâches Cron enregistrées par ce plugin.
        CronTask::Unregister('grcmanager');

        $this->unseedNotification('GlpiPlugin\\Grcmanager\\Risk');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\SoaVersion');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\SupplierRisk');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\ComplianceObligation');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\Nonconformity');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\Training');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\Policy');
        // Issue #611 : approbation des politiques.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\PolicyVersion::class);
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\RiskTreatmentAction');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\Evidence');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\Waiver');
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\ComplianceEvent');
        $this->unseedNotification(PluginGrcmanagerSecurityIncident::class);
        $this->unseedNotification('GlpiPlugin\\Grcmanager\\AccessReview');
        $this->unseedNotification(\GlpiPlugin\Grcmanager\PersonnelCompliance::class);
        $this->unseedNotification(\GlpiPlugin\Grcmanager\BreachExposure::class);
        $this->unseedNotification(\GlpiPlugin\Grcmanager\VulnerabilityDigest::class);
        // Issue #761 : étapes de la préparation à la certification à risque.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\ReadinessAlert::class);
        // Issue #774, lot 3 : écarts de compétence sans formation planifiée.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\CompetenceGapAlert::class);
        $this->unseedNotification(\GlpiPlugin\Grcmanager\IncidentAccessWatch::class);
        // Issue #380 : rappel des tests d'efficacité.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\Control::class);
        // Issue #378, deuxième étape : alertes des indicateurs de risque.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\RiskIndicator::class);
        // Issue #377, quatrième étape : rappels des BIA et des tests de reprise.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\BusinessProcess::class);
        // Issue #538 : demandes de preuves d'audit.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\AuditEvidenceRequest::class);
        // Issue #778 : rappel de réévaluation de la sécurité physique des sites.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\PhysicalSecurityAssessment::class);
        // Issue #608 : revue des enjeux et des parties intéressées.
        $this->unseedNotification(\GlpiPlugin\Grcmanager\ContextItem::class);

        // Absorption de glpi-security-incidents (ROADMAP.md "Version 2.0") : colonnes ajoutées sur
        // les tables cœur pour la gestion de modèles - même dérivation que le plugin absorbé
        // (strtolower(nom de classe)), migrées vers ces nouveaux noms lors de la fusion (voir
        // install()).
        $migration->dropField('glpi_entities', 'plugingrcmanagersecurityincidenttemplates_id');
        $migration->dropField('glpi_entities', 'plugingrcmanagersecurityincidenttemplates_strategy');
        $migration->dropField('glpi_itilcategories', 'plugingrcmanagersecurityincidenttemplates_id');
        $migration->dropField('glpi_profiles', 'plugingrcmanagersecurityincidenttemplates_id');

        // Sprint 7 (tableaux de bord) : retire le tableau de bord natif seedé par
        // DefaultDashboardService::seed() ci-dessus, avant que ses tables ne disparaissent.
        DefaultDashboardService::remove();

        $this->purgeCoreRows();

        // GLPI 11 forbids $DB->query() for direct queries ("Executing direct queries is not
        // allowed!"), same lesson learned live on the sibling plugin glpi-vulnerability-manager,
        // see its TECH_DEBT.md. Migration's own dropTable() is the sanctioned way to drop a table
        // outside doQuery()/QueryBuilder.
        $migration->dropTable(self::RISKS_TABLE);
        $migration->dropTable(self::SUPPLIER_RISKS_TABLE);
        $migration->dropTable(self::RISK_MATRIX_CONFIG_TABLE);
        $migration->dropTable(self::NVD_CONFIG_TABLE);
        $migration->dropTable(self::CVE_ENRICHMENTS_TABLE);
        $migration->dropTable(self::CPE_REFERENCES_TABLE);
        $migration->dropTable(self::PRODUCT_ALIASES_TABLE);
        $migration->dropTable(self::CANONICAL_PRODUCTS_TABLE);
        $migration->dropTable(self::CONTROLS_RISKS_TABLE);
        $migration->dropTable(self::CONTROLS_COMPENSATIONS_TABLE);
        $migration->dropTable(self::CONTROL_TEST_SAMPLE_ITEMS_TABLE);
        $migration->dropTable(self::CONTROL_TEST_SAMPLES_TABLE);
        $migration->dropTable(self::CONTROL_TESTS_TABLE);
        $migration->dropTable(self::CUSTOM_REQUIREMENTS_TABLE);
        $migration->dropTable(self::CUSTOM_FRAMEWORKS_TABLE);
        $migration->dropTable(self::CONTROLS_TABLE);
        $migration->dropTable(self::ISMS_REQUIREMENTS_TABLE);
        $migration->dropTable(self::SOA_VERSIONS_USERS_TABLE);
        $migration->dropTable(self::SOA_VERSIONS_TABLE);
        $migration->dropTable(self::AUDITS_CONTROLS_TABLE);
        $migration->dropTable(self::AUDIT_EVIDENCE_PIECES_TABLE);
        $migration->dropTable(self::AUDIT_EVIDENCE_REQUESTS_TABLE);
        $migration->dropTable(self::AUDITOR_ACCESSES_TABLE);
        $migration->dropTable(self::AUDIT_CHECKLIST_DOCUMENTS_TABLE);
        $migration->dropTable(self::AUDIT_CHECKLIST_ITEMS_TABLE);
        $migration->dropTable(self::AUDIT_CHECKLIST_TEMPLATE_ITEMS_TABLE);
        $migration->dropTable(self::AUDIT_CHECKLIST_TEMPLATES_TABLE);
        $migration->dropTable(self::DORA_PROVIDERS_TABLE);
        $migration->dropTable(self::DORA_ARRANGEMENTS_TABLE);
        $migration->dropTable(self::DORA_ARRANGEMENT_FUNCTIONS_TABLE);
        $migration->dropTable(self::DORA_SUBCONTRACTORS_TABLE);
        $migration->dropTable(self::DORA_FUNCTIONS_TABLE);
        $migration->dropTable(self::NONCONFORMITIES_TABLE);
        $migration->dropTable(self::AUDITS_TABLE);
        $migration->dropTable(self::TRAININGS_USERS_TABLE);
        $migration->dropTable(self::TRAININGS_TABLE);
        $migration->dropTable(self::MANAGEMENT_REVIEW_ACTIONS_TABLE);
        $migration->dropTable(self::MANAGEMENT_REVIEW_DOSSIERS_TABLE);
        $migration->dropTable(self::MANAGEMENT_REVIEWS_USERS_TABLE);
        $migration->dropTable(self::MANAGEMENT_REVIEWS_TABLE);
        $migration->dropTable(self::RISKS_ITEMS_TABLE);
        $migration->dropTable(self::ASSET_CLASSIFICATIONS_TABLE);
        $migration->dropTable(self::POLICY_VERSIONS_USERS_TABLE);
        $migration->dropTable(self::POLICY_VERSIONS_TABLE);
        $migration->dropTable(self::POLICY_APPROVERS_TABLE);
        $migration->dropTable(self::POLICY_CAMPAIGNS_USERS_TABLE);
        $migration->dropTable(self::POLICY_CAMPAIGNS_TABLE);
        $migration->dropTable(self::POLICY_AUDIENCES_TABLE);
        $migration->dropTable(self::POLICIES_TABLE);
        $migration->dropTable(self::COMPLIANCE_OBLIGATIONS_TABLE);
        $migration->dropTable(self::MANAGEMENT_REVIEWS_OBJECTIVES_TABLE);
        $migration->dropTable(self::OBJECTIVE_MEASUREMENTS_TABLE);
        $migration->dropTable(self::EVIDENCES_TABLE);
        $migration->dropTable(self::RESTRICTED_DOCUMENTS_TABLE);
        $migration->dropTable(self::AUDITS_USERS_TABLE);
        $migration->dropTable(self::DOCUMENT_ACCESSES_TABLE);
        $migration->dropTable(self::PERIODIC_REVIEWS_TABLE);
        $migration->dropTable(self::NETWORK_FLOWS_TABLE);
        $migration->dropTable(self::BREACH_EXPOSURES_TABLE);
        $migration->dropTable(self::VULNERABILITY_DIGESTS_TABLE);
        $migration->dropTable(self::READINESS_ALERTS_TABLE);
        $migration->dropTable(self::COMPETENCE_GAP_ALERTS_TABLE);
        $migration->dropTable(self::PROCESSING_ACTIVITIES_ITEMS_TABLE);
        $migration->dropTable(self::PROCESSING_ACTIVITIES_TABLE);
        $migration->dropTable(self::COMPLIANCE_EVENTS_TABLE);
        $migration->dropTable(self::CALENDAR_TOKENS_TABLE);
        $migration->dropTable(self::PERSONNEL_COMPLIANCES_TABLE);
        $migration->dropTable(self::IGNORED_SOFTWARES_TABLE);
        $migration->dropTable(self::PARK_VERSION_CHECKS_TABLE);
        $migration->dropTable(self::PARK_CVES_TABLE);
        $migration->dropTable(self::CVE_SIGNALS_TABLE);
        $migration->dropTable(self::PARK_CVE_TICKETS_TABLE);
        $migration->dropTable(self::CERTFR_NOTICES_TABLE);
        $migration->dropTable(self::CAUSAL_LINKS_TABLE);
        $migration->dropTable(self::MATURITY_SNAPSHOTS_TABLE);
        $migration->dropTable(self::CONSISTENCY_SNAPSHOTS_TABLE);
        $migration->dropTable(self::CERTFR_NOTIFIED_TABLE);
        $migration->dropTable(self::RISK_CATALOG_IMPORTS_TABLE);
        $migration->dropTable(self::WAIVERS_TABLE);
        $migration->dropTable(self::WAIVERS_ITEMS_TABLE);
        $migration->dropTable(self::WAIVERS_CVES_TABLE);
        $migration->dropTable(self::PARK_CVE_REMEDIATIONS_TABLE);
        $migration->dropTable(self::ENDOFLIFE_CYCLES_TABLE);
        $migration->dropTable(self::ENDOFLIFE_MAPPINGS_TABLE);
        $migration->dropTable(self::COVERAGE_RULES_TABLE);
        $migration->dropTable(self::CRISIS_RECOVERIES_TABLE);
        $migration->dropTable(self::CRISIS_EXERCISE_OBJECTIVES_TABLE);
        $migration->dropTable(self::CRISIS_EXERCISE_FINDINGS_TABLE);
        $migration->dropTable(self::CRISIS_EXERCISE_REVIEWS_TABLE);
        $migration->dropTable(self::COMPLIANCE_AUDIT_TICKETS_TABLE);
        $migration->dropTable(self::CRISIS_EXERCISE_STEPS_TABLE);
        $migration->dropTable(self::BUSINESS_IMPACTS_TABLE);
        $migration->dropTable(self::BUSINESS_PROCESS_LINKS_TABLE);
        $migration->dropTable(self::BUSINESS_PROCESS_RISKS_TABLE);
        $migration->dropTable(self::BUSINESS_PROCESS_RECOVERIES_TABLE);
        $migration->dropTable(self::BUSINESS_PROCESSES_ITEMS_TABLE);
        $migration->dropTable(self::BUSINESS_PROCESSES_TABLE);
        $migration->dropTable(self::DPIAS_TABLE);
        $migration->dropTable(self::DATA_SUBJECT_REQUESTS_TABLE);
        $migration->dropTable(self::DATA_BREACHES_ACTIVITIES_TABLE);
        $migration->dropTable(self::DATA_BREACHES_TABLE);
        $migration->dropTable(self::CONTEXT_ITEMS_LINKS_TABLE);
        $migration->dropTable(self::CONTEXT_ITEMS_TABLE);
        $migration->dropTable(self::RESPONSIBILITY_ASSIGNMENTS_TABLE);
        $migration->dropTable(self::RESPONSIBILITY_ACTIVITIES_TABLE);
        $migration->dropTable(self::RESPONSIBILITY_EXPORTS_TABLE);
        PhysicalSecurityTables::uninstall($migration);
        CompetenceTables::uninstall($migration);
        CrisisCommunicationTables::uninstall($migration);
        CrisisScenarioTables::uninstall($migration);
        PhishingTables::uninstall($migration);
        SecureDevelopmentTables::uninstall($migration);
        RecyfTables::uninstall($migration);
        OfficialContactTables::uninstall($migration);
        FeatureTablesRegistry::uninstall($migration);
        $migration->dropTable(self::AUDITS_PROCESSES_TABLE);
        $migration->dropTable(self::AUDIT_INDEPENDENCE_WAIVERS_TABLE);
        $migration->dropTable(self::AUDIT_REPORT_DELIVERIES_TABLE);
        $migration->dropTable(self::ACN_REQUIREMENTS_LINKS_TABLE);
        $migration->dropTable(self::ACN_REQUIREMENTS_TABLE);
        $migration->dropTable(self::ACN_ENTITIES_TABLE);
        $migration->dropTable(self::EBIOS_STUDIES_TABLE);
        $migration->dropTable(self::EBIOS_VALUES_TABLE);
        $migration->dropTable(self::EBIOS_FEARED_EVENTS_TABLE);
        $migration->dropTable(self::EBIOS_SUPPORTS_TABLE);
        $migration->dropTable(self::EBIOS_RISK_SOURCES_TABLE);
        $migration->dropTable(self::EBIOS_STAKEHOLDERS_TABLE);
        $migration->dropTable(self::EBIOS_STRATEGIC_SCENARIOS_TABLE);
        $migration->dropTable(self::EBIOS_OPERATIONAL_SCENARIOS_TABLE);
        $migration->dropTable(self::CRISIS_EXERCISES_TABLE);
        $migration->dropTable(self::ACCESS_REVIEWS_USERS_TABLE);
        $migration->dropTable(self::ACCESS_REVIEWS_TABLE);
        $migration->dropTable(self::OBJECTIVES_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_TEMPLATES_PREDEFINED_FIELDS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_TEMPLATES_HIDDEN_FIELDS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_TEMPLATES_MANDATORY_FIELDS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_TEMPLATES_READONLY_FIELDS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_TEMPLATES_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_COSTS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_CVES_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_IOCS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_TECHNIQUES_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_ACTIONS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_PLAYBOOK_TASKS_TABLE);
        $migration->dropTable(self::PLAYBOOK_STEPS_TABLE);
        $migration->dropTable(self::PLAYBOOKS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_EDR_IMPORTS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_EDR_ALERTS_TABLE);
        $migration->dropTable(self::SENTINELONE_ALERTS_TABLE);
        $migration->dropTable(self::SENTINELONE_AGENTS_TABLE);
        $migration->dropTable(self::SENTINELONE_VULNERABILITIES_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_TEAMS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_TASKS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENTS_TICKETS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENTS_ITEMS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENTS_SUPPLIERS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENTS_GROUPS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENTS_USERS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENTS_LEGACY_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENTS_TABLE);
        $migration->dropTable(self::RISK_TREATMENT_ACTIONS_TABLE);
        $migration->dropTable(self::SECURITY_INCIDENT_CONFIG_TABLE);
        $migration->dropTable(self::RISK_APPETITES_TABLE);
        $migration->dropTable(self::RISK_INDICATOR_VALUES_TABLE);
        $migration->dropTable(self::RISK_INDICATORS_TABLE);

        $migration->executeMigration();

        return true;
    }

    /**
     * Purges (not soft-deletes) the Notification and NotificationTemplate seeded for a given
     * itemtype by seedReviewReminderNotification()/seedCapaOverdueNotification(): both classes'
     * own cleanDBonPurge() cascades to glpi_notifications_notificationtemplates,
     * glpi_notificationtargets and glpi_notificationtemplatetranslations (confirmed by reading
     * GLPI 11 core, src/Notification.php and src/NotificationTemplate.php), so nothing is
     * orphaned. Generalized from Sprint 2's single-itemtype version to also cover Sprint 4's
     * \GlpiPlugin\Grcmanager\Nonconformity notification, called once per itemtype above.
     */
    private function unseedNotification(string $itemtype): void
    {
        global $DB;

        $notification = new Notification();
        foreach ($DB->request(['FROM' => 'glpi_notifications', 'WHERE' => ['itemtype' => $itemtype]]) as $row) {
            $notification->delete(['id' => $row['id']], true);
        }

        $template = new NotificationTemplate();
        foreach ($DB->request(['FROM' => 'glpi_notificationtemplates', 'WHERE' => ['itemtype' => $itemtype]]) as $row) {
            $template->delete(['id' => $row['id']], true);
        }
    }

    /**
     * Issue #1512 : les colonnes plugingrcmanagersecurityincidenttemplates_id des tables GLPI
     * glpi_entities, glpi_itilcategories et glpi_profiles étaient créées en entier signé, alors que
     * les identifiants des modèles sont non signés. Seules les colonnes encore signées sont
     * converties, donc pas d'ALTER TABLE à chaque mise à jour. Une valeur négative ne peut désigner
     * aucun modèle : la migration s'arrête plutôt que de la tronquer en silence.
     *
     * @param list<string> $tables tables à contrôler (les trois tables GLPI ; les tests passent des
     *                             tables jetables)
     */
    private function migrateSecurityIncidentTemplateReferences(
        Migration $migration,
        array $tables = ['glpi_entities', 'glpi_itilcategories', 'glpi_profiles']
    ): void {
        global $DB;

        $field = 'plugingrcmanagersecurityincidenttemplates_id';
        foreach ($tables as $table) {
            $definition = $DB->getField($table, $field, false);
            $type = strtolower((string) ($definition['Type'] ?? ''));
            if ($definition !== null && !str_contains($type, 'unsigned')) {
                $negativeReferences = $DB->request([
                    'FROM'  => $table,
                    'WHERE' => [$field => ['<', 0]],
                ])->count();
                if ($negativeReferences > 0) {
                    throw new \RuntimeException(sprintf(
                        'Cannot migrate %s.%s to an unsigned foreign key: negative values were found.',
                        $table,
                        $field
                    ));
                }

                $migration->changeField($table, $field, $field, 'fkey', ['value' => 0]);
            }
            $migration->migrationOneTable($table);
        }
    }
}
