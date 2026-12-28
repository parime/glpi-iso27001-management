<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\RegulatoryChangeBase;
use GlpiPlugin\Grcmanager\Install\RegulatoryWatchTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Cve\SafeUrl;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryChangeRules as Rules;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryFeedRules;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryWatchConfig;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use Html;
use Log;
use Session;

/**
 * Issue #1869 : veille réglementaire (mesure A.5.31, exigence 4.2). Registre des évolutions des textes
 * (nouveau texte, modification, acte d'exécution, transposition, recommandation...) : source, lien
 * officiel, résumé rédigé par la personne, qualification par le responsable (applicable avec son analyse
 * d'impact, ou non applicable avec son motif), obligations du registre et référentiels concernés, puis
 * actions (RegulatoryChangeTask) jusqu'à la clôture.
 *
 * Les obligations restent dans leur registre (ComplianceObligation) : une évolution les cite, elle ne
 * change jamais leur statut de conformité, ni l'évaluation d'un référentiel, ni la SoA. Qualification,
 * clôture et réouverture passent par qualify(), close() et reopen() ; un état reçu du formulaire est
 * ignoré. Droit de la rubrique « Réglementations » (SectionRights::REGULATION), entités de la session.
 */
class RegulatoryChange extends RegulatoryChangeBase
{
    public const RIGHTNAME = SectionRights::REGULATION;

    public const FK = 'plugin_grcmanager_regulatorychanges_id';
    public const OBLIGATION_FK = 'plugin_grcmanager_complianceobligations_id';
    public const ISMS_CHANGE_FK = 'plugin_grcmanager_ismschanges_id';

    /** Mesure et exigence couvertes (cadre de preuve sur leur fiche). */
    public const EVIDENCE_CODES = ['A.5.31', '4.2'];

    /** Registre des modifications du SMSI (#1864, exigence 6.3), relié dès qu'il existe. */
    public const ISMS_CHANGE_CLASS = 'GlpiPlugin\\Grcmanager\\IsmsChange';

    public const SEARCH_STATUS = 3;

    /** Champs posés seulement par une décision (jamais par la fiche). */
    private const DECISION_FIELDS = [
        'status', 'users_id_qualification', 'date_qualification', 'date_closed', 'closing_comment',
    ];

    /** Vrai seulement pendant qualify(), close() et reopen() ; jamais une valeur reçue d'un formulaire. */
    private bool $deciding = false;

    public static function getTable($classname = null)
    {
        return RegulatoryWatchTables::CHANGES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Regulatory change', 'Regulatory changes', $nb, 'grcmanager');
    }

