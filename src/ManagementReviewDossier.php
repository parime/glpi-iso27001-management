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
use Document;
use Document_Item;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\ArchivedReportRightsTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards as Cards;
use GlpiPlugin\Grcmanager\Services\Review\ManagementReviewDossierRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;
use User;

/**
 * Issue #542 : dossier préparatoire de la revue de direction (ISO 27001, 9.3.2), généré depuis la
 * fiche de la revue. Chaque entrée que la direction doit examiner devient une section du PDF, sur
 * une période choisie (par défaut depuis la revue précédente), à partir des données que le plugin
 * connaît déjà : actions des revues précédentes, contexte, non-conformités, mesures et incidents,
 * audits, objectifs, risques et SoA, maturité et écarts de cohérence.
 *
 * Les chiffres viennent des fournisseurs du tableau de bord (SecuredDashboardCards : mêmes
 * définitions et mêmes droits que les cartes) ; seuls les décomptes « sur la période » sont propres
 * au dossier. Une section dont la personne qui génère n'a pas le droit de lire le registre est
 * signalée comme non incluse, jamais remplie.
 *
 * Le PDF est archivé comme Document joint à la revue (registre des documents restreints), avec sa
 * période et son empreinte SHA-256, pour servir de preuve. Issue #1554 : il n'est lisible que par qui
 * peut lire la revue ET chacune des parties qu'il contient (risques, audits, incidents...), car il est
 * calculé avec les droits de la personne qui l'a généré ; ses chiffres sont limités au périmètre de
 * la revue (son entité et ses sous-entités).
 * Issue #1505 (lot 3) : une revue rattachée à des normes ne reprend que les objets de ces normes et
 * ceux sans rattachement (withinReviewStandards()) ; sans ISO 27001 parmi elles, les sections propres
 * au SMSI sont absentes. Une revue sans rattachement garde le périmètre des normes de la session.
 * Rien n'est modifié dans les registres : le dossier ne fait que lire.
 */
class ManagementReviewDossier extends CommonGLPI
{
    public const TABLE = 'glpi_plugin_grcmanager_managementreviewdossiers';

