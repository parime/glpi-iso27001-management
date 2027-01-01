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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceProvider;
use GlpiPlugin\Grcmanager\Services\Workspace\MySpaceRules;
use Html;
use Session;

/**
 * Issue #539 : « Mon espace GRC » (front/myspace.php). Une seule page, en lecture seule, avec tout
 * ce qui attend l'utilisateur connecté, trié par échéance ; chaque ligne mène à l'élément. Entrée
 * de menu propre (et non sous-page d'une rubrique) : la barre latérale de GLPI n'affiche que le
 * premier niveau, et c'est là que le nombre d'éléments en attente doit se voir.
 */
class MySpace extends CommonGLPI
{
    /** Nombre d'éléments en attente gardé en session pour le menu, et sa durée de validité. */
    private const SESSION_KEY = 'plugin_grcmanager_myspace_count';
    private const CACHE_SECONDS = 300;

    public static function getTypeName($nb = 0)
    {
        return __('My GRC space', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-user-check';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/myspace.php';
    }

    /**
     * Toute session : la page ne montre que ce qui est confié à l'utilisateur, source par source
     * selon ses droits (MySpaceProvider).
     */
    public static function canView(): bool
    {
        return Session::getLoginUserID() !== false;
    }

    /**
     * Dans le menu pour qui a un droit de lecture sur le plugin, ou a déjà quelque chose à faire
     * (un responsable de revue des accès ou un approbateur de la SoA n'a souvent aucun droit).
     */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }
        $hasRight = (bool) Session::haveRight('plugin_grcmanager', READ)
            || (bool) Session::haveRight('plugin_grcmanager_sensitive', READ)
            // Issue #1481 : le registre des risques et les risques fournisseurs ont leur propre droit.
            || (bool) Session::haveRight(SectionRights::RISK, READ)
            || (bool) Session::haveRight(SectionRights::SUPPLIER, READ)
            || (bool) Session::haveRight(SectionRights::AUDIT, READ)
            || (bool) Session::haveRight(SectionRights::IMPROVEMENT, READ)
            || (bool) Session::haveRight(SectionRights::POLICY, READ)
            || SectionRights::can(SectionRights::CONTROL)
            || SectionRights::can(SectionRights::REGULATION)
            || SectionRights::can(SectionRights::ACCESS)
            || SectionRights::can(SectionRights::ASSET)
            || SectionRights::can(SectionRights::ORGANISATION)
            || SectionRights::can(SectionRights::PILOTAGE);
        if (!$hasRight && self::pendingCount() === 0) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * Libellé du menu avec le nombre d'éléments en attente, recalculé au plus toutes les
     * CACHE_SECONDS secondes (le menu est affiché sur chaque page).
     */
    public static function menuTitle(): string
    {
        $count = self::pendingCount();

        return $count > 0 ? sprintf(__('%1$s (%2$s)'), self::getTypeName(), $count) : self::getTypeName();
    }

    public static function pendingCount(): int
    {
        $usersId = (int) Session::getLoginUserID();
        if ($usersId <= 0) {
            return 0;
        }
        $cached = $_SESSION[self::SESSION_KEY] ?? null;
        if (
            is_array($cached) && ($cached['users_id'] ?? 0) === $usersId
            && ($cached['time'] ?? 0) > time() - self::CACHE_SECONDS
        ) {
            return (int) $cached['count'];
        }

        return self::remember($usersId, count(MySpaceProvider::items($usersId, date('Y-m-d'))));
    }

    /** Issue #1414 : compteur du menu à recalculer (une tâche vient d'être faite). */
    public static function forgetCount(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
    }

    private static function remember(int $usersId, int $count): int
    {
        $_SESSION[self::SESSION_KEY] = ['users_id' => $usersId, 'count' => $count, 'time' => time()];

        return $count;
    }

