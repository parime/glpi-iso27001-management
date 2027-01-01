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

namespace GlpiPlugin\Grcmanager\Services\Notification;

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\BackupAlert;
use GlpiPlugin\Grcmanager\BreachExposure;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\BusinessProcessReminder;
use GlpiPlugin\Grcmanager\CompetenceGapAlert;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\ContinuityPlanReminder;
use GlpiPlugin\Grcmanager\ContinuityPlanVersion;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ControlAutoTest;
use GlpiPlugin\Grcmanager\ControlTestReminder;
use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\IncidentAccessWatch;
use GlpiPlugin\Grcmanager\KriAlert;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NotificationTargetAccessReview;
use GlpiPlugin\Grcmanager\NotificationTargetBackupAlert;
use GlpiPlugin\Grcmanager\NotificationTargetBreachExposure;
use GlpiPlugin\Grcmanager\NotificationTargetBusinessProcess;
use GlpiPlugin\Grcmanager\NotificationTargetCompetenceGapAlert;
use GlpiPlugin\Grcmanager\NotificationTargetContextItem;
use GlpiPlugin\Grcmanager\NotificationTargetComplianceEvent;
use GlpiPlugin\Grcmanager\NotificationTargetContinuityPlan;
use GlpiPlugin\Grcmanager\NotificationTargetControl;
use GlpiPlugin\Grcmanager\NotificationTargetEvidence;
use GlpiPlugin\Grcmanager\NotificationTargetIncidentAccessWatch;
use GlpiPlugin\Grcmanager\NotificationTargetRiskIndicator;
use GlpiPlugin\Grcmanager\NotificationTargetConnectorAlert;
use GlpiPlugin\Grcmanager\NotificationTargetScanFolder;
use GlpiPlugin\Grcmanager\NotificationTargetSoaVersion;
use GlpiPlugin\Grcmanager\NotificationTargetTraining;
use GlpiPlugin\Grcmanager\NotificationTargetVulnerabilityDigest;
use GlpiPlugin\Grcmanager\NotificationTargetWaiver;
use GlpiPlugin\Grcmanager\NotificationTargetPolicy;
use GlpiPlugin\Grcmanager\NotificationTargetPolicyVersion;
use GlpiPlugin\Grcmanager\NotificationTargetPersonnelCompliance;
use GlpiPlugin\Grcmanager\PersonnelCompliance;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\NotificationTargetAuditEvidenceRequest;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\PolicyVersion;
use GlpiPlugin\Grcmanager\ReadinessAlert;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskIndicator;
use GlpiPlugin\Grcmanager\NotificationTargetRisk;
use GlpiPlugin\Grcmanager\RiskRatingRequest;
use GlpiPlugin\Grcmanager\RiskTargetAlert;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\ConnectorAlert;
use GlpiPlugin\Grcmanager\ScanFolder;
use GlpiPlugin\Grcmanager\SoaVersion;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\NotificationTargetReportedRisk;
use GlpiPlugin\Grcmanager\CrisisAlert;
use GlpiPlugin\Grcmanager\NotificationTargetCrisisAlert;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditManagement;
use GlpiPlugin\Grcmanager\EvidencePackRun;
use GlpiPlugin\Grcmanager\NotificationTargetAudit;
use GlpiPlugin\Grcmanager\NotificationTargetEvidencePackRun;
use GlpiPlugin\Grcmanager\LicenseExpiryAlert;
use GlpiPlugin\Grcmanager\NotificationTargetLicenseExpiryAlert;
use GlpiPlugin\Grcmanager\NotificationTargetPersonalDigest;
use GlpiPlugin\Grcmanager\PersonalDigest;
use GlpiPlugin\Grcmanager\ReportedRisk;
use GlpiPlugin\Grcmanager\NotificationTargetServiceStatus;
use GlpiPlugin\Grcmanager\ServiceStatus;
use GlpiPlugin\Grcmanager\ServiceStatusSubscription;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingCycle;
use GlpiPlugin\Grcmanager\VulnerabilityDigest;
use GlpiPlugin\Grcmanager\Waiver;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use GlpiPlugin\Grcmanager\NotificationTargetWhistleblowReport;
use Notification;

/**
 * Issue #582 : modèles de notification du plugin, multilingues. Chaque modèle a une traduction par
 * défaut en anglais (langue vide, comme les modèles de GLPI) et une traduction par langue du plugin
 * (LANGUAGES), écrites à l'installation à partir des catalogues locales/*.mo : un destinataire
 * italien reçoit le modèle italien, une langue sans traduction reçoit l'anglais.
 *
 * Les textes sont des msgid anglais passés au traducteur `$t` (MoCatalog::translator()). Jusqu'à
 * la version 2.x, les modèles étaient créés en français dans la traduction par défaut :
 * LEGACY_FR redonne ces textes d'origine, mot pour mot, pour reconnaître à la mise à jour une
 * traduction que l'administrateur n'a pas modifiée (Installer::migrateNotificationTemplateLanguages()).
 */
final class NotificationTemplateDefaults
{
    /**
     * Langues des traductions ajoutées à chaque modèle, en plus de la traduction par défaut
     * (anglais). Les variantes du français gardent un modèle français, comme avant l'issue #582.
     */
    public const LANGUAGES = ['fr_FR', 'fr_BE', 'fr_CA', 'it_IT', 'de_DE', 'es_ES', 'pl_PL', 'pt_BR'];

    public const NAME_PREFIX = 'GRC Manager - ';

    /**
     * Textes français des modèles créés avant l'issue #582, tels qu'ils étaient écrits (y compris
     * « Voir le obligation »). Ne pas corriger : sert seulement à reconnaître un modèle d'origine.
     *
     * @var array<string, string>
     */
    public const LEGACY_FR = [
        '%1$s: %2$s' => '%1$s : %2$s',
        'Category' => 'Catégorie',
        'Risk level' => 'Niveau de risque',
        'Type' => 'Type',
        'Compliance status' => 'Statut de conformité',
        'Review date' => 'Date de revue',
        'View the risk' => 'Voir le risque',
        'View the supplier risk' => 'Voir le risque fournisseur',
        'View the obligation' => 'Voir le obligation',
        'Audit' => 'Audit',
        'Severity' => 'Sévérité',
        'Due date' => 'Échéance',
        'View the non-conformity' => 'Voir la non-conformité',
        'Supplier risk' => 'Risque fournisseur',
        'View the supplier risk (Security watch tab)' => 'Voir le risque fournisseur (onglet Veille sécurité)',
        'Item' => 'Élément',
        'Valid until' => 'Valide jusqu\'au',
        'Renew the document (new certificate, report or attestation), then update its validity date. A '
            . 'renewal ticket will be opened if the evidence expires.' => 'Renouvelez le document (nouveau '
            . 'certificat, rapport ou attestation) puis mettez à jour sa date de validité. Un ticket de '
            . 'renouvellement sera ouvert si la preuve expire.',
        'View the item' => 'Voir l\'élément',
        'Begin' => 'Début',
        'Scope' => 'Périmètre',
        'Prepare the event: invitations, expected documents, access for the service provider. Nothing is '
            . 'changed automatically.' => 'Préparez l\'événement : convocations, documents attendus, accès du '
            . 'prestataire. Rien n\'est modifié automatiquement.',
        'View the event' => 'Voir l\'événement',
        'Next test' => 'Prochain test',
        'Last test' => 'Dernier test',
        'Result' => 'Résultat',
        'Test plan owner' => 'Responsable du plan de test',
        'Implementation status' => 'État de mise en œuvre',
        'Run the test and record its result in the "Effectiveness tests" tab of the control. An overdue test '
            . 'removes the "Verified" state of the control in the SoA.' => 'Réalisez le test et enregistrez son '
            . 'résultat dans l\'onglet « Tests d\'efficacité » de la mesure. Un test en retard retire l\'état '
            . '« Vérifié » de la mesure dans la SoA.',
        'View the control' => 'Voir la mesure',
        'Status' => 'Statut',
        'Previous status' => 'Statut précédent',
        'Last value' => 'Dernière valeur',
        'Recorded on' => 'Relevée le',
        'Orange threshold' => 'Seuil orange',
        'Red threshold' => 'Seuil rouge',
        'Source' => 'Source',
        'Entity' => 'Entité',
        'Owner' => 'Responsable',
        'Status: %1$s (before: %2$s)' => 'Statut : %1$s (avant : %2$s)',
        'Last value: %1$s, recorded on %2$s' => 'Dernière valeur : %1$s, relevée le %2$s',
        'Thresholds: orange %1$s, red %2$s' => 'Seuils : orange %1$s, rouge %2$s',
        'View the indicator' => 'Voir l\'indicateur',
        'Analyse the cause, decide on a treatment and, if needed, create the ticket proposed on the indicator '
            . 'form.' => 'Analysez la cause, décidez d\'un traitement et, si besoin, créez le ticket proposé sur la '
            . 'fiche de l\'indicateur.',
        'The indicator is back below its thresholds. Check whether the related ticket, if any, can be closed.'
            => 'L\'indicateur est revenu sous ses seuils. Vérifiez si le ticket éventuel peut être clos.',
        'Process' => 'Processus',
        'To review on' => 'À revoir le',
        'Last BIA' => 'Dernière BIA',
        'Test due on' => 'Test dû le',
        'Measured time' => 'Temps mesuré',
        'RTO' => 'RTO',
        'Criticality' => 'Criticité',
        'Review with the owner the impacts of an interruption over time, the MTPD, the RTO and the RPO, then '
            . 'record the BIA in the "Business impact analysis (BIA)" tab of the process.' => 'Revoyez avec le '
            . 'responsable les impacts d\'une interruption dans le temps, la DMIA, le RTO et le RPO, puis '
            . 'enregistrez la BIA dans l\'onglet « Analyse d\'impact (BIA) » du processus.',
        'View the BIA' => 'Voir la BIA',
        'Plan a test or a crisis exercise, then record the measured recovery time in the "Recovery strategy" '
            . 'tab of the process.' => 'Planifiez un test ou un exercice de crise, puis enregistrez le temps de '
            . 'reprise mesuré dans l\'onglet « Stratégie de reprise » du processus.',
        'View the recovery strategy' => 'Voir la stratégie de reprise',
        'End date' => 'Date de fin',
        'Reassess the waiver: extend it with a new end date if the exception is still needed, or close it once '
            . 'the situation has been regularised. A reassessment ticket will be opened on the due date.'
            => 'Réévaluez la dérogation : prolongez-la avec une nouvelle date de fin si l\'exception est '
            . 'toujours nécessaire, ou close-la une fois la situation régularisée. Un ticket de réévaluation '
            . 'sera ouvert à l\'échéance.',
        'View the waiver' => 'Voir la dérogation',
        'Format' => 'Format',
        'Renewal (months)' => 'Renouvellement (mois)',
        'View the training' => 'Voir la formation',
        'Nothing was changed automatically.' => 'Rien n\'a été modifié automatiquement.',
        'Audit log' => 'Journal d\'audit',
        'Open the audit log' => 'Ouvrir le journal d\'audit',
        'Work addresses found in known data breaches.' => 'Adresses professionnelles trouvées dans des fuites '
            . 'de données connues.',
        'Details in the register (restricted access)' => 'Détail dans le registre (accès restreint)',
        'Details in the register (restricted access).' => 'Détail dans le registre (accès restreint).',
        'Open the register' => 'Ouvrir le registre',
        'Actively exploited (CISA KEV)' => 'Exploitées activement (CISA KEV)',
        'Probably exploited (EPSS)' => 'Probablement exploitées (EPSS)',
        'Critical (CVSS 9 or more)' => 'Critiques (CVSS 9 ou plus)',
        'High (CVSS below 9)' => 'Élevées (CVSS inférieur à 9)',
        'Exposed machines' => 'Machines exposées',
        'New since the last report' => 'Nouvelles depuis le dernier rapport',
        'Handle the exploited vulnerabilities first: update the software or apply the vendor\'s workaround. '
            . 'The full list, the affected machines and ticket creation are in GLPI.' => 'Traitez d\'abord les '
            . 'vulnérabilités exploitées : mettez à jour le logiciel ou appliquez la mesure de contournement de '
            . 'l\'éditeur. La liste complète, les machines concernées et la création de tickets sont dans GLPI.',
        '- %1$s: %2$s (%3$s), %4$s, %5$s, %6$s machine(s) %7$s'
            => '- %1$s : %2$s (%3$s), %4$s, %5$s, %6$s machine(s) %7$s',
        'View the asset vulnerabilities' => 'Voir les vulnérabilités du parc',
        'Asset vulnerability report' => 'Rapport des vulnérabilités du parc',
        'Software' => 'Logiciel',
        'Machines' => 'Machines',
        'Version' => 'Version',
        'Next review' => 'Prochaine revue',
        'View the policy' => 'Voir la politique',
        'Action' => 'Action',
        'version %s' => 'version %s',
        '%1$s asks you to approve version %2$s of the Statement of Applicability (%3$s).' => '%1$s vous '
            . 'demande d\'approuver la version %2$s de la Déclaration d\'Applicabilité (%3$s).',
        'Read the frozen version and answer' => 'Lire la version figée et répondre',
        'Access review to complete' => 'Revue des accès à réaliser',
        '%1$s asks you to review the access rights of your team\'s accounts before %2$s (campaign "%3$s").'
            => '%1$s vous demande de revoir les accès des comptes de votre équipe avant le %2$s (campagne '
            . '« %3$s »).',
        'Complete my access review' => 'Faire ma revue des accès',
        'Reminder: access review %s' => 'Relance : revue des accès %s',
        'The %1$s deadline has passed and accounts of your team are still waiting for your decision '
            . '(campaign "%2$s").' => 'L\'échéance du %1$s est dépassée et des comptes de votre équipe '
            . 'attendent encore votre décision (campagne « %2$s »).',
        'Finish my access review' => 'Terminer ma revue des accès',
    ];

