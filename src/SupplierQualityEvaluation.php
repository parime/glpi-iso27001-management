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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\SupplierQualityEvaluationBase;
use GlpiPlugin\Grcmanager\Install\SupplierQualityTables;
use GlpiPlugin\Grcmanager\Services\Quality\SupplierQualityRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso9001ScopedTrait;
use Session;
use Supplier;

/**
 * Issue #1507 (lot 7) : maîtrise des prestataires externes (ISO 9001, 8.4), dans l'évaluation des
 * fournisseurs existante, sans nouveau registre.
 *
 * Le fournisseur reste celui de GLPI : son onglet « Qualité » (à côté de l'onglet « Sécurité » des
 * questionnaires et risques fournisseurs) enregistre ses évaluations sur des critères qualité fixes
 * (conformité des livraisons, délais, réactivité, traitement des réclamations, système qualité),
 * la décision de l'évaluateur (approuvé, approuvé sous conditions, non approuvé) et la prochaine
 * réévaluation. La page « Fournisseurs évalués » de la rubrique « Qualité (ISO 9001) » liste la
 * dernière décision de chaque fournisseur et les réévaluations dues.
 *
 * Droits : celui de la rubrique (SectionRights::QUALITY), l'accès à ISO 9001 et la norme active
 * (Iso9001ScopedTrait), la lecture des fournisseurs, les entités de la session. Sans ISO 9001
 * active, ni l'onglet ni la page n'apparaissent. Rien n'est modifié automatiquement.
 */
class SupplierQualityEvaluation extends SupplierQualityEvaluationBase
{
    use Iso9001ScopedTrait;

    public const RIGHTNAME = SectionRights::QUALITY;

    /** Exigence de la norme couverte. */
    public const CLAUSE = '8.4';

    public static function getTable($classname = null)
    {
        return SupplierQualityTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        // Nom invariable en anglais : un seul msgid, sans forme plurielle.
        return __('Supplier quality evaluations', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-truck-delivery';
    }

    /** Une évaluation se saisit dans l'onglet « Qualité » du fournisseur : pas de bouton « Ajouter ». */
    public static function getMenuContent()
    {
        $menu = parent::getMenuContent();
        if (is_array($menu)) {
            unset($menu['links']['add']);
        }

        return $menu;
    }

    // ------------------------------------------------------------------
    // Droits
    // ------------------------------------------------------------------

    /** Lecture de la rubrique, de la norme, du fournisseur (et de son entité). */
    public static function canViewSupplier(CommonGLPI $item): bool
    {
        return $item instanceof Supplier
            && !$item->isNewItem()
            && self::canView()
            && (bool) Session::haveRight(Supplier::$rightname, READ)
            && $item->can($item->getID(), READ);
    }

    /** Ajouter une évaluation au fournisseur : création dans la rubrique, dans l'entité du fournisseur. */
    public static function canEvaluate(Supplier $supplier): bool
    {
        if (!self::canViewSupplier($supplier)) {
            return false;
        }
        $input = self::entityOf($supplier);

        return (bool) (new self())->can(-1, CREATE, $input);
    }

    /**
     * Entité d'une évaluation : celle du fournisseur.
     *
     * @return array{entities_id: int, is_recursive: int}
     */
    private static function entityOf(Supplier $supplier): array
    {
        return [
            'entities_id'  => (int) ($supplier->fields['entities_id'] ?? 0),
            'is_recursive' => (int) ($supplier->fields['is_recursive'] ?? 0),
        ];
    }

    // ------------------------------------------------------------------
    // Onglet « Qualité » des fournisseurs
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Supplier || !self::canViewSupplier($item)) {
            return '';
        }
        $count = ($_SESSION['glpishow_count_on_tabs'] ?? false) ? count(self::forSupplier((int) $item->getID())) : 0;

        return self::createTabEntry(__('Quality', 'grcmanager'), $count, $item::class, 'ti ti-rosette-discount-check');
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Supplier || !self::canViewSupplier($item)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/supplier_quality.html.twig', self::tabData($item));