    public static function getTypeName($nb = 0)
    {
        return _n('Preparatory file', 'Preparatory files', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-file-analytics';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/managementreview.dossier.php';
    }

    public static function canView(): bool
    {
        return ManagementReview::canView();
    }

    /**
     * Titre et résumé de chaque section, avec nos mots (pas le texte de la norme).
     *
     * @return array<string, array{title: string, summary: string}>
     */
    public static function getSectionLabels(): array
    {
        return [
            'previous_actions' => [
                'title'   => __('Actions from previous reviews', 'grcmanager'),
                'summary' => __('Where the actions decided at earlier management reviews stand today.', 'grcmanager'),
            ],
            'isms_changes'     => [
                'title'   => __('Changes to the management system', 'grcmanager'),
                'summary' => __(
                    'Changes planned, approved or done during the period, their impact analysis and the review '
                        . 'after implementation.',
                    'grcmanager'
                ),
            ],
            'context'          => [
                'title'   => __('Context and interested parties', 'grcmanager'),
                'summary' => __(
                    'Internal and external issues and interested parties: what changed during the period and what '
                        . 'is overdue for review.',
                    'grcmanager'
                ),
            ],
            'regulatory_watch' => [
                'title'   => RegulatoryChange::getMenuName(),
                'summary' => __(
                    'Changes in the laws, regulations and customer requirements: what applies, what is still to '
                        . 'qualify and the actions in progress.',
                    'grcmanager'
                ),
            ],
            'nonconformities'  => [
                'title'   => __('Nonconformities and corrective actions', 'grcmanager'),
                'summary' => __(
                    'Findings raised and closed during the period, and corrective actions still open or late.',
                    'grcmanager'
                ),
            ],
            'measurement'      => [
                'title'   => __('Monitoring, measurement and incidents', 'grcmanager'),
                'summary' => __(
                    'Key risk indicators and information security incidents over the period.',
                    'grcmanager'
                ),
            ],
            'audits'           => [
                'title'   => __('Audit results', 'grcmanager'),
                'summary' => __('Internal audits completed during the period and what they found.', 'grcmanager'),
            ],
            'objectives'       => [
                'title'   => __('Objectives', 'grcmanager'),
                'summary' => __('Status of each objective and its latest measurement in the period.', 'grcmanager'),
            ],
            'risks'            => [
                'title'   => __('Risk assessment and treatment', 'grcmanager'),
                'summary' => __(
                    'Open risks by level, risks beyond appetite, and progress of the treatment plan.',
                    'grcmanager'
                ),
            ],
            'soa'              => [
                'title'   => __('Statement of Applicability', 'grcmanager'),
                'summary' => __(
                    'Implementation of the applicable controls and the latest approved version of the SoA.',
                    'grcmanager'
                ),
            ],
            'responsibilities' => [
                'title'   => __('Responsibility matrix', 'grcmanager'),
                'summary' => __(
                    'Approved version of the matrix, changes since, review due date, alerts and acknowledgement '
                        . 'by the people assigned.',
                    'grcmanager'
                ),
            ],
            'resources'        => [
                'title'   => __('ISMS resources', 'grcmanager'),
                'summary' => __(
                    'Budget and staff granted for the year, and what the treatment actions and the controls need.',
                    'grcmanager'
                ),
            ],
            'improvement'      => [
                'title'   => __('Opportunities for improvement', 'grcmanager'),
                'summary' => __('Maturity score over the period and consistency gaps still to fix.', 'grcmanager'),
            ],
        ];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof ManagementReview || $item->isNewItem() || !ManagementReview::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(1),
            countElementsInTable(self::TABLE, ['plugin_grcmanager_managementreviews_id' => $item->getID()]),
            null,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof ManagementReview || $item->isNewItem()) {
            return false;
        }
        $reviewId = (int) $item->getID();
        $canEdit = $item->can($reviewId, UPDATE);
        $actions = ManagementReviewAction::getForReview($reviewId);
        $period = Rules::defaultPeriod(
            $item->previousReviewDate(),
            $item->fields['review_date'] ?? null,
            date('Y-m-d')
        );
        $labels = self::getSectionLabels();
        $sections = [];
        // Issue #1505 (lot 3) : sections des normes de la revue.
        $keys = self::withinReviewStandards($item, static fn (): array => self::sections());
        foreach ($keys as $key => [$clause, $icon]) {
            $sections[] = ['clause' => $clause, 'icon' => $icon] + $labels[$key];
        }

        TemplateRenderer::getInstance()->display('@grcmanager/management_review_dossier_tab.html.twig', [
            'review_id'       => $reviewId,
            'can_edit'        => $canEdit,
            'dossier_action'  => self::getFormURL(),
            'action_url'      => ManagementReviewAction::getFormURL(),
            'period'          => $period,
            'sections'        => $sections,
            // Issue #1865 : montants du budget du SMSI, sur demande et avec leur droit.
            'can_amounts'     => isset($keys['resources'])
                && IsmsResources::canView() && IsmsResources::canSeeAmounts(),
            'standards'       => self::standardLabels($item),
            'dossiers'        => self::history($reviewId),
            'actions'         => $actions,
            'summary'         => Rules::actionSummary($actions, date('Y-m-d')),
            'statuses'        => ManagementReviewAction::getStatuses(),
            'new_decisions'   => count(Rules::newDecisionLines(
                Rules::decisionLines((string) ($item->fields['decisions'] ?? '')),
                array_column($actions, 'description')
            )),
            'user_dropdown'   => $canEdit ? User::dropdown([
                'name'    => 'users_id',
                'right'   => 'all',
                'display' => false,
                'width'   => '100%',
            ]) : '',
        ]);

        return true;
    }