    /**
     * Modèles du plugin, par clé : type d'objet et événement de la notification, nom et commentaire
     * (msgid anglais, sans le préfixe « GRC Manager - »), cibles par défaut, et nom/commentaire
     * français d'origine (reconnaissance à la mise à jour). Le modèle commun des incidents de
     * sécurité (« Security incident », balises seules, sans texte) n'en fait pas partie.
     *
     * @return array<string, array{itemtype: class-string, event: string, name: string, comment: string,
     *     notification_comment: string, targets: list<int>, legacy_name: string, legacy_comment: string,
     *     legacy_notification_comment: string, active: bool}>
     */
    public static function definitions(): array
    {
        $sentByTask = 'Sent by the GRC Manager automatic task when ';
        $legacyByTask = 'Notification envoyée par la tâche automatique GRC Manager ';
        $owner = [Notification::ITEM_USER];
        $definitions = [
            'risk_review' => [
                Risk::class, Risk::REVIEW_DUE_EVENT, 'Risk review due',
                $sentByTask . 'a risk reaches or passes its review date.', $owner,
                'Revue de risque à échéance',
                $legacyByTask . 'lorsqu\'un risque atteint ou dépasse sa date de revue.',
            ],
            'supplierrisk_review' => [
                SupplierRisk::class, 'review_due', 'Supplier risk review due',
                $sentByTask . 'a supplier risk reaches or passes its review date.', $owner,
                'Revue de risque fournisseur à échéance',
                $legacyByTask . 'lorsqu\'un risque fournisseur atteint ou dépasse sa date de revue.',
            ],
            'obligation_review' => [
                ComplianceObligation::class, 'review_due', 'Obligation review due',
                $sentByTask . 'an obligation reaches or passes its review date.', $owner,
                'Revue d\'obligation à échéance',
                $legacyByTask . 'lorsqu\'un obligation atteint ou dépasse sa date de revue.',
            ],
            // Issue #608 : enjeu ou partie intéressée à revoir.
            'context_review' => [
                ContextItem::class, ContextItem::REVIEW_DUE_EVENT, 'Context review due',
                $sentByTask . 'an issue or an interested party reaches or approaches its review date.', $owner,
                'Revue du contexte à échéance',
                $legacyByTask . 'lorsqu\'un enjeu ou une partie intéressée atteint ou approche sa date de revue.',
            ],
            // Issue #771 : contact officiel (autorité, groupe d'intérêt) non vérifié depuis 12 mois.
            'contact_verification' => [
                ContextItem::class, ContextItem::CONTACT_VERIFICATION_EVENT, 'Official contact to verify',
                $sentByTask . 'the details of an official contact have not been verified for 12 months (at most '
                    . 'once a month).',
                // Issue #771, lot 2 : le propriétaire, et l'interlocuteur interne habilité (personne, groupe).
                [
                    Notification::ITEM_USER,
                    NotificationTargetContextItem::TARGET_INTERNAL_USER,
                    NotificationTargetContextItem::TARGET_INTERNAL_GROUP,
                ],
                'Contact officiel à vérifier', '',
            ],
            // Issue #778 : réévaluation annuelle de la sécurité physique d'un site.
            'physicalsecurity_reassessment' => [
                PhysicalSecurityAssessment::class, PhysicalSecurityAssessment::REMINDER_EVENT,
                'Physical security reassessment due',
                $sentByTask . 'the yearly physical security reassessment of a site is due within 30 days or is '
                    . 'overdue (at most once a month).',
                $owner,
                'Réévaluation de la sécurité physique à prévoir', '',
            ],
            'capa_overdue' => [
                Nonconformity::class, 'capa_overdue', 'Overdue corrective/preventive action',
                $sentByTask . 'a non-conformity passes its due date without being closed or verified.', $owner,
                'Action corrective/préventive en retard',
                $legacyByTask . 'lorsqu\'une non-conformité dépasse son échéance sans être clôturée ni vérifiée.',
            ],
            'security_watch' => [
                SupplierRisk::class, 'security_watch', 'Security notice about a supplier',
                'Sent by the asset vulnerability task when a new CERT-FR notice mentions the supplier of a risk '
                    . 'in the register.',
                $owner,
                'Avis de sécurité concernant un fournisseur',
                'Notification envoyée par la tâche des vulnérabilités du parc lorsqu\'un nouvel avis du CERT-FR '
                    . 'cite le fournisseur d\'un risque du registre.',
            ],
            'evidence_expiring' => [
                Evidence::class, 'evidence_expiring', 'Evidence to renew',
                $sentByTask . 'an evidence document reaches the end of its validity.',
                [NotificationTargetEvidence::TARGET_RESPONSIBLE],
                'Preuve à renouveler',
                $legacyByTask . 'lorsqu\'un document de preuve arrive à la fin de sa validité.',
            ],
            'complianceevent_reminder' => [
                ComplianceEvent::class, 'complianceevent_reminder', 'Upcoming compliance event',
                'Sent by the GRC Manager automatic task 15 days before an event of the compliance calendar '
                    . '(audit, pentest, certification...).',
                [NotificationTargetComplianceEvent::TARGET_RESPONSIBLE],
                'Événement de conformité à venir',
                $legacyByTask . '15 jours avant un événement du calendrier de conformité (audit, pentest, '
                    . 'certification...).',
            ],
            'controltest_reminder' => [
                Control::class, ControlTestReminder::EVENT, 'Effectiveness test to perform',
                $sentByTask . 'an effectiveness test of an Annex A control is overdue or due within 30 days.',
                [NotificationTargetControl::TARGET_TESTER, NotificationTargetControl::TARGET_CISO_GROUP],
                'Test d\'efficacité à réaliser',
                $legacyByTask . 'lorsqu\'un test d\'efficacité d\'une mesure de l\'Annexe A est en retard ou à '
                    . 'réaliser dans les 30 jours.',
            ],
            // Issue #1440 : test automatique d'une mesure en échec, puis escaladé au groupe RSSI.
            'controlautotest_failed' => [
                // Textes repris du code (événements de NotificationTargetControl).
                Control::class, ControlAutoTest::EVENT_FAILED, 'Automated test of a control failed', '',
                [NotificationTargetControl::TARGET_TESTER],
                'Test automatique d\'une mesure en échec', '',
            ],
            'controlautotest_escalated' => [
                Control::class, ControlAutoTest::EVENT_ESCALATED, 'Automated test of a control still failing', '',
                [NotificationTargetControl::TARGET_TESTER, NotificationTargetControl::TARGET_CISO_GROUP],
                'Test automatique d\'une mesure toujours en échec', '',
            ],
            // Issue #2012 : retour au vert, créée désactivée (dernier champ).
            'controlautotest_recovered' => [
                Control::class, ControlAutoTest::EVENT_RECOVERED, 'Automated test of a control back to green', '',
                [NotificationTargetControl::TARGET_TESTER, NotificationTargetControl::TARGET_CISO_GROUP],
                'Test automatique d\'une mesure revenu au vert', '', '', '', false,
            ],
            'kri_alert' => [
                RiskIndicator::class, KriAlert::EVENT_ALERT, 'Risk indicator in alert',
                'Sent by GRC Manager when a key risk indicator (KRI) turns red, or orange depending on the '
                    . 'setting, once per change of state.',
                [NotificationTargetRiskIndicator::TARGET_OWNER, NotificationTargetRiskIndicator::TARGET_CISO_GROUP],
                'Indicateur de risque en alerte',
                'Notification envoyée par GRC Manager lorsqu\'un indicateur de risque (KRI) passe au rouge, ou à '
                    . 'l\'orange selon le réglage, une fois par changement d\'état.',
            ],
            'kri_cleared' => [
                RiskIndicator::class, KriAlert::EVENT_CLEARED, 'Risk indicator back to green',
                'Sent by GRC Manager when a key risk indicator (KRI) in alert goes back to green.',
                [NotificationTargetRiskIndicator::TARGET_OWNER, NotificationTargetRiskIndicator::TARGET_CISO_GROUP],
                'Indicateur de risque revenu au vert',
                'Notification envoyée par GRC Manager lorsqu\'un indicateur de risque (KRI) en alerte revient au '
                    . 'vert.',
            ],
            'bia_review' => [
                BusinessProcess::class, BusinessProcessReminder::EVENT_BIA, 'Business impact analysis (BIA) to review',
                $sentByTask . 'the business impact analysis (BIA) of a business process must be reviewed within '
                    . '30 days or is overdue (date of the last BIA plus the frequency of the periodic review).',
                [NotificationTargetBusinessProcess::TARGET_OWNER, NotificationTargetBusinessProcess::TARGET_CISO_GROUP],
                'Analyse d\'impact (BIA) à revoir',
                $legacyByTask . 'lorsque l\'analyse d\'impact sur l\'activité (BIA) d\'un processus métier doit '
                    . 'être revue dans les 30 jours ou est en retard (date de la dernière BIA plus la fréquence de '
                    . 'la revue périodique).',
            ],
            'recovery_test' => [
                BusinessProcess::class, BusinessProcessReminder::EVENT_RECOVERY, 'Recovery test to redo',
                $sentByTask . 'the next recovery test of a business process is due within 30 days or overdue '
                    . '(date of the last test plus the frequency of the periodic review of the BCP / DRP tests).',
                [NotificationTargetBusinessProcess::TARGET_OWNER, NotificationTargetBusinessProcess::TARGET_CISO_GROUP],
                'Test de reprise à refaire',
                $legacyByTask . 'lorsque le prochain test de reprise d\'un processus métier est dû dans les 30 '
                    . 'jours ou en retard (date du dernier test plus la fréquence de la revue périodique des tests '
                    . 'du PCA / PRA).',
            ],
            'waiver_expiring' => [
                Waiver::class, 'waiver_expiring', 'Waiver expiring soon',
                'Sent by the GRC Manager automatic task 15 days before the end of a security waiver.',
                [NotificationTargetWaiver::TARGET_RESPONSIBLE],
                'Dérogation bientôt échue',
                $legacyByTask . '15 jours avant la fin d\'une dérogation de sécurité.',
            ],
            'training_renewal' => [
                Training::class, 'training_renewal_due', 'Overdue training renewal',
                $sentByTask . 'a participant is overdue for the renewal of a training.',
                [NotificationTargetTraining::TARGET_OVERDUE_PARTICIPANTS],
                'Renouvellement de formation en retard',
                $legacyByTask . 'lorsqu\'un participant est en retard de renouvellement pour une formation.',
            ],
            // Issue #883 : relance des participants qui n'ont pas fait le cycle en cours d'un programme.
            'training_cycle_reminder' => [
                // Nom repris du code (événement de NotificationTargetTraining).
                Training::class, TrainingCycle::REMINDER_EVENT, 'Training to do (cycle reminder)', '',
                [NotificationTargetTraining::TARGET_PENDING_PARTICIPANTS],
                'Formation à faire (relance du cycle)', '',
            ],
            // Issue #1956 : inscription à une formation, adressée aux seules personnes nouvellement inscrites.
            'training_enrolment' => [
                // Nom repris du code (événement de NotificationTargetTraining).
                Training::class, Training::ENROLMENT_EVENT, 'Enrolment in a training', '',
                [NotificationTargetTraining::TARGET_NEW_PARTICIPANTS],
                'Inscription à une formation', '',
            ],
            'accesswatch_changed' => [
                IncidentAccessWatch::class, IncidentAccessWatch::ACCESS_CHANGED_EVENT,
                'Security incident access changed',
                'Sent by the "accesswatch" task or when the module is disabled.',
                [NotificationTargetIncidentAccessWatch::TARGET_CISO_GROUP, Notification::GLOBAL_ADMINISTRATOR],
                'Accès aux incidents de sécurité modifiés',
                'Issue #371 : envoyée par la tâche « accesswatch » ou à la désactivation du module.',
                'Access to the security incident module changed',
                'Accès au module des incidents de sécurité modifiés',
            ],
            'accesswatch_disabled' => [
                IncidentAccessWatch::class, IncidentAccessWatch::MODULE_DISABLED_EVENT,
                'Security incident module disabled',
                'Sent by the "accesswatch" task or when the module is disabled.',
                [NotificationTargetIncidentAccessWatch::TARGET_CISO_GROUP, Notification::GLOBAL_ADMINISTRATOR],
                'Module des incidents de sécurité désactivé',
                'Issue #371 : envoyée par la tâche « accesswatch » ou à la désactivation du module.',
                'Security incident module disabled',
                'Module des incidents de sécurité désactivé',
            ],
            'breach_exposures' => [
                BreachExposure::class, BreachExposure::NEW_EXPOSURES_EVENT, 'New data breach exposures',
                'Sent by the "breachmonitor" automatic task (Have I Been Pwned).',
                [
                    NotificationTargetBreachExposure::TARGET_CISO_GROUP,
                    // Issue #1054 : groupe DPO des rôles du SMSI (rien n'est envoyé s'il n'est pas choisi).
                    \GlpiPlugin\Grcmanager\IsmsRoles::TARGET_DPO_GROUP,
                    Notification::GLOBAL_ADMINISTRATOR,
                ],
                'Nouvelles expositions à des fuites de données',
                'Envoyée par la tâche automatique « breachmonitor » (Have I Been Pwned).',
            ],
            // Issue #1960 : message à la personne concernée, créé désactivé (dernier champ). Textes repris du
            // code (événement de NotificationTargetBreachExposure, réglages de la surveillance).
            'breach_person' => [
                BreachExposure::class, BreachExposure::PERSON_EVENT, 'Data breach: message to the person concerned',
                '', [NotificationTargetBreachExposure::TARGET_PERSON],
                'Fuite de données : message à la personne concernée', '',
                'Disabled by default. Once enabled, each person receives one message for the new exposures found '
                    . 'by the "breachmonitor" automatic task. Exposures already in the register are sent only with '
                    . 'the "Notify the user" action.',
                '', false,
            ],
            'vulnerability_digest' => [
                VulnerabilityDigest::class, VulnerabilityDigest::EVENT, 'Asset vulnerability report',
                'Sent by the "vulnerabilitydigest" automatic task at the frequency chosen in the GRC Manager '
                    . 'configuration (exploited, probably exploited, critical and high vulnerabilities of the '
                    . 'assets).',
                [NotificationTargetVulnerabilityDigest::TARGET_CISO_GROUP],
                'Rapport des vulnérabilités du parc',
                'Envoyée par la tâche automatique « vulnerabilitydigest » selon la fréquence choisie dans la '
                    . 'configuration de GRC Manager (vulnérabilités exploitées, probablement exploitées, '
                    . 'critiques et élevées du parc).',
            ],
            // Issue #2017 : dossier surveillé des rapports de tests d'intrusion illisible, ou rapport refusé.
            'scanfolder_failure' => [
                // Nom repris du code (événement de NotificationTargetScanFolder).
                ScanFolder::class, ScanFolder::EVENT, 'Security test reports not read', '',
                [NotificationTargetScanFolder::TARGET_CISO_GROUP],
                'Rapports de tests de sécurité non lus', '',
            ],
            // Lecture automatique d'un connecteur : noms repris du code (NotificationTargetConnectorAlert).
            'connector_failure' => [
                ConnectorAlert::class, ConnectorAlert::EVENT_FAILURE, 'Automatic reading of a connector failed', '',
                [NotificationTargetConnectorAlert::TARGET_CISO_GROUP],
                'Lecture automatique d\'un connecteur en échec', '',
            ],
            'connector_recovered' => [
                ConnectorAlert::class, ConnectorAlert::EVENT_RECOVERED, 'Automatic reading of a connector restored', '',
                [NotificationTargetConnectorAlert::TARGET_CISO_GROUP],
                'Lecture automatique d\'un connecteur rétablie', '',
            ],
            'policy_review' => [
                Policy::class, 'policy_review_due', 'Security policy review due',
                $sentByTask . 'a security policy reaches or passes its next review date.', $owner,
                'Revue de politique de sécurité à échéance',
                $legacyByTask . 'lorsqu\'une politique de sécurité atteint ou dépasse sa prochaine date de revue.',
            ],
            'treatmentaction_overdue' => [
                RiskTreatmentAction::class, 'treatment_action_overdue', 'Overdue risk treatment action',
                $sentByTask . 'an action of a risk treatment plan passes its due date without being completed.',
                $owner,
                'Action de traitement de risque en retard',
                $legacyByTask . 'lorsqu\'une action du plan de traitement d\'un risque dépasse son échéance sans '
                    . 'être réalisée.',
            ],
            'soa_approval' => [
                SoaVersion::class, 'soa_approval_request', 'SoA approval requested',
                'Sent to the designated approvers when a version of the Statement of Applicability is frozen '
                    . 'and submitted for approval.',
                [NotificationTargetSoaVersion::APPROVERS_TARGET],
                'Approbation de la SoA demandée',
                'Envoyée aux approbateurs désignés quand une version de la Déclaration d\'Applicabilité est '
                    . 'figée et soumise à approbation.',
            ],
            // Issue #611 : approbation des politiques de sécurité par la direction.
            'policy_approval_request' => [
                PolicyVersion::class, PolicyVersion::REQUEST_EVENT, 'Security policy approval requested',
                'Sent to the designated approvers when a version of a security policy is frozen and submitted '
                    . 'for approval.',
                [NotificationTargetPolicyVersion::APPROVERS_TARGET],
                'Approbation de politique de sécurité demandée', '',
            ],
            'policy_approval_decision' => [
                PolicyVersion::class, PolicyVersion::DECISION_EVENT, 'Security policy approval decision',
                'Sent to the person who submitted a version of a security policy and to the policy owner when '
                    . 'the version is approved or rejected.',
                [NotificationTargetPolicyVersion::REQUESTER_TARGET, NotificationTargetPolicyVersion::OWNER_TARGET],
                'Décision d\'approbation de politique de sécurité', '',
            ],
            'accessreview_request' => [
                AccessReview::class, 'access_review_request', 'Access review to complete', '',
                [NotificationTargetAccessReview::REVIEWERS_TARGET],
                'Revue des accès à réaliser', '',
            ],
            'accessreview_reminder' => [
                AccessReview::class, 'access_review_reminder', 'Access review reminder', '',
                [NotificationTargetAccessReview::REVIEWERS_TARGET],
                'Relance de la revue des accès', '',
            ],
            // Issue #546 : écarts de la fiche de conformité sécurité d'un collaborateur.
            'personnel_compliance_gap' => [
                PersonnelCompliance::class, PersonnelCompliance::GAP_EVENT, 'Personnel security compliance gap',
                'Sent to the manager of a person when points of their security compliance record are past their '
                    . 'deadline (automatic task, at most once a week, or button of the record).',
                [NotificationTargetPersonnelCompliance::SUPERVISOR_TARGET],
                'Écart de conformité sécurité d\'un collaborateur', '',
            ],
            // Issue #535 : prise de connaissance d'une politique par son public, et relance.
            'policy_acknowledgement' => [
                Policy::class, PolicyAcknowledgement::REQUEST_EVENT, 'Security policy to acknowledge',
                'Sent to the audience of a security policy when an acknowledgement campaign is launched.',
                [NotificationTargetPolicy::TARGET_AUDIENCE],
                'Politique de sécurité à lire',
                'Envoyée au public d\'une politique de sécurité au lancement d\'une campagne de prise de connaissance.',
            ],
            'policy_acknowledgement_reminder' => [
                Policy::class, PolicyAcknowledgement::REMINDER_EVENT, 'Security policy acknowledgement reminder',
                $sentByTask . 'the acknowledgement deadline of a security policy has passed (at most once a week).',
                [NotificationTargetPolicy::TARGET_AUDIENCE],
                'Relance de lecture d\'une politique de sécurité',
                $legacyByTask . 'lorsque l\'échéance de prise de connaissance d\'une politique est dépassée.',
            ],
            // Issue #538 : demandes de preuves d'un audit (demande, relance, soumission, à compléter).
            'evidence_request_new' => [
                AuditEvidenceRequest::class, AuditEvidenceRequest::NEW_EVENT, 'Audit evidence to provide',
                'Sent to the person who must provide a piece of evidence requested for an audit.',
                [NotificationTargetAuditEvidenceRequest::TARGET_ASSIGNEE],
                'Preuve d\'audit à fournir',
                'Envoyée à la personne qui doit fournir une preuve demandée pour un audit.',
            ],
            'evidence_request_reminder' => [
                AuditEvidenceRequest::class, AuditEvidenceRequest::REMINDER_EVENT, 'Audit evidence reminder',
                $sentByTask . 'an audit evidence request is due within a week or late (at most once a week).',
                [NotificationTargetAuditEvidenceRequest::TARGET_ASSIGNEE],
                'Relance de preuve d\'audit',
                $legacyByTask . 'lorsqu\'une preuve d\'audit arrive à échéance ou est en retard.',
            ],
            'evidence_request_submitted' => [
                AuditEvidenceRequest::class, AuditEvidenceRequest::SUBMITTED_EVENT, 'Audit evidence submitted',
                'Sent to the auditor and the owner of the audit when evidence is submitted for review.',
                [NotificationTargetAuditEvidenceRequest::TARGET_AUDIT_LEADS],
                'Preuve d\'audit soumise',
                'Envoyée à l\'auditeur et au responsable de l\'audit lorsqu\'une preuve est soumise.',
            ],
            // Issue #761 : étape de la préparation à la certification à risque ou en retard.
            'readiness_step_at_risk' => [
                ReadinessAlert::class, ReadinessAlert::EVENT, 'Certification step at risk',
                $sentByTask . 'a step of the certification readiness approaches or passes its advised deadline.',
                $owner,
                'Étape de la certification à risque', '',
            ],
            // Issue #1637 : sauvegarde attendue (profil de sauvegarde, #1646) non arrivée.
            'backup_overdue' => [
                // Nom repris du code (événement de NotificationTargetBackupAlert).
                BackupAlert::class, BackupAlert::EVENT, 'Expected backup missing', '',
                [NotificationTargetBackupAlert::TARGET_CISO_GROUP],
                'Sauvegarde attendue non arrivée', '',
            ],
            // Issue #2007 : licences logicielles utilisées arrivant à échéance (A.5.32).
            'license_expiring' => [
                // Nom repris du code (événement de NotificationTargetLicenseExpiryAlert).
                LicenseExpiryAlert::class, LicenseExpiryAlert::EVENT, 'Software licenses about to expire', '',
                [NotificationTargetLicenseExpiryAlert::TARGET_CISO_GROUP],
                'Licences logicielles arrivant à échéance', '',
            ],
            // Issue #2013 : échec de la génération planifiée du dossier de preuves (désactivée par défaut).
            'evidence_pack_failed' => [
                EvidencePackRun::class, EvidencePackRun::EVENT_FAILED, 'Scheduled evidence pack not generated', '',
                [
                    NotificationTargetEvidencePackRun::TARGET_RESPONSIBLE,
                    NotificationTargetEvidencePackRun::TARGET_SCHEDULE_AUTHOR,
                ],
                'Dossier de preuves planifié non généré', '',
            ],
            // Issue #2021 : dossier de preuves planifié prêt. Inactive au départ.
            'evidence_pack_ready' => [
                EvidencePackRun::class, EvidencePackRun::EVENT_READY, 'Scheduled evidence pack ready', '',
                [
                    NotificationTargetEvidencePackRun::TARGET_RESPONSIBLE,
                    NotificationTargetEvidencePackRun::TARGET_SCHEDULE_AUTHOR,
                ],
                'Dossier de preuves planifié prêt', '', '', '', false,
            ],
            // Issue #2021 : renouvellement proposé par la source surveillée d'une preuve. Inactive au départ.
            'evidence_renewal_proposed' => [
                Evidence::class, Evidence::RENEWAL_EVENT, 'Evidence renewal proposed', '',
                [NotificationTargetEvidence::TARGET_RESPONSIBLE],
                'Renouvellement de preuve proposé', '', '', '', false,
            ],
            // Issue #2013 : rapport d'audit remis à la direction. Inactive, et direction vide au départ.
            'audit_report_delivered' => [
                Audit::class, AuditManagement::EVENT, 'Audit report delivered to management', '',
                [NotificationTargetAudit::TARGET_MANAGEMENT],
                'Rapport d\'audit remis à la direction', '', '', '', false,
            ],
            // Issue #774, lot 3 : écarts de compétence sans formation planifiée (article 7.2).
            // Issue #1567 : commentaire sans le SMSI, commun à toutes les normes ; c'est la description de
            // la tâche planifiée (CompetenceGapAlert::cronInfo()), déjà extraite et traduite.
            'competence_gaps_unplanned' => [
                CompetenceGapAlert::class, CompetenceGapAlert::EVENT, 'Competence gaps without planned training',
                'Warns the owner of the competence gaps that have no planned training',
                [Notification::ITEM_USER, NotificationTargetCompetenceGapAlert::TARGET_CISO_GROUP],
                'Écarts de compétence sans formation planifiée', '',
            ],
            'evidence_request_to_complete' => [
                AuditEvidenceRequest::class, AuditEvidenceRequest::TO_COMPLETE_EVENT, 'Audit evidence to complete',
                'Sent to the person who provided audit evidence when the audit asks for it to be completed.',
                [NotificationTargetAuditEvidenceRequest::TARGET_ASSIGNEE],
                'Preuve d\'audit à compléter',
                'Envoyée à la personne qui a fourni une preuve d\'audit lorsque l\'audit demande de la compléter.',
            ],
            // Issue #872 : décision du tri d'un risque signalé, adressée à la personne qui l'a signalé.
            'reported_risk_decided' => [
                // Textes repris du code (NotificationTargetReportedRisk, page « Mes signalements ») : chaque
                // chaîne d'un fragment de traduction doit exister dans le code.
                ReportedRisk::class, ReportedRisk::DECIDED_EVENT, 'Your risk report has been examined', '',
                [NotificationTargetReportedRisk::TARGET_AUTHOR],
                'Votre signalement de risque a été examiné', '',
            ],
            // Issue #1958 : nouveau signalement, adressé aux personnes qui peuvent le trier dans son entité.
            'reported_risk_new' => [
                // Nom repris du code (événement de NotificationTargetReportedRisk).
                ReportedRisk::class, ReportedRisk::REPORTED_EVENT, 'Reported risk to triage', '',
                [NotificationTargetReportedRisk::TARGET_TRIAGERS],
                'Risque signalé à trier', '',
            ],
            // Issue #1441 : canal d'alerte anonyme. Courriel interne aux gestionnaires (droit dédié) : numéro,
            // échéance et lien seulement, jamais le contenu du signalement.
            'whistleblow_received' => [
                WhistleblowReport::class, WhistleblowChannel::RECEIVED_EVENT, 'New alert report received', '',
                [NotificationTargetWhistleblowReport::TARGET_HANDLERS],
                'Nouveau signalement d\'alerte reçu', '',
            ],
            'whistleblow_message' => [
                WhistleblowReport::class, WhistleblowChannel::MESSAGE_EVENT,
                'New message from the author of an alert report', '',
                [NotificationTargetWhistleblowReport::TARGET_HANDLERS],
                'Nouveau message de l\'auteur d\'un signalement d\'alerte', '',
            ],
            // Issue #1196 : plan de traitement terminé sans atteindre le risque cible (règle de l'issue #1182).
            'risk_target_not_reached' => [
                // Nom repris du code (événement de NotificationTargetRisk).
                Risk::class, RiskTargetAlert::EVENT, 'Plan completed, target not reached', '',
                [
                    Notification::ITEM_USER,
                    NotificationTargetRisk::TARGET_TREATMENT_OWNERS,
                    NotificationTargetRisk::TARGET_RISK_MANAGERS,
                ],
                'Plan terminé, cible non atteinte', '',
            ],
            // Issue #885 : validation en plusieurs étapes d'une modification de cotation.
            'risk_rating_request' => [
                // Textes repris du code (événement, balises, onglet), déjà extraits pour la traduction.
                Risk::class, RiskRatingRequest::REQUEST_EVENT, 'Rating change to validate', '',
                [NotificationTargetRisk::TARGET_RATING_VALIDATORS],
                'Modification de cotation à valider', '',
            ],
            'risk_rating_decision' => [
                Risk::class, RiskRatingRequest::DECISION_EVENT, 'Rating change decided', '',
                [NotificationTargetRisk::TARGET_RATING_REQUESTER, Notification::ITEM_USER],
                'Modification de cotation tranchée', '',
            ],
            // Issue #877 : récapitulatif de ce qui attend la personne (« Mon espace GRC »), adressé à elle seule.
            'personal_digest' => [
                PersonalDigest::class, PersonalDigest::EVENT, 'Your GRC summary',
                '',
                [NotificationTargetPersonalDigest::TARGET_PERSON],
                'Votre récapitulatif GRC', '',
            ],
            // Issue #1398 : changement d'état d'un service (état des services, #862), adressé à ses abonnés.
            'service_status_changed' => [
                // Textes repris du code (NotificationTargetServiceStatus, page « Mes abonnements »).
                ServiceStatus::class, ServiceStatusSubscription::EVENT, 'Change of state of a service', '',
                [NotificationTargetServiceStatus::TARGET_SUBSCRIBERS],
                'Changement d\'état d\'un service', '',
            ],
            // Issue #2026 : plans de continuité, demandes de droits et violations de données. Inactives au
            // départ ; noms repris du code (événements des classes NotificationTarget*).
            'continuityplan_approval_request' => [
                ContinuityPlan::class, ContinuityPlanVersion::REQUEST_EVENT, 'Continuity plan approval requested', '',
                [NotificationTargetContinuityPlan::TARGET_APPROVERS],
                'Approbation d\'un plan de continuité demandée', '', '', '', false,
            ],
            'continuityplan_approval_decision' => [
                ContinuityPlan::class, ContinuityPlanVersion::DECISION_EVENT, 'Continuity plan approval decision', '',
                [NotificationTargetContinuityPlan::TARGET_REQUESTER, NotificationTargetContinuityPlan::TARGET_OWNER],
                'Décision sur un plan de continuité', '', '', '', false,
            ],
            'continuityplan_review' => [
                ContinuityPlan::class, ContinuityPlanReminder::EVENT, 'Continuity plan to review', '',
                [NotificationTargetContinuityPlan::TARGET_OWNER, NotificationTargetContinuityPlan::TARGET_CISO_GROUP],
                'Plan de continuité à revoir', '', '', '', false,
            ],
            'datasubjectrequest_new' => [
                DataSubjectRequest::class, DataSubjectRequest::NEW_EVENT, 'New data subject request', '',
                PrivacyCaseNotificationTarget::DEFAULT_TARGETS,
                'Nouvelle demande de droits', '', '', '', false,
            ],
            'datasubjectrequest_deadline' => [
                DataSubjectRequest::class, DataSubjectRequest::DEADLINE_EVENT,
                'Data subject request: deadline close or passed', '',
                PrivacyCaseNotificationTarget::DEFAULT_TARGETS,
                'Demande de droits : échéance proche ou dépassée', '', '', '', false,
            ],
            'databreach_new' => [
                DataBreach::class, DataBreach::NEW_EVENT, 'New data breach recorded', '',
                PrivacyCaseNotificationTarget::DEFAULT_TARGETS,
                'Nouvelle violation de données inscrite', '', '', '', false,
            ],
            'databreach_deadline' => [
                DataBreach::class, DataBreach::DEADLINE_EVENT, 'Data breach: 72 h deadline close or passed', '',
                PrivacyCaseNotificationTarget::DEFAULT_TARGETS,
                'Violation de données : délai de 72 h proche ou dépassé', '', '', '', false,
            ],
            // Issue #1897 : alerte de crise, adressée à une personne à la fois.
            'crisis_alert' => [
                // Textes repris du code (NotificationTargetCrisisAlert).
                CrisisAlert::class, CrisisAlert::EVENT, 'Crisis alert', '',
                [NotificationTargetCrisisAlert::TARGET_PERSON],
                'Alerte de crise', '',
            ],
        ];

        $result = [];
        foreach ($definitions as $key => $row) {
            $result[$key] = [
                'itemtype'                    => $row[0],
                'event'                       => $row[1],
                'name'                        => $row[2],
                'comment'                     => $row[3],
                'targets'                     => $row[4],
                'legacy_name'                 => self::NAME_PREFIX . $row[5],
                'legacy_comment'              => $row[6],
                'notification_comment'        => $row[7] ?? '',
                'legacy_notification_comment' => $row[8] ?? '',
                'active'                      => $row[9] ?? true,
            ];
        }

        return $result;
    }