    public static function getMenuName()
    {
        return __('Regulatory watch', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-news';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_TO_QUALIFY     => __('To qualify', 'grcmanager'),
            Rules::STATUS_APPLICABLE     => __('Applicable, actions in progress', 'grcmanager'),
            Rules::STATUS_NOT_APPLICABLE => _x('regulatory change', 'Not applicable', 'grcmanager'),
            Rules::STATUS_CLOSED         => __('Applicable, handled', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function natureLabels(): array
    {
        return [
            Rules::NATURE_NEW           => __('New text', 'grcmanager'),
            Rules::NATURE_AMENDMENT     => __('Amendment of a text', 'grcmanager'),
            Rules::NATURE_IMPLEMENTING  => __('Implementing or delegated act, decree', 'grcmanager'),
            Rules::NATURE_TRANSPOSITION => __('National transposition', 'grcmanager'),
            Rules::NATURE_GUIDANCE      => __('Guidance or recommendation of an authority', 'grcmanager'),
            Rules::NATURE_DECISION      => __('Court ruling or sanction', 'grcmanager'),
            Rules::NATURE_REPEAL        => __('Repeal', 'grcmanager'),
            Rules::NATURE_CONTRACT      => __('New requirement of a customer or contract', 'grcmanager'),
            Rules::NATURE_OTHER         => __('Other'),
        ];
    }

    /**
     * Domaines des actions : libellé, icône, écran du plugin à mettre à jour (null : aucun).
     *
     * @return array<string, array{label: string, icon: string, module: class-string|null}>
     */
    public static function areas(): array
    {
        return [
            Rules::AREA_OBLIGATION => [
                'label' => __('Update the obligations register', 'grcmanager'), 'icon' => 'ti-gavel',
                'module' => ComplianceObligation::class,
            ],
            Rules::AREA_POLICY     => [
                'label' => __('Revise a policy or procedure', 'grcmanager'), 'icon' => 'ti-file-text',
                'module' => Policy::class,
            ],
            Rules::AREA_CONTROL    => [
                'label' => __('Adapt a control', 'grcmanager'), 'icon' => 'ti-shield-check',
                'module' => Control::class,
            ],
            Rules::AREA_SOA        => [
                'label' => __('Review the Statement of Applicability', 'grcmanager'), 'icon' => 'ti-file-certificate',
                'module' => Control::class,
            ],
            Rules::AREA_RISK       => [
                'label' => __('Reassess the risks', 'grcmanager'), 'icon' => 'ti-shield-exclamation',
                'module' => Risk::class,
            ],
            Rules::AREA_SUPPLIER   => [
                'label' => __('Adapt supplier contracts', 'grcmanager'), 'icon' => 'ti-truck',
                'module' => SupplierRisk::class,
            ],
            Rules::AREA_TRAINING   => [
                'label' => __('Inform or train the people concerned', 'grcmanager'), 'icon' => 'ti-school',
                'module' => Training::class,
            ],
            Rules::AREA_OTHER      => [
                'label' => __('Other action', 'grcmanager'), 'icon' => 'ti-dots', 'module' => null,
            ],
        ];
    }

    /** @return array{label: string, url: string}|null écran à mettre à jour, si la session peut le lire */
    public static function areaScreen(string $area): ?array
    {
        $module = self::areas()[Rules::area($area)]['module'];
        if ($module === null || !$module::canView()) {
            return null;
        }

        return ['label' => (string) $module::getTypeName(2), 'url' => (string) $module::getSearchURL()];
    }

    public static function statusBadge(mixed $value): string
    {
        $status = Rules::status($value);
        $style = Rules::statusStyle($status);

        return Badge::html(
            sprintf('bg-%1$s-subtle text-%1$s-emphasis', $style['color']),
            $style['icon'],
            self::statusLabels()[$status]
        );
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            Rules::ERROR_IMPACT             => __('Describe the impact of an applicable change.', 'grcmanager'),
            Rules::ERROR_REASON             => __('Say why the change is not applicable.', 'grcmanager'),
            Rules::ERROR_TASKS_OPEN         => __(
                'Some actions are still open: mark them done, or not needed with a justification, first.',
                'grcmanager'
            ),
            Rules::ERROR_CLOSING_COMMENT    => __(
                'Without any action, say in the closing comment why nothing had to be done.',
                'grcmanager'
            ),
            Rules::ERROR_NOT_APPLICABLE_YET => __(
                'Actions and closure are only for a change qualified as applicable.',
                'grcmanager'
            ),
            Rules::ERROR_CLOSED             => __('Reopen this change before editing its decision.', 'grcmanager'),
            Rules::ERROR_JUSTIFICATION      => __('Say why this action is not needed.', 'grcmanager'),
            default                         => __('This status change is not possible.', 'grcmanager'),
        };
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        foreach (self::DECISION_FIELDS as $field) {
            unset($input[$field]);
        }
        $input['status'] = Rules::STATUS_TO_QUALIFY;
        $input['origin'] = isset(RegulatoryFeedRules::SOURCES[$input['origin'] ?? ''])
            ? (string) $input['origin'] : Rules::ORIGIN_MANUAL;
        if (Rules::date($input['date_qualify_by'] ?? null) === null) {
            $input['date_qualify_by'] = Rules::qualifyBy(date('Y-m-d'), RegulatoryWatchConfig::delay());
        }

        return $this->checkInput($input, true);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        unset($input['origin']);
        if (!$this->deciding) {
            foreach (self::DECISION_FIELDS as $field) {
                unset($input[$field]);
            }
        }

        return $this->checkInput($input, false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        foreach (['name', 'reference', 'authority'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Say what changes in the regulation.', 'grcmanager'));
        }
        if (array_key_exists('url', $input)) {
            $input['url'] = trim((string) $input['url']);
            if ($input['url'] !== '' && (strlen($input['url']) > 500 || !SafeUrl::isWebUrl($input['url']))) {
                return self::refuse(__('The official link must be a complete http or https address.', 'grcmanager'));
            }
        }
        if (array_key_exists('nature', $input)) {
            $input['nature'] = Rules::nature($input['nature']);
        }
        foreach (['date_publication', 'date_application', 'date_qualify_by'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        foreach (['users_id', 'groups_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }
        if (array_key_exists('frameworks', $input)) {
            // Un référentiel désactivé depuis, absent de la liste affichée, reste rattaché.
            $hidden = array_diff(
                Rules::frameworks($this->fields['frameworks'] ?? null, FrameworkConfig::keys()),
                FrameworkConfig::enabled()
            );
            $input['frameworks'] = (string) json_encode(array_values(array_unique(array_merge(
                Rules::frameworks($input['frameworks'], FrameworkConfig::enabled()),
                $hidden
            ))));
        }
        $input = $this->checkIsmsChange($input);
        if (!$isAdd) {
            $merged = $input + $this->fields;
            $error = Rules::textError(
                Rules::status($merged['status'] ?? ''),
                (string) ($merged['impact'] ?? ''),
                (string) ($merged['reason'] ?? '')
            );
            if ($error !== '') {
                return self::refuse(self::errorMessage($error));
            }
        }

        return $input;
    }

    /**
     * Modification du SMSI liée : seulement si la session peut la lire ; un lien inchangé est gardé.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function checkIsmsChange(array $input): array
    {
        if (!array_key_exists(self::ISMS_CHANGE_FK, $input)) {
            return $input;
        }
        $id = max(0, (int) $input[self::ISMS_CHANGE_FK]);
        $current = (int) ($this->fields[self::ISMS_CHANGE_FK] ?? 0);
        if ($id !== $current && $id > 0 && self::ismsChange($id) === null) {
            unset($input[self::ISMS_CHANGE_FK]);

            return $input;
        }
        $input[self::ISMS_CHANGE_FK] = $id;

        return $input;
    }

    public function post_addItem()
    {
        $this->syncObligations();
        MySpace::forgetCount();
    }

    public function post_updateItem($history = true)
    {
        $this->syncObligations();
        MySpace::forgetCount();
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $id = (int) $this->getID();
        RegulatoryChangeTask::purgeForChange($id);
        $DB->delete(RegulatoryWatchTables::OBLIGATIONS, [self::FK => $id]);
        MySpace::forgetCount();
    }

    // ------------------------------------------------------------------
    // Décisions
    // ------------------------------------------------------------------

    /**
     * Qualification par une personne : applicable (analyse d'impact) ou non (motif). $input : champs de
     * la fiche envoyés avec la décision. Renvoie vrai si c'est enregistré.
     *
     * @param array<string, mixed> $input
     */
    public function qualify(bool $applicable, array $input = []): bool
    {
        $error = Rules::qualifyError(
            Rules::status($this->fields['status'] ?? ''),
            $applicable,
            (string) ($input['impact'] ?? $this->fields['impact'] ?? ''),
            (string) ($input['reason'] ?? $this->fields['reason'] ?? ''),
            RegulatoryChangeTask::forChange((int) $this->getID())
        );

        return $this->decide($error, [
            'status'                 => $applicable ? Rules::STATUS_APPLICABLE : Rules::STATUS_NOT_APPLICABLE,
            'users_id_qualification' => (int) Session::getLoginUserID(),
            'date_qualification'     => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ] + $input);
    }

    public function close(string $comment): bool
    {
        $comment = trim($comment);

        return $this->decide(Rules::closeError(
            Rules::status($this->fields['status'] ?? ''),
            RegulatoryChangeTask::forChange((int) $this->getID()),
            $comment
        ), ['status' => Rules::STATUS_CLOSED, 'date_closed' => date('Y-m-d'), 'closing_comment' => $comment]);
    }

    public function reopen(): bool
    {
        $closed = Rules::status($this->fields['status'] ?? '') === Rules::STATUS_CLOSED;

        return $this->decide(
            $closed ? '' : Rules::ERROR_NOT_CLOSED,
            ['status' => Rules::STATUS_APPLICABLE, 'date_closed' => null]
        );
    }

    /** @param array<string, mixed> $input */
    private function decide(string $error, array $input): bool
    {
        if ($error !== '') {
            return self::refuse(self::errorMessage($error));
        }
        $this->deciding = true;
        try {
            return (bool) $this->update(['id' => (int) $this->getID()] + $input);
        } finally {
            $this->deciding = false;
        }
    }

    // ------------------------------------------------------------------
    // Obligations, référentiels et modification du SMSI liés
    // ------------------------------------------------------------------

    /**
     * Obligations liées, telles qu'enregistrées (sans contrôle de lecture).
     *
     * @return list<int>
     */
    private static function linkedObligationIds(int $changeId): array
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => [self::OBLIGATION_FK],
                'FROM'   => RegulatoryWatchTables::OBLIGATIONS,
                'WHERE'  => [self::FK => $changeId],
                'ORDER'  => ['id ASC'],
            ]) as $row
        ) {
            $ids[] = (int) $row[self::OBLIGATION_FK];
        }

        return $ids;
    }

    /**
     * Obligations liées que la session peut lire.
     *
     * @return array<int, array{name: string, url: string}>
     */
    public static function obligations(int $changeId): array
    {
        $list = [];
        foreach (self::linkedObligationIds($changeId) as $id) {
            $name = self::obligationName($id);
            if ($name !== null) {
                $list[$id] = ['name' => $name, 'url' => ComplianceObligation::getFormURLWithID($id)];
            }
        }

        return $list;
    }

    public static function obligationName(int $id): ?string
    {
        if (FormPreset::readableId(ComplianceObligation::class, $id) === 0) {
            return null;
        }
        $obligation = new ComplianceObligation();
        $obligation->getFromDB($id);

        return (string) $obligation->fields['title'];
    }

    /**
     * Enregistre les obligations choisies (champ « _obligations »). Une obligation que la session ne
     * peut pas lire n'est ni ajoutée ni retirée.
     */
    private function syncObligations(): void
    {
        global $DB;

        if (!is_array($this->input) || !array_key_exists('_obligations', $this->input)) {
            return;
        }
        $changeId = (int) $this->getID();
        $wanted = Rules::ids($this->input['_obligations']);
        $current = self::linkedObligationIds($changeId);
        foreach (array_diff($wanted, $current) as $id) {
            $name = self::obligationName($id);
            if ($name !== null) {
                $DB->insert(RegulatoryWatchTables::OBLIGATIONS, [self::FK => $changeId, self::OBLIGATION_FK => $id]);
                $this->logObligation($changeId, $name, Log::HISTORY_ADD_RELATION);
            }
        }
        foreach (array_diff($current, $wanted) as $id) {
            $name = self::obligationName($id);
            if ($name !== null) {
                $DB->delete(RegulatoryWatchTables::OBLIGATIONS, [self::FK => $changeId, self::OBLIGATION_FK => $id]);
                $this->logObligation($changeId, $name, Log::HISTORY_DEL_RELATION);
            }
        }
    }

    private function logObligation(int $changeId, string $name, int $action): void
    {
        $values = $action === Log::HISTORY_DEL_RELATION ? [0, $name, ''] : [0, '', $name];
        Log::history($changeId, self::class, $values, ComplianceObligation::class, $action);
    }

    /** Obligation supprimée définitivement : plus citée par une évolution ni par une action. */
    public static function forgetObligation(int $obligationId): void
    {
        global $DB;

        $where = [self::OBLIGATION_FK => $obligationId];
        $DB->delete(RegulatoryWatchTables::OBLIGATIONS, $where);
        $DB->update(RegulatoryWatchTables::TASKS, [self::OBLIGATION_FK => 0], $where);
    }

    /** @return array<int, string> obligations des entités et des normes de la session */
    private static function obligationChoices(): array
    {
        global $DB;

        if (!ComplianceObligation::canView()) {
            return [];
        }
        $table = ComplianceObligation::getTable();
        $choices = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => $table,
                'WHERE'  => ItemStandard::perimeter(ComplianceObligation::class, $table),
                'ORDER'  => ['title ASC'],
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['title'];
        }

        return $choices;
    }

    /** @return list<string> noms des référentiels enregistrés */
    public static function frameworkNames(mixed $value): array
    {
        $names = FrameworkConfig::frameworks();

        return array_map(
            static fn (string $key): string => (string) $names[$key],
            Rules::frameworks($value, array_keys($names))
        );
    }

    /** @return class-string<\CommonDBTM>|null registre des modifications du SMSI, s'il existe et se lit */
    private static function ismsChangeClass(): ?string
    {
        $class = self::ISMS_CHANGE_CLASS;

        return class_exists($class) && is_a($class, \CommonDBTM::class, true) && $class::canView() ? $class : null;
    }

    /** @return array{name: string, url: string}|null modification du SMSI liée, si la session peut la lire */
    public static function ismsChange(int $id): ?array
    {
        $class = self::ismsChangeClass();
        if ($class === null || FormPreset::readableId($class, $id) === 0) {
            return null;
        }
        $change = new $class();
        $change->getFromDB($id);

        return ['name' => (string) $change->getName(), 'url' => $class::getFormURLWithID($id)];
    }

    /** @return array<int, string>|null null : registre absent ou sans droit */
    private static function ismsChangeChoices(int $current): ?array
    {
        global $DB;

        $class = self::ismsChangeClass();
        if ($class === null) {
            return null;
        }
        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => $class::getTable(),
                'WHERE'  => EntityPerimeter::criteria($class::getTable()),
                'ORDER'  => ['id DESC'],
                'LIMIT'  => 200,
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }
        if ($current > 0 && !isset($choices[$current])) {
            $choices[$current] = self::ismsChange($current)['name'] ?? '#' . $current;
        }

        return $choices;
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(RegulatoryChangeTask::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        $id = $isNew ? 0 : (int) $this->getID();
        $selected = array_keys(self::obligations($id));
        if ($isNew) {
            FormPreset::forget($this, [self::ISMS_CHANGE_FK, 'url', 'users_id']);
            $this->fields['users_id'] = (int) Session::getLoginUserID();
            $this->fields['date_qualify_by'] = Rules::qualifyBy(date('Y-m-d'), RegulatoryWatchConfig::delay());
            // Évolution créée depuis la fiche d'une obligation.
            $preset = FormPreset::readableId(ComplianceObligation::class, (int) ($options[self::OBLIGATION_FK] ?? 0));
            $selected = $preset > 0 ? [$preset] : [];
        }
        $status = Rules::status($this->fields['status'] ?? '');
        $tasks = RegulatoryChangeTask::forChange($id);
        $names = FrameworkConfig::frameworks();
        $qualifiedBy = (int) ($this->fields['users_id_qualification'] ?? 0);
        $url = (string) ($this->fields['url'] ?? '');
        $ismsChangeId = (int) ($this->fields[self::ISMS_CHANGE_FK] ?? 0);

        TemplateRenderer::getInstance()->display('@grcmanager/regulatory_change_form.html.twig', [
            'item'              => $this,
            'params'            => $options,
            'is_new'            => $isNew,
            'can_edit'          => !$isNew && $this->canUpdateItem() && self::canUpdate(),
            'status'            => $status,
            'status_badge_html' => self::statusBadge($status),
            'natures'           => self::natureLabels(),
            'link'              => SafeUrl::isWebUrl($url) ? $url : '',
            'origin'            => RegulatoryFeedRules::SOURCES[$this->fields['origin'] ?? '']['label'] ?? '',
            'overdue'           => Rules::isOverdue($this->fields['date_qualify_by'] ?? null, $status, date('Y-m-d')),
            'frameworks'        => array_intersect_key($names, array_flip(FrameworkConfig::enabled())),
            'selected_frameworks' => Rules::frameworks($this->fields['frameworks'] ?? null, array_keys($names)),
            'can_view_obligations' => (bool) ComplianceObligation::canView(),
            'obligations'       => self::obligationChoices(),
            'selected_obligations' => $selected,
            'linked_obligations' => self::obligations($id),
            'isms_change_fk'    => self::ISMS_CHANGE_FK,
            'isms_changes'      => self::ismsChangeChoices($ismsChangeId),
            'isms_change'       => self::ismsChange($ismsChangeId),
            'qualification'     => $qualifiedBy > 0 ? [
                'user' => getUserName($qualifiedBy),
                'date' => Html::convDateTime((string) ($this->fields['date_qualification'] ?? '')),
            ] : null,
            'date_closed'       => Html::convDate($this->fields['date_closed'] ?? null),
            'tasks_total'       => count($tasks),
            'tasks_open'        => Rules::openTasks($tasks),
            'tasks_url'         => $isNew ? '' : TabLink::forItem(self::class, $id, RegulatoryChangeTask::class),
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Onglet « Veille réglementaire » d'une obligation
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof ComplianceObligation || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getMenuName(),
            count(self::forObligation((int) $item->getID())),
            $item::class,
            self::getIcon()
        );
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof ComplianceObligation || !self::canView() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        $id = (int) $item->getID();
        $rows = [];
        foreach (self::forObligation($id) as $row) {
            $status = Rules::status($row['status']);
            $rows[] = [
                'name'      => (string) $row['name'],
                'url'       => self::getFormURLWithID((int) $row['id']),
                'nature'    => self::natureLabels()[Rules::nature($row['nature'])],
                'published' => Html::convDate($row['date_publication'] ?? null),
                'status'    => self::statusLabels()[$status],
                'style'     => Rules::statusStyle($status),
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/regulatory_change_obligation.html.twig', [
            'rows'    => $rows,
            'add_url' => self::canCreate()
                ? self::getFormURL() . '?' . http_build_query([self::OBLIGATION_FK => $id]) : '',
        ]);

        return true;
    }

    /** @return list<array<string, mixed>> évolutions lisibles qui citent cette obligation */
    private static function forObligation(int $obligationId): array
    {
        global $DB;

        $links = [];
        foreach (
            $DB->request([
                'SELECT' => [self::FK],
                'FROM'   => RegulatoryWatchTables::OBLIGATIONS,
                'WHERE'  => [self::OBLIGATION_FK => $obligationId],
            ]) as $row
        ) {
            $links[] = (int) $row[self::FK];
        }

        return $links === [] ? [] : self::rows(['id' => $links]);
    }

    // ------------------------------------------------------------------
    // Recherche et liste
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $text = static fn (int $id, string $field, string $name): array => [
            'id' => $id, 'table' => $table, 'field' => $field, 'name' => $name, 'datatype' => 'text',
            'massiveaction' => false,
        ];
        $tab = [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            [
                'id' => 1, 'table' => $table, 'field' => 'name', 'name' => self::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            [
                'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
                'massiveaction' => false,
            ],
            [
                'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
                'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
            ],
            [
                'id' => 4, 'table' => $table, 'field' => 'nature', 'name' => __('Kind of change', 'grcmanager'),
                'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
            ],
            [
                'id' => 5, 'table' => $table, 'field' => 'reference', 'name' => __('Text concerned', 'grcmanager'),
                'datatype' => 'string', 'massiveaction' => false,
            ],
            [
                'id' => 6, 'table' => $table, 'field' => 'authority', 'name' => __('Issued by', 'grcmanager'),
                'datatype' => 'string', 'massiveaction' => false,
            ],
            [
                'id' => 7, 'table' => $table, 'field' => 'date_publication',
                'name' => __('Publication date', 'grcmanager'), 'datatype' => 'date', 'massiveaction' => false,
            ],
            [
                'id' => 8, 'table' => $table, 'field' => 'date_application',
                'name' => __('Applies from', 'grcmanager'), 'datatype' => 'date', 'massiveaction' => false,
            ],
            [
                'id' => 9, 'table' => $table, 'field' => 'date_qualify_by',
                'name' => __('To qualify before', 'grcmanager'), 'datatype' => 'date',
            ],
            [
                'id' => 10, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
                'name' => _x('owner', 'Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            ],
            [
                'id' => 11, 'table' => 'glpi_groups', 'field' => 'completename', 'linkfield' => 'groups_id',
                'name' => __('Responsible group', 'grcmanager'), 'datatype' => 'dropdown',
            ],
            [
                'id' => 12, 'table' => $table, 'field' => 'date_qualification',
                'name' => __('Qualified on', 'grcmanager'), 'datatype' => 'datetime', 'massiveaction' => false,
            ],
            [
                'id' => 13, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_qualification',
                'name' => __('Qualified by', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
                'massiveaction' => false,
            ],
            $text(14, 'summary', __('Summary in your own words', 'grcmanager')),
            $text(15, 'impact', __('Impact on the organisation', 'grcmanager')),
            $text(16, 'reason', __('Reason if not applicable', 'grcmanager')),
            [
                'id' => 17, 'table' => $table, 'field' => 'frameworks',
                'name' => __('Frameworks concerned', 'grcmanager'), 'datatype' => 'specific', 'nosearch' => true,
                'massiveaction' => false,
            ],
            [
                'id' => 18, 'table' => $table, 'field' => 'url', 'name' => __('Official link', 'grcmanager'),
                'datatype' => 'weblink', 'massiveaction' => false,
            ],
            [
                'id' => 19, 'table' => $table, 'field' => 'date_closed', 'name' => __('Closed on', 'grcmanager'),
                'datatype' => 'date', 'massiveaction' => false,
            ],
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return match ($field) {
            'status'     => self::statusBadge($value),
            'nature'     => htmlescape(self::natureLabels()[Rules::nature($value)]),
            'frameworks' => htmlescape(implode(', ', self::frameworkNames($value))),
            default      => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $choices = match ($field) {
            'status' => self::statusLabels(),
            'nature' => self::natureLabels(),
            default  => null,
        };
        if ($choices === null) {
            return parent::getSpecificValueToSelect($field, $name, $values, $options);
        }
        $options['display'] = false;
        $options['value'] = is_array($values) ? ($values[$field] ?? '') : $values;

        return Dropdown::showFromArray($name, $choices, $options);
    }

    /** Adresse de la liste filtrée sur un état. */
    public static function listUrl(string $status): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => self::SEARCH_STATUS, 'searchtype' => 'equals', 'value' => $status]],
            'reset'    => 'reset',
        ]);
    }

    /** Encadré de la liste : un compteur par état, les retards et l'ajout. */
    public static function showOverview(): void
    {
        $counts = array_fill_keys(Rules::STATUSES, 0);
        foreach (self::rows() as $row) {
            $counts[Rules::status($row['status'])]++;
        }
        $cards = [];
        foreach (self::statusLabels() as $status => $label) {
            $cards[] = [
                'label' => $label,
                'count' => $counts[$status],
                'style' => Rules::statusStyle($status),
                'url'   => self::listUrl($status),
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/regulatory_change_overview.html.twig', [
            'cards'   => $cards,
            'summary' => self::summary(),
            'add_url' => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    // ------------------------------------------------------------------
    // Synthèse : preuve, revue de direction, tableau de bord, « Mon espace »
    // ------------------------------------------------------------------

    /**
     * Évolutions des entités de la session, vide sans le droit.
     *
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    public static function rows(array $where = []): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $criteria = [EntityPerimeter::criteria(self::getTable())];
        if ($where !== []) {
            $criteria[] = $where;
        }

        return array_values(iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => $criteria,
            'ORDER' => ['date_publication DESC', 'id DESC'],
        ])));
    }

    /**
     * @param list<array<string, mixed>>|null $rows
     * @return array{total: int, qualified: int, applicable: int, not_applicable: int, on_time_rate: int|null,
     *     to_qualify: int, overdue: int, in_progress: int, open_tasks: int, late_tasks: int}
     */
    public static function summary(?string $start = null, ?string $end = null, ?array $rows = null): array
    {
        $end ??= date('Y-m-d');
        $start ??= (new \DateTimeImmutable($end))->modify('-12 months')->format('Y-m-d');
        $rows ??= self::rows();
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);

        return Rules::summarize($rows, RegulatoryChangeTask::forChanges($ids), $start, $end);
    }

    /**
     * Cadre de preuve de la mesure A.5.31 et de l'exigence 4.2, null pour les autres ou sans droit.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::EVIDENCE_CODES, true) || !self::canView()) {
            return null;
        }

        return self::summary() + ['date' => Html::convDate(date('Y-m-d')), 'url' => self::getSearchURL()];
    }

    /**
     * Section « Veille réglementaire » du dossier de la revue de direction : synthèse de la période et
     * évolutions applicables en cours ou enregistrées pendant la période. Null sans le droit.
     *
     * @return array<string, mixed>|null
     */
    public static function managementReviewSummary(string $start, string $end): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $rows = self::rows();
        $listed = [];
        foreach ($rows as $row) {
            $status = Rules::status($row['status']);
            $created = substr((string) ($row['date_creation'] ?? ''), 0, 10);
            $pending = in_array($status, [Rules::STATUS_TO_QUALIFY, Rules::STATUS_APPLICABLE], true);
            if (!$pending && ($created < $start || $created > $end)) {
                continue;
            }
            $listed[] = [
                'name'        => (string) $row['name'],
                'reference'   => (string) $row['reference'],
                'application' => Html::convDate($row['date_application'] ?? null),
                'status'      => self::statusLabels()[$status],
                'overdue'     => Rules::isOverdue($row['date_qualify_by'] ?? null, $status, $end),
                'tasks_open'  => Rules::openTasks(RegulatoryChangeTask::forChange((int) $row['id'])),
            ];
        }

        return ['summary' => self::summary($start, $end, $rows), 'changes' => $listed];
    }

    /**
     * Carte « Évolutions réglementaires à qualifier ». Vide sans le droit.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function toQualifyCard(array $params = []): array
    {
        return [
            'number' => count(self::rows(['status' => Rules::STATUS_TO_QUALIFY])),
            'url'    => self::canView() ? self::listUrl(Rules::STATUS_TO_QUALIFY) : '',
            'label'  => $params['label'] ?? __('Regulatory changes to qualify', 'grcmanager'),
            'icon'   => self::getIcon(),
        ];
    }

    /**
     * « Mon espace » : évolutions que la personne doit qualifier.
     *
     * @return list<array{id: int, name: string, due: string|null, url: string}>
     */
    public static function awaiting(int $usersId): array
    {
        return array_map(static fn (array $row): array => [
            'id'   => (int) $row['id'],
            'name' => (string) $row['name'],
            'due'  => $row['date_qualify_by'] !== null ? (string) $row['date_qualify_by'] : null,
            'url'  => self::getFormURLWithID((int) $row['id']),
        ], self::rows(['users_id' => $usersId, 'status' => Rules::STATUS_TO_QUALIFY]));
    }
}
