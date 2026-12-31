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
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Compliance\ComplianceAuditScore;
use GlpiPlugin\Grcmanager\Services\Consistency\ConsistencyRules;
use GlpiPlugin\Grcmanager\Services\Control\ControlAutoTestRules;
use GlpiPlugin\Grcmanager\Services\Control\ControlBlockerRules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\ControlTestRules;
use GlpiPlugin\Grcmanager\Services\Control\SentinelOneEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Control\SoaApprovalLogic;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyApprovalRules;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use Html;
use Session;

/**
 * Issue #867 : ce qui empêche chaque mesure de la SoA d'être conforme, en une seule liste.
 *
 * - onglet « Ce qui bloque cette mesure » de la fiche d'une mesure ;
 * - vue globale « Mesures bloquées » (sous-page de la rubrique Conformité), triable.
 *
 * Rien n'est recalculé : les écarts viennent des contrôles de cohérence (ConsistencyCheck : preuves
 * manquantes ou expirées, dérogations expirées, politiques non revues, justifications), des tests
 * d'efficacité (dernier résultat, échéance du plan de test), des non-conformités ouvertes, du statut
 * des politiques et des contrôles techniques automatiques (ComplianceAudit, couverture Wazuh et
 * SentinelOne), des preuves Docker Inventory et AssetSign (ControlBlockerEvidence) et des approbations
 * (politiques, SoA). La SoA non approuvée concerne toutes les mesures : elle est signalée une fois, à
 * part (soaBlockers()), sans rendre chaque mesure « bloquée ». Chaque ligne renvoie à l'écran à
 * corriger. Lecture seule : rien n'est modifié.
 *
 * Droits : lecture de la SoA ; chaque source garde ses propres droits et un élément que la personne
 * ne peut pas lire (droit, entité) n'est jamais cité.
 */
