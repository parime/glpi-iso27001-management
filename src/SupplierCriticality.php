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
use Dropdown;
use GlpiPlugin\Grcmanager\Config\Block\SupplierCriticalityBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\SupplierCriticalitySettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\SupplierCriticalityTables;
use GlpiPlugin\Grcmanager\Services\Privacy\TransferRules;
use GlpiPlugin\Grcmanager\Services\Risk\WeightedQuestionnaire;
use GlpiPlugin\Grcmanager\Services\Supplier\CertificationRules;
use GlpiPlugin\Grcmanager\Services\Supplier\CriticalityRules as Rules;
use Session;
use Supplier;

/**
 * Issue #1867 : criticité inhérente d'un fournisseur, saisie dans l'onglet « Sécurité » de sa fiche,
 * et page « Fournisseurs par niveau » de « Gestion > Sécurité des fournisseurs ».
 *
 * Le niveau se calcule à l'enregistrement, avec la grille de la configuration. La criticité des
 * processus soutenus vient de la BIA (#377), la localisation et la sous-traitance ultérieure du
 * registre #615, sauf valeur saisie. Il fixe le questionnaire proposé (#864, envoyé par le lien
 * sécurisé existant #865), les pièces attendues et la fréquence de réévaluation.
 *
 * Rien ne change seul : si la BIA, le registre ou la grille évolue, la fiche signale le nouveau
 * niveau et attend un enregistrement ; les échéances des risques fournisseurs ne changent que par
 * applyReviews(), pour les risques cochés par l'utilisateur.
 *
 * Droits : ceux des risques fournisseurs. Lecture : fournisseur visible dans la session. Écriture :
 * droit de modification et accès à l'entité du fournisseur.
 */
class SupplierCriticality extends CommonGLPI
{
    public const RIGHTNAME = SupplierRisk::RIGHTNAME;

    /** Mesures éclairées par la preuve automatique. */
    private const CONTROLS = ['A.5.19', 'A.5.22'];

    public const FILTER_UNCLASSIFIED = 'unclassified';
    public const FILTER_OVERDUE = 'overdue';
    public const FILTER_DOCUMENTS = 'documents';

    public static function getTypeName($nb = 0)
    {
        return __('Suppliers by tier', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-stairs-up';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    /** Écrire la criticité, une pièce ou une échéance de ce fournisseur. */
    public static function canWriteIn(Supplier $supplier): bool
    {
        return self::canView()
            && (bool) Supplier::canView()
            && (bool) $supplier->can($supplier->getID(), READ)
            && (bool) Session::haveAccessToEntity((int) ($supplier->fields['entities_id'] ?? -1));
    }

    private static function canManage(Supplier $supplier): bool
    {
        return self::canWriteIn($supplier) && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/suppliercriticality.php';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/suppliercriticality.form.php';
    }

    /** @return array<string, mixed>|false */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(2),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
            'links' => ['search' => self::getSearchURL(false)],
        ];
    }

    private static function supplier(int $suppliersId): ?Supplier
    {
        $supplier = new Supplier();

        return $suppliersId > 0 && $supplier->can($suppliersId, READ) ? $supplier : null;
    }