    /**
     * Libellé et icône de chaque sorte d'élément.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function getSources(): array
    {
        return [
            'risk_review'          => [__('Risk to review', 'grcmanager'), 'ti-alert-triangle'],
            'treatment_action'     => [__('Treatment action', 'grcmanager'), 'ti-checklist'],
            'control_test'         => [__('Control effectiveness test', 'grcmanager'), 'ti-test-pipe'],
            'evidence'             => [__('Evidence to renew', 'grcmanager'), 'ti-file-certificate'],
            'nonconformity'        => [__('Nonconformity', 'grcmanager'), 'ti-alert-octagon'],
            // Issue #2060 : action confiée, vérification d'efficacité à faire.
            'nonconformity_action' => [__('Action on a nonconformity', 'grcmanager'), 'ti-list-check'],
            'effectiveness_review' => [
                __('Effectiveness of the actions to check', 'grcmanager'), 'ti-rosette-discount-check',
            ],
            'periodic_review'      => [__('Periodic review', 'grcmanager'), 'ti-repeat'],
            'access_review'        => [__('Access review', 'grcmanager'), 'ti-user-search'],
            'policy_review'        => [__('Policy to review', 'grcmanager'), 'ti-file-text'],
            'policy_acknowledgement' => [__('Policy to read', 'grcmanager'), 'ti-file-check'],
            'training'             => [__('Training to attend', 'grcmanager'), 'ti-school'],
            'training_renewal'     => [__('Training to renew', 'grcmanager'), 'ti-school'],
            'supplier_review'      => [__('Supplier risk to review', 'grcmanager'), 'ti-truck'],
            'obligation_review'    => [__('Obligation to review', 'grcmanager'), 'ti-scale'],
            // Issue #1869 : veille réglementaire, évolutions à qualifier et actions qui en découlent.
            'regulatory_qualification' => [__('Regulatory change to qualify', 'grcmanager'), 'ti-news'],
            'regulatory_action'    => [RegulatoryChangeTask::getTypeName(1), 'ti-list-check'],
            // Issue #1890 : obligation AI Act d'un système d'IA à haut risque, confiée à la personne.
            'ai_act_obligation'    => [__('AI Act obligation', 'grcmanager'), 'ti-robot'],
            'soa_approval'         => [__('SoA approval', 'grcmanager'), 'ti-signature'],
            'policy_approval'      => [__('Policy to approve', 'grcmanager'), 'ti-signature'],
            // Issue #2026 : version d'un plan de continuité ou de reprise à approuver.
            'continuity_approval'  => [__('Continuity plan to approve', 'grcmanager'), 'ti-signature'],
            // Issue #1958 : risque signalé par un collaborateur, pour qui peut le trier.
            'reported_risk'        => [__('Reported risk to triage', 'grcmanager'), 'ti-message-report'],
            // Issue #885 : modifications de cotation de risque à valider.
            'rating_approval'      => [__('Risk rating change to validate', 'grcmanager'), 'ti-scale'],
            // Issue #1868 : jalon de sécurité d'un projet prêt à être visé.
            'project_signoff'      => [__('Security gate of a project to sign off', 'grcmanager'), 'ti-shield-lock'],
            // Issue #1898 : analyse d'intérêt légitime à faire, à refaire, ou avis du DPO attendu.
            'legitimate_interest'  => [
                __('Legitimate interest assessment to complete', 'grcmanager'), 'ti-scale-outline',
            ],
            // Issue #1903 : analyses de risque ciblées de PCI DSS, revue annuelle et approbation.
            'pci_tra_review'       => [__('Targeted risk analysis to review', 'grcmanager'), 'ti-credit-card'],
            'pci_tra_approval'     => [__('Targeted risk analysis to approve', 'grcmanager'), 'ti-signature'],
            // Issue #1886 : attestation annuelle à envoyer à Swift.
            'swift_attestation'    => [__('Swift attestation to send', 'grcmanager'), 'ti-building-bank'],
            // Issue #1900 : plan de capacité d'un service confié à la personne.
            'capacity_review'      => [__('Capacity plan of a service to review', 'grcmanager'), 'ti-gauge'],
            // Issue #1901 : rapport à produire, revue à tenir avec un client.
            'service_report'       => [__('Service report to produce', 'grcmanager'), 'ti-report-analytics'],
            'service_review'       => [__('Service review to hold', 'grcmanager'), 'ti-users-group'],
            'data_subject_request' => [__('Data subject request', 'grcmanager'), 'ti-user-shield'],
            // Issue #2026 : violation à notifier ou non, avis du DPO attendu sur une analyse d'impact.
            'data_breach'          => [__('Data breach to decide on', 'grcmanager'), 'ti-file-alert'],
            'dpo_opinion'          => [__('DPO opinion to give', 'grcmanager'), 'ti-user-shield'],
            'audit'                => [__('Audit', 'grcmanager'), 'ti-clipboard-check'],
            'evidence_request'     => [__('Audit evidence to provide', 'grcmanager'), 'ti-file-upload'],
            'evidence_review'      => [__('Audit evidence to review', 'grcmanager'), 'ti-file-search'],
            // Issue #1905 : feuilles de travail d'un audit préparées par un autre auditeur.
            'worksheet_review'     => [__('Audit worksheets to review', 'grcmanager'), 'ti-eye-check'],
            'audit_access'         => [__('Audit to consult as auditor', 'grcmanager'), 'ti-eye-check'],
            'objective'            => [__('Security objective', 'grcmanager'), 'ti-target'],
            'event'                => [__('Compliance event', 'grcmanager'), 'ti-calendar-event'],
            // Issue #600 : échéances de notification des incidents de sécurité confiés à la personne.
            'regulatory_notification' => [__('Regulatory notification to make', 'grcmanager'), 'ti-building-bank'],
            // Issue #1897 : alerte de crise qui attend une réponse.
            'crisis_alert'         => [__('Crisis alert to answer', 'grcmanager'), 'ti-urgent'],
            // Issue #1414 : responsabilités de la matrice à lire et confirmer.
            'responsibility_acknowledgement' => [
                __('Responsibilities to acknowledge', 'grcmanager'), 'ti-users-group',
            ],
            // Issue #1415 : version de la matrice à approuver, revue annuelle de la matrice.
            'responsibility_approval' => [__('Responsibility matrix to approve', 'grcmanager'), 'ti-signature'],
            'responsibility_review'   => [__('Responsibility matrix to review', 'grcmanager'), 'ti-calendar-due'],
            // Issue #1866 : communication du plan à réaliser par la personne (exigence 7.4).
            'isms_communication'      => [__('Communication to make', 'grcmanager'), 'ti-speakerphone'],
            // Issue #1863 : version du périmètre du SMSI à approuver, revue du périmètre.
            'isms_scope_approval' => [__('ISMS scope to approve', 'grcmanager'), 'ti-signature'],
            'isms_scope_review'   => [__('ISMS scope to review', 'grcmanager'), 'ti-calendar-due'],
        ];
    }

    /**
     * Contenu de la page : synthèse puis liste triée par échéance.
     */
    public static function show(): void
    {
        $usersId = (int) Session::getLoginUserID();
        $items = MySpaceProvider::items($usersId, date('Y-m-d'));
        self::remember($usersId, count($items));
        $sources = self::getSources();
        $rows = [];
        foreach ($items as $item) {
            $rows[] = ['name' => $item['name'] !== '' ? $item['name'] : '#' . $item['id']] + $item + [
                'label'    => $sources[$item['source']][0] ?? $item['source'],
                'icon'     => $sources[$item['source']][1] ?? 'ti-point',
                'due_text' => $item['due'] !== null ? (string) Html::convDate($item['due']) : '',
            ];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/my_space.html.twig', [
            'rows'         => $rows,
            'summary'      => MySpaceRules::summary($items),
            'horizon_days' => MySpaceRules::HORIZON_DAYS,
            // Issue #872 : signaler un risque (issue #1511 : avec le droit de signalement seulement).
            'report_url'   => ReportedRisk::canReportRisk() ? ReportedRisk::getMineURL() : '',
            // Issue #1783 : « Mes politiques », bibliothèque des politiques reçues (toute session).
            'library_url'  => PolicyLibrary::getSearchURL(),
            // Issue #618 : absences en cours où la personne décide pour le compte d'un titulaire.
            'delegations'  => Delegation::activeFor($usersId),
            // Issue #1414 : activités et rôles de la personne dans la matrice, à confirmer.
            'responsibilities' => ResponsibilityAcknowledgement::mySummary($usersId),
        ]);
    }
}
