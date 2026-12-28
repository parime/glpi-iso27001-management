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

use CommonDBTM;
use CommonGLPI;
use Contract;
use Contract_Supplier;
use GlpiPlugin\Grcmanager\Install\Iso27036Tables;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Catalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Rules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;
use Html;
use Session;
use Supplier;

/**
 * Issue #1876 : étapes de la relation (ISO/IEC 27036-2, article 7) suivies pour chaque fournisseur de
 * GLPI, dans l'onglet Sécurité de sa fiche. Pour chaque étape, ce que les registres existants montrent
 * déjà (risques fournisseurs, évaluations, contrats, réévaluation, plan de sortie DORA), puis l'état
 * choisi par une personne et sa note. Aucun état ne change tout seul, et aucun fournisseur n'est recopié.
 *
 * Droits des risques fournisseurs, dans l'entité du fournisseur. Les contrats demandent en plus le droit
 * des contrats, le plan de sortie celui du registre DORA.
 */
final class Iso27036Relationship extends CommonGLPI
{
    /** Fournisseurs montrés au plus sur la page du registre. */
    public const MAX_SUPPLIERS = 500;

    /**
     * Tables de la criticité inhérente et des certifications (issue #1867), lues par leur nom : elles
     * n'existent que si cette fonction est livrée, et rien n'est affiché sans elles.
     */
    private const CRITICALITIES = 'glpi_plugin_grcmanager_suppliercriticalities';
    private const CERTIFICATIONS = 'glpi_plugin_grcmanager_suppliercertifications';