    /**
     * Dossiers déjà générés pour la revue, le plus récent d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(int $reviewId): array
    {
        global $DB;

        $rows = [];
        $dossiers = array_values(iterator_to_array($DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['plugin_grcmanager_managementreviews_id' => $reviewId],
            'ORDER' => 'id DESC',
        ])));
        $linked = new LinkedItems();
        $documents = (new DocumentState($linked))->load(array_column($dossiers, 'documents_id'));
        foreach ($dossiers as $row) {
            $documentsId = (int) $row['documents_id'];
            $document = $linked->get(Document::class, $documentsId);
            $rows[] = [
                'id'           => (int) $row['id'],
                'date'         => (string) $row['date_creation'],
                'period_start' => (string) $row['period_start'],
                'period_end'   => (string) $row['period_end'],
                'author'       => (int) $row['users_id'] > 0 ? getUserName((int) $row['users_id']) : '',
                'sha256'       => (string) $row['sha256'],
                'filename'     => (string) ($document->fields['filename'] ?? ''),
                'document'     => $document !== null ? $documents->download($documentsId) : null,
            ];
        }

        return $rows;
    }

    /**
     * Données du dossier, section par section, avec les droits et les entités de la session.
     * $withAmounts (issue #1865) : reprendre les montants du budget du SMSI, si la personne les lit.
     *
     * @return array<string, mixed>
     */
    public static function collect(
        ManagementReview $review,
        string $start,
        string $end,
        bool $withAmounts = false
    ): array {
        // Issue #1554 : chiffres et listes limités au périmètre de la revue, pas à toute la session.
        // Issue #1505 (lot 3) : et aux normes de la revue.
        return self::withinReviewPerimeter(
            $review,
            static fn (): array => self::withinReviewStandards(
                $review,
                static fn (): array => self::collectInScope($review, $start, $end, $withAmounts)
            )
        );
    }

    /**
     * Issue #1505 (lot 3) : appelle $callback avec les normes de la session limitées à celles de la
     * revue (StandardRights::withinStandards()) : cartes, listes et calculs ne reprennent que les
     * objets de ces normes et ceux sans rattachement. Revue sans rattachement : rien ne change.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function withinReviewStandards(ManagementReview $review, callable $callback): mixed
    {
        return StandardRights::withinStandards(
            ItemStandard::of(ManagementReview::class, (int) $review->getID()),
            $callback
        );
    }

    /**
     * Issue #1505 (lot 3) : sections du dossier pour les normes en cours (dans withinReviewStandards()) ;
     * celles du SMSI seulement avec l'accès à ISO 27001.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private static function sections(): array
    {
        return Rules::sectionsFor(StandardRights::has(StandardRules::ISO27001));
    }

    /**
     * Issue #1505 (lot 3) : libellés des normes de la revue (vide sans rattachement).
     *
     * @return list<string>
     */
    public static function standardLabels(ManagementReview $review): array
    {
        return array_map(
            static fn (string $standard): string => ActiveStandards::label($standard),
            ItemStandard::of(ManagementReview::class, (int) $review->getID())
        );
    }