    public static function today(): string
    {
        return substr((string) (Session::getCurrentTime() ?: date('Y-m-d H:i:s')), 0, 10);
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Lignes de criticité de plusieurs fournisseurs, par fournisseur.
     *
     * @param list<int> $supplierIds
     * @return array<int, array<string, mixed>>
     */
    private static function rowsFor(array $supplierIds): array
    {
        global $DB;

        $rows = [];
        if ($supplierIds !== []) {
            foreach (
                $DB->request([
                    'FROM'  => SupplierCriticalityTables::CRITICALITIES,
                    'WHERE' => ['suppliers_id' => $supplierIds],
                ]) as $row
            ) {
                $rows[(int) $row['suppliers_id']] = $row;
            }
        }

        return $rows;
    }

    /** Niveau retenu d'un fournisseur (surcharge, sinon calcul), vide s'il n'est pas classé. */
    public static function tierOf(int $suppliersId): string
    {
        $row = self::rowsFor([$suppliersId])[$suppliersId] ?? null;

        return $row === null ? '' : Rules::effectiveTier((string) $row['tier'], (string) $row['tier_override']);
    }

    /**
     * Exigences du niveau d'un fournisseur, null s'il n'est pas classé.
     *
     * @return array{tier: string, months: int, template: int, documents: list<string>}|null
     */
    public static function requirementsOf(int $suppliersId): ?array
    {
        $tier = self::tierOf($suppliersId);

        return $tier === '' ? null : ['tier' => $tier] + SupplierCriticalitySettings::load()['tiers'][$tier];
    }

    /**
     * Valeurs des critères automatiques, par fournisseur. Tous les processus et sous-traitants
     * ultérieurs du fournisseur comptent, pour que le niveau ne dépende pas de la personne qui
     * enregistre ; seule la valeur de 0 à 3 est restituée, jamais le nom d'un élément.
     *
     * @param list<int> $supplierIds
     * @return array<int, array<string, int|null>>
     */
    public static function sources(array $supplierIds): array
    {
        global $DB;

        $sources = array_fill_keys($supplierIds, array_fill_keys(Rules::AUTOMATIC, null));
        if ($supplierIds === []) {
            return $sources;
        }
        $links = BusinessProcessItem::getTable();
        $impacts = BusinessImpact::getTable();
        $worst = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    "$links.items_id", "$impacts.financial", "$impacts.legal", "$impacts.reputation",
                    "$impacts.operational",
                ],
                'FROM'       => $links,
                'INNER JOIN' => [
                    $impacts => ['ON' => [
                        $links   => 'plugin_grcmanager_businessprocesses_id',
                        $impacts => 'plugin_grcmanager_businessprocesses_id',
                    ]],
                ],
                'WHERE'      => ["$links.itemtype" => Supplier::class, "$links.items_id" => $supplierIds],
            ]) as $row
        ) {
            $id = (int) $row['items_id'];
            $worst[$id] = max(
                $worst[$id] ?? 0,
                (int) $row['financial'],
                (int) $row['legal'],
                (int) $row['reputation'],
                (int) $row['operational']
            );
        }
        foreach ($worst as $id => $impact) {
            $sources[$id]['business_criticality'] = Rules::levelFromBia($impact);
        }
        $zones = [];
        foreach (
            $DB->request([
                'SELECT' => ['suppliers_id', 'processing_country', 'storage_country'],
                'FROM'   => SubProcessor::getTable(),
                'WHERE'  => ['suppliers_id' => $supplierIds, 'NOT' => ['decision' => ['objected', 'ended']]],
            ]) as $row
        ) {
            $zones[(int) $row['suppliers_id']][] = [
                TransferRules::zone((string) $row['processing_country']),
                TransferRules::zone((string) $row['storage_country']),
            ];
        }
        foreach ($zones as $id => $list) {
            $sources[$id] = array_replace($sources[$id], Rules::levelsFromSubProcessors($list));
        }

        return $sources;
    }

    /** @return array<string, int|null> */
    private static function storedAnswers(?array $row): array
    {
        $answers = json_decode((string) ($row['answers'] ?? ''), true);

        return Rules::answers(is_array($answers) ? $answers : []);
    }

    /**
     * Dernière évaluation terminée de chaque fournisseur, dans les entités de la session.
     *
     * @param list<int> $supplierIds
     * @return array<int, string>
     */
    private static function lastEvaluations(array $supplierIds): array
    {
        global $DB;

        $last = [];
        if ($supplierIds === []) {
            return $last;
        }
        foreach (
            $DB->request([
                'SELECT'  => ['suppliers_id', 'MAX' => 'date_completed AS last_date'],
                'FROM'    => SupplierEvaluation::getTable(),
                'WHERE'   => [
                    'suppliers_id' => $supplierIds,
                    'status'       => WeightedQuestionnaire::STATUS_COMPLETED,
                ] + getEntitiesRestrictCriteria(SupplierEvaluation::getTable(), '', '', true),
                'GROUPBY' => 'suppliers_id',
            ]) as $row
        ) {
            $date = Rules::date($row['last_date'] ?? null);
            if ($date !== null) {
                $last[(int) $row['suppliers_id']] = $date;
            }
        }

        return $last;
    }

    /**
     * Cadre « Criticité inhérente » de l'onglet Sécurité ; null sans droit ou si le fournisseur n'est
     * pas visible.
     *
     * @return array<string, mixed>|null
     */
    public static function view(int $suppliersId, string $today): ?array
    {
        $supplier = self::canView() ? self::supplier($suppliersId) : null;
        if ($supplier === null) {
            return null;
        }
        $rubric = SupplierCriticalitySettings::load();
        $row = self::rowsFor([$suppliersId])[$suppliersId] ?? null;
        $answers = self::storedAnswers($row);
        $sources = self::sources([$suppliersId])[$suppliersId];
        $levels = Rules::resolve($answers, $sources);
        $labels = self::criterionLabels();
        $options = self::levelLabels();
        $criteria = [];
        foreach (Rules::CRITERIA as $criterion) {
            $criteria[$criterion] = [
                'label'     => $labels[$criterion],
                'options'   => $options[$criterion],
                'answer'    => $answers[$criterion],
                'automatic' => in_array($criterion, Rules::AUTOMATIC, true),
                'source'    => $sources[$criterion] ?? null,
                'weight'    => $rubric['weights'][$criterion],
                'unknown'   => $row !== null && $levels[$criterion] === null && $rubric['weights'][$criterion] > 0,
            ];
        }
        $computed = (string) ($row['tier'] ?? '');
        $override = Rules::normalizeTier($row['tier_override'] ?? '');
        $tier = Rules::effectiveTier($computed, $override);
        $live = Rules::tier(Rules::score($levels, $rubric['weights']), $rubric['thresholds']);
        $canManage = self::canManage($supplier);

        return [
            'suppliers_id'    => $suppliersId,
            'can_manage'      => $canManage,
            'action'          => self::getFormURL(),
            'list_url'        => self::getSearchURL(),
            'config_url'      => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
                ? ConfigTabs::anchorUrl(SupplierCriticalityBlock::ANCHOR) : '',
            'classified'      => $row !== null,
            'criteria'        => $criteria,
            'max_level'       => Rules::MAX_LEVEL,
            'tiers'           => self::tierInfos(),
            'tier'            => $tier,
            'computed'        => $computed,
            'score'           => ($row['score'] ?? null) === null ? null : (int) $row['score'],
            // Niveau que donnerait un enregistrement aujourd'hui, s'il diffère du niveau calculé.
            'live'            => $row !== null && $live !== $computed ? $live : '',
            'override'        => $override,
            'override_reason' => (string) ($row['override_reason'] ?? ''),
            'override_by'     => (int) ($row['users_id_override'] ?? 0) > 0
                ? (string) getUserName((int) $row['users_id_override']) : '',
            'override_date'   => (string) ($row['date_override'] ?? ''),
            'requirements'    => $tier === ''
                ? null : self::requirementsView($suppliersId, $rubric['tiers'][$tier], $today),
            'proposals'       => $canManage ? self::proposals($suppliersId, $today) : [],
        ];
    }

    /**
     * @param array{months: int, template: int, documents: list<string>} $requirements
     * @return array<string, mixed>
     */
    private static function requirementsView(int $suppliersId, array $requirements, string $today): array
    {
        $template = new SupplierQuestionnaireTemplate();
        $rows = SupplierCertification::rowsFor([$suppliersId])[$suppliersId];

        return [
            'months'    => $requirements['months'],
            'template'  => $requirements['template'] > 0 && $template->getFromDB($requirements['template'])
                && $template->can($requirements['template'], READ) ? (string) $template->fields['name'] : '',
            'pieces'    => CertificationRules::pieces($requirements['documents'], $rows, $today),
            'documents' => SupplierCertification::documentLabels(),
            'states'    => SupplierCertification::stateInfos(),
        ];
    }

    /**
     * Échéances proposées par la fréquence du niveau, pour les risques fournisseurs ouverts que la
     * personne peut modifier et dont l'échéance enregistrée diffère.
     *
     * @return list<array{id: int, title: string, current: string, proposed: string}>
     */
    public static function proposals(int $suppliersId, string $today): array
    {
        $requirements = self::requirementsOf($suppliersId);
        if ($requirements === null) {
            return [];
        }
        $proposals = [];
        foreach (SupplierSecurityTab::risks($suppliersId) as $row) {
            $risk = new SupplierRisk();
            if ((string) $row['status'] === 'closed' || !$risk->can((int) $row['id'], UPDATE)) {
                continue;
            }
            $last = null;
            foreach (SupplierEvaluation::forRisk((int) $row['id']) as $evaluation) {
                if ($evaluation['status'] === WeightedQuestionnaire::STATUS_COMPLETED) {
                    $last = max((string) $last, (string) Rules::date($evaluation['date_completed'] ?? null));
                }
            }
            $proposed = Rules::proposedReview($last, $requirements['months'], $today);
            $current = (string) ($row['review_date'] ?? '');
            if ($current !== $proposed) {
                $proposals[] = [
                    'id'       => (int) $row['id'],
                    'title'    => (string) $row['title'],
                    'current'  => $current,
                    'proposed' => $proposed,
                ];
            }
        }

        return $proposals;
    }

    /**
     * Fournisseurs classés ou qui ont un risque fournisseur, dans les entités de la session, du plus
     * critique au moins critique, les non classés en premier.
     *
     * @return list<array<string, mixed>>
     */
    public static function overview(string $today): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rubric = SupplierCriticalitySettings::load();
        $reviews = [];
        foreach (
            $DB->request([
                'SELECT' => ['suppliers_id', 'review_date', 'status'],
                'FROM'   => SupplierRisk::getTable(),
                'WHERE'  => getEntitiesRestrictCriteria(SupplierRisk::getTable(), '', '', true),
            ]) as $row
        ) {
            $id = (int) $row['suppliers_id'];
            $reviews[$id] ??= null;
            $date = $row['status'] === 'closed' ? null : Rules::date($row['review_date'] ?? null);
            if ($date !== null && ($reviews[$id] === null || $date < $reviews[$id])) {
                $reviews[$id] = $date;
            }
        }
        $classified = [];
        foreach (
            $DB->request(['SELECT' => 'suppliers_id', 'FROM' => SupplierCriticalityTables::CRITICALITIES]) as $row
        ) {
            $classified[] = (int) $row['suppliers_id'];
        }
        $candidates = array_values(array_unique(array_merge(array_keys($reviews), $classified)));
        if ($candidates === []) {
            return [];
        }
        $suppliers = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'entities_id'],
                'FROM'   => Supplier::getTable(),
                'WHERE'  => ['id' => $candidates, 'is_deleted' => 0]
                    + getEntitiesRestrictCriteria(Supplier::getTable(), '', '', true),
            ]) as $row
        ) {
            $suppliers[(int) $row['id']] = $row;
        }
        $ids = array_keys($suppliers);
        $rows = self::rowsFor($ids);
        $sources = self::sources($ids);
        $last = self::lastEvaluations($ids);
        $certifications = SupplierCertification::rowsFor($ids);
        // Sans le droit de lire les fournisseurs, le classement reste montré, sans leur nom.
        $named = (bool) Supplier::canView();
        $out = [];
        foreach ($suppliers as $id => $supplier) {
            $row = $rows[$id] ?? null;
            $computed = (string) ($row['tier'] ?? '');
            $override = Rules::normalizeTier($row['tier_override'] ?? '');
            $tier = Rules::effectiveTier($computed, $override);
            $requirements = $tier === '' ? null : $rubric['tiers'][$tier];
            $live = Rules::tier(
                Rules::score(Rules::resolve(self::storedAnswers($row), $sources[$id]), $rubric['weights']),
                $rubric['thresholds']
            );
            $pieces = CertificationRules::pieces($requirements['documents'] ?? [], $certifications[$id], $today);
            $name = $named ? trim((string) $supplier['name']) : __('Supplier not visible', 'grcmanager');
            $out[] = [
                'suppliers_id' => $id,
                'name'         => $name !== '' ? $name : '#' . $id,
                'url'          => $named ? SupplierCertification::supplierTabUrl($id) : '',
                'entity'       => (string) Dropdown::getDropdownName('glpi_entities', (int) $supplier['entities_id']),
                'tier'         => $tier,
                'overridden'   => $override !== '',
                'outdated'     => $row !== null && $live !== $computed,
                'last'         => $last[$id] ?? '',
                // Sans niveau, seule l'échéance enregistrée compte : aucune fréquence ne s'applique.
                'review'       => $requirements === null
                    ? Rules::review($reviews[$id] ?? null, null, 0, $today)
                    : Rules::review($reviews[$id] ?? null, $last[$id] ?? null, $requirements['months'], $today),
                'to_request'   => CertificationRules::toRequest($pieces),
            ];
        }
        $order = array_flip(array_merge([''], Rules::TIERS));
        usort($out, static fn (array $a, array $b): int => [
            $order[$a['tier']], (string) ($a['review']['due'] ?? ''), $a['name'],
        ] <=> [$order[$b['tier']], (string) ($b['review']['due'] ?? ''), $b['name']]);

        return $out;
    }

    /** @return list<string> */
    public static function filters(): array
    {
        return array_merge(
            Rules::TIERS,
            [self::FILTER_UNCLASSIFIED, self::FILTER_OVERDUE, self::FILTER_DOCUMENTS]
        );
    }

    /** @param array<string, mixed> $row ligne d'overview() */
    public static function matches(array $row, string $filter): bool
    {
        return match ($filter) {
            ''                        => true,
            self::FILTER_UNCLASSIFIED => $row['tier'] === '',
            self::FILTER_OVERDUE      => $row['review']['status'] === Rules::REVIEW_OVERDUE,
            self::FILTER_DOCUMENTS    => $row['to_request'] !== [],
            default                   => $row['tier'] === $filter,
        };
    }

    /**
     * Preuve automatique des mesures A.5.19 et A.5.22 ; null pour une autre mesure ou sans droit.
     *
     * @return array{sources: list<array<string, mixed>>}|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::CONTROLS, true) || !self::canView()) {
            return null;
        }
        $rows = self::overview(self::today());
        $counts = [];
        foreach (self::filters() as $filter) {
            $counts[$filter] = count(array_filter(
                $rows,
                static fn (array $row): bool => self::matches($row, $filter)
            ));
        }
        $total = count($rows);
        $badges = [];
        if ($total === 0) {
            $badges[] = [
                'color' => 'secondary', 'icon' => 'ti ti-truck-off',
                'text'  => __('No supplier classified yet', 'grcmanager'),
            ];
        } else {
            $badges[] = [
                'color' => $counts[self::FILTER_UNCLASSIFIED] === 0 ? 'success' : 'warning',
                'icon'  => self::getIcon(),
                'text'  => sprintf(
                    __('%1$d of %2$d supplier(s) classified', 'grcmanager'),
                    $total - $counts[self::FILTER_UNCLASSIFIED],
                    $total
                ),
            ];
            $badges[] = [
                'color' => $counts[self::FILTER_OVERDUE] > 0 ? 'danger' : 'success',
                'icon'  => 'ti ti-clock-exclamation',
                'text'  => sprintf(__('%d overdue reassessment(s)', 'grcmanager'), $counts[self::FILTER_OVERDUE]),
            ];
            $badges[] = [
                'color' => $counts[self::FILTER_DOCUMENTS] > 0 ? 'warning' : 'success',
                'icon'  => 'ti ti-file-alert',
                'text'  => sprintf(
                    __('%d supplier(s) with documents to request', 'grcmanager'),
                    $counts[self::FILTER_DOCUMENTS]
                ),
            ];
        }

        return ['sources' => [[
            'key'    => 'supplier_criticality',
            'icon'   => self::getIcon(),
            'label'  => self::getTypeName(2),
            'badges' => $badges,
            'note'   => '',
            'url'    => self::getSearchURL(),
            'link'   => __('Open the list', 'grcmanager'),
        ]]];
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    /**
     * Enregistre les réponses, recalcule le niveau et trace la surcharge. Renvoie un code d'erreur
     * ('' si tout va bien) : rights, answers (critère sans réponse), reason (surcharge sans motif).
     *
     * @param array<mixed> $input
     */
    public static function save(int $suppliersId, array $input): string
    {
        global $DB;

        $supplier = self::supplier($suppliersId);
        if ($supplier === null || !self::canManage($supplier)) {
            return 'rights';
        }
        $answers = Rules::answers(is_array($input['criteria'] ?? null) ? $input['criteria'] : []);
        if (Rules::missingAnswers($answers) !== []) {
            return 'answers';
        }
        $override = Rules::normalizeTier($input['tier_override'] ?? '');
        $reason = $override === '' ? '' : WeightedQuestionnaire::cleanText($input['override_reason'] ?? '');
        if ($override !== '' && $reason === '') {
            return 'reason';
        }
        $rubric = SupplierCriticalitySettings::load();
        $score = Rules::score(
            Rules::resolve($answers, self::sources([$suppliersId])[$suppliersId]),
            $rubric['weights']
        );
        $now = Session::getCurrentTime() ?: date('Y-m-d H:i:s');
        $user = (int) Session::getLoginUserID();
        $values = [
            'answers'         => (string) json_encode($answers),
            'score'           => $score,
            'tier'            => Rules::tier($score, $rubric['thresholds']),
            'tier_override'   => $override,
            'override_reason' => $reason,
            'users_id'        => $user,
            'date_mod'        => $now,
        ];
        $row = self::rowsFor([$suppliersId])[$suppliersId] ?? null;
        $before = [
            'tier'            => (string) ($row['tier'] ?? ''),
            'tier_override'   => (string) ($row['tier_override'] ?? ''),
            'override_reason' => (string) ($row['override_reason'] ?? ''),
        ];
        if ($override !== $before['tier_override'] || $reason !== $before['override_reason']) {
            // Auteur et date de la surcharge en vigueur ; l'historique complet est au journal d'audit.
            $values['users_id_override'] = $override === '' ? 0 : $user;
            $values['date_override'] = $override === '' ? null : $now;
        }
        if ($row === null) {
            $DB->insert(
                SupplierCriticalityTables::CRITICALITIES,
                $values + ['suppliers_id' => $suppliersId, 'date_creation' => $now]
            );
        } else {
            $DB->update(SupplierCriticalityTables::CRITICALITIES, $values, ['id' => (int) $row['id']]);
        }
        AuditLog::record($row === null ? 'create' : 'update', Supplier::class, $suppliersId, 0, 'success', [
            'supplier_criticality' => ['from' => $before, 'to' => array_intersect_key($values, $before)],
        ]);

        return '';
    }

    /**
     * Applique l'échéance proposée aux risques fournisseurs cochés (seule écriture d'une échéance,
     * toujours demandée par une personne). Les dates sont recalculées ici, jamais reçues.
     *
     * @param array<mixed> $riskIds
     * @return int|null nombre de risques modifiés, null sans droit
     */
    public static function applyReviews(int $suppliersId, array $riskIds, string $today): ?int
    {
        $supplier = self::supplier($suppliersId);
        if ($supplier === null || !self::canManage($supplier)) {
            return null;
        }
        $wanted = array_map(static fn (mixed $id): int => is_scalar($id) ? (int) $id : 0, $riskIds);
        $count = 0;
        // proposals() ne contient que des risques de ce fournisseur que la personne peut modifier.
        foreach (self::proposals($suppliersId, $today) as $proposal) {
            $risk = new SupplierRisk();
            if (
                in_array($proposal['id'], $wanted, true)
                && $risk->update(['id' => $proposal['id'], 'review_date' => $proposal['proposed']])
            ) {
                $count++;
            }
        }

        return $count;
    }

    public static function errorMessage(string $code): string
    {
        return $code === 'reason'
            ? __('Give the reason for the manually set tier.', 'grcmanager')
            : __('Answer every criterion that no register provides.', 'grcmanager');
    }

    /** Hooks::ITEM_PURGE (hook.php) : la criticité part avec le fournisseur, ses pièces aussi. */
    public static function forgetSupplier(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Supplier) {
            return;
        }
        if ($DB->tableExists(SupplierCriticalityTables::CRITICALITIES)) {
            $DB->delete(SupplierCriticalityTables::CRITICALITIES, ['suppliers_id' => (int) $item->getID()]);
        }
        SupplierCertification::forgetSupplier($item);
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /**
     * Libellé, couleur et icône de chaque niveau.
     *
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function tierInfos(): array
    {
        return [
            Rules::TIER_CRITICAL => [
                'label' => __('Critical', 'grcmanager'), 'color' => 'red', 'icon' => 'ti-alert-octagon',
            ],
            Rules::TIER_HIGH     => [
                'label' => __('High', 'grcmanager'), 'color' => 'orange', 'icon' => 'ti-alert-triangle',
            ],
            Rules::TIER_MEDIUM   => [
                'label' => __('Medium', 'grcmanager'), 'color' => 'yellow', 'icon' => 'ti-equal',
            ],
            Rules::TIER_LOW      => [
                'label' => __('Low', 'grcmanager'), 'color' => 'green', 'icon' => 'ti-arrow-down',
            ],
        ];
    }

    /** @return array<string, array{label: string, color: string, icon: string}> */
    public static function reviewInfos(): array
    {
        return [
            Rules::REVIEW_OVERDUE  => [
                'label' => __('Overdue', 'grcmanager'), 'color' => 'red', 'icon' => 'ti-clock-exclamation',
            ],
            Rules::REVIEW_DUE_SOON => [
                'label' => __('Due soon', 'grcmanager'), 'color' => 'orange', 'icon' => 'ti-alarm',
            ],
            Rules::REVIEW_OK       => [
                'label' => __('Up to date', 'grcmanager'), 'color' => 'green', 'icon' => 'ti-circle-check',
            ],
            Rules::REVIEW_NEVER    => [
                'label' => __('No evaluation yet', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti-circle-dashed',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function filterLabels(): array
    {
        return array_map(static fn (array $info): string => $info['label'], self::tierInfos()) + [
            self::FILTER_UNCLASSIFIED => __('Not classified', 'grcmanager'),
            self::FILTER_OVERDUE      => __('Overdue reassessments', 'grcmanager'),
            self::FILTER_DOCUMENTS    => __('Documents to request', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function criterionLabels(): array
    {
        return [
            'personal_data'        => __('Data entrusted to the supplier', 'grcmanager'),
            'system_access'        => __('Access to the information system', 'grcmanager'),
            'business_criticality' => __('Criticality of the business processes supported', 'grcmanager'),
            'substitutability'     => __('Ease of replacing the supplier', 'grcmanager'),
            'location'             => __('Location of the data and processing', 'grcmanager'),
            'sub_processing'       => __('Sub-processing', 'grcmanager'),
        ];
    }

    /**
     * Libellés des valeurs 0 à 3 de chaque critère.
     *
     * @return array<string, array<int, string>>
     */
    public static function levelLabels(): array
    {
        return [
            'personal_data'        => [
                __('No confidential or personal data', 'grcmanager'),
                __('Internal data or business contact details', 'grcmanager'),
                __('Confidential or personal data', 'grcmanager'),
                __('Sensitive data (health, bank details...) or large volumes', 'grcmanager'),
            ],
            'system_access'        => [
                __('No access', 'grcmanager'),
                __('Occasional, supervised access', 'grcmanager'),
                __('Permanent user access', 'grcmanager'),
                __('Administrator access or hosting of the system', 'grcmanager'),
            ],
            'business_criticality' => [
                __('Interruption with negligible impact', 'grcmanager'),
                __('Interruption with limited impact', 'grcmanager'),
                __('Interruption with serious impact', 'grcmanager'),
                __('Interruption with critical impact', 'grcmanager'),
            ],
            'substitutability'     => [
                __('Easily replaced', 'grcmanager'),
                __('Replaced within a few months', 'grcmanager'),
                __('Long and costly to replace', 'grcmanager'),
                __('No realistic alternative', 'grcmanager'),
            ],
            'location'             => [
                __('European Economic Area only', 'grcmanager'),
                __('Country with an adequacy decision', 'grcmanager'),
                __('Outside the EEA, strictly limited transfers', 'grcmanager'),
                __('Outside the EEA, without an adequacy decision', 'grcmanager'),
            ],
            'sub_processing'       => [
                __('No sub-processor', 'grcmanager'),
                __('One known sub-processor', 'grcmanager'),
                __('Several known sub-processors', 'grcmanager'),
                __('Long or poorly known chain', 'grcmanager'),
            ],
        ];
    }
}