    public static function getTypeName($nb = 0)
    {
        return _n('Supplier relationship', 'Supplier relationships', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return Iso27036Requirement::getIcon();
    }

    public static function canView(): bool
    {
        return Iso27036Requirement::canView();
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/iso27036supplier.form.php';
    }

    private static function visibleSupplier(int $suppliersId): ?Supplier
    {
        $supplier = new Supplier();

        return $suppliersId > 0 && $supplier->getFromDB($suppliersId) && (bool) $supplier->canViewItem()
            ? $supplier : null;
    }

    private static function canManage(Supplier $supplier): bool
    {
        return Iso27036Requirement::canUpdate()
            && (bool) Session::haveAccessToEntity((int) $supplier->fields['entities_id']);
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * État et note enregistrés, par fournisseur et par étape.
     *
     * @param list<int> $supplierIds
     * @return array<int, array<string, array{state: string, comment: string}>>
     */
    private static function saved(array $supplierIds): array
    {
        global $DB;

        $saved = [];
        if ($supplierIds === []) {
            return $saved;
        }
        foreach ($DB->request(['FROM' => Iso27036Tables::STEPS, 'WHERE' => ['suppliers_id' => $supplierIds]]) as $row) {
            $saved[(int) $row['suppliers_id']][(string) $row['code']] = [
                'state'   => Rules::normalizeState($row['state']),
                'comment' => (string) $row['comment'],
            ];
        }

        return $saved;
    }

    /**
     * Ce que les registres disent de chaque fournisseur (voir Iso27036Rules::signals()), dans les
     * entités de la session.
     *
     * @param list<int> $supplierIds
     * @return array<int, array<string, mixed>>
     */
    private static function facts(array $supplierIds, string $today): array
    {
        global $DB;

        $facts = array_fill_keys($supplierIds, ['risks' => 0, 'review' => null, 'evaluation' => null]);
        if ($supplierIds === []) {
            return $facts;
        }
        $inScope = static fn (string $table): array => [
            'FROM'  => $table,
            'WHERE' => ['suppliers_id' => $supplierIds] + getEntitiesRestrictCriteria($table, '', '', true),
        ];
        foreach ($DB->request($inScope(SupplierRisk::getTable())) as $row) {
            $fact = &$facts[(int) $row['suppliers_id']];
            $fact['risks']++;
            $review = (string) $row['review_date'];
            if ($row['status'] !== 'closed' && $review !== '') {
                $fact['review'] = min($fact['review'] ?? $review, $review);
            }
            unset($fact);
        }
        foreach ($DB->request($inScope(SupplierEvaluation::getTable())) as $row) {
            $completed = substr((string) $row['date_completed'], 0, 10);
            if ($row['status'] === WeightedQuestionnaire::STATUS_COMPLETED && $completed !== '') {
                $id = (int) $row['suppliers_id'];
                $facts[$id]['evaluation'] = max((string) $facts[$id]['evaluation'], $completed);
            }
        }
        self::addCriticality($facts, $today);
        self::addContracts($facts, $today);

        return $facts;
    }

    /** @param array<int, array<string, mixed>> $facts */
    private static function addCriticality(array &$facts, string $today): void
    {
        global $DB;

        $where = ['suppliers_id' => array_keys($facts)];
        if ($DB->tableExists(self::CRITICALITIES)) {
            foreach (array_keys($facts) as $id) {
                $facts[$id]['tier'] = '';
            }
            foreach ($DB->request(['FROM' => self::CRITICALITIES, 'WHERE' => $where]) as $row) {
                $facts[(int) $row['suppliers_id']]['tier'] = (string) ($row['tier_override'] ?: $row['tier']);
            }
        }
        if ($DB->tableExists(self::CERTIFICATIONS)) {
            foreach (array_keys($facts) as $id) {
                $facts[$id]['certifications'] = 0;
            }
            foreach ($DB->request(['FROM' => self::CERTIFICATIONS, 'WHERE' => $where]) as $row) {
                if ((string) $row['valid_until'] === '' || (string) $row['valid_until'] >= $today) {
                    $facts[(int) $row['suppliers_id']]['certifications']++;
                }
            }
        }
    }

    /**
     * Contrats en cours et prochaine fin (droit des contrats), plan de sortie des contrats du registre
     * DORA (référentiel activé et droit de ce registre).
     *
     * @param array<int, array<string, mixed>> $facts
     */
    private static function addContracts(array &$facts, string $today): void
    {
        global $DB;

        if (!(bool) Contract::canView()) {
            return;
        }
        $links = Contract_Supplier::getTable();
        $contracts = Contract::getTable();
        $rows = array_fill_keys(array_keys($facts), []);
        foreach (
            $DB->request([
                'SELECT'     => ["$contracts.*", "$links.suppliers_id"],
                'FROM'       => $contracts,
                'INNER JOIN' => [$links => ['FKEY' => [$links => 'contracts_id', $contracts => 'id']]],
                'WHERE'      => [
                    "$links.suppliers_id"     => array_keys($facts),
                    "$contracts.is_deleted"   => 0,
                    "$contracts.is_template"  => 0,
                ] + getEntitiesRestrictCriteria($contracts, '', '', true),
            ]) as $row
        ) {
            $rows[(int) $row['suppliers_id']][] = $row;
        }
        $dora = DoraRegister::isAvailable();
        foreach ($rows as $id => $own) {
            $current = Rules::currentContracts($own, $today);
            $facts[$id]['contracts'] = count($current['ids']);
            $facts[$id]['contract_end'] = $current['end'];
            $facts[$id]['exit_plan'] = $dora ? self::exitPlan($current['ids']) : null;
        }
    }

    /**
     * Tous les contrats inscrits au registre DORA ont un plan de sortie ; null si aucun n'y est inscrit.
     *
     * @param list<int> $contractIds
     */
    private static function exitPlan(array $contractIds): ?bool
    {
        global $DB;

        if ($contractIds === []) {
            return null;
        }
        $plans = array_column(iterator_to_array($DB->request([
            'SELECT' => ['exit_plan'],
            'FROM'   => DoraArrangement::getTable(),
            'WHERE'  => ['contracts_id' => $contractIds],
        ]), false), 'exit_plan');

        return $plans === [] ? null : array_filter($plans, static fn (mixed $plan): bool => (int) $plan !== 1) === [];
    }

    /**
     * Étapes affichables d'un fournisseur.
     *
     * @param array<string, array{state: string, comment: string}> $saved
     * @param array<string, mixed> $facts
     * @return list<array<string, mixed>>
     */
    private static function steps(array $saved, array $facts, string $today): array
    {
        $steps = [];
        foreach (Rules::signals($facts, $today) as $code => $signals) {
            $steps[] = [
                'code'      => $code,
                'reference' => Catalog::reference($code),
                'title'     => Catalog::title($code),
                'state'     => $saved[$code]['state'] ?? Rules::STATE_UNKNOWN,
                'comment'   => $saved[$code]['comment'] ?? '',
                'signals'   => array_map(static fn (array $signal): array => $signal + [
                    'label' => self::signalLabel($signal['key'], $signal['value']),
                ], $signals),
            ];
        }

        return $steps;
    }

    /**
     * Cadre de l'onglet Sécurité d'un fournisseur ; null sans droit, référentiel désactivé ou
     * fournisseur invisible.
     *
     * @return array<string, mixed>|null
     */
    public static function view(int $suppliersId, string $today): ?array
    {
        $supplier = self::canView() ? self::visibleSupplier($suppliersId) : null;
        if ($supplier === null) {
            return null;
        }
        $saved = self::saved([$suppliersId])[$suppliersId] ?? [];

        return [
            'suppliers_id' => $suppliersId,
            'steps'        => self::steps($saved, self::facts([$suppliersId], $today)[$suppliersId], $today),
            'progress'     => Rules::progress(array_map(static fn (array $step): string => $step['state'], $saved)),
            'states'       => self::stateInfos(),
            'can_manage'   => self::canManage($supplier),
            'action'       => self::getFormURL(),
            'register_url' => Iso27036Requirement::getSearchURL(),
            'sources'      => Catalog::SOURCE_URLS,
        ];
    }

    /**
     * Fournisseurs suivis, visibles dans la session : ceux qui ont un risque fournisseur ou une étape
     * déjà évaluée. Les autres fournisseurs de GLPI (fournitures de bureau...) ne sont pas listés.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, states: array<string, array<string, string>>}
     */
    public static function overview(string $today): array
    {
        $suppliers = self::followedSuppliers();
        $shown = array_slice($suppliers, 0, self::MAX_SUPPLIERS, true);
        $ids = array_keys($shown);
        $saved = self::saved($ids);
        $facts = self::facts($ids, $today);
        $rows = [];
        foreach ($shown as $id => $name) {
            $steps = self::steps($saved[$id] ?? [], $facts[$id], $today);
            $rows[] = [
                'name'     => $name,
                'url'      => TabLink::forItem(Supplier::class, $id, SupplierSecurityTab::class),
                'steps'    => $steps,
                'progress' => Rules::progress(array_column($steps, 'state', 'code')),
            ];
        }

        return ['rows' => $rows, 'total' => count($suppliers), 'states' => self::stateInfos()];
    }

    /** @return array<int, string> id => nom, par ordre alphabétique */
    private static function followedSuppliers(): array
    {
        global $DB;

        if (!self::canView() || !(bool) Supplier::canView()) {
            return [];
        }
        $risks = SupplierRisk::getTable();
        $ids = [];
        foreach (
            [
                ['FROM' => Iso27036Tables::STEPS],
                ['FROM' => $risks, 'WHERE' => getEntitiesRestrictCriteria($risks, '', '', true)],
            ] as $source
        ) {
            foreach ($DB->request(['SELECT' => 'suppliers_id', 'DISTINCT' => true] + $source) as $row) {
                $ids[(int) $row['suppliers_id']] = true;
            }
        }
        if ($ids === []) {
            return [];
        }
        $table = Supplier::getTable();
        $names = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => $table,
                'WHERE'  => ['id' => array_keys($ids), 'is_deleted' => 0]
                    + getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER'  => ['name', 'id'],
            ]) as $row
        ) {
            $names[(int) $row['id']] = (string) $row['name'];
        }