    /** Traducteur des textes français d'origine (LEGACY_FR), msgid anglais sinon. */
    public static function legacyTranslator(): \Closure
    {
        return static fn (string $msgid): string => self::LEGACY_FR[$msgid] ?? $msgid;
    }

    /**
     * Objet, texte et HTML d'un modèle dans la langue du traducteur.
     *
     * @param callable(string): string $t
     * @return array{subject: string, content_text: string, content_html: string}
     */
    public static function build(string $key, callable $t): array
    {
        $line = static fn (string $label, string $value): string => sprintf($t('%1$s: %2$s'), $t($label), $value);
        $head = static fn (string $left, string $right): string => sprintf($t('%1$s: %2$s'), $left, $right);

        switch ($key) {
            case 'risk_review':
            case 'supplierrisk_review':
            case 'obligation_review':
                $prefix = ['risk_review' => 'risk', 'supplierrisk_review' => 'supplierrisk',
                    'obligation_review' => 'complianceobligation'][$key];
                $details = $key === 'obligation_review'
                    ? ['type' => 'Type', 'status' => 'Compliance status']
                    : ['category' => 'Category', 'risklevel' => 'Risk level'];
                $view = ['risk_review' => 'View the risk', 'supplierrisk_review' => 'View the supplier risk',
                    'obligation_review' => 'View the obligation'][$key];
                $title = $head("##{$prefix}.action##", "##{$prefix}.title##");
                $lines = [];
                foreach ($details as $suffix => $label) {
                    $lines[] = $line($label, "##{$prefix}.{$suffix}##");
                }
                $lines[] = $line('Review date', "##{$prefix}.reviewdate##");

                return self::simple($title, $title, $lines, [], "##{$prefix}.url##", $t($view), $head);

            case 'readiness_step_at_risk':
                $title = $head('##readinessalert.action##', '##readinessalert.target##');

                return self::plain($title, $title . "\n\n"
                    . $line('Target date of the certification audit', '##readinessalert.target##') . "\n\n"
                    . "##readinessalert.steps##\n\n"
                    . $t('Complete these steps, or adjust the target date, on the certification readiness page. '
                        . 'Nothing is changed automatically.') . "\n\n"
                    . $line('View the certification readiness', '##readinessalert.url##'));

            case 'competence_gaps_unplanned':
                $title = $head('##competencegaps.action##', '##competencegaps.count##');

                return self::plain($title, $title . "\n\n"
                    . "##competencegaps.gaps##\n\n"
                    . $line('Number of gaps without planned training', '##competencegaps.total##') . "\n\n"
                    . $t('Plan a session of the proposed training from the Competences page, or declare the proof '
                        . 'the person already has. Nothing is changed automatically.') . "\n\n"
                    . $line('View the competences', '##competencegaps.url##'));

            case 'backup_overdue':
                // Textes repris du code (balises et conseil de NotificationTargetBackupAlert).
                $title = $head('##backupalert.action##', '##backupalert.entity##');

                return self::plain($title, $title . "\n\n"
                    . "##backupalert.assets##\n\n"
                    . $line('Number of assets with a late backup', '##backupalert.total##') . "\n\n"
                    . "##backupalert.advice##\n\n"
                    . $line('View the backup coverage', '##backupalert.url##'));

            case 'evidence_pack_failed':
                // Textes repris du code (balises et conseil de NotificationTargetEvidencePackRun).
                $title = $head('##evidencepack.action##', '##evidencepack.perimeter##');

                return self::plain($title, $title . "\n\n"
                    . "##evidencepack.error##\n\n"
                    . $line('Responsible person', '##evidencepack.responsible##') . "\n"
                    . $line('Start of the period', '##evidencepack.period##') . "\n\n"
                    . "##evidencepack.advice##\n\n"
                    . $line('Open the evidence packs', '##evidencepack.url##'));

            case 'evidence_pack_ready':
                // Textes repris du code (balises et conseil de NotificationTargetEvidencePackRun).
                $title = $head('##evidencepack.action##', '##evidencepack.perimeter##');

                return self::plain($title, $title . "\n\n"
                    . "##evidencepack.advice##\n\n"
                    . $line('Responsible person', '##evidencepack.responsible##') . "\n"
                    . $line('Start of the period', '##evidencepack.period##') . "\n\n"
                    . $line('Open the evidence packs', '##evidencepack.url##'));

            case 'evidence_renewal_proposed':
                // Textes repris du code (balises et conseil de NotificationTargetEvidence).
                $title = $head('##evidence.action##', '##evidence.document##');

                return self::plain($title, $title . "\n\n"
                    . $line('Item', '##evidence.item##') . "\n"
                    . $line('New file', '##evidence.file##') . "\n"
                    . $line('Date of the file', '##evidence.filedate##') . "\n"
                    . $line('Valid until', '##evidence.validuntil##') . "\n"
                    . $line('Proposed validity date', '##evidence.proposeduntil##') . "\n\n"
                    . "##evidence.advice##\n\n"
                    . $line('View the item', '##evidence.url##'));

            case 'audit_report_delivered':
                // Textes repris du code (balises de NotificationTargetAudit).
                $title = $head('##auditreport.action##', '##auditreport.audit##');

                return self::plain($title, $title . "\n\n"
                    . $line('Delivery date', '##auditreport.date##') . "\n"
                    . $line('Recipient', '##auditreport.recipient##') . "\n\n"
                    . "##auditreport.advice##\n\n"
                    . $line('View the audit', '##auditreport.url##'));

            case 'license_expiring':
                // Textes repris du code (balises et conseil de NotificationTargetLicenseExpiryAlert).
                $title = $head('##licenseexpiry.action##', '##licenseexpiry.entity##');

                return self::plain($title, $title . "\n\n"
                    . "##licenseexpiry.licenses##\n\n"
                    . "##licenseexpiry.advice##\n\n"
                    . $line('View the software licenses', '##licenseexpiry.url##'));

            case 'context_review':
                $title = $head('##contextitem.action##', '##contextitem.name##');

                return self::simple($title, $title, [
                    $line('Kind', '##contextitem.kind##'),
                    $line('Decision', '##contextitem.decision##'),
                    $line('Review date', '##contextitem.reviewdate##'),
                ], [
                    $t('Check that the issue or the interested party is still accurate (expectations, decision, links '
                        . 'with risks and controls), then set the next review date.'),
                ], '##contextitem.url##', $t('View the context item'), $head);

            case 'contact_verification':
                $title = $head('##contextitem.action##', '##contextitem.name##');

                return self::simple($title, $title, [
                    $line('Category', '##contextitem.contactcategory##'),
                    $line('Last verification', '##contextitem.contactverified##'),
                ], [
                    $t('Call or write to the contact to check that the phone numbers, addresses and the person to '
                        . 'reach are still correct, then click "Record the verification" on the record.'),
                ], '##contextitem.url##', $t('View the official contact'), $head);

            case 'physicalsecurity_reassessment':
                $title = $head('##physicalsecurity.action##', '##physicalsecurity.site##');

                return self::simple($title, $title, [
                    $line('Site', '##physicalsecurity.site##'),
                    $line('Next assessment', '##physicalsecurity.nextdate##'),
                ], [
                    $t('Walk through the site again with the physical security checklist (controls A.7.1 to A.7.14): '
                        . 'create a new assessment of the site, which takes over its zones, then record the state of '
                        . 'each control.'),
                ], '##physicalsecurity.url##', $t('View the last assessment'), $head);

            case 'capa_overdue':
                $title = $head('##nc.action##', '##nc.title##');

                return self::simple($title, $title, [
                    $line('Audit', '##nc.audit##'),
                    $line('Severity', '##nc.severity##'),
                    $line('Due date', '##nc.duedate##'),
                ], [], '##nc.url##', $t('View the non-conformity'), $head);

            case 'security_watch':
                $title = $head('##supplierrisk.action##', '##supplierrisk.supplier##');

                // Texte seul : la liste des avis est déjà une liste de lignes.
                return [
                    'subject'      => $title,
                    'content_text' => $title . "\n\n##supplierrisk.notices##\n\n"
                        . $line('Supplier risk', '##supplierrisk.title##') . "\n"
                        . $line('View the supplier risk (Security watch tab)', '##supplierrisk.url##'),
                    'content_html' => '',
                ];

            case 'evidence_expiring':
                $title = $head('##evidence.action##', '##evidence.document##');

                return self::simple($title, $title, [
                    $line('Item', '##evidence.item##'),
                    $line('Valid until', '##evidence.validuntil##'),
                ], [
                    $t('Renew the document (new certificate, report or attestation), then update its validity '
                        . 'date. A renewal ticket will be opened if the evidence expires.'),
                ], '##evidence.url##', $t('View the item'), $head);

            case 'complianceevent_reminder':
                $title = $head('##complianceevent.action##', '##complianceevent.name##');

                return self::plain($title, $title . "\n\n"
                    . $line('Type', '##complianceevent.type##') . "\n"
                    . $line('Begin', '##complianceevent.begin##') . "\n"
                    . $line('Scope', '##complianceevent.scope##') . "\n\n"
                    . $t('Prepare the event: invitations, expected documents, access for the service provider. '
                        . 'Nothing is changed automatically.') . "\n\n"
                    . $line('View the event', '##complianceevent.url##'));

            case 'waiver_expiring':
                $title = $head('##waiver.action##', '##waiver.name##');

                return self::plain($title, $title . "\n\n"
                    . $line('End date', '##waiver.dateend##') . "\n\n"
                    . $t('Reassess the waiver: extend it with a new end date if the exception is still needed, or '
                        . 'close it once the situation has been regularised. A reassessment ticket will be opened on '
                        . 'the due date.') . "\n\n"
                    . $line('View the waiver', '##waiver.url##'));

            case 'controltest_reminder':
                $advice = $t('Run the test and record its result in the "Effectiveness tests" tab of the control. An '
                    . 'overdue test removes the "Verified" state of the control in the SoA.');
                $title = $head('##controltest.duestatus##', '##controltest.control##');
                $text = $title . "\n\n"
                    . $line('Next test', '##controltest.nextdate##') . "\n"
                    . $line('Last test', '##controltest.lastdate## (##controltest.lastresult##)') . "\n"
                    . $line('Test plan owner', '##controltest.tester##') . "\n"
                    . $line('Implementation status', '##controltest.status##') . "\n"
                    . "##IFcontroltest.withdrawn##\n##controltest.withdrawn##\n##ENDIFcontroltest.withdrawn##\n"
                    . $advice . "\n\n"
                    . $line('View the control', '##controltest.url##');

                return [
                    'subject'      => $title,
                    'content_text' => $text,
                    'content_html' => NotificationHtml::renderBranded(
                        '##controltest.brandcolor##',
                        $title,
                        '##controltest.action##',
                        self::rows($t, [
                            'Next test'             => '##controltest.nextdate##',
                            'Last test'             => '##controltest.lastdate##',
                            'Result'                => '##controltest.lastresult##',
                            'Test plan owner'       => '##controltest.tester##',
                            'Implementation status' => '##controltest.status##',
                        ]),
                        ['tag' => '##controltest.withdrawn##', 'if_tag' => 'controltest.withdrawn'],
                        [$advice],
                        ['url' => '##controltest.url##', 'text' => $t('View the control')]
                    ),
                ];

            case 'controlautotest_failed':
            case 'controlautotest_escalated':
            case 'controlautotest_recovered':
                // Conseil fourni par NotificationTargetControl (texte du code, traduit par langue).
                $advice = '##controlautotest.advice##';
                $title = $head('##controlautotest.action##', '##controlautotest.control##');
                $text = $title . "

"
                    . $line('Automated test', '##controlautotest.name##') . "
"
                    . $line('The test fails when', '##controlautotest.condition##') . "
"
                    . $line('Failing since', '##controlautotest.failingsince##') . "
"
                    . $line('Days of failure', '##controlautotest.failingdays##') . "
"
                    . $line('Test plan owner', '##controlautotest.tester##') . "

"
                    . $advice . "

"
                    . $line('View the control', '##controlautotest.url##');

                return [
                    'subject'      => $title,
                    'content_text' => $text,
                    'content_html' => NotificationHtml::renderBranded(
                        '##controlautotest.brandcolor##',
                        $title,
                        '##controlautotest.action##',
                        self::rows($t, [
                            'Automated test'      => '##controlautotest.name##',
                            'The test fails when' => '##controlautotest.condition##',
                            'Failing since'       => '##controlautotest.failingsince##',
                            'Days of failure'     => '##controlautotest.failingdays##',
                            'Test plan owner'     => '##controlautotest.tester##',
                        ]),
                        null,
                        [$advice],
                        ['url' => '##controlautotest.url##', 'text' => $t('View the control')]
                    ),
                ];

            case 'kri_alert':
            case 'kri_cleared':
                $advice = $key === 'kri_alert'
                    ? $t('Analyse the cause, decide on a treatment and, if needed, create the ticket proposed on the '
                        . 'indicator form.')
                    : $t('The indicator is back below its thresholds. Check whether the related ticket, if any, can '
                        . 'be closed.');
                $title = $head('##kri.action##', '##kri.name##');
                $text = $title . "\n\n"
                    . sprintf($t('Status: %1$s (before: %2$s)'), '##kri.status##', '##kri.previousstatus##') . "\n"
                    . sprintf($t('Last value: %1$s, recorded on %2$s'), '##kri.value##', '##kri.date##') . "\n"
                    . sprintf($t('Thresholds: orange %1$s, red %2$s'), '##kri.warning##', '##kri.critical##') . "\n"
                    . $line('Source', '##kri.source##') . "\n"
                    . $line('Entity', '##kri.entity##') . "\n"
                    . $line('Owner', '##kri.owner##') . "\n\n"
                    . $advice . "\n\n"
                    . $line('View the indicator', '##kri.url##');

                return [
                    'subject'      => $title,
                    'content_text' => $text,
                    'content_html' => NotificationHtml::renderBranded(
                        '##kri.brandcolor##',
                        $title,
                        '##kri.category##',
                        self::rows($t, [
                            'Status'           => '##kri.status##',
                            'Previous status'  => '##kri.previousstatus##',
                            'Last value'       => '##kri.value##',
                            'Recorded on'      => '##kri.date##',
                            'Orange threshold' => '##kri.warning##',
                            'Red threshold'    => '##kri.critical##',
                            'Source'           => '##kri.source##',
                            'Entity'           => '##kri.entity##',
                            'Owner'            => '##kri.owner##',
                        ]),
                        null,
                        [$advice],
                        ['url' => '##kri.url##', 'text' => $t('View the indicator')]
                    ),
                ];

            case 'bia_review':
            case 'recovery_test':
                $bia = $key === 'bia_review';
                $rows = self::rows($t, ($bia ? [
                    'To review on' => '##businessprocess.duedate##',
                    'Last BIA'     => '##businessprocess.biadate##',
                ] : [
                    'Test due on'   => '##businessprocess.duedate##',
                    'Last test'     => '##businessprocess.lasttest##',
                    'Measured time' => '##businessprocess.measured##',
                    'RTO'           => '##businessprocess.rto##',
                ]) + [
                    'Owner'       => '##businessprocess.owner##',
                    'Criticality' => '##businessprocess.criticity##',
                    'Entity'      => '##businessprocess.entity##',
                ]);
                $advice = $bia
                    ? $t('Review with the owner the impacts of an interruption over time, the MTPD, the RTO and the '
                        . 'RPO, then record the BIA in the "Business impact analysis (BIA)" tab of the process.')
                    : $t('Plan a test or a crisis exercise, then record the measured recovery time in the "Recovery '
                        . 'strategy" tab of the process.');
                $button = $t($bia ? 'View the BIA' : 'View the recovery strategy');
                $text = $head('##businessprocess.duestatus##', '##businessprocess.action##') . "\n"
                    . $line('Process', '##businessprocess.name##') . "\n\n";
                foreach ($rows as $row) {
                    $text .= $head($row['label'], $row['tag']) . "\n";
                }

                return [
                    'subject'      => $head(
                        '##businessprocess.duestatus##',
                        '##businessprocess.action## - ##businessprocess.name##'
                    ),
                    'content_text' => $text . "\n" . $advice . "\n\n" . $head($button, '##businessprocess.url##'),
                    'content_html' => NotificationHtml::renderBranded(
                        '##businessprocess.brandcolor##',
                        $head('##businessprocess.duestatus##', '##businessprocess.name##'),
                        '##businessprocess.action##',
                        $rows,
                        null,
                        [$advice],
                        ['url' => '##businessprocess.url##', 'text' => $button]
                    ),
                ];

            case 'training_renewal':
                $title = $head('##training.action##', '##training.title##');

                return self::simple($title, $title, [
                    $line('Format', '##training.format##'),
                    $line('Renewal (months)', '##training.renewalmonths##'),
                ], [], '##training.url##', $t('View the training'), $head);

            case 'training_cycle_reminder':
                $title = $head('##training.action##', '##training.title##');

                return self::simple($title, $title, [
                    $line('Due date', '##training.duedate##'),
                ], [], '##training.mytrainingsurl##', $t('My trainings'), $head);

            case 'training_enrolment':
                return self::trainingEnrolment($t, $line, $head);

            case 'accesswatch_changed':
            case 'accesswatch_disabled':
                return [
                    'subject'      => '##accesswatch.action##',
                    'content_text' => "##accesswatch.action##\n\n##accesswatch.changes##\n\n"
                        . $t('Nothing was changed automatically.') . ' ' . $line('Audit log', '##accesswatch.url##'),
                    'content_html' => NotificationHtml::render([
                        NotificationHtml::strong('##accesswatch.action##'),
                        NotificationHtml::lines(['##accesswatch.changes##', $t('Nothing was changed automatically.')]),
                        NotificationHtml::link('##accesswatch.url##', $t('Open the audit log')),
                    ]),
                ];

            case 'breach_exposures':
                $title = $head('##breachexposure.action##', '##breachexposure.count##');

                return [
                    'subject'      => $title,
                    'content_text' => $title . "\n\n" . $t('Work addresses found in known data breaches.') . ' '
                        . $line('Details in the register (restricted access)', '##breachexposure.url##'),
                    'content_html' => NotificationHtml::render([
                        NotificationHtml::strong($title),
                        NotificationHtml::lines([
                            $t('Work addresses found in known data breaches.'),
                            $t('Details in the register (restricted access).'),
                        ]),
                        NotificationHtml::link('##breachexposure.url##', $t('Open the register')),
                    ]),
                ];

            case 'breach_person':
                return self::breachPerson($line);

            case 'vulnerability_digest':
                $colors = ['#d63939', '#f76707', '#f59f00', '#1a1a2e', '#1a1a2e', '#1a1a2e'];
                $rows = [];
                foreach (
                    [
                        'Actively exploited (CISA KEV)' => '##vulndigest.exploited##',
                        'Probably exploited (EPSS)'     => '##vulndigest.likely##',
                        'Critical (CVSS 9 or more)'     => '##vulndigest.critical##',
                        'High (CVSS below 9)'           => '##vulndigest.high##',
                        'Exposed machines'              => '##vulndigest.machines##',
                        'New since the last report'     => '##vulndigest.new##',
                    ] as $label => $tag
                ) {
                    $rows[] = ['label' => $t($label), 'tag' => $tag, 'color' => $colors[count($rows)]];
                }
                $advice = $t('Handle the exploited vulnerabilities first: update the software or apply the vendor\'s '
                    . 'workaround. The full list, the affected machines and ticket creation are in GLPI.');
                $text = "##vulndigest.subject##\n\n";
                foreach ($rows as $row) {
                    $text .= $head($row['label'], $row['tag']) . "\n";
                }
                $text .= "##vulndigest.ransomware##\n\n##FOREACHvulnerabilities##"
                    . sprintf(
                        $t('- %1$s: %2$s (%3$s), %4$s, %5$s, %6$s machine(s) %7$s'),
                        '##vulnerability.cve##',
                        '##vulnerability.product##',
                        '##vulnerability.versions##',
                        '##vulnerability.category##',
                        '##vulnerability.signal##',
                        '##vulnerability.machines##',
                        '##vulnerability.isnew##'
                    )
                    . "\n##ENDFOREACHvulnerabilities####vulndigest.more##\n\n" . $advice . "\n\n"
                    . $line('View the asset vulnerabilities', '##vulndigest.url##');

                $html = NotificationHtml::renderVulnerabilityDigest(
                    $t('Asset vulnerability report'),
                    $rows,
                    ['CVE', $t('Software'), $t('Category'), $t('Machines')],
                    [$advice],
                    $t('View the asset vulnerabilities')
                );

                // Issue #601 : section des délais de correction, comme l'ajoute la mise à jour.
                return ['subject' => '##vulndigest.subject##'] + (self::withRemediation($text, $html) ?? [
                    'content_text' => $text,
                    'content_html' => $html,
                ]);

            case 'scanfolder_failure':
                // Textes repris du code (balises et conseil de NotificationTargetScanFolder).
                $title = $head('##scanfolder.action##', '##scanfolder.name##');

                return self::plain($title, $title . "\n\n"
                    . $line('Entity', '##scanfolder.entity##') . "\n\n"
                    . "##scanfolder.problems##\n\n"
                    . "##scanfolder.advice##\n\n"
                    . $line('View the automatic readings', '##scanfolder.url##'));

            case 'connector_failure':
            case 'connector_recovered':
                // Textes repris du code (balises et conseils de NotificationTargetConnectorAlert).
                $title = $head('##connector.action##', '##connector.name##');
                $details = $key === 'connector_failure'
                    ? "##connector.reasons##\n\n"
                        . $line('Failure noticed on', '##connector.failure##') . "\n"
                        . $line('Last successful reading', '##connector.success##')
                    : $line('Failure noticed on', '##connector.failure##') . "\n"
                        . $line('Reading restored on', '##connector.recovery##');

                return self::plain($title, $title . "\n\n"
                    . $line('Entity', '##connector.entity##') . "\n\n"
                    . $details . "\n\n"
                    . "##connector.advice##\n\n"
                    . $line('Open the page of the connector', '##connector.url##'));

            case 'policy_review':
                $title = $head('##policy.action##', '##policy.title##');

                return self::simple($title, $title, [
                    $line('Version', '##policy.version##'),
                    $line('Status', '##policy.status##'),
                    $line('Next review', '##policy.reviewdate##'),
                ], [], '##policy.url##', $t('View the policy'), $head);

            case 'treatmentaction_overdue':
                $title = $head('##treatmentaction.action##', '##treatmentaction.risktitle##');

                return self::simple($title, $title, [
                    $line('Action', '##treatmentaction.description##'),
                    $line('Due date', '##treatmentaction.duedate##'),
                ], [], '##treatmentaction.url##', $t('View the risk'), $head);

            case 'soa_approval':
                $ask = sprintf(
                    $t('%1$s asks you to approve version %2$s of the Statement of Applicability (%3$s).'),
                    '##soa.requester##',
                    '##soa.version##',
                    '##soa.date##'
                );
                $link = $t('Read the frozen version and answer');

                return [
                    'subject'      => $head('##soa.action##', sprintf($t('version %s'), '##soa.version##')),
                    'content_text' => $ask . "\n\n##soa.comment##\n\n" . $head($link, '##soa.url##'),
                    'content_html' => NotificationHtml::render([
                        NotificationHtml::lines([$ask]),
                        NotificationHtml::lines(['##soa.comment##']),
                        NotificationHtml::link('##soa.url##', $link),
                    ]),
                ];

            case 'policy_approval_request':
                $ask = sprintf(
                    $t('%1$s asks you to approve version %2$s of the security policy "%3$s" (%4$s).'),
                    '##policyapproval.requester##',
                    '##policyapproval.version##',
                    '##policyapproval.title##',
                    '##policyapproval.date##'
                );
                $link = $t('Read the frozen version and answer');

                return [
                    'subject'      => $head(
                        '##policyapproval.action##',
                        '##policyapproval.title## ##policyapproval.version##'
                    ),
                    'content_text' => $ask . "\n\n##policyapproval.comment##\n\n"
                        . $head($link, '##policyapproval.url##'),
                    'content_html' => NotificationHtml::render([
                        NotificationHtml::lines([$ask]),
                        NotificationHtml::lines(['##policyapproval.comment##']),
                        NotificationHtml::link('##policyapproval.url##', $link),
                    ]),
                ];

            case 'datasubjectrequest_new':
            case 'datasubjectrequest_deadline':
                $title = $head('##datasubjectrequest.action##', '##datasubjectrequest.id##');

                return self::simple($title, $title, [
                    $line('Right exercised', '##datasubjectrequest.type##'),
                    $line('Date of receipt', '##datasubjectrequest.received##'),
                    $line('Deadline', '##datasubjectrequest.deadline##'),
                    $line('State of the deadline', '##datasubjectrequest.state##'),
                ], [], '##datasubjectrequest.url##', $t('Open the record in GLPI'), $head);

            case 'databreach_new':
            case 'databreach_deadline':
                $title = $head('##databreach.action##', '##databreach.id##');

                return self::simple($title, $title, [
                    $line('Became known on', '##databreach.known##'),
                    $line('Deadline', '##databreach.deadline##'),
                    $line('State of the deadline', '##databreach.state##'),
                ], [], '##databreach.url##', $t('Open the record in GLPI'), $head);

            case 'continuityplan_approval_request':
                $title = $head('##continuityplan.action##', '##continuityplan.name## ##continuityplan.version##');

                return self::simple($title, $title, [
                    $line('Requester', '##continuityplan.requester##'),
                    $line('Request date', '##continuityplan.date##'),
                    $line('Comment', '##continuityplan.comment##'),
                ], [], '##continuityplan.approvalurl##', $t('Read the frozen version and answer'), $head);

            case 'continuityplan_approval_decision':
                $title = $head('##continuityplan.name## ##continuityplan.version##', '##continuityplan.decision##');

                return self::simple($head('##continuityplan.action##', $title), $title, [
                    $line('Decision', '##continuityplan.decision##'),
                    $line('Comments of the approvers', '##continuityplan.comments##'),
                ], [], '##continuityplan.url##', $t('Open the continuity plan'), $head);

            case 'continuityplan_review':
                $title = $head('##continuityplan.action##', '##continuityplan.name##');

                return self::simple($title, $title, [
                    $line('Review date', '##continuityplan.reviewdate##'),
                    $line('Deadline', '##continuityplan.reviewstate##'),
                    $line('Owner of the plan', '##continuityplan.owner##'),
                ], [
                    '##continuityplan.advice##',
                ], '##continuityplan.url##', $t('Open the continuity plan'), $head);

            case 'policy_approval_decision':
                $title = $head('##policyapproval.title## ##policyapproval.version##', '##policyapproval.decision##');

                return self::simple($head('##policyapproval.action##', $title), $title, [
                    $line('Decision', '##policyapproval.decision##'),
                    $line('Comments of the approvers', '##policyapproval.comments##'),
                ], [
                    $t('If the version is rejected, the policy stays in draft: take the comments into account, '
                        . 'then submit it again.'),
                ], '##policyapproval.policyurl##', $t('View the policy'), $head);

            case 'accessreview_request':
            case 'accessreview_reminder':
                if ($key === 'accessreview_request') {
                    $subject = $line('Access review to complete', '##accessreview.name##');
                    $text = sprintf(
                        $t('%1$s asks you to review the access rights of your team\'s accounts before %2$s '
                            . '(campaign "%3$s").'),
                        '##accessreview.owner##',
                        '##accessreview.duedate##',
                        '##accessreview.name##'
                    );
                    $link = $t('Complete my access review');
                } else {
                    $subject = sprintf($t('Reminder: access review %s'), '##accessreview.name##');
                    $text = sprintf(
                        $t('The %1$s deadline has passed and accounts of your team are still waiting for your decision '
                            . '(campaign "%2$s").'),
                        '##accessreview.duedate##',
                        '##accessreview.name##'
                    );
                    $link = $t('Finish my access review');
                }

                return [
                    'subject'      => $subject,
                    'content_text' => $text . "\n\n" . $head($link, '##accessreview.url##'),
                    'content_html' => NotificationHtml::render([
                        NotificationHtml::lines([$text]),
                        NotificationHtml::link('##accessreview.url##', $link),
                    ]),
                ];

            case 'policy_acknowledgement':
            case 'policy_acknowledgement_reminder':
                if ($key === 'policy_acknowledgement') {
                    $subject = $line('Security policy to acknowledge', '##policy.title##');
                    $text = sprintf(
                        $t('Please read version %1$s of the security policy "%2$s" and confirm that you have read it '
                            . 'before %3$s.'),
                        '##policy.version##',
                        '##policy.title##',
                        '##policy.duedate##'
                    );
                } else {
                    $subject = sprintf($t('Reminder: security policy %s to acknowledge'), '##policy.title##');
                    $text = sprintf(
                        $t('The %1$s deadline has passed and you have not yet confirmed that you have read version '
                            . '%2$s of the security policy "%3$s".'),
                        '##policy.duedate##',
                        '##policy.version##',
                        '##policy.title##'
                    );
                }
                $link = $t('Read and confirm');

                return [
                    'subject'      => $subject,
                    'content_text' => $text . "\n\n" . $head($link, '##policy.acknowledgeurl##'),
                    'content_html' => NotificationHtml::render([
                        NotificationHtml::lines([$text]),
                        NotificationHtml::link('##policy.acknowledgeurl##', $link),
                    ]),
                ];

            case 'evidence_request_new':
            case 'evidence_request_reminder':
            case 'evidence_request_to_complete':
                $title = $head('##evidencerequest.action##', '##evidencerequest.reference##');
                $subject = $key === 'evidence_request_reminder'
                    ? sprintf($t('Reminder: audit evidence %s to provide'), '##evidencerequest.reference##')
                    : $title;
                $advice = [match ($key) {
                    'evidence_request_new' => $t('Add the requested documents on the "My evidence requests" page, '
                        . 'then submit them to the audit. Nobody outside the audit team sees them before you submit.'),
                    'evidence_request_reminder' => $t('This evidence is still expected. Add the documents and '
                        . 'submit them to the audit; nothing else happens if it is late.'),
                    default => sprintf(
                        $t('The audit asks you to complete this evidence: %s'),
                        '##evidencerequest.reviewcomment##'
                    ),
                }];

                return self::simple($subject, $title, [
                    $line('Audit', '##evidencerequest.audit##'),
                    $line('Control', '##evidencerequest.control##'),
                    $line('Description', '##evidencerequest.description##'),
                    $line('Due date', '##evidencerequest.duedate##'),
                ], $advice, '##evidencerequest.mineurl##', $t('Open my evidence requests'), $head);

            case 'personnel_compliance_gap':
                $title = $head('##personnelcompliance.action##', '##personnelcompliance.user##');

                return self::simple($title, $title, [
                    $line('Gaps', '##personnelcompliance.gaps##'),
                ], [
                    $t('These points of the security compliance record of a member of your team are past their '
                        . 'deadline. Nothing has been changed automatically: check them with the person and the CISO.'),
                ], '##personnelcompliance.url##', $t('View the security compliance record'), $head);

            case 'evidence_request_submitted':
                $title = $head('##evidencerequest.action##', '##evidencerequest.reference##');

                return self::simple($title, $title, [
                    $line('Audit', '##evidencerequest.audit##'),
                    $line('Control', '##evidencerequest.control##'),
                    $line('Submitted by', '##evidencerequest.assignee##'),
                    $line('Comment', '##evidencerequest.comment##'),
                ], [
                    $t('Review the documents in the "Evidence requests" tab of the audit, then accept them or ask '
                        . 'for them to be completed.'),
                ], '##evidencerequest.auditurl##', $t('Review the evidence'), $head);

            case 'reported_risk_decided':
                $title = $head('##reportedrisk.action##', '##reportedrisk.name##');

                return self::plain($title, $title . "\n\n"
                    . $line('Decision', '##reportedrisk.status##') . "\n"
                    . $line('Answer from the person in charge of risks', '##reportedrisk.comment##') . "\n\n"
                    . $t('Thank you for your report: every report helps protect the organisation.') . "\n\n"
                    . $line('My risk reports', '##reportedrisk.mineurl##'));

            case 'reported_risk_new':
                return self::reportedRiskNew($line, $head, $t);

            case 'whistleblow_received':
            case 'whistleblow_message':
                $title = $head('##whistleblow.action##', '##whistleblow.id##');

                return self::plain($title, $title . "\n\n"
                    . $line('Acknowledgement of receipt due by', '##whistleblow.ackdue##') . "\n\n"
                    . "##whistleblow.notice##\n\n"
                    . $line('URL', '##whistleblow.url##'));

            case 'risk_target_not_reached':
                $title = $head('##risk.action##', '##risk.title##');

                return self::simple($title, $title, [
                    $line('Target risk level', '##risk.targetlevel##'),
                    $line('Residual risk level', '##risk.residuallevel##'),
                    $line('Actions completed', '##risk.actionsdone##'),
                    $line('Effectiveness of the treatment', '##risk.effectiveness##'),
                ], ['##risk.effectivenesshelp##'], '##risk.url##', $t('View the risk'), $head);

            case 'risk_rating_request':
                $title = $head('##risk.action##', '##risk.title##');

                return self::simple($title, $title, [
                    $line('Requested by', '##risk.ratingrequester##'),
                    $line('Requested rating change', '##risk.ratingchange##'),
                    $line('Reason for the change', '##risk.ratingcomment##'),
                    $line('Validation step', '##risk.ratingstep##'),
                ], [
                    $t('A change to the probability or the impact of this risk (initial or residual) is applied only '
                        . 'once each validation step has approved it. Until then, the current rating stays in force.'),
                ], '##risk.ratingurl##', $t('See the request'), $head);

            case 'risk_rating_decision':
                $title = $head('##risk.action##', '##risk.title##');

                return self::simple($title, $title, [
                    $line('Decision', '##risk.ratingdecision##'),
                    $line('Requested rating change', '##risk.ratingchange##'),
                    $line('Decisions of the validators', '##risk.ratingdecisions##'),
                ], [], '##risk.ratingurl##', $t('View the risk'), $head);

            case 'personal_digest':
                return self::plain('##personaldigest.subject##', "##personaldigest.title##\n\n"
                    . "##personaldigest.headline##\n\n"
                    . "##FOREACHdigestitems##- ##digestitem.due## ##digestitem.late##\n"
                    . $head('##digestitem.type##', '##digestitem.name##') . " ##digestitem.detail##\n"
                    . "##digestitem.url##\n\n##ENDFOREACHdigestitems##"
                    . "##personaldigest.more##\n\n"
                    . "##personaldigest.explanation##\n\n##personaldigest.howtochange##\n"
                    . $line('My GRC space', '##personaldigest.url##'));

            case 'service_status_changed':
                $title = $head('##servicestatus.service##', '##servicestatus.status##');

                return self::plain($title, $title . "\n\n"
                    . $line('State', '##servicestatus.status##') . "\n"
                    . $line('Previous state', '##servicestatus.statusbefore##') . "\n"
                    . '##IFservicestatus.message##' . $line('Message to the users', '##servicestatus.message##')
                    . "\n##ENDIFservicestatus.message##"
                    . $line('Since', '##servicestatus.date##') . "\n\n"
                    . "##servicestatus.unsubscribe##\n\n"
                    . $line('My service subscriptions', '##servicestatus.url##'));

            case 'crisis_alert':
                // L'annonce d'un exercice est portée par l'objet et par le message eux-mêmes.
                return self::plain('##crisisalert.subject##', "##crisisalert.subject##\n\n"
                    . "##crisisalert.message##\n\n"
                    . $line('Alert launched by', '##crisisalert.author##') . "\n"
                    . $line('Launched on', '##crisisalert.date##') . "\n\n"
                    . "##crisisalert.howto##\n\n"
                    . $line('Answer the alert', '##crisisalert.url##'));
        }

        throw new \InvalidArgumentException('Unknown notification template: ' . $key);
    }