    /**
     * Issue #1554 : appelle $callback avec les entités de la session limitées au périmètre de la
     * revue : son entité et ses sous-entités (une revue de l'entité racine couvre toute
     * l'organisation, une revue d'une filiale ne voit ni sa mère ni ses sœurs). La session est
     * toujours rétablie.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function withinReviewPerimeter(ManagementReview $review, callable $callback): mixed
    {
        if (!isset($_SESSION['glpiactiveentities'])) {
            return $callback();
        }
        $entityId = (int) ($review->fields['entities_id'] ?? 0);
        $saved = [$_SESSION['glpiactiveentities'], $_SESSION['glpiactiveentities_string'] ?? null];
        $active = array_map('intval', array_values((array) $saved[0]));
        // Entités de la session situées dans le périmètre : la revue elle-même, ou une entité dont
        // elle est un ancêtre.
        $perimeter = array_values(array_filter(
            $active,
            static fn (int $id): bool => $id === $entityId
                || in_array($entityId, array_map('intval', getAncestorsOf(Entity::getTable(), $id)), true)
        ));
        $scope = Rules::perimeterScope($active, $perimeter);
        $_SESSION['glpiactiveentities'] = array_combine($scope, $scope);
        $_SESSION['glpiactiveentities_string'] = "'" . implode("', '", $scope) . "'";
        try {
            return $callback();
        } finally {
            $_SESSION['glpiactiveentities'] = $saved[0];
            if ($saved[1] === null) {
                unset($_SESSION['glpiactiveentities_string']);
            } else {
                $_SESSION['glpiactiveentities_string'] = $saved[1];
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function collectInScope(
        ManagementReview $review,
        string $start,
        string $end,
        bool $withAmounts
    ): array {
        $labels = self::getSectionLabels();
        $builders = [
            'previous_actions' => static fn (): ?array => self::previousActions($review, $start, $end),
            'isms_changes'     => static fn (): ?array => IsmsChange::managementReviewSummary($start, $end),
            'context'          => static fn (): ?array => self::context($start),
            'regulatory_watch' => static fn (): ?array => RegulatoryChange::managementReviewSummary($start, $end),
            'nonconformities'  => static fn (): ?array => self::nonconformities($start, $end),
            'measurement'      => static fn (): ?array => self::measurement($start, $end),
            'audits'           => static fn (): ?array => self::audits($start, $end),
            'objectives'       => static fn (): ?array => self::objectives($review, $start, $end),
            'risks'            => static fn (): ?array => self::risks($start, $end),
            'soa'              => static fn (): ?array => self::soa(),
            'responsibilities' => static fn (): ?array => ResponsibilityVersion::managementReviewSummary(),
            'resources'        => static fn (): ?array => IsmsResources::managementReviewSummary($end, $withAmounts),
            'improvement'      => static fn (): ?array => self::improvement($start, $end),
        ];
        $sections = [];
        foreach (self::sections() as $key => [$clause, $icon]) {
            $data = $builders[$key]();
            $sections[] = [
                'key'      => $key,
                'clause'   => $clause,
                'icon'     => $icon,
                'title'    => $labels[$key]['title'],
                'summary'  => $labels[$key]['summary'],
                'included' => $data !== null,
                'data'     => $data ?? [],
            ];
        }
        // Issue #536, lot 3 : périmètre de la revue (son entité), non celui de la session. Issue #1554 :
        // les sous-entités en font partie (withinReviewPerimeter()).
        $entityId = (int) ($review->fields['entities_id'] ?? EntityPerimeter::activeEntity());
        $recursive = countElementsInTable(Entity::getTable(), ['entities_id' => $entityId]) > 0;

        return [
            'review'    => [
                'title'     => (string) $review->fields['title'],
                'date'      => Html::convDate($review->fields['review_date'] ?? null),
                'status'    => ManagementReview::getStatuses()[$review->fields['status'] ?? ''] ?? '',
                'attendees' => array_values(array_map(
                    static fn (int $id): string => getUserName($id),
                    array_keys(ManagementReview::getAttendees((int) $review->getID()))
                )),
                'agenda'    => (string) ($review->fields['agenda'] ?? ''),
            ],
            'period'    => ['start' => Html::convDate($start), 'end' => Html::convDate($end)],
            'perimeter' => Dropdown::getDropdownName(Entity::getTable(), $entityId)
                . ($recursive ? ' ' . __('(and sub-entities)', 'grcmanager') : ''),
            'standards' => self::standardLabels($review),
            'author'    => getUserName((int) Session::getLoginUserID()),
            'sections'  => $sections,
        ];
    }

    /**
     * 9.3.2 a : actions décidées lors des revues précédentes.
     *
     * @return array<string, mixed>|null
     */
    private static function previousActions(ManagementReview $review, string $start, string $end): ?array
    {
        if (!ManagementReview::canView()) {
            return null;
        }
        $actions = ManagementReviewAction::fromPreviousReviews($review);
        // Les actions encore ouvertes, et celles terminées pendant la période.
        $listed = array_values(array_filter(
            $actions,
            static fn (array $a): bool => $a['status'] !== 'done'
                || Rules::inPeriod($a['completion_date'], $start, $end)
        ));

        return [
            'summary' => Rules::actionSummary($actions, date('Y-m-d')),
            'actions' => array_map(static fn (array $a): array => $a + [
                'due_label'        => $a['due_date'] ? Html::convDate($a['due_date']) : '',
                'completion_label' => $a['completion_date'] ? Html::convDate($a['completion_date']) : '',
            ], $listed),
        ];
    }

    /**
     * 9.3.2 b, c et e : enjeux et parties intéressées (ContextItem::summary()).
     *
     * @return array<string, mixed>|null
     */
    private static function context(string $start): ?array
    {
        return ContextItem::canView() ? ContextItem::summary($start) : null;
    }