        return $names;
    }

    /**
     * Pour une étape : fournisseurs suivis, et ceux où elle est en place ou sans objet. Null pour un
     * point qui n'est pas une étape.
     *
     * @return array{total: int, met: int, na: int}|null
     */
    public static function stepTotals(string $code): ?array
    {
        if (!in_array($code, Catalog::steps(), true)) {
            return null;
        }
        $ids = array_keys(self::followedSuppliers());
        $states = array_map(
            static fn (array $steps): string => $steps[$code]['state'] ?? Rules::STATE_UNKNOWN,
            self::saved($ids)
        );

        return [
            'total' => count($ids),
            'met'   => count(array_keys($states, Rules::STATE_MET, true)),
            'na'    => count(array_keys($states, Rules::STATE_NA, true)),
        ];
    }

    /**
     * Export CSV, en-tête compris : une ligne par fournisseur suivi et par étape.
     *
     * @return list<list<string>>
     */
    public static function csvRows(string $today): array
    {
        $states = self::stateInfos();
        $csv = [[
            __('Supplier', 'grcmanager'), __('Reference', 'grcmanager'), __('Step', 'grcmanager'),
            __('Status', 'grcmanager'), __('Notes', 'grcmanager'), __('What GRC already shows', 'grcmanager'),
        ]];
        foreach (self::overview($today)['rows'] as $row) {
            foreach ($row['steps'] as $step) {
                $csv[] = [
                    $row['name'], $step['reference'], $step['title'], $states[$step['state']]['label'],
                    $step['comment'], implode(' ; ', array_column($step['signals'], 'label')),
                ];
            }
        }

        return $csv;
    }

    // ------------------------------------------------------------------
    // Écriture
    // ------------------------------------------------------------------

    /**
     * Enregistre les étapes envoyées et trace le changement. Renvoie un code d'erreur ('' si tout va
     * bien) : rights, reason (étape sans objet non expliquée).
     *
     * @param array<mixed> $input
     */
    public static function save(int $suppliersId, array $input): string
    {
        global $DB;

        $supplier = self::visibleSupplier($suppliersId);
        if ($supplier === null || !self::canManage($supplier)) {
            return 'rights';
        }
        $steps = Rules::submitted((array) ($input['states'] ?? []), (array) ($input['notes'] ?? []));
        if (Rules::unjustified($steps) !== []) {
            return 'reason';
        }
        $before = self::saved([$suppliersId])[$suppliersId] ?? [];
        $empty = ['state' => Rules::STATE_UNKNOWN, 'comment' => ''];
        $changed = array_filter(
            $steps,
            static fn (array $step, string $code): bool => $step !== ($before[$code] ?? $empty),
            ARRAY_FILTER_USE_BOTH
        );
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        foreach ($changed as $code => $step) {
            $key = ['suppliers_id' => $suppliersId, 'code' => $code];
            $values = $step + ['users_id' => (int) Session::getLoginUserID(), 'date_mod' => $now];
            if (isset($before[$code])) {
                $DB->update(Iso27036Tables::STEPS, $values, $key);
            } else {
                $DB->insert(Iso27036Tables::STEPS, $values + $key + ['date_creation' => $now]);
            }
        }
        if ($changed !== []) {
            AuditLog::record('update', Supplier::class, $suppliersId, 0, 'success', [
                'iso27036_steps' => ['from' => array_intersect_key($before, $changed), 'to' => $changed],
            ]);
        }

        return '';
    }

    /** Hooks::ITEM_PURGE (hook.php) : les étapes partent avec le fournisseur. */
    public static function forgetSupplier(CommonDBTM $item): void
    {
        global $DB;

        if ($item instanceof Supplier && $DB->tableExists(Iso27036Tables::STEPS)) {
            $DB->delete(Iso27036Tables::STEPS, ['suppliers_id' => (int) $item->getID()]);
        }
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, array{label: string, color: string, icon: string}> */
    public static function stateInfos(): array
    {
        return [
            Rules::STATE_UNKNOWN => [
                'label' => __('To be assessed', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti-circle-dashed',
            ],
            Rules::STATE_PARTIAL => [
                'label' => __('Partly in place', 'grcmanager'), 'color' => 'yellow', 'icon' => 'ti-progress',
            ],
            Rules::STATE_MET     => [
                'label' => __('In place', 'grcmanager'), 'color' => 'green', 'icon' => 'ti-circle-check',
            ],
            Rules::STATE_NA      => [
                'label' => __('Not applicable', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti-circle-minus',
            ],
        ];
    }

    private static function signalLabel(string $key, string $value): string
    {
        $count = (int) $value;
        $date = static fn (): string => (string) Html::convDate($value);

        return match ($key) {
            'risks'          => sprintf(
                _n('%d supplier risk recorded', '%d supplier risks recorded', $count, 'grcmanager'),
                $count
            ),
            'no_risk'        => __('No supplier risk recorded', 'grcmanager'),
            'tier'           => sprintf(__('Criticality: %s', 'grcmanager'), self::tierLabel($value)),
            'no_tier'        => __('Criticality not classified', 'grcmanager'),
            'evaluation'     => sprintf(__('Evaluated on %s', 'grcmanager'), $date()),
            'no_evaluation'  => __('No completed evaluation', 'grcmanager'),
            'certifications' => sprintf(
                _n('%d valid certification', '%d valid certifications', $count, 'grcmanager'),
                $count
            ),
            'contracts'      => sprintf(
                _n('%d current contract', '%d current contracts', $count, 'grcmanager'),
                $count
            ),
            'no_contract'    => __('No current contract', 'grcmanager'),
            'review'         => sprintf(__('Next reassessment: %s', 'grcmanager'), $date()),
            'review_overdue' => sprintf(__('Reassessment overdue since %s', 'grcmanager'), $date()),
            'no_review'      => __('No reassessment date planned', 'grcmanager'),
            'exit_plan'      => __('Exit plan in the DORA register', 'grcmanager'),
            'no_exit_plan'   => __('No exit plan in the DORA register', 'grcmanager'),
            'contract_end'   => sprintf(__('Contract ends on %s', 'grcmanager'), $date()),
            default          => $key,
        };
    }

    private static function tierLabel(string $tier): string
    {
        return match ($tier) {
            'low'      => __('Low', 'grcmanager'),
            'medium'   => __('Medium', 'grcmanager'),
            'high'     => __('High', 'grcmanager'),
            'critical' => __('Critical', 'grcmanager'),
            default    => $tier,
        };
    }
}