    /**
     * Même contenu, à la mise en forme près : l'objet et le texte sont comparés aux espaces près, le
     * HTML par son texte seul (balises retirées), car le rendu HTML a pu changer entre deux versions.
     *
     * @param array<string, mixed> $row ligne de glpi_notificationtemplatetranslations
     * @param array{subject: string, content_text: string, content_html: string} $expected
     */
    /**
     * Issue #601 : ajoute la balise ##vulndigest.remediation## (délais de correction) au rapport des
     * vulnérabilités, juste après celle des rançongiciels. Null si rien n'est à changer : balise
     * déjà présente, ou texte sans la balise des rançongiciels (modèle réécrit par l'administrateur).
     *
     * @return array{content_text: string, content_html: string}|null
     */
    public static function withRemediation(string $text, string $html): ?array
    {
        $tag = '##vulndigest.remediation##';
        $changed = false;
        if (!str_contains($text, $tag) && str_contains($text, '##vulndigest.ransomware##')) {
            $text = self::insertAfter($text, '##vulndigest.ransomware##', "\n" . $tag);
            $changed = true;
        }
        if (!str_contains($html, $tag) && str_contains($html, '##ENDIFvulndigest.ransomware##')) {
            $html = self::insertAfter(
                $html,
                '##ENDIFvulndigest.ransomware##',
                NotificationHtml::renderDigestRemediation()
            );
            $changed = true;
        }

        return $changed ? ['content_text' => $text, 'content_html' => $html] : null;
    }