    /**
     * 9.3.2 d 1 : non-conformités et actions correctives.
     *
     * @return array<string, mixed>|null
     */
    private static function nonconformities(string $start, string $end): ?array
    {
        if (!Nonconformity::canView()) {
            return null;
        }
        $table = Nonconformity::getTable();
        // Issue #1592 : constats des entités et des normes de la session.
        $scope = ItemStandard::perimeter(Nonconformity::class, $table);
        $raised = [];
        foreach (Nonconformity::getFindingTypes() as $type => $label) {
            $raised[] = ['label' => $label, 'number' => countElementsInTable($table, array_merge([
                'finding_type'  => $type,
                'date_creation' => ['>=', $start . ' 00:00:00'],
            ], [['date_creation' => ['<=', $end . ' 23:59:59']]], $scope))];
        }

        return [
            'raised'   => $raised,
            'verified' => countElementsInTable($table, array_merge([
                'status'                    => 'verified',
                'closure_verification_date' => ['>=', $start],
            ], [['closure_verification_date' => ['<=', $end]]], $scope)),
            // Issue #2060 : vérifications qui ont jugé les actions non efficaces.
            'ineffective' => EffectivenessReview::countIneffective($start, $end),
            'open'     => (int) self::card('openNonconformitiesCount')['number'],
            'overdue'  => (int) self::card('overdueCapaCount')['number'],
            'trend'    => self::trendFromSnapshots(1, $start, $end),
        ];
    }

    /**
     * 9.3.2 d 2 : indicateurs de risque (KRI) et incidents de sécurité de la période.
     *
     * @return array<string, mixed>|null
     */
    private static function measurement(string $start, string $end): ?array
    {
        $kri = Cards::canShow('riskIndicatorsByStatus') ? self::card('riskIndicatorsByStatus')['data'] : null;
        $incidents = null;
        if (Cards::canShow('incidentsTotal')) {
            $params = ['apply_filters' => ['dates' => [$start, $end]]];
            $incidents = [
                'total'       => (int) self::card('incidentsTotal', $params)['number'],
                'by_severity' => array_values(array_filter(
                    (array) self::card('bySeverity', $params)['data'],
                    static fn (mixed $row): bool => is_array($row) && isset($row['label'], $row['number'])
                )),
                'open_now'    => (int) self::card('open')['number'],
            ];
        }
        if ($kri === null && $incidents === null) {
            return null;
        }

        return ['kri' => $kri, 'incidents' => $incidents];
    }