        return true;
    }

    /** @return array<string, mixed> */
    public static function tabData(Supplier $supplier): array
    {
        $today = self::today();
        $evaluations = array_map(
            static fn (array $row): array => self::describe($row),
            self::forSupplier((int) $supplier->getID())
        );
        $last = $evaluations[0] ?? null;
        $status = Rules::status($last['decision'] ?? null, $last['next_review'] ?? null, $today);
        $canDelete = [];
        foreach ($evaluations as $evaluation) {
            $canDelete[$evaluation['id']] = (bool) (new self())->can($evaluation['id'], PURGE);
        }

        return [
            'suppliers_id'   => (int) $supplier->getID(),
            'evaluations'    => $evaluations,
            'last'           => $last,
            'status'         => $status,
            'status_label'   => self::statusLabels()[$status],
            'status_style'   => Rules::statusStyle($status),
            'can_edit'       => self::canEvaluate($supplier),
            'can_delete'     => $canDelete,
            'criteria'       => self::criterionLabels(),
            'criteria_help'  => self::criterionHelp(),
            'scale'          => self::scaleLabels(),
            'kinds'          => self::kindLabels(),
            'decisions'      => self::decisionLabels(),
            'action'         => self::getFormURL(),
            'list_url'       => self::getSearchURL(),
            // Évaluation de sécurité existante (questionnaires, risques fournisseurs) : onglet voisin.
            'security_url'   => SupplierSecurityTab::canView()
                ? TabLink::url(Supplier::getFormURLWithID((int) $supplier->getID()), SupplierSecurityTab::class)
                : '',
            'today'          => $today,
            'default_review' => Rules::defaultReview($today),
            'approved_from'  => Rules::APPROVED_FROM,
            'conditional_from' => Rules::CONDITIONAL_FROM,
        ];
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Évaluations du fournisseur visibles dans les entités de la session, de la plus récente à la plus
     * ancienne.
     *
     * @return list<array<string, mixed>>
     */
    public static function forSupplier(int $suppliersId): array
    {
        global $DB;

        if ($suppliersId <= 0) {
            return [];
        }

        return iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['suppliers_id' => $suppliersId]
                + getEntitiesRestrictCriteria(self::getTable(), '', '', true),
            'ORDER' => ['evaluation_date DESC', 'id DESC'],
        ]), false);
    }

    /**
     * Évaluation mise en forme pour l'affichage.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function describe(array $row): array
    {
        $scores = [];
        foreach (Rules::CRITERIA as $key => $column) {
            $scores[$key] = Rules::criterion($row[$column] ?? 0);
        }
        $decision = Rules::decision($row['decision'] ?? '');
        $kind = Rules::kind($row['kind'] ?? '');
        $usersId = (int) ($row['users_id'] ?? 0);
        $score = $row['score'] ?? null;

        return [
            'id'             => (int) ($row['id'] ?? 0),
            'date'           => (string) ($row['evaluation_date'] ?? ''),
            'kind'           => $kind,
            'kind_label'     => self::kindLabels()[$kind],
            'scores'         => $scores,
            'score'          => $score === null ? null : (int) $score,
            'decision'       => $decision,
            'decision_label' => self::decisionLabels()[$decision] ?? '',
            'decision_style' => Rules::decisionStyle($decision),
            'justification'  => (string) ($row['justification'] ?? ''),
            'next_review'    => Rules::date($row['next_review_date'] ?? null),
            'comment'        => (string) ($row['comment'] ?? ''),
            'by'             => $usersId > 0 ? (string) getUserName($usersId) : '',
        ];
    }

    /**
     * Fournisseurs évalués dans les entités de la session, avec leur dernière évaluation et le statut
     * de leur réévaluation. $status filtre sur un statut (SupplierQualityRules::STATUSES), vide : tous.
     *
     * @return list<array<string, mixed>>
     */
    public static function supplierList(string $status = ''): array
    {
        global $DB;

        if (!(bool) Session::haveRight(Supplier::$rightname, READ)) {
            return [];
        }
        $today = self::today();
        $latest = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => getEntitiesRestrictCriteria(self::getTable(), '', '', true),
                'ORDER' => ['evaluation_date DESC', 'id DESC'],
            ]) as $row
        ) {
            $latest[(int) $row['suppliers_id']] ??= $row;
        }
        if ($latest === []) {
            return [];
        }
        $suppliers = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'entities_id'],
                'FROM'   => Supplier::getTable(),
                'WHERE'  => ['id' => array_keys($latest), 'is_deleted' => 0]
                    + getEntitiesRestrictCriteria(Supplier::getTable(), '', '', true),
            ]) as $row
        ) {
            $suppliers[(int) $row['id']] = $row;
        }
        $rows = [];
        foreach ($latest as $suppliersId => $row) {
            if (!isset($suppliers[$suppliersId])) {
                continue;
            }
            $evaluation = self::describe($row);
            $rowStatus = Rules::status($evaluation['decision'], $evaluation['next_review'], $today);
            if ($status !== '' && $rowStatus !== $status) {
                continue;
            }
            $name = trim((string) $suppliers[$suppliersId]['name']);
            $rows[] = $evaluation + [
                'suppliers_id' => $suppliersId,
                'status'       => $rowStatus,
                'status_label' => self::statusLabels()[$rowStatus],
                'status_style' => Rules::statusStyle($rowStatus),
                'supplier'     => $name !== '' ? $name : '(' . $suppliersId . ')',
                'supplier_url' => TabLink::url(Supplier::getFormURLWithID($suppliersId), self::class),
                'entity'       => (string) Dropdown::getDropdownName(
                    'glpi_entities',
                    (int) $suppliers[$suppliersId]['entities_id']
                ),
            ];
        }
        $order = array_flip(Rules::STATUSES);
        usort($rows, static fn (array $a, array $b): int => [$order[$a['status']], (string) $a['next_review']]
            <=> [$order[$b['status']], (string) $b['next_review']]);

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, int>
     */
    public static function counts(array $rows): array
    {
        $counts = array_fill_keys(Rules::STATUSES, 0);
        foreach ($rows as $row) {
            $counts[$row['status']]++;
        }
        unset($counts[Rules::STATUS_NONE]);

        return $counts;
    }

    // ------------------------------------------------------------------
    // Saisie (l'appelant a vérifié les droits : front/supplierqualityevaluation.form.php)
    // ------------------------------------------------------------------

    /**
     * Enregistre une évaluation du fournisseur. Saisie refusée (message) si la date manque ou est
     * future, si aucun critère n'est noté, sans décision, ou sans conditions ou motif pour une
     * décision autre qu'« approuvé ».
     *
     * @param array<string, mixed> $input
     * @return int identifiant de l'évaluation, 0 si refusée
     */
    public static function evaluate(Supplier $supplier, array $input): int
    {
        $today = self::today();
        $date = Rules::date($input['evaluation_date'] ?? null);
        $scores = Rules::criteria(is_array($input['criteria'] ?? null) ? $input['criteria'] : []);
        $decision = Rules::decision($input['decision'] ?? '');
        $justification = trim((string) ($input['justification'] ?? ''));
        $nextReview = Rules::date($input['next_review_date'] ?? null);
        if (($input['next_review_date'] ?? '') === '' && $date !== null) {
            $nextReview = Rules::defaultReview($date);
        }
        $errors = Rules::errors($date, $today, $scores, $decision, $justification, $nextReview);
        if ($errors !== []) {
            $messages = self::errorMessages();
            foreach ($errors as $error) {
                Session::addMessageAfterRedirect(htmlescape($messages[$error]), false, ERROR);
            }

            return 0;
        }
        $fields = self::entityOf($supplier) + [
            'suppliers_id'     => (int) $supplier->getID(),
            'kind'             => Rules::kind($input['kind'] ?? ''),
            'evaluation_date'  => $date,
            'score'            => Rules::score($scores),
            'decision'         => $decision,
            'justification'    => $justification,
            'next_review_date' => $nextReview,
            'comment'          => trim((string) ($input['comment'] ?? '')),
            'users_id'         => (int) Session::getLoginUserID(),
        ];
        foreach (Rules::CRITERIA as $key => $column) {
            $fields[$column] = $scores[$key];
        }

        return (int) (new self())->add($fields);
    }

    /**
     * Hooks::ITEM_PURGE (hook.php) : un fournisseur supprimé définitivement emporte ses évaluations
     * qualité (par CommonDBTM::delete(), qui trace la suppression).
     */
    public static function forgetSupplier(CommonDBTM $item): void
    {
        global $DB;

        if (!$item instanceof Supplier || !$DB->tableExists(self::getTable())) {
            return;
        }
        $evaluation = new self();
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['suppliers_id' => (int) $item->getID()],
            ]) as $row
        ) {
            $evaluation->delete(['id' => (int) $row['id']], true);
        }
    }

    /** Nom de l'évaluation dans l'historique et les journaux. */
    public function getName($options = [])
    {
        $supplier = new Supplier();
        $name = $supplier->getFromDB((int) ($this->fields['suppliers_id'] ?? 0)) ? (string) $supplier->getName() : '';

        return trim($name . ' ' . (string) ($this->fields['evaluation_date'] ?? ''));
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function criterionLabels(): array
    {
        return [
            'conformity'     => __('Conformity of the products and services delivered', 'grcmanager'),
            'delivery'       => __('Delivery on time', 'grcmanager'),
            'responsiveness' => __('Responsiveness and communication', 'grcmanager'),
            'complaints'     => __('Handling of complaints and nonconformities', 'grcmanager'),
            'quality_system' => __('Quality management of the supplier (certification, controls)', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function criterionHelp(): array
    {
        return [
            'conformity'     => __(
                'Deliveries that meet the order and the specifications, without rework.',
                'grcmanager'
            ),
            'delivery'       => __('Deadlines and quantities kept.', 'grcmanager'),
            'responsiveness' => __('Quick answers, one contact person, information given in time.', 'grcmanager'),
            'complaints'     => __(
                'Complaints and nonconformities handled quickly, with lasting corrections.',
                'grcmanager'
            ),
            'quality_system' => __('ISO 9001 certificate or equivalent, own controls before delivery.', 'grcmanager'),
        ];
    }

    /** @return array<int, string> */
    public static function scaleLabels(): array
    {
        return [
            0 => __('Not rated', 'grcmanager'),
            1 => __('1 - Insufficient', 'grcmanager'),
            2 => __('2 - To improve', 'grcmanager'),
            3 => __('3 - Good', 'grcmanager'),
            4 => __('4 - Very good', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function kindLabels(): array
    {
        return [
            Rules::KIND_SELECTION => __('Selection of a new supplier', 'grcmanager'),
            Rules::KIND_PERIODIC  => __('Periodic re-evaluation', 'grcmanager'),
            Rules::KIND_EVENT     => __('Re-evaluation after an event', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function decisionLabels(): array
    {
        return [
            Rules::DECISION_APPROVED    => __('Supplier approved', 'grcmanager'),
            Rules::DECISION_CONDITIONAL => __('Supplier approved with conditions', 'grcmanager'),
            Rules::DECISION_REJECTED    => __('Supplier not approved', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_REJECTED => __('Supplier not approved', 'grcmanager'),
            Rules::STATUS_OVERDUE  => __('Re-evaluation overdue', 'grcmanager'),
            Rules::STATUS_DUE_SOON => __('Re-evaluation due soon', 'grcmanager'),
            Rules::STATUS_OK       => __('Up to date', 'grcmanager'),
            Rules::STATUS_NONE     => __('Never evaluated on quality', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function errorMessages(): array
    {
        return [
            'date'          => __('Give the date of the evaluation (today or earlier).', 'grcmanager'),
            'criteria'      => __('Rate at least one quality criterion.', 'grcmanager'),
            'decision'      => __('Choose the decision on the supplier.', 'grcmanager'),
            'justification' => __('Give the conditions or the reason of the decision.', 'grcmanager'),
            'review'        => __('The next re-evaluation must come after the evaluation.', 'grcmanager'),
        ];
    }

    public static function today(): string
    {
        return substr((string) (Session::getCurrentTime() ?: date('Y-m-d H:i:s')), 0, 10);
    }
}