    private static function insertAfter(string $haystack, string $needle, string $insert): string
    {
        $position = strpos($haystack, $needle);

        return $position === false
            ? $haystack
            : substr_replace($haystack, $needle . $insert, $position, strlen($needle));
    }

    public static function sameContent(array $row, array $expected): bool
    {
        return self::normalize((string) ($row['subject'] ?? '')) === self::normalize($expected['subject'])
            && self::normalize((string) ($row['content_text'] ?? '')) === self::normalize($expected['content_text'])
            && self::htmlText((string) ($row['content_html'] ?? '')) === self::htmlText($expected['content_html']);
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)));
    }

    private static function htmlText(string $html): string
    {
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Contenu enregistré échappé une seconde fois par certaines versions de GLPI.
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::normalize(strip_tags((string) preg_replace('/<(br|\/p|\/tr|\/td|\/th)[^>]*>/i', ' ', $text)));
    }

    /**
     * @param callable(string): string $t
     * @param array<string, string> $labels msgid => balise
     * @return list<array{label: string, tag: string}>
     */
    private static function rows(callable $t, array $labels): array
    {
        $rows = [];
        foreach ($labels as $label => $tag) {
            $rows[] = ['label' => $t($label), 'tag' => $tag];
        }

        return $rows;
    }

    /**
     * Modèle simple : titre en gras, lignes de détail, paragraphe de conseil éventuel, lien.
     *
     * @param list<string> $lines
     * @param list<string> $advice
     * @param \Closure(string, string): string $head « gauche : droite » dans la langue du modèle
     * @return array{subject: string, content_text: string, content_html: string}
     */
    private static function simple(
        string $subject,
        string $title,
        array $lines,
        array $advice,
        string $url,
        string $linkText,
        \Closure $head
    ): array {
        $text = $title . "\n\n" . implode("\n", $lines) . "\n\n";
        foreach ($advice as $paragraph) {
            $text .= $paragraph . "\n\n";
        }
        $blocks = [NotificationHtml::strong($title), NotificationHtml::lines($lines)];
        if ($advice !== []) {
            $blocks[] = NotificationHtml::lines($advice);
        }
        $blocks[] = NotificationHtml::link($url, $linkText);

        return [
            'subject'      => $subject,
            'content_text' => $text . $head($linkText, $url),
            'content_html' => NotificationHtml::render($blocks),
        ];
    }

    /**
     * Issue #1956 : une ligne sans valeur (date, lieu, lien, quiz) n'apparaît pas dans le message.
     *
     * @param callable(string): string $t
     * @return array{subject: string, content_text: string, content_html: string}
     */
    private static function trainingEnrolment(callable $t, \Closure $line, \Closure $head): array
    {
        $title = $head('##training.action##', '##training.title##');
        $details = [
            'training.description' => '##training.description##',
            'training.format'      => $line('Format', '##training.format##'),
            'training.date'        => $line('Training date', '##training.date##'),
            'training.duedate'     => $line('Due date', '##training.duedate##'),
            'training.location'    => $line('Location or link', '##training.location##'),
        ];
        $links = [
            'training.accessurl' => $t('Open the training'),
            'training.quizurl'   => $t('Online quiz'),
        ];

        $text = $title . "\n\n";
        $blocks = [NotificationHtml::strong($title)];
        foreach ($details as $tag => $detail) {
            $text .= "##IF{$tag}##{$detail}\n##ENDIF{$tag}##";
            $blocks[] = NotificationHtml::when($tag, NotificationHtml::lines([$detail]));
        }
        $text .= "\n";
        foreach ($links as $tag => $label) {
            $text .= "##IF{$tag}##" . $head($label, "##{$tag}##") . "\n##ENDIF{$tag}##";
            $blocks[] = NotificationHtml::when($tag, NotificationHtml::link("##{$tag}##", $label));
        }
        $blocks[] = NotificationHtml::link('##training.mytrainingsurl##', $t('My trainings'));

        return [
            'subject'      => $title,
            'content_text' => $text . $line('My trainings', '##training.mytrainingsurl##'),
            'content_html' => NotificationHtml::render($blocks),
        ];
    }

    /**
     * Issue #1960 : message à la personne concernée. Objet, introduction et consignes sont des balises,
     * remplies à l'envoi dans la langue du destinataire et selon que des mots de passe sont exposés ou non
     * (NotificationTargetBreachExposure) ; l'administrateur peut les remplacer par ses propres textes.
     *
     * @return array{subject: string, content_text: string, content_html: string}
     */
    private static function breachPerson(\Closure $line): array
    {
        // Le fournisseur ne donne pas toujours le site, la date ou les données : ligne retirée si vide.
        $text = "##exposure.breach##\n";
        $blocks = [NotificationHtml::strong('##exposure.breach##')];
        foreach (['site' => 'Breached site', 'date' => 'Breach date', 'data' => 'Exposed data'] as $key => $label) {
            $detail = $line($label, "##exposure.{$key}##");
            $text .= "##IFexposure.{$key}##{$detail}\n##ENDIFexposure.{$key}##";
            $blocks[] = NotificationHtml::when("exposure.{$key}", NotificationHtml::lines([$detail]));
        }

        return [
            'subject'      => '##breachexposure.subject##',
            'content_text' => "##breachexposure.intro##\n\n##FOREACHexposures##{$text}\n##ENDFOREACHexposures##"
                . '##breachexposure.advice##',
            'content_html' => NotificationHtml::render([
                NotificationHtml::lines(['##breachexposure.intro##']),
                ...NotificationHtml::between('##FOREACHexposures##', '##ENDFOREACHexposures##', $blocks),
                NotificationHtml::lines(['##breachexposure.advice##']),
            ]),
        ];
    }

    /**
     * Issue #1958 : les lignes vides (détails retirés des registres sensibles, voir
     * SensitiveNotification) n'apparaissent pas dans le message.
     *
     * @param callable(string): string $t
     * @return array{subject: string, content_text: string, content_html: string}
     */
    private static function reportedRiskNew(\Closure $line, \Closure $head, callable $t): array
    {
        $title = $head('##reportedrisk.action##', '##reportedrisk.name##');
        $details = [
            'reportedrisk.date'        => $line('Date', '##reportedrisk.date##'),
            'reportedrisk.entity'      => $line('Entity', '##reportedrisk.entity##'),
            'reportedrisk.author'      => $line('Reported by', '##reportedrisk.author##'),
            'reportedrisk.severity'    => $line('Seriousness as felt by the author', '##reportedrisk.severity##'),
            'reportedrisk.description' => $line('Description', '##reportedrisk.description##'),
        ];
        $text = $title . "\n\n";
        $blocks = [NotificationHtml::strong($title)];
        foreach ($details as $tag => $detail) {
            $text .= "##IF{$tag}##{$detail}\n##ENDIF{$tag}##";
            $blocks[] = NotificationHtml::when($tag, NotificationHtml::lines([$detail]));
        }
        $blocks[] = NotificationHtml::lines(['##reportedrisk.help##']);
        $blocks[] = NotificationHtml::link('##reportedrisk.queueurl##', $t('Reports to sort'));

        return [
            'subject'      => $title,
            'content_text' => $text . "\n##reportedrisk.help##\n\n"
                . $line('Reports to sort', '##reportedrisk.queueurl##'),
            'content_html' => NotificationHtml::render($blocks),
        ];
    }

    /**
     * Modèle au texte seul, HTML dérivé du texte (aucun gabarit HTML écrit en PHP).
     *
     * @return array{subject: string, content_text: string, content_html: string}
     */
    private static function plain(string $subject, string $text): array
    {
        return ['subject' => $subject, 'content_text' => $text, 'content_html' => nl2br(htmlescape($text))];
    }
}
