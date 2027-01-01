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

namespace GlpiPlugin\Grcmanager\Services\Workspace;

use CommonDBTM;
use Document;
use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\AiSystemObligation;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditChecklist;
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\AuditorAccess;
use GlpiPlugin\Grcmanager\AuditWorksheetReview;
use GlpiPlugin\Grcmanager\ComplianceEvent;
use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\ContinuityPlanVersion;
use GlpiPlugin\Grcmanager\ControlTest;
use GlpiPlugin\Grcmanager\ControlWording;
use GlpiPlugin\Grcmanager\CrisisAlert;
use GlpiPlugin\Grcmanager\MySpace;
use GlpiPlugin\Grcmanager\DataBreach;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Delegation;
use GlpiPlugin\Grcmanager\Dpia;
use GlpiPlugin\Grcmanager\EffectivenessReview;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\FormPreset;
use GlpiPlugin\Grcmanager\IsmsCommunicationOccurrence;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\LegitimateInterest;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NonconformityAction;
use GlpiPlugin\Grcmanager\NonconformityActionTab;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\PciTra;
use GlpiPlugin\Grcmanager\PeriodicReview;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\PolicyAcknowledgement;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\ProjectSecurityEvidence;
use GlpiPlugin\Grcmanager\RegulatoryChange;
use GlpiPlugin\Grcmanager\RegulatoryChangeTask;
use GlpiPlugin\Grcmanager\ReportedRisk;
use GlpiPlugin\Grcmanager\ResponsibilityAcknowledgement;
use GlpiPlugin\Grcmanager\IsmsScopeVersion;
use GlpiPlugin\Grcmanager\ResponsibilityVersion;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\RiskRatingRequest;
use GlpiPlugin\Grcmanager\RiskTreatmentAction;
use GlpiPlugin\Grcmanager\ServiceAssuranceReport;
use GlpiPlugin\Grcmanager\ServiceAgreement;
use GlpiPlugin\Grcmanager\Services\Capa\EffectivenessRules;
use GlpiPlugin\Grcmanager\Services\Incident\RegulatoryDeadlines;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules;
use GlpiPlugin\Grcmanager\Services\Objective\ObjectiveStatuses;
use GlpiPlugin\Grcmanager\Services\Pci\PciTraRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use GlpiPlugin\Grcmanager\Services\Privacy\DataBreachRules;
use GlpiPlugin\Grcmanager\Services\Privacy\DataSubjectRequestRules;
use GlpiPlugin\Grcmanager\Services\Privacy\DpiaRules;
use GlpiPlugin\Grcmanager\Services\Privacy\LegitimateInterestRules;
use GlpiPlugin\Grcmanager\Services\Responsibility\AcknowledgementRules;
use GlpiPlugin\Grcmanager\Services\Review\PeriodicReviewCatalog;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\PolicyVersion;
use GlpiPlugin\Grcmanager\SoaVersion;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\SwiftAttestation;
use GlpiPlugin\Grcmanager\TabLink;
use GlpiPlugin\Grcmanager\Training;
use GlpiPlugin\Grcmanager\TrainingQuiz;
use Html;
use Group_User;
use Session;

/**
 * Issue #539 : lecture, pour une personne, de tout ce qui l'attend dans le plugin (« Mon espace
 * GRC »). Chaque source n'est lue que si la personne peut voir les éléments concernés : droit de
 * lecture de l'objet (droit dédié pour les registres sensibles), entités de la session pour les
 * objets rattachés à une entité. Trois sources ne demandent aucun droit sur le plugin, comme les
 * pages qu'elles ouvrent : les lignes de revue des accès confiées à la personne (« Mes revues
 * d'accès »), ses formations (« Mes formations »), les politiques qu'elle doit lire (« Politiques à
 * lire ») et les versions de la SoA qu'elle doit approuver.
 *
 * Le tri, le filtrage et les retards sont calculés par MySpaceRules (PHP pur, testé seul).
 */
final class MySpaceProvider
{
    /**
     * @return list<array{source: string, id: int, name: string, due: ?string, url: string,
     *     detail: string, urgency: string, days_late: int}>
     */
    public static function items(int $usersId, string $today): array
    {
        if ($usersId <= 0) {
            return [];
        }

        return MySpaceRules::build(array_merge(
            self::crisisAlerts($usersId),
            self::risks($usersId),
            self::treatmentActions($usersId),
            self::controlTests($usersId),
            self::evidences($usersId),
            self::nonconformities($usersId),
            self::nonconformityActions($usersId),
            self::effectivenessReviews($usersId),
            self::periodicReviews($usersId),
            self::accessReviews($usersId),
            self::policies($usersId),
            self::policyAcknowledgements($usersId),
            self::trainings($usersId),
            self::supplierRisks($usersId),
            self::obligations($usersId),
            self::aiActObligations($usersId, $today),
            self::soaApprovals($usersId),
            self::policyApprovals($usersId),
            self::continuityApprovals($usersId),
            self::ratingApprovals($usersId),
            self::reportedRisks(),
            self::projectSignoffs($usersId),
            self::legitimateInterests($usersId),
            self::pciAnalyses($usersId),
            self::swiftAttestations($usersId, $today),
            self::regulatoryWatch($usersId),
            self::capacityReviews($usersId),
            self::serviceAgreements($usersId),
            self::dataSubjectRequests($usersId),
            self::dataBreaches($usersId),
            self::dpoOpinions($usersId),
            self::audits($usersId),
            self::evidenceRequests($usersId),
            self::evidenceReviews($usersId),
            self::worksheetReviews($usersId),
            self::auditAccesses($usersId),
            self::objectives($usersId),
            self::events($usersId),
            self::regulatoryNotifications($usersId),
            self::responsibilityAcknowledgements($usersId),
            self::responsibilityVersions($usersId, $today),
            self::ismsScopeVersions($usersId, $today),
            self::delegatedDecisions($usersId),
            self::ismsCommunications($usersId)
        ), $today);
    }

    /**
     * Carte « Mes tâches GRC » : nombre d'éléments en attente, lien vers la page.
     *
     * @param array<string, mixed> $params
     * @return array{number: int, label: string, icon: string, url: string, alt: string}
     */
    public static function mySpaceCount(array $params = []): array
    {
        $items = self::items((int) Session::getLoginUserID(), date('Y-m-d'));
        $summary = MySpaceRules::summary($items);

        return [
            'number' => $summary['total'],
            'label'  => (string) ($params['label'] ?? __('My GRC to-dos', 'grcmanager')),
            'icon'   => MySpace::getIcon(),
            'url'    => MySpace::getSearchURL(),
            'alt'    => sprintf(__('%d overdue', 'grcmanager'), $summary['overdue']),
        ];
    }