class ControlBlocker extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::CONTROL;

    public static function getTypeName($nb = 0)
    {
        return _n('Blocked control', 'Blocked controls', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-barrier-block';
    }

    public static function canView(): bool
    {
        return Control::canView();
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/controlblocker.php';
    }

    /** Sous-page de la rubrique « Conformité » (Menu::sections()). */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public static function getControlTabURL(int $controlsId): string
    {
        return TabLink::forItem(Control::class, $controlsId, self::class);
    }

    /**
     * @return array<string, array{label: string, icon: string}>
     */
    public static function getCategories(): array
    {
        $categories = [
            Rules::CATEGORY_TECHNICAL     => [__('Technical check', 'grcmanager'), 'ti-cpu'],
            Rules::CATEGORY_EVIDENCE      => [__('Evidence', 'grcmanager'), 'ti-file-certificate'],
            Rules::CATEGORY_POLICY        => [__('Policy', 'grcmanager'), 'ti-file-text'],
            Rules::CATEGORY_TEST          => [__('Effectiveness test', 'grcmanager'), 'ti-checklist'],
            Rules::CATEGORY_NONCONFORMITY => [__('Nonconformity', 'grcmanager'), 'ti-alert-circle'],
            Rules::CATEGORY_WAIVER        => [__('Waiver', 'grcmanager'), 'ti-hourglass-off'],
            Rules::CATEGORY_SOA           => [__('Statement of Applicability', 'grcmanager'), 'ti-list-check'],
        ];

        return array_map(static fn (array $c): array => ['label' => $c[0], 'icon' => $c[1]], $categories);
    }

    /**
     * Gravités, de la plus haute à la plus basse (libellés et icônes des contrôles de cohérence).
     *
     * @return array<string, array{label: string, class: string, icon: string}>
     */
    public static function getSeverityStyles(): array
    {
        $classes = [
            ConsistencyRules::SEVERITY_HIGH   => 'bg-danger-subtle text-danger-emphasis',
            ConsistencyRules::SEVERITY_MEDIUM => 'bg-orange-subtle text-orange-emphasis',
            ConsistencyRules::SEVERITY_LOW    => 'bg-warning-subtle text-warning-emphasis',
        ];
        $styles = [];
        foreach (ConsistencyCheck::getSeverities() as $key => $severity) {
            $styles[$key] = ['class' => $classes[$key] ?? 'bg-secondary-subtle text-secondary-emphasis'] + $severity;
        }

        return $styles;
    }

    // ---------------------------------------------------------------------------------------------
    // Collecte
    // ---------------------------------------------------------------------------------------------

    /**
     * Mesures et leurs blocages : une seule mesure ($controlId), sinon la SoA de l'entité active.
     *
     * @return array<int, array{control: array<string, mixed>, blockers: list<array<string, mixed>>}>
     */
    public static function collect(?int $controlId = null, ?string $today = null): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $today ??= substr((string) (Session::getCurrentTime() ?? date('Y-m-d H:i:s')), 0, 10);
        $where = $controlId !== null ? ['id' => $controlId] : EntityPerimeter::controlCriteria();
        $item = new Control();
        $controls = [];
        $byCode = [];
        foreach ($DB->request(['FROM' => Control::getTable(), 'WHERE' => $where]) as $row) {
            if (!EntityPerimeter::canRow($item, $row)) {
                continue;
            }
            $controls[(int) $row['id']] = ['control' => $row, 'blockers' => []];
            $byCode[(string) $row['code']][] = (int) $row['id'];
        }
        if ($controls === []) {
            return [];
        }

        $add = static function (array $ids, array $blocker) use (&$controls): void {
            foreach ($ids as $id) {
                if (isset($controls[$id])) {
                    $controls[$id]['blockers'][] = $blocker;
                }
            }
        };
        $applicable = static fn (int $id): bool => ConsistencyRules::isApplicable($controls[$id]['control']);

        $ncControls = self::nonconformityControls($byCode);
        self::addConsistencyGaps($today, $byCode, $ncControls, $add);
        self::addTests($controls, $today, $add);
        self::addNonconformities($ncControls, $today, $add);
        self::addPolicies($byCode, $add);
        self::addTechnicalChecks($byCode, $applicable, $add);
        self::addCoverage($byCode, $applicable, $add);
        self::addPluginEvidence($byCode, $applicable, $today, $add);
        self::addAutoTests(array_values(array_filter(array_keys($controls), $applicable)), $add);

        foreach ($controls as $id => $entry) {
            $controls[$id]['blockers'] = Rules::sortBlockers($entry['blockers']);
        }

        return $controls;
    }

    /**
     * @return array<string, mixed>
     */
    private static function blocker(
        string $category,
        string $severity,
        string $name,
        string $detail,
        string $url,
        string $fix = ''
    ): array {
        return [
            'category' => $category,
            'severity' => $severity,
            'name'     => $name,
            'detail'   => $detail,
            'url'      => $url,
            'fix'      => $fix,
        ];
    }

    /**
     * Écarts des contrôles de cohérence rattachés à une mesure : la mesure elle-même, ses preuves,
     * ses dérogations ; une politique (ou sa preuve, sa dérogation) bloque la mesure A.5.1.
     *
     * @param array<string, list<int>> $byCode
     * @param array<int, list<int>> $ncControls
     */
    private static function addConsistencyGaps(string $today, array $byCode, array $ncControls, callable $add): void
    {
        global $DB;

        $results = ConsistencyCheck::run($today, array_keys(Rules::CONSISTENCY_RULES));
        $texts = ConsistencyCheck::getRuleTexts();
        $policyControls = $byCode[Rules::POLICY_CONTROL] ?? [];

        $waiverIds = [];
        foreach ($results['waiver_expired']['gaps'] ?? [] as $gap) {
            $waiverIds[] = (int) $gap['id'];
        }
        $waivers = [];
        if ($waiverIds !== []) {
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'plugin_grcmanager_controls_id', 'plugin_grcmanager_policies_id'],
                    'FROM'   => Waiver::getTable(),
                    'WHERE'  => ['id' => $waiverIds],
                ]) as $row
            ) {
                $waivers[(int) $row['id']] = $row;
            }
        }

        foreach (Rules::CONSISTENCY_RULES as $rule => $category) {
            $result = $results[$rule] ?? null;
            if ($result === null || !$result['evaluated']) {
                continue;
            }
            foreach ($result['gaps'] as $gap) {
                $id = (int) $gap['id'];
                $targets = match ((string) $gap['itemtype']) {
                    Control::class       => [$id],
                    Policy::class        => $policyControls,
                    Nonconformity::class => $ncControls[$id] ?? [],
                    Waiver::class        => isset($waivers[$id])
                        ? ((int) $waivers[$id]['plugin_grcmanager_controls_id'] > 0
                            ? [(int) $waivers[$id]['plugin_grcmanager_controls_id']]
                            : ((int) $waivers[$id]['plugin_grcmanager_policies_id'] > 0 ? $policyControls : []))
                        : [],
                    default              => [],
                };
                if ($targets === []) {
                    continue;
                }
                $isControl = $gap['itemtype'] === Control::class;
                $add($targets, self::blocker(
                    $category,
                    (string) $result['severity'],
                    $isControl ? (string) ($texts[$rule]['label'] ?? $rule) : (string) $gap['name'],
                    $isControl ? (string) $gap['detail'] : sprintf(
                        __('%1$s: %2$s', 'grcmanager'),
                        (string) ($texts[$rule]['label'] ?? $rule),
                        (string) $gap['detail']
                    ),
                    // Pas de preuve valide : l'onglet Documents de la mesure.
                    $rule === 'control_without_evidence'
                        ? TabLink::forItem(Control::class, $id, Document_Item::class)
                        : (string) $gap['url'],
                    (string) ($texts[$rule]['fix'] ?? '')
                ));
            }
        }
    }

    /**
     * Dernier test d'efficacité inefficace ou partiel, et test en retard sur le plan de test.
     *
     * @param array<int, array{control: array<string, mixed>, blockers: list<array<string, mixed>>}> $controls
     */
    private static function addTests(array $controls, string $today, callable $add): void
    {
        global $DB;

        if (!ControlTest::canView()) {
            return;
        }
        $latest = [];
        foreach (
            $DB->request([
                'FROM'  => ControlTest::getTable(),
                'WHERE' => ['plugin_grcmanager_controls_id' => array_keys($controls)],
                'ORDER' => ['test_date DESC', 'id DESC'],
            ]) as $row
        ) {
            $latest[(int) $row['plugin_grcmanager_controls_id']] ??= $row;
        }
        $results = ControlTest::getResults();
        foreach ($controls as $id => $entry) {
            $test = $latest[$id] ?? null;
            if ($test === null || !ConsistencyRules::isApplicable($entry['control'])) {
                continue;
            }
            $next = ControlTest::nextDueDate($entry['control'], $test);
            $blockers = Rules::testBlockers((string) $test['result'], ControlTestRules::dueStatus($next, $today));
            foreach ($blockers as $blocker) {
                $add([$id], self::blocker(
                    Rules::CATEGORY_TEST,
                    $blocker['severity'],
                    $blocker['kind'] === 'overdue'
                        ? __('Effectiveness test overdue', 'grcmanager')
                        : sprintf(
                            __('Last test: %s', 'grcmanager'),
                            $results[(string) $test['result']]['label'] ?? ''
                        ),
                    $blocker['kind'] === 'overdue'
                        ? sprintf(__('Next test was due on %s', 'grcmanager'), Html::convDate((string) $next))
                        : sprintf(__('Tested on %s', 'grcmanager'), Html::convDate((string) $test['test_date'])),
                    ControlTest::getControlTabURL($id),
                    $blocker['kind'] === 'overdue'
                        ? __('Test the control again and record the result.', 'grcmanager')
                        : __('Fix the weakness found by the test, then test the control again.', 'grcmanager')
                ));
            }
        }
    }

    /**
     * Mesures citées par chaque non-conformité des entités de la session : par sa référence
     * (« Clause ou mesure ») ou par le test inefficace qui l'a ouverte.
     *
     * @param array<string, list<int>> $byCode
     * @return array<int, list<int>> identifiant de la non-conformité => mesures
     */
    private static function nonconformityControls(array $byCode): array
    {
        global $DB;

        if (!Nonconformity::canView()) {
            return [];
        }
        $links = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'requirement_reference'],
                'FROM'   => Nonconformity::getTable(),
                'WHERE'  => array_merge(EntityPerimeter::criteria(Nonconformity::getTable()), [
                    ['NOT' => ['requirement_reference' => null]],
                    ['NOT' => ['requirement_reference' => '']],
                ]),
            ]) as $row
        ) {
            foreach ($byCode as $code => $ids) {
                if (Rules::referencesControl((string) $row['requirement_reference'], (string) $code)) {
                    $links[(int) $row['id']] = array_merge($links[(int) $row['id']] ?? [], $ids);
                }
            }
        }
        $controlIds = array_merge(...array_values($byCode));
        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_controls_id', 'plugin_grcmanager_nonconformities_id'],
                'FROM'   => ControlTest::getTable(),
                'WHERE'  => [
                    'plugin_grcmanager_controls_id'        => $controlIds,
                    'plugin_grcmanager_nonconformities_id' => ['>', 0],
                ],
            ]) as $row
        ) {
            $links[(int) $row['plugin_grcmanager_nonconformities_id']][] = (int) $row['plugin_grcmanager_controls_id'];
        }

        return array_map(static fn (array $ids): array => array_values(array_unique($ids)), $links);
    }

    /**
     * Non-conformités ouvertes rattachées à une mesure (lisibles par la personne).
     *
     * @param array<int, list<int>> $ncControls
     */
    private static function addNonconformities(array $ncControls, string $today, callable $add): void
    {
        global $DB;

        if ($ncControls === []) {
            return;
        }
        $grace = ConsistencyCheck::getSettings()['nonconformity_overdue']['threshold'] ?? 0;
        $grace = is_int($grace) ? $grace : 0;
        $open = $DB->request([
            'FROM'  => Nonconformity::getTable(),
            'WHERE' => ['id' => array_keys($ncControls), ['NOT' => ['status' => Nonconformity::CLOSED_STATUSES]]],
        ]);
        foreach (EntityPerimeter::readableRows(new Nonconformity(), $open) as $row) {
            $overdue = ConsistencyRules::nonconformityOverdue($row, $today, $grace);
            $add($ncControls[(int) $row['id']], self::blocker(
                Rules::CATEGORY_NONCONFORMITY,
                Rules::nonconformitySeverity((string) $row['severity'], $overdue),
                (string) $row['title'] !== ''
                    ? (string) $row['title']
                    : sprintf(__('%1$s (ID %2$d)', 'grcmanager'), Nonconformity::getTypeName(1), (int) $row['id']),
                $overdue
                    ? sprintf(__('Open, due on %s', 'grcmanager'), Html::convDate((string) $row['due_date']))
                    : __('Open', 'grcmanager'),
                Nonconformity::getFormURLWithID((int) $row['id']),
                __('Carry out the corrective action, then close the nonconformity.', 'grcmanager')
            ));
        }
    }

    /**
     * Politiques encore en brouillon : non approuvées, elles bloquent la mesure A.5.1. Une version
     * soumise aux approbateurs, ou refusée par eux, le dit : l'action n'est pas la même.
     *
     * @param array<string, list<int>> $byCode
     */
    private static function addPolicies(array $byCode, callable $add): void
    {
        global $DB;

        $targets = $byCode[Rules::POLICY_CONTROL] ?? [];
        if ($targets === [] || !Policy::canView()) {
            return;
        }
        $drafts = [
            'FROM'  => Policy::getTable(),
            'WHERE' => ['status' => PolicyLifecycle::STATUS_DRAFT],
            'ORDER' => 'title',
        ];
        $rows = [];
        foreach (EntityPerimeter::readableRows(new Policy(), $DB->request($drafts)) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        $versions = PolicyVersion::latestByPolicy(array_keys($rows));
        foreach ($rows as $id => $row) {
            $version = $versions[$id] ?? ['status' => ''];
            [$detail, $fix] = match ($version['status']) {
                PolicyApprovalRules::VERSION_PENDING => [
                    sprintf(
                        __('Awaiting approval since %s', 'grcmanager'),
                        Html::convDate(substr((string) $version['date_creation'], 0, 10))
                    ),
                    __('Remind the approvers who have not answered yet.', 'grcmanager'),
                ],
                PolicyApprovalRules::VERSION_REJECTED => [
                    __('Approval rejected', 'grcmanager'),
                    __('Take the reason for the rejection into account, then submit the policy again.', 'grcmanager'),
                ],
                default => [
                    __('Not approved yet', 'grcmanager'),
                    __('Have the policy approved by management.', 'grcmanager'),
                ],
            };
            $add($targets, self::blocker(
                Rules::CATEGORY_POLICY,
                ConsistencyRules::SEVERITY_MEDIUM,
                (string) $row['title'],
                $detail,
                Policy::getFormURLWithID($id),
                $fix
            ));
        }
    }

    /**
     * Issue #2007 : la SoA suivie par l'entité active n'est pas approuvée, ou a changé depuis. Vide si
     * la version en cours est approuvée, si la SoA est vide, sans le droit de lire ses versions ou si
     * ISO 27001 n'est pas une norme active.
     *
     * @return list<array<string, mixed>>
     */
    public static function soaBlockers(): array
    {
        global $CFG_GLPI;

        if (!self::canView() || !SoaVersion::canView()) {
            return [];
        }
        if (countElementsInTable(Control::getTable(), EntityPerimeter::controlCriteria()) === 0) {
            return [];
        }
        $approved = SoaVersion::latest(SoaApprovalLogic::VERSION_APPROVED);
        $state = SoaApprovalLogic::currentState(
            $approved !== null ? (string) $approved['fingerprint'] : null,
            SoaVersion::currentFingerprint()
        );
        if ($state === 'up_to_date') {
            return [];
        }
        $detail = $state === 'never_approved'
            ? __('Never approved', 'grcmanager')
            : sprintf(
                __('Changed since version %s was approved', 'grcmanager'),
                (string) ($approved['version'] ?? '')
            );
        $pending = SoaVersion::latest(SoaApprovalLogic::VERSION_PENDING);
        if ($pending !== null) {
            $detail = sprintf(
                __('%1$s. %2$s', 'grcmanager'),
                $detail,
                sprintf(
                    __('Awaiting approval since %s', 'grcmanager'),
                    Html::convDate(substr((string) $pending['date_creation'], 0, 10))
                )
            );
        }

        return [self::blocker(
            Rules::CATEGORY_SOA,
            $state === 'never_approved' ? ConsistencyRules::SEVERITY_HIGH : ConsistencyRules::SEVERITY_MEDIUM,
            __('Statement of Applicability not approved', 'grcmanager'),
            $detail,
            $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/soaapproval.php',
            $pending !== null
                ? __('Remind the approvers who have not answered yet.', 'grcmanager')
                : __('Submit the Statement of Applicability to management for approval.', 'grcmanager')
        )];
    }

    /**
     * Preuves des plugins Docker Inventory et AssetSign (issue #2007).
     *
     * @param array<string, list<int>> $byCode
     */
    private static function addPluginEvidence(
        array $byCode,
        callable $applicable,
        string $today,
        callable $add
    ): void {
        foreach ($byCode as $code => $ids) {
            $ids = array_values(array_filter($ids, $applicable));
            if ($ids === []) {
                continue;
            }
            foreach (ControlBlockerEvidence::forControl((string) $code, $today) as $blocker) {
                foreach ($ids as $id) {
                    $add([$id], ['url' => $blocker['url'] ?: Control::getFormURLWithID($id)] + $blocker);
                }
            }
        }
    }

    /**
     * Contrôles techniques automatiques rattachés aux mesures applicables, résultat partiel ou
     * inefficace (même calcul que l'onglet des tests).
     *
     * @param array<string, list<int>> $byCode
     */
    private static function addTechnicalChecks(array $byCode, callable $applicable, callable $add): void
    {
        if (!ComplianceAudit::canView()) {
            return;
        }
        $labels = null;
        $outcomes = [];
        foreach ($byCode as $code => $ids) {
            $ids = array_values(array_filter($ids, $applicable));
            if ($ids === []) {
                continue;
            }
            foreach (ControlTestRules::technicalChecksFor((string) $code, ComplianceAuditScore::CHECKS) as $check) {
                // Un même contrôle sert à plusieurs mesures : une seule lecture du parc.
                $outcome = $outcomes[$check] ??= ComplianceAudit::runCheck($check);
                if (!$outcome['evaluated']) {
                    continue;
                }
                $gaps = count($outcome['gaps']);
                $severity = Rules::technicalSeverity(
                    ControlTestRules::resultFromTechnicalCheck($gaps, (int) $outcome['total'])
                );
                if ($severity === null) {
                    continue;
                }
                $labels ??= ComplianceAudit::getCheckLabels();
                $add($ids, self::blocker(
                    Rules::CATEGORY_TECHNICAL,
                    $severity,
                    (string) ($labels[$check]['label'] ?? $check),
                    sprintf(
                        __('Gaps: %1$d out of %2$d (%3$d%% compliant)', 'grcmanager'),
                        $gaps,
                        (int) $outcome['total'],
                        (int) ComplianceAuditScore::rate($gaps, (int) $outcome['total'])
                    ),
                    ComplianceAudit::getSearchURL(),
                    __('Fix the items listed by the automated check.', 'grcmanager')
                ));
            }
        }
    }

    /**
     * Issue #1440 : tests automatiques actifs en échec (dernier relevé). Ni la valeur ni le nom de
     * l'indicateur : la personne lit la mesure, pas forcément l'indicateur.
     *
     * @param list<int> $controlIds mesures applicables
     */
    private static function addAutoTests(array $controlIds, callable $add): void
    {
        global $DB;

        if ($controlIds === [] || !$DB->tableExists(ControlAutoTest::getTable())) {
            return;
        }
        foreach (
            $DB->request([
                'FROM'  => ControlAutoTest::getTable(),
                'WHERE' => [
                    'plugin_grcmanager_controls_id' => $controlIds,
                    'is_active'                     => 1,
                    'last_result'                   => ControlAutoTestRules::FAILED,
                ],
            ]) as $row
        ) {
            $test = new ControlAutoTest();
            $test->getFromResultSet($row);
            $controlsId = (int) $row['plugin_grcmanager_controls_id'];
            $add([$controlsId], self::blocker(
                Rules::CATEGORY_TECHNICAL,
                ConsistencyRules::SEVERITY_HIGH,
                $test->label(),
                sprintf(
                    __('The automated test has been failing since %s.', 'grcmanager'),
                    Html::convDate((string) ($row['failing_since'] ?? $row['last_check_date'] ?? ''))
                ),
                ControlAutoTest::getControlTabURL($controlsId),
                __('Fix the cause, then check the test again, or open a corrective action.', 'grcmanager')
            ));
        }
    }

    /**
     * Couverture Wazuh, SentinelOne et Sophos Central du parc (A.8.16, A.8.7) : ordinateurs sans agent actif.
     *
     * @param array<string, list<int>> $byCode
     */
    private static function addCoverage(array $byCode, callable $applicable, callable $add): void
    {
        $ids = [];
        foreach (WazuhEvidence::CONTROLS as $code) {
            $ids = array_merge($ids, array_values(array_filter($byCode[$code] ?? [], $applicable)));
        }
        if ($ids === []) {
            return;
        }
        $sources = [
            'Wazuh'       => [WazuhEvidenceProvider::fetchCoverage(), WazuhEvidenceProvider::agentsUrl()],
            'SentinelOne' => [SentinelOneEvidenceProvider::fetchCoverage(), null],
            // Issue #850 : postes vus récemment par Sophos Central.
            'Sophos Central' => [\GlpiPlugin\Grcmanager\SophosCentralAlert::coverage(), null],
            // Issue #850 : postes inscrits et synchronisés récemment avec ESET PROTECT.
            'ESET PROTECT' => [\GlpiPlugin\Grcmanager\EsetProtectAlert::coverage(), null],
            // Issue #850 : postes vus récemment par la console CrowdStrike Falcon.
            'CrowdStrike Falcon' => [\GlpiPlugin\Grcmanager\CrowdStrikeFalconAlert::coverage(), null],
            // Issue #1918 : protection vue récemment par Trend Vision One.
            TrendVisionOneAlert::VENDOR => [TrendVisionOneAlert::coverage(), null],
        ];
        foreach ($sources as $tool => [$coverage, $url]) {
            if ($coverage === null || (int) $coverage['computers'] <= 0) {
                continue;
            }
            $missing = (int) $coverage['computers'] - (int) $coverage['covered'];
            $severity = Rules::technicalSeverity(
                ControlTestRules::resultFromTechnicalCheck($missing, (int) $coverage['computers'])
            );
            if ($severity === null) {
                continue;
            }
            foreach ($ids as $id) {
                $add([$id], self::blocker(
                    Rules::CATEGORY_TECHNICAL,
                    $severity,
                    sprintf(__('%s coverage', 'grcmanager'), $tool),
                    sprintf(
                        __('Computers without an active agent: %1$d out of %2$d', 'grcmanager'),
                        $missing,
                        (int) $coverage['computers']
                    ),
                    $url ?? Control::getFormURLWithID($id),
                    __('Install or reactivate the agent on the computers not covered.', 'grcmanager')
                ));
            }
        }
    }

    // ---------------------------------------------------------------------------------------------
    // Affichage
    // ---------------------------------------------------------------------------------------------

    /**
     * Lignes de la vue globale : mesures qui ont au moins un blocage (de la catégorie choisie), triées.
     *
     * @param array<int, array{control: array<string, mixed>, blockers: list<array<string, mixed>>}> $collected
     * @return list<array<string, mixed>>
     */
    public static function rows(array $collected, string $sort, string $order, string $category = ''): array
    {
        $rows = [];
        foreach ($collected as $id => $entry) {
            $blockers = Rules::ofCategory($entry['blockers'], $category);
            if ($blockers === []) {
                continue;
            }
            $code = (string) $entry['control']['code'];
            $rows[] = [
                'id'       => $id,
                'code'     => $code,
                'title'    => Control::getControlTitle($code),
                'url'      => self::getControlTabURL($id),
                'summary'  => Rules::summarize($blockers),
                'blockers' => $blockers,
            ];
        }

        return Rules::sortRows($rows, $sort, $order);
    }

    public static function getExportURL(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/controlblocker.export.php';
    }

    /**
     * Issue #2007 : export CSV, un blocage par ligne, dans l'ordre de la page ; d'abord ce qui concerne
     * toute la SoA. Cellules brutes : la page d'export les neutralise (Csv::neutralizeRow()).
     *
     * @param list<array<string, mixed>> $rows voir rows()
     * @param list<array<string, mixed>> $general voir soaBlockers()
     * @return list<list<string>>
     */
    public static function csvRows(array $rows, array $general): array
    {
        $lines = [[
            __('Control', 'grcmanager'),
            __('Title', 'grcmanager'),
            __('Severity', 'grcmanager'),
            __('Category', 'grcmanager'),
            __('Blocker', 'grcmanager'),
            __('Detail', 'grcmanager'),
            __('Action to take', 'grcmanager'),
        ]];
        $categories = self::getCategories();
        $severities = self::getSeverityStyles();
        array_unshift($rows, [
            'code'     => __('All controls', 'grcmanager'),
            'title'    => __('Statement of Applicability', 'grcmanager'),
            'blockers' => $general,
        ]);
        foreach ($rows as $row) {
            foreach ($row['blockers'] as $blocker) {
                $lines[] = [
                    (string) $row['code'],
                    (string) $row['title'],
                    (string) ($severities[$blocker['severity']]['label'] ?? ''),
                    (string) ($categories[$blocker['category']]['label'] ?? ''),
                    (string) $blocker['name'],
                    (string) $blocker['detail'],
                    (string) $blocker['fix'],
                ];
            }
        }

        return $lines;
    }

    /**
     * Issue #2013 : la vue en HTML pour le PDF, avec les lignes de l'export CSV.
     *
     * @param list<list<string>> $lines voir csvRows(), en-tête compris
     */
    public static function renderPdf(array $lines, int $blocked, int $total, string $category): string
    {
        return TemplateRenderer::getInstance()->render('@grcmanager/pdf/control_blockers.html.twig', [
            'report_title'       => self::getTypeName(Session::getPluralNumber()),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'generated_by'       => getUserName((int) Session::getLoginUserID()),
            'perimeter'          => Dropdown::getDropdownName('glpi_entities', (int) Session::getActiveEntity()),
            'category_label'     => (string) (self::getCategories()[$category]['label'] ?? ''),
            'blocked'            => $blocked,
            'total'              => $total,
            'header'             => $lines[0] ?? [],
            'lines'              => array_slice($lines, 1),
        ]);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Control || $item->isNewItem() || !self::canView()) {
            return '';
        }

        // Nombre calculé à chaque ouverture avec les droits de la personne, jamais enregistré.
        $id = (int) $item->getID();
        $count = ($_SESSION['glpishow_count_on_tabs'] ?? false) && $item->can($id, READ)
            ? count(self::blockersOf($id))
            : 0;

        return self::createTabEntry(__('What blocks this control', 'grcmanager'), $count, null, self::getIcon());
    }

    /**
     * Blocages d'une mesure, tels que l'onglet les montre à la personne.
     *
     * @return list<array<string, mixed>>
     */
    private static function blockersOf(int $controlId): array
    {
        return self::collect($controlId)[$controlId]['blockers'] ?? [];
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem().
        if (!$item instanceof Control || !self::canView() || !$item->can($item->getID(), READ)) {
            return false;
        }
        $blockers = self::blockersOf((int) $item->getID());
        TemplateRenderer::getInstance()->display('@grcmanager/control_blockers_tab.html.twig', [
            'blockers'   => $blockers,
            'summary'    => Rules::summarize($blockers),
            'categories' => self::getCategories(),
            'severities' => self::getSeverityStyles(),
            'list_url'   => self::getSearchURL(),
            'general'    => self::soaBlockers(),
        ]);

        return true;
    }
}