    /**
     * 9.3.2 d 3 : audits internes terminés pendant la période et leurs constats.
     *
     * @return array<string, mixed>|null
     */
    private static function audits(string $start, string $end): ?array
    {
        global $DB;

        if (!Audit::canView()) {
            return null;
        }
        $completed = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title', 'actual_date', 'conclusion'],
                'FROM'   => Audit::getTable(),
                'WHERE'  => array_merge([
                    'status'      => 'completed',
                    'actual_date' => ['>=', $start],
                ], [['actual_date' => ['<=', $end]]], ItemStandard::perimeter(Audit::class, Audit::getTable())),
                'ORDER'  => 'actual_date ASC',
            ]) as $row
        ) {
            $findings = Audit::getFindings((int) $row['id']);
            $completed[(int) $row['id']] = [
                'title'      => (string) $row['title'],
                'date'       => Html::convDate($row['actual_date']),
                'conclusion' => (string) ($row['conclusion'] ?? ''),
                'findings'   => count($findings),
                'by_type'    => array_count_values(array_column($findings, 'type')),
            ];
        }
        // Issue #773 : date de remise du rapport à la direction et destinataire.
        $deliveries = AuditProgramme::deliveriesFor(array_keys($completed));
        foreach ($completed as $auditId => &$audit) {
            $audit['delivery'] = $deliveries[$auditId] ?? null;
        }
        unset($audit);
        $statuses = Audit::getStatuses();

        return [
            'completed' => array_values($completed),
            'by_status' => array_map(static fn (array $row): array => [
                'label'  => $statuses[$row['label']] ?? (string) $row['label'],
                'number' => (int) $row['number'],
            ], (array) self::card('auditsByStatus')['data']),
        ];
    }

    /**
     * 9.3.2 d 4 : objectifs de sécurité, statut et dernière mesure de la période.
     *
     * @return array<string, mixed>|null
     */
    private static function objectives(ManagementReview $review, string $start, string $end): ?array
    {
        global $DB;

        if (!Objective::canView()) {
            return null;
        }
        $statuses = Objective::getStatuses();
        $discussed = ManagementReview::getLinkedObjectiveIds((int) $review->getID());
        $objectives = [];
        // Issues #536 (lot 3) et #1592 : objectifs des entités et des normes de la session.
        foreach (
            $DB->request([
                'FROM'  => Objective::getTable(),
                'WHERE' => ItemStandard::perimeter(Objective::class, Objective::getTable()),
                'ORDER' => 'title ASC',
            ]) as $row
        ) {
            $inPeriod = array_values(array_filter(
                ObjectiveMeasurement::getMeasurements((int) $row['id']),
                static fn (array $m): bool => Rules::inPeriod($m['measurement_date'] ?? null, $start, $end)
            ));
            $last = $inPeriod === [] ? null : $inPeriod[count($inPeriod) - 1];
            $objectives[] = [
                'title'        => (string) $row['title'],
                'status'       => (string) $row['status'],
                'status_label' => $statuses[$row['status']] ?? (string) $row['status'],
                'target'       => $row['target_value'] !== null
                    ? (string) (float) $row['target_value']
                    : (string) ($row['target_description'] ?? ''),
                'target_date'  => Html::convDate($row['target_date']),
                'measurements' => count($inPeriod),
                'last_value'   => $last !== null && $last['value'] !== null ? (string) (float) $last['value'] : '',
                'last_date'    => $last !== null ? Html::convDate($last['measurement_date']) : '',
                'discussed'    => in_array((int) $row['id'], $discussed, true),
            ];
        }

        return [
            'objectives' => $objectives,
            'by_status'  => array_map(static fn (array $row): array => [
                'label'  => $statuses[$row['label']] ?? (string) $row['label'],
                'number' => (int) $row['number'],
            ], (array) self::card('objectivesByStatus')['data']),
        ];
    }

    /**
     * 9.3.2 f : résultats de l'appréciation des risques et avancement du plan de traitement.
     *
     * @return array<string, mixed>|null
     */
    private static function risks(string $start, string $end): ?array
    {
        if (!Cards::canShow('openRisksCount') || !Risk::canView()) {
            return null;
        }
        $levels = Risk::getRiskLevels();
        $table = Risk::getTable();

        return [
            'open'             => (int) self::card('openRisksCount')['number'],
            'by_level'         => array_map(static fn (array $row): array => [
                'key'    => (string) $row['label'],
                'label'  => $levels[$row['label']] ?? (string) $row['label'],
                'number' => (int) $row['number'],
            ], (array) self::card('risksByLevel')['data']),
            'identified'       => countElementsInTable($table, array_merge(
                ['date_creation' => ['>=', $start . ' 00:00:00']],
                [['date_creation' => ['<=', $end . ' 23:59:59']]],
                EntityPerimeter::criteria($table)
            )),
            'above_appetite'   => (int) self::card('risksAboveAppetiteCount')['number'],
            'above_tolerance'  => (int) self::card('risksAboveToleranceCount')['number'],
            'overdue_actions'  => (int) self::card('overdueTreatmentActionsCount')['number'],
            'without_plan'     => (int) self::card('risksMissingTreatmentPlanCount')['number'],
            'trend'            => self::trendFromSnapshots(0, $start, $end),
        ];
    }

    /**
     * 9.3.2 f : état de la SoA et dernière version approuvée.
     *
     * @return array<string, mixed>|null
     */
    private static function soa(): ?array
    {
        if (!Control::canView()) {
            return null;
        }
        $statuses = Control::getImplementationStatuses();
        $approved = SoaVersion::latest('approved');

        return [
            'by_status' => array_map(static fn (array $row): array => [
                'label'  => $statuses[$row['label']] ?? (string) $row['label'],
                'number' => (int) $row['number'],
            ], (array) self::card('soaByImplementationStatus')['data']),
            'approved'  => $approved === null ? null : [
                'version' => (int) $approved['version'],
                'date'    => Html::convDateTime($approved['date_answered'] ?? $approved['date_mod'] ?? null),
                'changed' => (string) $approved['fingerprint'] !== SoaVersion::currentFingerprint(),
            ],
        ];
    }

    /**
     * 9.3.2 g : score de maturité sur la période et écarts de cohérence à corriger.
     *
     * @return array<string, mixed>|null
     */
    private static function improvement(string $start, string $end): ?array
    {
        if (!Maturity::canView()) {
            return null;
        }
        $current = Maturity::current();
        $history = [];
        foreach (Maturity::history() as $row) {
            $history[$row['month']] = $row['score'];
        }
        $history = Rules::monthsInPeriod($history, $start, $end);
        $first = $history === [] ? null : (int) reset($history);
        $consistency = null;
        if (ConsistencyCheck::canView()) {
            $summary = ConsistencyCheck::summarize(ConsistencyCheck::run());
            $consistency = ['gaps' => $summary['gaps'], 'score' => $summary['score']];
        }

        return [
            'score'       => $current['score'],
            'level'       => Maturity::getLevelLabels()[$current['level']] ?? '',
            'history'     => $history,
            'trend'       => Rules::trend($first, $current['score']),
            'consistency' => $consistency,
        ];
    }

    /**
     * Tendance d'un indicateur mensuel du tableau de bord (0 : risques ouverts, 1 : non-conformités
     * ouvertes), du premier mois enregistré de la période au dernier. Null sans le droit de lire
     * les tendances ou sans relevé.
     *
     * @return array{first_month: string, first: int, last_month: string, last: int,
     *     direction: string, delta: int}|null
     */
    private static function trendFromSnapshots(int $series, string $start, string $end): ?array
    {
        if (!Cards::canShow('monthlyTrend')) {
            return null;
        }
        $data = (array) (self::card('monthlyTrend')['data'] ?? []);
        $values = [];
        foreach ((array) ($data['labels'] ?? []) as $i => $month) {
            if (isset($data['series'][$series]['data'][$i])) {
                $values[(string) $month] = (int) $data['series'][$series]['data'][$i];
            }
        }
        $values = Rules::monthsInPeriod($values, $start, $end);
        if (count($values) < 2) {
            return null;
        }
        $months = array_keys($values);
        $firstMonth = $months[0];
        $lastMonth = $months[count($months) - 1];
        $trend = Rules::trend($values[$firstMonth], $values[$lastMonth]);

        return $trend === null ? null : [
            'first_month' => $firstMonth,
            'first'       => $values[$firstMonth],
            'last_month'  => $lastMonth,
            'last'        => $values[$lastMonth],
        ] + $trend;
    }

    /**
     * Carte du tableau de bord, avec les droits de la session (SecuredDashboardCards : une carte
     * que l'utilisateur ne peut pas voir revient vide).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function card(string $name, array $params = []): array
    {
        return Cards::__callStatic($name, [$params]);
    }

    public static function render(ManagementReview $review, string $start, string $end): string
    {
        return self::renderData(self::collect($review, $start, $end));
    }

    /**
     * @param array<string, mixed> $data données de collect()
     */
    private static function renderData(array $data): string
    {
        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/management_review_dossier.html.twig', [
            // Titre court : l'en-tête fixe du PDF n'a la place que d'une ligne (titre de la revue dans le corps).
            'report_title'       => __('Management review preparatory file', 'grcmanager'),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
        ] + $data);
    }

    /**
     * Génère le dossier, l'archive sur la revue et enregistre sa période et son empreinte. Renvoie
     * l'identifiant du dossier, 0 en cas d'échec.
     */
    public static function generate(
        ManagementReview $review,
        string $start,
        string $end,
        bool $withAmounts = false
    ): int {
        global $DB;

        $period = Rules::normalizePeriod($start, $end);
        if ($period === null || $review->isNewItem()) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $data = self::collect($review, $period['start'], $period['end'], $withAmounts);
        $pdf = PdfRenderer::renderHtmlToPdf(self::renderData($data));
        $fileName = Rules::fileName((int) $review->getID(), $now);
        if (file_put_contents(GLPI_TMP_DIR . '/' . $fileName, $pdf) === false) {
            return 0;
        }
        // Document::add() empile des messages techniques sans intérêt pour l'utilisateur.
        $messagesBefore = $_SESSION['MESSAGE_AFTER_REDIRECT'] ?? [];
        $documentsId = (int) (new Document())->add([
            'name'          => sprintf(
                __('Management review preparatory file - %1$s (%2$s to %3$s)', 'grcmanager'),
                $review->fields['title'],
                Html::convDate($period['start']),
                Html::convDate($period['end'])
            ),
            // Issue #536, lot 3 : document dans l'entité de la revue, non récursif, lisible seulement
            // par qui peut lire la revue (RestrictedDocument), jamais avec le seul droit Documents
            // des sous-entités (même règle que les versions de la SoA et des politiques).
            'entities_id'   => (int) ($review->fields['entities_id'] ?? 0),
            'is_recursive'  => 0,
            '_filename'     => [$fileName],
            '_tag_filename' => [$fileName],
        ]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = $messagesBefore;
        if ($documentsId <= 0) {
            return 0;
        }
        // Réservé avant d'être lié à la revue.
        RestrictedDocument::register($documentsId, $review);
        (new Document_Item())->add([
            'documents_id' => $documentsId,
            'itemtype'     => ManagementReview::class,
            'items_id'     => (int) $review->getID(),
        ]);

        $DB->insert(self::TABLE, [
            'plugin_grcmanager_managementreviews_id' => (int) $review->getID(),
            'documents_id'                           => $documentsId,
            'sha256'                                 => hash('sha256', $pdf),
            'period_start'                           => $period['start'],
            'period_end'                             => $period['end'],
            'users_id'                               => (int) Session::getLoginUserID(),
            'date_creation'                          => $now,
        ]);
        $dossierId = (int) $DB->insertId();
        // Issue #1554 : parties présentes, dont le droit est exigé à la lecture du PDF.
        $DB->updateOrInsert(
            ArchivedReportRightsTables::PARTS,
            ['parts' => json_encode(Rules::includedParts($data['sections']))],
            ['documents_id' => $documentsId]
        );

        return $dossierId;
    }

    /**
     * Issue #1554 : droit qui ouvre chaque partie d'un dossier archivé (le même que celui qui la remplit
     * à la génération, sans dépendre des modules actifs à la lecture).
     */
    public static function canReadPart(string $part): bool
    {
        return match ($part) {
            'context'                           => (bool) ContextItem::canView(),
            'regulatory_watch'                  => (bool) RegulatoryChange::canView(),
            'isms_changes'                      => (bool) IsmsChange::canView(),
            'nonconformities'                   => (bool) Nonconformity::canView(),
            'measurement.kri', 'risks', 'trend' => (bool) Risk::canView(),
            'measurement.incidents'             => (bool) \PluginGrcmanagerSecurityIncident::canView(),
            'audits'                            => (bool) Audit::canView(),
            'objectives'                        => (bool) Objective::canView(),
            'soa'                               => (bool) Control::canView(),
            'responsibilities'                  => (bool) ResponsibilityActivity::canView(),
            'resources'                         => IsmsResources::canView(),
            Rules::PART_RESOURCES_AMOUNTS       => IsmsResources::canSeeAmounts(),
            'improvement'                       => (bool) Maturity::canView(),
            'improvement.consistency'           => (bool) ConsistencyCheck::canView(),
            default                             => false,
        };
    }

    /**
     * Issue #1554 : un dossier archivé (Document) se lit avec la lecture de la revue et le droit de
     * chacune de ses parties. Un dossier archivé avant l'enregistrement de ses parties les exige toutes.
     */
    public static function canReadArchive(int $documentsId, int $reviewId): bool
    {
        global $DB;

        if (!(new ManagementReview())->can($reviewId, READ)) {
            return false;
        }
        $row = $DB->request([
            'SELECT' => ['parts'],
            'FROM'   => ArchivedReportRightsTables::PARTS,
            'WHERE'  => ['documents_id' => $documentsId],
            'LIMIT'  => 1,
        ])->current();
        $json = is_array($row) && $row['parts'] !== null ? (string) $row['parts'] : null;
        foreach (Rules::storedParts($json) as $part) {
            if (!self::canReadPart($part)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Purge d'une revue : l'historique des dossiers part avec elle (les Documents restent, comme
     * tout document GLPI détaché de son élément).
     */
    public static function purgeForReview(int $reviewId): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['plugin_grcmanager_managementreviews_id' => $reviewId]);
    }
}