    /**
     * Carte « Mon espace GRC » : les éléments en attente, les plus urgents d'abord.
     *
     * @param array<string, mixed> $params
     * @return array{data: list<array<string, string>>, label: string, icon: string, date: string}
     */
    public static function mySpaceList(array $params = []): array
    {
        $sources = MySpace::getSources();
        $data = [];
        foreach (self::items((int) Session::getLoginUserID(), date('Y-m-d')) as $item) {
            $due = $item['due'] !== null ? (string) Html::convDate($item['due']) : __('No due date', 'grcmanager');
            if ($item['urgency'] === MySpaceRules::URGENCY_OVERDUE) {
                $late = sprintf(__('%d day(s) late', 'grcmanager'), $item['days_late']);
                $due = sprintf(__('%1$s (%2$s)'), $due, $late);
            }
            $data[] = [
                'label'   => sprintf(__('%1$s: %2$s'), $sources[$item['source']][0] ?? $item['source'], $item['name']),
                'content' => \htmlescape($due),
                'author'  => '',
                'url'     => $item['url'],
            ];
        }

        return [
            'data'  => $data,
            'label' => (string) ($params['label'] ?? __('My GRC space', 'grcmanager')),
            'icon'  => MySpace::getIcon(),
            'date'  => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Restriction aux entités de la session d'un objet rattaché à une entité (aucune sinon).
     *
     * @param class-string<CommonDBTM> $class
     * @return array<int|string, mixed>
     */
    private static function entityCriteria(string $class): array
    {
        $item = new $class();

        return $item->isEntityAssign()
            ? getEntitiesRestrictCriteria($class::getTable(), '', '', $item->maybeRecursive())
            : [];
    }

    /**
     * @param array<int|string, mixed> $where
     * @return iterable<array<string, mixed>>
     */
    private static function rows(string $class, array $where): iterable
    {
        global $DB;

        /** @var class-string<CommonDBTM> $class */
        // Deux groupes combinés par AND : leurs clés (OR, numériques) ne se mélangent pas.
        $criteria = array_values(array_filter([$where, self::entityCriteria($class)]));
        if (in_array($class, ItemStandard::ITEMTYPES, true)) {
            // Issue #1592 : objets communs des normes de la session, comme leurs listes.
            $criteria[] = ItemStandard::criteria($class, $class::getTable());
        }

        return $DB->request(['FROM' => $class::getTable(), 'WHERE' => $criteria]);
    }

    /**
     * @return array{source: string, id: int, name: string, due: ?string, url: string, detail: string,
     *     open_task: bool}
     */
    private static function candidate(
        string $source,
        int $id,
        string $name,
        mixed $due,
        string $url,
        bool $openTask = false,
        string $detail = ''
    ): array {
        return [
            'source'    => $source,
            'id'        => $id,
            'name'      => $name,
            'due'       => MySpaceRules::normalizeDate($due),
            'url'       => $url,
            'detail'    => $detail,
            'open_task' => $openTask,
        ];
    }

    /**
     * Issue #1901 : rapports de service à produire et revues à tenir, pour le responsable d'un accord
     * en vigueur qu'il peut lire. Rien n'est envoyé au client.
     *
     * @return list<array<string, mixed>>
     */
    private static function serviceAgreements(int $usersId): array
    {
        if (!ServiceAgreement::canView()) {
            return [];
        }
        $items = [];
        $where = ['status' => ServiceAgreementRules::STATUS_ACTIVE, 'users_id_owner' => $usersId];
        foreach (self::rows(ServiceAgreement::class, $where) as $row) {
            $url = ServiceAgreement::getFormURLWithID((int) $row['id']);
            $dates = ['service_report' => 'next_report_date', 'service_review' => 'next_review_date'];
            foreach ($dates as $key => $date) {
                if ($row[$date] !== null) {
                    $items[] = self::candidate($key, (int) $row['id'], (string) $row['name'], $row[$date], $url);
                }
            }
        }

        return $items;
    }

    /** Texte libre ramené à une ligne courte. */
    private static function excerpt(string $text, int $length = 120): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($text))));

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 3) . '...' : $text;
    }

    /**
     * Issue #1866 : communications du plan à réaliser par la personne (exigence 7.4). Aucun droit sur le
     * plugin demandé, comme la page qu'elles ouvrent ; créées seulement dans le délai de rappel, donc
     * toujours montrées.
     *
     * @return list<array<string, mixed>>
     */
    private static function ismsCommunications(int $usersId): array
    {
        return array_map(static fn (array $row): array => self::candidate(
            'isms_communication',
            (int) $row['id'],
            (string) $row['topic'],
            $row['date_due'],
            IsmsCommunicationOccurrence::getFormURLWithID((int) $row['id']),
            true
        ), IsmsCommunicationOccurrence::openFor($usersId));
    }

    /**
     * Risques dont la personne est propriétaire, à revoir.
     *
     * @return list<array<string, mixed>>
     */
    private static function risks(int $usersId): array
    {
        if (!Risk::canView()) {
            return [];
        }
        $list = [];
        $where = ['users_id' => $usersId, 'status' => ['<>', 'closed'], ['NOT' => ['review_date' => null]]];
        foreach (self::rows(Risk::class, $where) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'risk_review',
                $id,
                (string) $row['title'],
                $row['review_date'],
                Risk::getFormURLWithID($id)
            );
        }

        return $list;
    }

    /**
     * Actions de traitement non terminées confiées à la personne, avec le risque qu'elles traitent.
     *
     * @return list<array<string, mixed>>
     */
    private static function treatmentActions(int $usersId): array
    {
        global $DB;

        if (!RiskTreatmentAction::canView() || !Risk::canView()) {
            return [];
        }
        $list = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'actions.id', 'actions.description', 'actions.due_date', 'actions.plugin_grcmanager_risks_id',
                    'risks.title',
                ],
                'FROM'       => RiskTreatmentAction::getTable() . ' AS actions',
                'INNER JOIN' => [
                    Risk::getTable() . ' AS risks' => [
                        'FKEY' => ['actions' => 'plugin_grcmanager_risks_id', 'risks' => 'id'],
                    ],
                ],
                // Issue #536 : actions des risques des entités de la session.
                'WHERE'      => array_merge([
                    'actions.users_id' => $usersId,
                    'actions.status'   => ['<>', TreatmentPlanRules::STATUS_DONE],
                ], \GlpiPlugin\Grcmanager\EntityPerimeter::criteria('risks')),
            ]) as $row
        ) {
            $list[] = self::candidate(
                'treatment_action',
                (int) $row['id'],
                self::excerpt((string) $row['description']),
                $row['due_date'],
                Risk::getFormURLWithID((int) $row['plugin_grcmanager_risks_id']),
                true,
                sprintf(__('%1$s: %2$s'), Risk::getTypeName(1), (string) $row['title'])
            );
        }

        return $list;
    }

    /**
     * Tests d'efficacité des mesures dont la personne est testeuse (même échéancier que le
     * calendrier de conformité et les rappels).
     *
     * @return list<array<string, mixed>>
     */
    private static function controlTests(int $usersId): array
    {
        if (!ControlTest::canView()) {
            return [];
        }
        $list = [];
        foreach (ControlTest::getSchedule() as $entry) {
            if ((int) $entry['control']['users_id_tester'] !== $usersId) {
                continue;
            }
            $id = (int) $entry['control']['id'];
            $code = (string) $entry['control']['code'];
            $list[] = self::candidate(
                'control_test',
                $id,
                trim($code . ' ' . Control::getControlTitle($code)),
                $entry['next'],
                ControlTest::getControlTabURL($id)
            );
        }

        return $list;
    }

    /**
     * Preuves dont la personne est responsable, expirées ou à renouveler. Le lien ouvre l'élément
     * prouvé (mesure, fournisseur, audit, politique), que la personne peut lire.
     *
     * @return list<array<string, mixed>>
     */
    private static function evidences(int $usersId): array
    {
        if (!Evidence::canView()) {
            return [];
        }
        $list = [];
        foreach (self::rows(Evidence::class, ['users_id' => $usersId, ['NOT' => ['valid_until' => null]]]) as $row) {
            $evidence = new Evidence();
            if (!$evidence->getFromDB((int) $row['id']) || !$evidence->can($evidence->getID(), READ)) {
                continue;
            }
            $parent = $evidence->getParent();
            if ($parent === null) {
                continue;
            }
            $list[] = self::candidate(
                'evidence',
                (int) $row['id'],
                FormPreset::linkName(Document::class, (int) $row['documents_id']),
                $row['valid_until'],
                $parent::getFormURLWithID($parent->getID()),
                false,
                sprintf(__('%1$s: %2$s'), $parent::getTypeName(1), $parent->getName())
            );
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function nonconformities(int $usersId): array
    {
        if (!Nonconformity::canView()) {
            return [];
        }
        $list = [];
        $where = ['users_id' => $usersId, 'status' => ['open', 'in_progress']];
        foreach (self::rows(Nonconformity::class, $where) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'nonconformity',
                $id,
                (string) $row['title'],
                $row['due_date'],
                Nonconformity::getFormURLWithID($id),
                true,
                self::excerpt((string) $row['corrective_action'])
            );
        }

        return $list;
    }

    /**
     * Issue #2060 : actions non terminées confiées à la personne sur une non-conformité ouverte qu'elle
     * peut lire. Une action qui ne fait que répéter sa fiche n'est pas montrée deux fois.
     *
     * @return list<array<string, mixed>>
     */
    private static function nonconformityActions(int $usersId): array
    {
        $table = NonconformityAction::TABLE;
        $list = [];
        $where = [
            "$table.users_id"      => $usersId,
            "$table.action_status" => ['<>', TreatmentPlanRules::STATUS_DONE],
            Nonconformity::getTable() . '.status' => ['open', 'in_progress'],
        ];
        foreach (self::findingRows($table, $where) as $row) {
            $finding = ['users_id' => $row['finding_owner'], 'due_date' => $row['finding_due']];
            if (EffectivenessRules::repeatsFinding($row, $finding)) {
                continue;
            }
            $list[] = self::candidate(
                'nonconformity_action',
                (int) $row['id'],
                self::excerpt((string) $row['description']),
                $row['due_date'],
                NonconformityActionTab::url((int) $row[NonconformityAction::FK]),
                true,
                sprintf(__('%1$s: %2$s'), Nonconformity::getTypeName(1), (string) $row['finding_title'])
            );
        }

        return $list;
    }

    /**
     * Issue #2060 : vérifications d'efficacité prévues et confiées à la personne. Une fiche clôturée
     * n'attend plus que cela : elle est montrée quelle que soit la date.
     *
     * @return list<array<string, mixed>>
     */
    private static function effectivenessReviews(int $usersId): array
    {
        $table = EffectivenessReview::TABLE;
        $list = [];
        foreach (self::findingRows($table, ["$table.users_id_reviewer" => $usersId, "$table.result" => '']) as $row) {
            $list[] = self::candidate(
                'effectiveness_review',
                (int) $row['id'],
                (string) $row['finding_title'],
                $row['planned_date'],
                NonconformityActionTab::url((int) $row[EffectivenessReview::FK]),
                $row['finding_status'] === 'closed',
                self::excerpt((string) $row['criterion'])
            );
        }

        return $list;
    }

    /**
     * Lignes de $table (actions ou vérifications) avec leur fiche, dans les entités et les normes de la
     * session.
     *
     * @param array<string, mixed> $where
     * @return iterable<array<string, mixed>>
     */
    private static function findingRows(string $table, array $where): iterable
    {
        global $DB;

        if (!Nonconformity::canView()) {
            return [];
        }
        $findings = Nonconformity::getTable();

        return $DB->request([
            'SELECT'     => [
                "$table.*", "$findings.title AS finding_title", "$findings.status AS finding_status",
                "$findings.users_id AS finding_owner", "$findings.due_date AS finding_due",
            ],
            'FROM'       => $table,
            'INNER JOIN' => [$findings => ['ON' => [$table => NonconformityAction::FK, $findings => 'id']]],
            'WHERE'      => array_merge($where, ItemStandard::perimeter(Nonconformity::class, $findings)),
        ]);
    }

    /**
     * Revues périodiques actives confiées à la personne : échéance = dernière revue (ou date
     * d'activation) + fréquence, comme le calcul du retard de l'écran des revues.
     *
     * @return list<array<string, mixed>>
     */
    private static function periodicReviews(int $usersId): array
    {
        if (!PeriodicReview::canView()) {
            return [];
        }
        $list = [];
        foreach (self::rows(PeriodicReview::class, ['users_id_assign' => $usersId, 'is_active' => 1]) as $row) {
            $months = (int) $row['frequency_months'];
            $due = PeriodicReviewCatalog::nextDueDate($row['last_review_date'] ?: null, $months)
                ?? PeriodicReviewCatalog::nextDueDate($row['date_activation'] ?: null, $months);
            $list[] = self::candidate(
                'periodic_review',
                (int) $row['id'],
                PeriodicReview::getLabel((string) $row['review_key']),
                $due,
                PeriodicReview::getSearchURL()
            );
        }

        return $list;
    }

    /**
     * Campagnes de revue des accès où il reste des comptes à décider : mêmes lignes que « Mes
     * revues d'accès » (AccessReview::getLinesForReviewer()), sans droit sur le plugin.
     *
     * @return list<array<string, mixed>>
     */
    private static function accessReviews(int $usersId): array
    {
        $list = [];
        foreach (MySpaceRules::accessReviewCampaigns(AccessReview::getLinesForReviewer($usersId)) as $campaign) {
            $list[] = self::candidate(
                'access_review',
                $campaign['id'],
                $campaign['name'],
                $campaign['due'],
                AccessReview::getMineURL(),
                true,
                sprintf(
                    __('%1$d of %2$d account(s) still to decide', 'grcmanager'),
                    $campaign['pending'],
                    $campaign['total']
                )
            );
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function policies(int $usersId): array
    {
        if (!Policy::canView()) {
            return [];
        }
        $list = [];
        $where = [
            'users_id' => $usersId,
            'status'   => PolicyLifecycle::STATUS_APPROVED,
            ['NOT' => ['next_review_date' => null]],
        ];
        foreach (self::rows(Policy::class, $where) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'policy_review',
                $id,
                (string) $row['title'],
                $row['next_review_date'],
                Policy::getFormURLWithID($id)
            );
        }

        return $list;
    }

    /**
     * Issue #535 : politiques que la personne doit lire et confirmer (campagne en vigueur), sans
     * droit sur le plugin : le lien ouvre l'onglet « Politiques à lire » de ses préférences.
     *
     * @return list<array<string, mixed>>
     */
    private static function policyAcknowledgements(int $usersId): array
    {
        $list = [];
        foreach (PolicyAcknowledgement::getMine($usersId) as $row) {
            if (!$row['pending']) {
                continue;
            }
            $list[] = self::candidate(
                'policy_acknowledgement',
                // Un seul élément par politique ; une personne arrivée depuis n'a pas encore de ligne.
                $row['policies_id'],
                $row['title'],
                $row['due_date'],
                PolicyAcknowledgement::getMineURL(),
                true,
                sprintf(__('Version %s', 'grcmanager'), $row['version'])
            );
        }

        return $list;
    }

    /**
     * Formations à suivre (participation en attente) et à renouveler. Comme l'onglet « Mes
     * formations », aucune autre donnée que celles de la personne ; sans droit sur les formations,
     * le lien ouvre cet onglet.
     *
     * @return list<array<string, mixed>>
     */
    private static function trainings(int $usersId): array
    {
        global $DB, $CFG_GLPI;

        $canView = Training::canView();
        $url = static fn (int $id): string => $canView
            ? Training::getFormURLWithID($id)
            : TabLink::url($CFG_GLPI['root_doc'] . '/front/preference.php', TrainingQuiz::class);
        $list = [];
        $completed = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    'links.completion_status', 'links.completion_date', 't.id', 't.title', 't.date_delivered',
                    't.renewal_period_months', 't.plugin_grcmanager_trainings_id',
                ],
                'FROM'       => TrainingQuiz::TABLE . ' AS links',
                'INNER JOIN' => [
                    Training::getTable() . ' AS t' => [
                        'FKEY' => ['links' => 'plugin_grcmanager_trainings_id', 't' => 'id'],
                    ],
                ],
                'WHERE'      => ['links.users_id' => $usersId, 'links.completion_status' => ['pending', 'completed']],
            ]) as $row
        ) {
            $id = (int) $row['id'];
            if ($row['completion_status'] === 'pending') {
                $list[] = self::candidate(
                    'training',
                    $id,
                    (string) $row['title'],
                    $row['date_delivered'],
                    $url($id),
                    true
                );
                continue;
            }
            $completed[] = [
                'id'              => $id,
                'program'         => (int) $row['plugin_grcmanager_trainings_id'] ?: $id,
                'title'           => (string) $row['title'],
                'completion_date' => MySpaceRules::normalizeDate($row['completion_date']),
                'months'          => (int) $row['renewal_period_months'],
            ];
        }
        foreach (MySpaceRules::trainingRenewals($completed) as $renewal) {
            $list[] = self::candidate(
                'training_renewal',
                $renewal['id'],
                $renewal['title'],
                $renewal['due'],
                $url($renewal['id'])
            );
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function supplierRisks(int $usersId): array
    {
        if (!SupplierRisk::canView()) {
            return [];
        }
        $list = [];
        $where = ['users_id' => $usersId, 'status' => ['<>', 'closed'], ['NOT' => ['review_date' => null]]];
        foreach (self::rows(SupplierRisk::class, $where) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'supplier_review',
                $id,
                (string) $row['title'],
                $row['review_date'],
                SupplierRisk::getFormURLWithID($id)
            );
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function obligations(int $usersId): array
    {
        if (!ComplianceObligation::canView()) {
            return [];
        }
        $list = [];
        $where = ['users_id' => $usersId, ['NOT' => ['review_date' => null]]];
        foreach (self::rows(ComplianceObligation::class, $where) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'obligation_review',
                $id,
                (string) $row['title'],
                $row['review_date'],
                ComplianceObligation::getFormURLWithID($id)
            );
        }

        return $list;
    }

    /**
     * Issue #1890 : obligations AI Act ouvertes dont la personne est responsable, sur les systèmes d'IA à haut
     * risque qu'elle peut lire (AiSystemObligation::assignedTo()).
     *
     * @return list<array<string, mixed>>
     */
    private static function aiActObligations(int $usersId, string $today): array
    {
        return array_map(static fn (array $row): array => self::candidate(
            'ai_act_obligation',
            $row['id'],
            $row['name'],
            $row['due'],
            $row['url'],
            true,
            $row['detail']
        ), AiSystemObligation::assignedTo($usersId, $today));
    }

    /**
     * Versions de la SoA que la personne doit approuver : la page d'approbation leur est ouverte
     * sans droit sur la SoA (front/soaapproval.php).
     *
     * @return list<array<string, mixed>>
     */
    private static function soaApprovals(int $usersId): array
    {
        global $CFG_GLPI;

        // Issue #1693 : sans ISO 27001, la page d'approbation est refusée ; Mon espace, l'accueil
        // des rubriques et le récapitulatif par e-mail ne proposent plus d'y aller.
        if (!ControlWording::soaApprovalOffered()) {
            return [];
        }
        $list = [];
        foreach (SoaVersion::pendingForUser($usersId) as $row) {
            $list[] = self::candidate(
                'soa_approval',
                (int) $row['id'],
                sprintf(__('Statement of Applicability, version %d', 'grcmanager'), (int) $row['version']),
                null,
                $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/soaapproval.php',
                true
            );
        }

        return $list;
    }

    /**
     * Issue #611 : versions de politiques de sécurité que la personne doit approuver (page ouverte
     * sans droit sur les politiques, front/policyapproval.php).
     *
     * @return list<array<string, mixed>>
     */
    private static function policyApprovals(int $usersId): array
    {
        $list = [];
        foreach (PolicyVersion::pendingForUser($usersId) as $row) {
            $list[] = self::candidate(
                'policy_approval',
                (int) $row['id'],
                sprintf(__('%1$s, version %2$s', 'grcmanager'), (string) $row['title'], (string) $row['version']),
                null,
                PolicyVersion::getPageURL(),
                true
            );
        }

        return $list;
    }

    /**
     * Issue #2026 : versions de plans de continuité qui attendent la réponse de la personne.
     *
     * @return list<array<string, mixed>>
     */
    private static function continuityApprovals(int $usersId): array
    {
        $list = [];
        foreach (ContinuityPlanVersion::pendingForUser($usersId) as $row) {
            $list[] = self::candidate(
                'continuity_approval',
                (int) $row['id'],
                sprintf(__('%1$s, version %2$s', 'grcmanager'), (string) $row['name'], (string) $row['version']),
                null,
                ContinuityPlanVersion::getPageURL(),
                true
            );
        }

        return $list;
    }

    /**
     * Issue #885 : modifications de cotation de risque dont l'étape en cours attend la personne
     * (membre du groupe de l'étape, ni l'auteur ni un valideur d'une étape précédente).
     *
     * @return list<array<string, mixed>>
     */
    private static function ratingApprovals(int $usersId): array
    {
        $list = [];
        foreach (RiskRatingRequest::pendingForUser($usersId) as $row) {
            $list[] = self::candidate(
                'rating_approval',
                (int) $row['id'],
                (string) $row['risk_title'],
                null,
                RiskRatingRequest::tabURL((int) $row['plugin_grcmanager_risks_id']),
                true,
                sprintf(
                    __('Step %1$d of %2$d', 'grcmanager'),
                    (int) $row['current_step'],
                    (int) $row['total_steps']
                )
            );
        }

        return $list;
    }

    /**
     * Issue #1958 : risques signalés par les collaborateurs, à trier. Ils ne sont confiés à personne en
     * particulier : ils attendent toute personne qui peut les trier dans leur entité, jusqu'à la décision.
     *
     * @return list<array<string, mixed>>
     */
    private static function reportedRisks(): array
    {
        $severities = ReportedRisk::severityStyles();

        return array_map(static fn (array $row): array => self::candidate(
            'reported_risk',
            (int) $row['id'],
            (string) $row['name'],
            null,
            ReportedRisk::getReportURL((int) $row['id']),
            true,
            sprintf(
                __('%1$s - %2$s'),
                sprintf(__('Sent on %s', 'grcmanager'), Html::convDate($row['date_creation'])),
                $severities[$row['severity']]['label'] ?? ''
            )
        ), ReportedRisk::waitingForTriage());
    }

    /**
     * Issue #1869 : évolutions réglementaires à qualifier et actions ouvertes confiées à la personne.
     *
     * @return list<array<string, mixed>>
     */
    private static function regulatoryWatch(int $usersId): array
    {
        $list = [];
        foreach (RegulatoryChange::awaiting($usersId) as $row) {
            // Sans échéance réglée, l'évolution reste à faire.
            $list[] = self::candidate(
                'regulatory_qualification',
                $row['id'],
                $row['name'],
                $row['due'],
                $row['url'],
                true
            );
        }
        foreach (RegulatoryChangeTask::awaiting($usersId) as $row) {
            $list[] = self::candidate(
                'regulatory_action',
                $row['id'],
                $row['name'],
                $row['due'],
                $row['url'],
                true,
                self::excerpt($row['change'])
            );
        }

        return $list;
    }

    /**
     * Issue #1868 : jalons de sécurité des projets prêts à être visés par la personne, RSSI ou suppléant
     * d'un RSSI absent.
     *
     * @return list<array<string, mixed>>
     */
    private static function projectSignoffs(int $usersId): array
    {
        $list = [];
        foreach (ProjectSecurityEvidence::awaiting($usersId) as $row) {
            $list[] = self::candidate(
                'project_signoff',
                $row['id'],
                $row['name'],
                null,
                $row['url'],
                true,
                $row['holder'] > 0
                    ? sprintf(__('%1$s, on behalf of %2$s', 'grcmanager'), $row['gate'], getUserName($row['holder']))
                    : $row['gate']
            );
        }

        return $list;
    }

    /**
     * Issue #1903 : analyses de risque ciblées de PCI DSS à revoir par leur responsable, ou à approuver
     * par l'approbateur désigné.
     *
     * @return list<array<string, mixed>>
     */
    private static function pciAnalyses(int $usersId): array
    {
        if (!PciTra::canView()) {
            return [];
        }
        $list = [];
        $where = ['OR' => ['users_id_owner' => $usersId, 'users_id_approver' => $usersId]];
        foreach (self::rows(PciTra::class, $where) as $row) {
            $id = (int) $row['id'];
            $name = (string) $row['name'];
            $url = PciTra::getFormURLWithID($id);
            if ((int) $row['users_id_owner'] === $usersId) {
                $list[] = self::candidate('pci_tra_review', $id, $name, $row['next_review_date'], $url);
            }
            if ((int) $row['users_id_approver'] === $usersId && PciTraRules::awaitsApproval($row)) {
                $list[] = self::candidate('pci_tra_approval', $id, $name, null, $url, true);
            }
        }

        return $list;
    }

    /**
     * Issue #1886 : attestation annuelle à envoyer à Swift, dès l'ouverture de la campagne.
     *
     * @return list<array<string, mixed>>
     */
    private static function swiftAttestations(int $usersId, string $today): array
    {
        return array_map(static fn (array $row): array => self::candidate(
            'swift_attestation',
            $row['id'],
            $row['name'],
            $row['due'],
            $row['url'],
            true
        ), SwiftAttestation::remindersOf($usersId, $today));
    }

    /**
     * Issue #1900 : revues du plan de capacité des services dont la personne est responsable.
     *
     * @return list<array<string, mixed>>
     */
    private static function capacityReviews(int $usersId): array
    {
        return array_map(static fn (array $row): array => self::candidate(
            'capacity_review',
            $row['id'],
            $row['name'],
            $row['due'],
            $row['url'],
            $row['due'] === null
        ), ServiceAssuranceReport::reviewsOf($usersId));
    }

    /**
     * Issue #618 : décisions qui attendent un titulaire absent que la personne remplace (période
     * déclarée dans GLPI, types délégables de la configuration), avec le nom du titulaire.
     *
     * @return list<array<string, mixed>>
     */
    private static function delegatedDecisions(int $usersId): array
    {
        global $CFG_GLPI;

        $list = [];
        $onBehalf = static fn (array $row): string => sprintf(
            __('On behalf of %1$s, absent until %2$s', 'grcmanager'),
            (string) $row['on_behalf_name'],
            (string) $row['absent_until']
        );
        $campaigns = [];
        foreach (AccessReview::getDelegatedLines($usersId) as $line) {
            $key = (int) $line['plugin_grcmanager_accessreviews_id'] . '-' . (int) $line['on_behalf_of'];
            $campaigns[$key] ??= ['line' => $line, 'pending' => 0];
            if ($line['decision'] === \GlpiPlugin\Grcmanager\Services\Access\AccessReviewLogic::DECISION_PENDING) {
                $campaigns[$key]['pending']++;
            }
        }
        foreach ($campaigns as $campaign) {
            if ($campaign['pending'] === 0) {
                continue;
            }
            $line = $campaign['line'];
            $list[] = self::candidate(
                'access_review',
                (int) $line['plugin_grcmanager_accessreviews_id'],
                (string) $line['campaign_name'],
                $line['campaign_due_date'],
                AccessReview::getMineURL(),
                true,
                $onBehalf($line)
            );
        }
        // Issue #1693 : rien à approuver pour un absent quand la page d'approbation est refusée.
        $soaPending = ControlWording::soaApprovalOffered() ? SoaVersion::pendingOnBehalf($usersId) : [];
        foreach ($soaPending as $row) {
            $list[] = self::candidate(
                'soa_approval',
                (int) $row['id'],
                sprintf(__('Statement of Applicability, version %d', 'grcmanager'), (int) $row['version']),
                null,
                $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/soaapproval.php',
                true,
                $onBehalf($row)
            );
        }
        foreach (PolicyVersion::pendingOnBehalf($usersId) as $row) {
            $list[] = self::candidate(
                'policy_approval',
                (int) $row['id'],
                sprintf(__('%1$s, version %2$s', 'grcmanager'), (string) $row['title'], (string) $row['version']),
                null,
                PolicyVersion::getPageURL(),
                true,
                $onBehalf($row)
            );
        }
        // Issue #2026 : versions de plans de continuité de l'approbateur absent.
        foreach (ContinuityPlanVersion::pendingOnBehalf($usersId) as $row) {
            $list[] = self::candidate(
                'continuity_approval',
                (int) $row['id'],
                sprintf(__('%1$s, version %2$s', 'grcmanager'), (string) $row['name'], (string) $row['version']),
                null,
                ContinuityPlanVersion::getPageURL(),
                true,
                $onBehalf($row)
            );
        }
        // Issue #1361 : étapes de validation d'une modification de cotation du valideur absent.
        foreach (RiskRatingRequest::pendingOnBehalf($usersId) as $row) {
            $list[] = self::candidate(
                'rating_approval',
                (int) $row['id'],
                (string) $row['risk_title'],
                null,
                RiskRatingRequest::tabURL((int) $row['plugin_grcmanager_risks_id']),
                true,
                $onBehalf($row)
            );
        }

        return $list;
    }

    /**
     * Issue #1898 : traitements fondés sur l'intérêt légitime dont la personne est responsable et dont
     * l'analyse est à faire ou à refaire, et analyses en brouillon où elle est désignée comme DPO sans
     * avoir encore donné son avis. Il faut le droit du registre des traitements.
     *
     * @return list<array<string, mixed>>
     */
    private static function legitimateInterests(int $usersId): array
    {
        if (!LegitimateInterest::canView()) {
            return [];
        }
        $activities = [];
        $where = ['legal_basis' => LegitimateInterestRules::LEGAL_BASIS, 'is_deleted' => 0];
        foreach (self::rows(ProcessingActivity::class, $where) as $row) {
            $activities[(int) $row['id']] = $row;
        }
        $assessments = LegitimateInterest::rowsFor(array_keys($activities));
        $labels = LegitimateInterest::getGapLabels();
        $list = [];
        foreach ($activities as $id => $row) {
            $assessment = $assessments[$id] ?? null;
            $gaps = LegitimateInterestRules::gaps($row, $assessment);
            if ($gaps === []) {
                continue;
            }
            $detail = null;
            if ((int) $row['users_id'] === $usersId) {
                $detail = $labels[$gaps[0]];
            } elseif (LegitimateInterest::awaitsOpinionOf($assessment, $usersId)) {
                $detail = __('Opinion of the DPO', 'grcmanager');
            }
            if ($detail !== null) {
                $list[] = self::candidate(
                    'legitimate_interest',
                    $id,
                    (string) $row['name'],
                    null,
                    TabLink::forItem(ProcessingActivity::class, $id, LegitimateInterest::class),
                    true,
                    $detail
                );
            }
        }

        return $list;
    }

    /**
     * Demandes d'exercice des droits ouvertes, traitées par la personne. Comme dans le calendrier,
     * ni l'identité du demandeur ni le titre libre : le type de demande seulement.
     *
     * @return list<array<string, mixed>>
     */
    private static function dataSubjectRequests(int $usersId): array
    {
        if (!DataSubjectRequest::canView()) {
            return [];
        }
        $list = [];
        foreach (self::rows(DataSubjectRequest::class, self::handledBy($usersId) + ['is_deleted' => 0]) as $row) {
            if (DataSubjectRequestRules::isClosed((string) $row['status'])) {
                continue;
            }
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'data_subject_request',
                $id,
                (string) (DataSubjectRequest::getTypes()[(string) $row['request_type']]
                    ?? DataSubjectRequest::getTypeName(1)),
                $row['date_due'],
                DataSubjectRequest::getFormURLWithID($id),
                true
            );
        }

        return $list;
    }

    /**
     * Audits dont la personne est auditrice ou responsable : en cours, ou prévus sous peu.
     *
     * @return list<array<string, mixed>>
     */
    /**
     * Issue #2026 : dossiers confiés à la personne, ou à l'un de ses groupes tant que personne n'est nommé.
     *
     * @return array<string, mixed>
     */
    private static function handledBy(int $usersId): array
    {
        $mine = ['users_id' => $usersId];
        $groups = array_map('intval', array_column(Group_User::getUserGroups($usersId), 'id'));

        return ['OR' => $groups === [] ? [$mine] : [$mine, ['users_id' => 0, 'groups_id' => $groups]]];
    }

    /**
     * Issue #2026 : violations de données dont la notification à l'autorité reste à décider (72 h).
     *
     * @return list<array<string, mixed>>
     */
    private static function dataBreaches(int $usersId): array
    {
        if (!DataBreach::canView()) {
            return [];
        }
        $list = [];
        $where = self::handledBy($usersId)
            + ['authority_decision' => DataBreachRules::DEFAULT_DECISION, 'is_deleted' => 0];
        foreach (self::rows(DataBreach::class, $where) as $row) {
            $id = (int) $row['id'];
            $state = DataBreach::stateOf($row);
            $list[] = self::candidate(
                'data_breach',
                $id,
                (string) $row['name'],
                substr((string) $state['deadline'], 0, 10),
                DataBreach::getFormURLWithID($id),
                true,
                $state['label']
            );
        }

        return $list;
    }

    /**
     * Issue #2026 : analyses d'impact complètes auxquelles il ne manque que l'avis du DPO, pour la personne
     * nommée, sinon pour chaque membre du groupe DPO (ou le remplaçant déclaré d'un absent) qui peut
     * modifier la fiche.
     *
     * @return list<array<string, mixed>>
     */
    private static function dpoOpinions(int $usersId): array
    {
        global $DB;

        if (!Dpia::canView() || !ProcessingActivity::canUpdate()) {
            return [];
        }
        $waiting = [];
        foreach ($DB->request(['FROM' => Dpia::getTable(), 'WHERE' => ['status' => DpiaRules::STATUS_DRAFT]]) as $row) {
            if (DpiaRules::missingForApproval($row) === ['dpo_opinion']) {
                $waiting[(int) $row[Dpia::ACTIVITY_FK]] = (int) $row['users_id_dpo'];
            }
        }
        $list = [];
        $where = ['id' => array_keys($waiting), 'is_deleted' => 0];
        foreach ($waiting === [] ? [] : self::rows(ProcessingActivity::class, $where) as $row) {
            $activity = new ProcessingActivity();
            $id = (int) $row['id'];
            $namedId = $waiting[$id];
            if (!$activity->can($id, UPDATE) || ($namedId > 0 && $namedId !== $usersId)) {
                continue;
            }
            $holderId = Dpia::opinionSignerFor($activity, $namedId, $usersId);
            if ($holderId !== null) {
                $list[] = self::candidate(
                    'dpo_opinion',
                    $id,
                    (string) $row['name'],
                    null,
                    TabLink::forItem(ProcessingActivity::class, $id, Dpia::class),
                    true,
                    $holderId > 0 ? Delegation::onBehalfLabel($usersId, $holderId) : ''
                );
            }
        }

        return $list;
    }

    /**
     * Issue #538 : demandes de preuves d'audit confiées à la personne, sans droit sur le plugin : le
     * lien ouvre « Mes demandes de preuves ».
     *
     * @return list<array<string, mixed>>
     */
    private static function evidenceRequests(int $usersId): array
    {
        $list = [];
        foreach (AuditEvidenceRequest::getAssignedTo($usersId, true) as $row) {
            $list[] = self::candidate(
                'evidence_request',
                (int) $row['id'],
                AuditEvidenceRequest::label($row),
                $row['due_date'],
                AuditEvidenceRequest::getMineURL() . '#grc-evreq-' . (int) $row['id'],
                true,
                sprintf(__('Audit: %s', 'grcmanager'), (string) $row['audit_title'])
            );
        }

        return $list;
    }

    /**
     * Issue #538 : preuves soumises qui attendent la revue, sur les audits dont la personne est
     * l'auditeur ou le responsable (droit de lecture des audits).
     *
     * @return list<array<string, mixed>>
     */
    private static function evidenceReviews(int $usersId): array
    {
        if (!Audit::canView()) {
            return [];
        }
        $list = [];
        foreach (AuditEvidenceRequest::getToReviewBy($usersId) as $row) {
            // Issue #1592 : le lien ouvre l'audit, qui doit être dans les normes de la session.
            if (!ItemStandard::isVisible(Audit::class, (int) $row['plugin_grcmanager_audits_id'])) {
                continue;
            }
            $list[] = self::candidate(
                'evidence_review',
                (int) $row['id'],
                AuditEvidenceRequest::label($row),
                null,
                AuditEvidenceRequest::getAuditTabURL((int) $row['plugin_grcmanager_audits_id']),
                true,
                sprintf(__('Audit: %s', 'grcmanager'), (string) $row['audit_title'])
            );
        }

        return $list;
    }

    /**
     * Issue #1905 : audits où des feuilles de travail, préparées par un autre auditeur, attendent la
     * relecture de la personne (droit de modifier les audits, exigé pour valider).
     *
     * @return list<array<string, mixed>>
     */
    private static function worksheetReviews(int $usersId): array
    {
        if (!Audit::canUpdate()) {
            return [];
        }
        $counts = AuditWorksheetReview::awaiting($usersId);
        if ($counts === []) {
            return [];
        }
        $list = [];
        foreach (self::rows(Audit::class, ['id' => array_keys($counts)]) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'worksheet_review',
                $id,
                (string) $row['title'],
                null,
                AuditChecklist::getAuditTabURL($id),
                true,
                sprintf(
                    _n('%d worksheet', '%d worksheets', $counts[$id], 'grcmanager'),
                    $counts[$id]
                )
            );
        }

        return $list;
    }

    /**
     * Issue #538 : audits que la personne peut consulter comme auditeur (accès en vigueur), sans
     * droit sur le plugin ; échéance : la fin de l'accès.
     *
     * @return list<array<string, mixed>>
     */
    private static function auditAccesses(int $usersId): array
    {
        $list = [];
        foreach (AuditorAccess::getActiveAudits($usersId) as $audit) {
            $list[] = self::candidate(
                'audit_access',
                $audit['id'],
                $audit['title'],
                $audit['date_end'],
                AuditorAccess::getSpaceURL($audit['id']),
                true,
                sprintf(__('Read only access until %s', 'grcmanager'), $audit['end_text'])
            );
        }

        return $list;
    }

    private static function audits(int $usersId): array
    {
        if (!Audit::canView()) {
            return [];
        }
        $list = [];
        $where = [
            'status' => ['planned', 'in_progress'],
            'OR'     => ['users_id' => $usersId, 'users_id_responsible' => $usersId],
        ];
        foreach (self::rows(Audit::class, $where) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'audit',
                $id,
                (string) $row['title'],
                $row['actual_date'] ?: $row['planned_date'],
                Audit::getFormURLWithID($id),
                $row['status'] === 'in_progress'
            );
        }

        return $list;
    }

    /**
     * Objectifs de sécurité dont la personne est propriétaire, ni atteints ni manqués.
     *
     * @return list<array<string, mixed>>
     */
    private static function objectives(int $usersId): array
    {
        if (!Objective::canView()) {
            return [];
        }
        $list = [];
        $where = [
            'users_id' => $usersId,
            ['NOT' => ['status' => ObjectiveStatuses::TERMINAL]],
            ['NOT' => ['target_date' => null]],
        ];
        foreach (self::rows(Objective::class, $where) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'objective',
                $id,
                (string) $row['title'],
                $row['target_date'],
                Objective::getFormURLWithID($id)
            );
        }

        return $list;
    }

    /**
     * Événements prévus du calendrier de conformité dont la personne est responsable.
     *
     * @return list<array<string, mixed>>
     */
    private static function events(int $usersId): array
    {
        if (!ComplianceEvent::canView()) {
            return [];
        }
        $list = [];
        foreach (self::rows(ComplianceEvent::class, ['users_id' => $usersId, 'status' => 'planned']) as $row) {
            $id = (int) $row['id'];
            $list[] = self::candidate(
                'event',
                $id,
                (string) $row['name'],
                $row['date_begin'],
                ComplianceEvent::getFormURLWithID($id),
                false,
                (string) (ComplianceEvent::getEventTypes()[(string) $row['event_type']] ?? '')
            );
        }

        return $list;
    }

    /**
     * Issue #600 : notifications réglementaires (NIS2, RGPD, DORA, CRA) à faire sur les incidents de
     * sécurité ouverts dont la personne est chargée, une ligne par échéance datée.
     *
     * @return list<array<string, mixed>>
     */
    private static function regulatoryNotifications(int $usersId): array
    {
        global $DB;

        if (!\PluginGrcmanagerSecurityIncident::canView()) {
            return [];
        }
        $table = \PluginGrcmanagerSecurityIncident::getTable();
        $actors = \PluginGrcmanagerSecurityIncident_User::getTable();
        $rows = iterator_to_array($DB->request([
            'SELECT'     => ["$table.*"],
            'DISTINCT'   => true,
            'FROM'       => $table,
            'INNER JOIN' => [
                $actors => ['ON' => [$actors => 'plugin_grcmanager_securityincidents_id', $table => 'id']],
            ],
            'WHERE'      => array_values(array_filter([
                [
                    "$actors.users_id" => $usersId,
                    "$actors.type"     => \CommonITILActor::ASSIGN,
                    "$table.is_deleted" => 0,
                    ['NOT' => ["$table.status" => \PluginGrcmanagerSecurityIncident::getClosedStatusArray()]],
                    ['OR' => \PluginGrcmanagerSecurityIncident::regulatedCriteria($table)],
                ],
                getEntitiesRestrictCriteria($table, '', '', true),
            ])),
        ]), false);

        $labels = \PluginGrcmanagerSecurityIncident::getRegulatoryLabels();
        $incident = new \PluginGrcmanagerSecurityIncident();
        $list = [];
        foreach (\PluginGrcmanagerSecurityIncident::regulatoryFieldsList($rows) as $row) {
            $id = (int) $row['id'];
            // Issue #371 : groupe sécurité et observateurs, comme à l'ouverture de l'incident.
            if (!$incident->getFromDB($id) || !$incident->can($incident->getID(), READ)) {
                continue;
            }
            foreach (RegulatoryDeadlines::banners($row) as $deadline) {
                $list[] = self::candidate(
                    'regulatory_notification',
                    $id,
                    (string) $row['name'],
                    $deadline['due'],
                    \PluginGrcmanagerSecurityIncident::getFormURLWithID($id),
                    true,
                    $labels[$deadline['key']] ?? $deadline['key']
                );
            }
        }

        return $list;
    }

    /**
     * Issue #1897 : alertes de crise en cours où la personne est appelée et n'a pas répondu, sans droit
     * sur le plugin. L'échéance est l'heure du lancement : l'alerte passe en tête.
     *
     * @return list<array<string, mixed>>
     */
    private static function crisisAlerts(int $usersId): array
    {
        return array_map(
            static fn (array $alert): array => self::candidate(
                'crisis_alert',
                $alert['id'],
                $alert['name'],
                $alert['date'],
                $alert['url'],
                true
            ),
            CrisisAlert::forUser($usersId, true)
        );
    }

    /**
     * Issue #1414 : prise de connaissance de ses responsabilités dans la matrice (affectations
     * directes ou par un groupe), sans droit sur le plugin : le lien ouvre le bloc « Mes
     * responsabilités » de cette page.
     *
     * @return list<array<string, mixed>>
     */
    private static function responsibilityAcknowledgements(int $usersId): array
    {
        $mine = ResponsibilityAcknowledgement::mySummary($usersId);
        if ($mine === null || $mine['status'] === AcknowledgementRules::STATUS_ACKNOWLEDGED) {
            return [];
        }
        $count = count($mine['rows']);

        return [self::candidate(
            'responsibility_acknowledgement',
            $usersId,
            __('Acknowledge my responsibilities', 'grcmanager'),
            null,
            ResponsibilityAcknowledgement::getMineURL(),
            true,
            $mine['status'] === AcknowledgementRules::STATUS_CHANGED
                ? __('Your assignments have changed since your last confirmation.', 'grcmanager')
                : sprintf(_n('%d activity', '%d activities', $count, 'grcmanager'), $count)
        )];
    }

    /**
     * Issue #1415 : versions de la matrice des responsabilités que la personne doit approuver (page
     * ouverte sans droit sur le plugin), et revue de la matrice dont elle a fait approuver la
     * dernière version, à l'approche de l'échéance ou après.
     *
     * @return list<array<string, mixed>>
     */
    private static function responsibilityVersions(int $usersId, string $today): array
    {
        $list = [];
        foreach (ResponsibilityVersion::pendingForUser($usersId) as $row) {
            $list[] = self::candidate(
                'responsibility_approval',
                (int) $row['id'],
                sprintf(__('Responsibility matrix, version %d', 'grcmanager'), (int) $row['version']),
                null,
                ResponsibilityVersion::getPageURL(),
                true
            );
        }
        foreach (ResponsibilityVersion::reviewsDueFor($usersId, $today) as $row) {
            $list[] = self::candidate(
                'responsibility_review',
                $row['id'],
                sprintf(__('Responsibility matrix, version %d', 'grcmanager'), $row['version']),
                $row['date_next_review'],
                ResponsibilityVersion::getPageURL(),
                true
            );
        }

        return $list;
    }

    /**
     * Issue #1863 : versions du périmètre du SMSI que la personne doit approuver (page ouverte sans
     * droit sur le plugin), et revue du périmètre dont elle a fait approuver la dernière version.
     *
     * @return list<array<string, mixed>>
     */
    private static function ismsScopeVersions(int $usersId, string $today): array
    {
        $list = [];
        foreach (IsmsScopeVersion::pendingForUser($usersId) as $row) {
            $list[] = self::candidate(
                'isms_scope_approval',
                (int) $row['id'],
                sprintf(__('ISMS scope, version %d', 'grcmanager'), (int) $row['version']),
                null,
                \GlpiPlugin\Grcmanager\IsmsScope::getPageURL(),
                true
            );
        }
        foreach (IsmsScopeVersion::reviewsDueFor($usersId, $today) as $row) {
            $list[] = self::candidate(
                'isms_scope_review',
                $row['id'],
                sprintf(__('ISMS scope, version %d', 'grcmanager'), $row['version']),
                $row['date_next_review'],
                \GlpiPlugin\Grcmanager\IsmsScope::getPageURL(),
                true
            );
        }

        return $list;
    }
}
