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

use Appliance;
use CommonDBTM;
use CommonGLPI;
use Computer;
use Contract;
use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\NonconformingOutputBase;
use GlpiPlugin\Grcmanager\Install\CalibrationTables;
use GlpiPlugin\Grcmanager\Install\NonconformingOutputTables;
use GlpiPlugin\Grcmanager\Services\Quality\CalibrationRules;
use GlpiPlugin\Grcmanager\Services\Quality\NonconformingOutputRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\Traits\Iso9001ScopedTrait;
use Html;
use Log;
use NetworkEquipment;
use NotificationEvent;
use Peripheral;
use Session;
use Software;

/**
 * Issue #1507 (lot 5) : maîtrise des éléments de sortie non conformes (ISO 9001, 8.7).
 *
 * Registre léger des produits et services non conformes, page de la rubrique « Qualité (ISO 9001) » :
 * produit ou service (texte, et lien facultatif vers un élément de GLPI), détection, quantité ou lot,
 * décision d'une personne habilitée et sa justification, statut, client informé. Une non-conformité
 * (registre « Non-conformités et amélioration ») se crée depuis la fiche, rattachée à ISO 9001, ou
 * s'y lie ; son onglet montre alors l'élément lié. Un étalonnage non conforme (lot 4) propose
 * d'ouvrir un élément pour vérifier l'impact sur les mesures déjà faites.
 *
 * Droits : celui de la rubrique (SectionRights::QUALITY), l'accès à ISO 9001 et la norme active
 * (Iso9001ScopedTrait), les entités de la session. Rien ne change automatiquement : le statut est
 * choisi par l'utilisateur (NonconformingOutputRules refuse seulement un passage incohérent) ; la
 * personne habilitée est prévenue quand une décision est attendue.
 */
class NonconformingOutput extends NonconformingOutputBase
{
    use Iso9001ScopedTrait;

    public const RIGHTNAME = SectionRights::QUALITY;

    /** Éléments de GLPI qui peuvent être le produit ou le service concerné. */
    public const ITEMTYPES = [
        Software::class, Appliance::class, Computer::class, Peripheral::class, NetworkEquipment::class,
        Contract::class,
    ];

    public const EVENT = 'nonconformingoutput_decision';

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '8.7';

    /** Options de recherche des filtres (liste, carte du tableau de bord). */
    public const SEARCH_STATUS = 3;
    public const SEARCH_DECISION = 4;

    public static function getTable($classname = null)
    {
        return NonconformingOutputTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Nonconforming output', 'Nonconforming outputs', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-package-off';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_OPEN    => __('Open, decision expected', 'grcmanager'),
            Rules::STATUS_DECIDED => __('Decided, treatment in progress', 'grcmanager'),
            Rules::STATUS_CLOSED  => __('Closed, treated', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function decisionLabels(): array
    {
        return [
            Rules::DECISION_REWORK     => __('Rework or correction', 'grcmanager'),
            Rules::DECISION_CONCESSION => __('Concession or acceptance by the customer', 'grcmanager'),
            Rules::DECISION_SCRAP      => __('Scrap', 'grcmanager'),
            Rules::DECISION_RECALL     => __('Return or recall', 'grcmanager'),
            Rules::DECISION_OTHER      => __('Other decision', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function missingLabels(): array
    {
        return [
            Rules::MISSING_DECISION      => __('the decision', 'grcmanager'),
            Rules::MISSING_DECIDER       => __('the person who decides', 'grcmanager'),
            Rules::MISSING_DECISION_DATE => __('the date of the decision', 'grcmanager'),
            Rules::MISSING_JUSTIFICATION => __('the justification', 'grcmanager'),
            Rules::MISSING_CUSTOMER      => __('whether the customer was informed', 'grcmanager'),
        ];
    }

    /**
     * Types d'éléments de GLPI que la session peut lire.
     *
     * @return list<string>
     */
    public static function readableItemtypes(): array
    {
        return array_values(array_filter(
            self::ITEMTYPES,
            static fn (string $itemtype): bool => (bool) $itemtype::canView()
        ));
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    public function prepareInputForAdd($input)
    {
        $input = $this->checkInput(is_array($input) ? $input : [], true);
        if ($input === false) {
            return false;
        }
        $input['users_id'] = (int) Session::getLoginUserID();

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        $input = is_array($input) ? $input : [];
        // Saisi par et étalonnage d'origine ne changent pas après la création.
        unset($input['users_id'], $input['calibrationrecords_id']);

        return $this->checkInput($input, false);
    }

    /**
     * Normalise et vérifie la saisie : produit ou service, dates, décision complète pour le statut
     * choisi, passage de statut permis, personne habilitée, élément de GLPI et non-conformité lisibles.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::normalize($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Name the product or service concerned.', 'grcmanager'));
        }
        $input = $this->checkLinkedItem($input);
        if ($isAdd) {
            $recordId = (int) ($input['calibrationrecords_id'] ?? 0);
            $input['calibrationrecords_id'] = self::readableCalibrationRecord($recordId) === null ? 0 : $recordId;
        }

        $merged = $input + ($isAdd ? [] : $this->fields);
        $error = self::ruleError($isAdd ? Rules::STATUS_OPEN : (string) ($this->fields['status'] ?? ''), $merged);
        if ($error !== '') {
            return self::refuse($error);
        }

        $decider = (int) ($input['users_id_decision'] ?? 0);
        if (
            $decider > 0 && $decider !== (int) ($this->fields['users_id_decision'] ?? 0)
            && !self::canDecide(
                $decider,
                (int) ($merged['entities_id'] ?? Session::getActiveEntity()),
                (bool) ($merged['is_recursive'] ?? false)
            )
        ) {
            return self::refuse(__(
                'The person who decides must have the Quality right and access to ISO 9001 in the entity.',
                'grcmanager'
            ));
        }
        $ncId = (int) ($input['nonconformities_id'] ?? 0);
        if (
            $ncId > 0 && $ncId !== (int) ($this->fields['nonconformities_id'] ?? 0)
            && FormPreset::readableId(Nonconformity::class, $ncId) === 0
        ) {
            return self::refuse(__('Choose a nonconformity you can view.', 'grcmanager'));
        }

        return $input;
    }

    /**
     * Valeurs reçues remises en forme (textes coupés, listes fermées, dates, nombres).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalize(array $input, bool $isAdd): array
    {
        foreach (['name', 'quantity'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::status($input['status'] ?? Rules::STATUS_OPEN);
        }
        if (array_key_exists('decision', $input)) {
            $input['decision'] = Rules::decision($input['decision']);
        }
        foreach (['detection_date', 'decision_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        if ($isAdd && ($input['detection_date'] ?? null) === null) {
            $input['detection_date'] = CalibrationPlan::today();
        }
        if (array_key_exists('customer_informed', $input)) {
            $input['customer_informed'] = (int) (bool) $input['customer_informed'];
        }
        foreach (['users_id_detection', 'users_id_decision', 'nonconformities_id', 'items_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }

        return $input;
    }

    /**
     * Message d'erreur des règles (dates, passage de statut, décision incomplète), vide si tout va.
     *
     * @param array<string, mixed> $merged valeurs après la saisie
     */
    private static function ruleError(string $oldStatus, array $merged): string
    {
        $dates = Rules::dateError(
            $merged['detection_date'] ?? null,
            $merged['decision_date'] ?? null,
            CalibrationPlan::today()
        );
        if ($dates !== '') {
            return match ($dates) {
                'detection_future' => __('The detection date cannot be in the future.', 'grcmanager'),
                'decision_future'  => __('The date of the decision cannot be in the future.', 'grcmanager'),
                default            => __('The decision cannot precede the detection.', 'grcmanager'),
            };
        }
        $newStatus = (string) ($merged['status'] ?? Rules::STATUS_OPEN);
        if (!Rules::canTransition($oldStatus, $newStatus)) {
            return __('Record the decision before closing the nonconforming output.', 'grcmanager');
        }
        $missing = Rules::missing($newStatus, $merged);
        if ($missing === []) {
            return '';
        }
        $labels = array_map(static fn (string $key): string => self::missingLabels()[$key], $missing);

        return sprintf(__('To set this status, give %s.', 'grcmanager'), implode(', ', $labels));
    }

    /**
     * Élément de GLPI concerné : type de la liste ITEMTYPES et élément lisible, sinon aucun lien. Un
     * lien déjà enregistré et inchangé est gardé.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function checkLinkedItem(array $input): array
    {
        if (!array_key_exists('itemtype', $input) && !array_key_exists('items_id', $input)) {
            return $input;
        }
        $itemtype = (string) ($input['itemtype'] ?? $this->fields['itemtype'] ?? '');
        $itemsId = (int) ($input['items_id'] ?? $this->fields['items_id'] ?? 0);
        $unchanged = $itemtype === (string) ($this->fields['itemtype'] ?? '')
            && $itemsId === (int) ($this->fields['items_id'] ?? 0);
        if (
            !$unchanged
            && (!in_array($itemtype, self::ITEMTYPES, true) || FormPreset::readableId($itemtype, $itemsId) === 0)
        ) {
            $itemsId = 0;
        }
        $input['itemtype'] = $itemsId > 0 ? $itemtype : '';
        $input['items_id'] = $itemsId;

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * Personne habilitée : droit de la rubrique « Qualité » et accès à ISO 9001 sur un même profil dans
     * l'entité de l'élément (mêmes conditions que la notification).
     */
    public static function canDecide(int $usersId, int $entitiesId, bool $recursive): bool
    {
        return NotificationSupport::canReceive(
            $usersId,
            $entitiesId,
            $recursive,
            [SectionRights::QUALITY => READ, StandardRights::ISO9001 => READ]
        );
    }

    public function post_addItem()
    {
        $this->notifyIfNeeded(true, Rules::STATUS_OPEN, 0);
    }

    public function post_updateItem($history = true)
    {
        $oldStatus = (string) ($this->oldvalues['status'] ?? $this->fields['status'] ?? '');
        $oldDecider = (int) ($this->oldvalues['users_id_decision'] ?? $this->fields['users_id_decision'] ?? 0);
        $this->notifyIfNeeded(false, $oldStatus, $oldDecider);
    }

    /** Prévient la personne habilitée quand l'élément se met à attendre sa décision. */
    private function notifyIfNeeded(bool $isNew, string $oldStatus, int $oldDecider): void
    {
        $notify = Rules::shouldNotify(
            $isNew,
            $oldStatus,
            $oldDecider,
            (string) ($this->fields['status'] ?? ''),
            (int) ($this->fields['users_id_decision'] ?? 0)
        );
        if ($notify && ActiveStandards::isActive(StandardRules::ISO9001)) {
            NotificationEvent::raiseEvent(self::EVENT, $this);
        }
    }

    // ------------------------------------------------------------------
    // Non-conformité liée
    // ------------------------------------------------------------------

    /** La session peut-elle créer la non-conformité de cet élément (une seule fois) ? */
    public function canCreateNonconformity(): bool
    {
        return !$this->isNewItem()
            && (int) ($this->fields['nonconformities_id'] ?? 0) === 0
            && (bool) $this->can((int) $this->getID(), UPDATE)
            && (bool) Nonconformity::canCreate()
            && StandardRights::has(StandardRules::ISO9001);
    }

    /**
     * Crée la non-conformité de l'élément, rattachée à ISO 9001, une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $lines = [sprintf(__('Product or service: %s', 'grcmanager'), (string) $this->fields['name'])];
        if ((string) $this->fields['quantity'] !== '') {
            $lines[] = sprintf(__('Quantity or batch: %s', 'grcmanager'), (string) $this->fields['quantity']);
        }
        $lines[] = sprintf(
            __('Detected on %s.', 'grcmanager'),
            Html::convDate((string) $this->fields['detection_date'])
        );
        if (trim((string) $this->fields['description']) !== '') {
            $lines[] = trim((string) $this->fields['description']);
        }
        $ncId = (int) (new Nonconformity())->add([
            'title'                 => mb_substr(
                sprintf(__('Nonconforming output: %s', 'grcmanager'), (string) $this->fields['name']),
                0,
                255
            ),
            'description'           => implode("\n", $lines),
            'entities_id'           => (int) $this->fields['entities_id'],
            'requirement_reference' => self::CLAUSE,
            'severity'              => 'minor',
            'users_id'              => (int) $this->fields['users_id_decision'],
        ]);
        if ($ncId <= 0) {
            return 0;
        }
        ItemStandard::set(Nonconformity::class, $ncId, [StandardRules::ISO9001]);
        $this->update(['id' => (int) $this->getID(), 'nonconformities_id' => $ncId]);

        return $ncId;
    }

    /**
     * Non-conformités lisibles des entités et des normes de la session (choix du lien), les plus
     * récentes d'abord ; la non-conformité déjà liée reste proposée si elle est lisible.
     *
     * @return array<int, string>
     */
    public static function nonconformityChoices(int $current = 0): array
    {
        global $DB;

        $choices = [0 => Dropdown::EMPTY_VALUE];
        if (!Nonconformity::canView()) {
            return $choices;
        }
        $table = Nonconformity::getTable();
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => $table,
                'WHERE'  => ItemStandard::perimeter(Nonconformity::class, $table),
                'ORDER'  => ['id DESC'],
                'LIMIT'  => 500,
            ]) as $row
        ) {
            $choices[(int) $row['id']] = sprintf('%s (%d)', (string) $row['title'], (int) $row['id']);
        }
        $readable = $current > 0 && !isset($choices[$current]) ? self::readableNonconformity($current) : null;
        if ($readable !== null) {
            $choices[$current] = $readable['name'];
        }

        return $choices;
    }

    /** @return array{name: string, url: string, status: string, corrective_action: string}|null */
    public static function readableNonconformity(int $id): ?array
    {
        if (FormPreset::readableId(Nonconformity::class, $id) === 0) {
            return null;
        }
        $nc = new Nonconformity();
        $nc->getFromDB($id);

        return [
            'name'              => (string) $nc->fields['title'],
            'url'               => Nonconformity::getFormURLWithID($id),
            'status'            => Nonconformity::getStatuses()[(string) $nc->fields['status']] ?? '',
            'corrective_action' => trim((string) ($nc->fields['corrective_action'] ?? '')),
        ];
    }

    /** Onglet de la fiche d'une non-conformité : droit Qualité et ISO 9001, et un élément lié. */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Nonconformity || $item->isNewItem() || !self::canView()) {
            return '';
        }
        $count = count(self::forNonconformity((int) $item->getID()));
        if ($count === 0) {
            return '';
        }

        return self::createTabEntry(self::getTypeName($count), $count, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Nonconformity || !self::canView()) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/nonconforming_output_nc.html.twig', [
            'rows' => self::forNonconformity((int) $item->getID()),
        ]);

        return true;
    }

    /**
     * Éléments liés à la non-conformité, des entités de la session.
     *
     * @return list<array<string, mixed>>
     */
    public static function forNonconformity(int $ncId): array
    {
        global $DB;

        if ($ncId <= 0 || !self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => array_merge(
                    ['nonconformities_id' => $ncId],
                    EntityPerimeter::criteria(self::getTable())
                ),
                'ORDER' => ['detection_date DESC', 'id DESC'],
            ]) as $row
        ) {
            $rows[] = self::describe($row);
        }

        return $rows;
    }

    // ------------------------------------------------------------------
    // Étalonnage non conforme (lot 4)
    // ------------------------------------------------------------------

    /**
     * Étalonnage non conforme dont la session lit le matériel, sinon null.
     *
     * @return array{record: array<string, mixed>, plan: CalibrationPlan, asset: CommonDBTM}|null
     */
    public static function readableCalibrationRecord(int $recordId): ?array
    {
        global $DB;

        if ($recordId <= 0) {
            return null;
        }
        $record = $DB->request(['FROM' => CalibrationTables::RECORDS, 'WHERE' => ['id' => $recordId]])->current();
        if (!is_array($record) || !CalibrationRules::needsNonconformity((string) $record['result'])) {
            return null;
        }
        $plan = new CalibrationPlan();
        if (!$plan->getFromDB((int) $record[CalibrationPlan::FK])) {
            return null;
        }
        $asset = $plan->asset();
        if ($asset === null || !CalibrationPlan::canViewAsset($asset)) {
            return null;
        }

        return ['record' => $record, 'plan' => $plan, 'asset' => $asset];
    }

    /**
     * Fiche nouvelle préremplie depuis un étalonnage non conforme : l'équipement, son entité, et la
     * vérification des mesures faites depuis le dernier étalonnage conforme. Rien n'est enregistré.
     *
     * @return array<string, mixed>
     */
    public static function presetFromCalibration(int $recordId): array
    {
        $found = self::readableCalibrationRecord($recordId);
        if ($found === null) {
            return [];
        }
        $asset = $found['asset'];
        $preset = [
            'name'                  => mb_substr(sprintf(
                __('Measurements made with %s', 'grcmanager'),
                (string) $asset->getName()
            ), 0, 255),
            'entities_id'           => (int) $found['plan']->fields['entities_id'],
            'calibrationrecords_id' => $recordId,
            'description'           => implode("\n", [
                sprintf(
                    __('Calibration of %s: result not conforming.', 'grcmanager'),
                    Html::convDate((string) $found['record']['calibration_date'])
                ),
                __(
                    'Check the validity of the measurements made with this equipment since its last '
                        . 'conforming calibration.',
                    'grcmanager'
                ),
            ]),
        ];
        if (in_array($asset::class, self::ITEMTYPES, true)) {
            $preset['itemtype'] = $asset::class;
            $preset['items_id'] = (int) $asset->getID();
        }

        return $preset;
    }

    /** Adresse de la fiche nouvelle préremplie depuis l'étalonnage $recordId. */
    public static function fromCalibrationUrl(int $recordId): string
    {
        return self::getFormURL() . '?from_calibration=' . $recordId;
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            // Liens repris de l'adresse seulement s'ils sont vérifiés (étalonnage lisible ci-dessous).
            FormPreset::forget($this, ['calibrationrecords_id', 'nonconformities_id', 'itemtype', 'items_id']);
            $this->fields['detection_date'] = CalibrationPlan::today();
            $this->fields['users_id_detection'] = (int) Session::getLoginUserID();
            $this->fields['status'] = Rules::STATUS_OPEN;
            foreach (self::presetFromCalibration((int) ($options['from_calibration'] ?? 0)) as $field => $value) {
                $this->fields[$field] = $value;
            }
        }
        $ncId = (int) ($this->fields['nonconformities_id'] ?? 0);
        $statusStyles = [];
        foreach (Rules::STATUSES as $key) {
            $statusStyles[$key] = Rules::statusStyle($key);
        }

        TemplateRenderer::getInstance()->display('@grcmanager/nonconforming_output_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'statuses'        => self::statusLabels(),
            'status_styles'   => $statusStyles,
            'decisions'       => ['' => Dropdown::EMPTY_VALUE] + self::decisionLabels(),
            'itemtypes'       => self::readableItemtypes(),
            'linked'          => self::linkedItem(
                (string) ($this->fields['itemtype'] ?? ''),
                (int) ($this->fields['items_id'] ?? 0)
            ),
            'nonconformities' => self::nonconformityChoices($ncId),
            'nc'              => self::readableNonconformity($ncId),
            'can_create_nc'   => $this->canCreateNonconformity(),
            'quality_right'   => SectionRights::QUALITY,
            'calibration'     => self::calibrationLink((int) ($this->fields['calibrationrecords_id'] ?? 0)),
        ]);

        return true;
    }

    /** @return array{name: string, url: string, type: string}|null */
    public static function linkedItem(string $itemtype, int $itemsId): ?array
    {
        if (!in_array($itemtype, self::ITEMTYPES, true) || FormPreset::readableId($itemtype, $itemsId) === 0) {
            return null;
        }
        $item = new $itemtype();
        $item->getFromDB($itemsId);

        return [
            'name' => (string) $item->getName(),
            'url'  => $itemtype::getFormURLWithID($itemsId),
            'type' => (string) $itemtype::getTypeName(1),
        ];
    }

    /** @return array{name: string, url: string}|null */
    private static function calibrationLink(int $recordId): ?array
    {
        $found = self::readableCalibrationRecord($recordId);
        if ($found === null) {
            return null;
        }
        $asset = $found['asset'];

        return [
            'name' => sprintf(
                '%s, %s',
                (string) $asset->getName(),
                Html::convDate((string) $found['record']['calibration_date'])
            ),
            'url'  => $asset::getFormURLWithID((int) $asset->getID()),
        ];
    }

    // ------------------------------------------------------------------
    // Recherche, liste et tableau de bord
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Product or service', 'grcmanager'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => self::SEARCH_DECISION, 'table' => $table, 'field' => 'decision',
            'name' => __('Decision', 'grcmanager'), 'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => $table, 'field' => 'detection_date', 'name' => __('Detection date', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 6, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_detection',
            'name' => __('Detected by', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 7, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_decision',
            'name' => __('Decided by', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'decision_date', 'name' => __('Decision date', 'grcmanager'),
            'datatype' => 'date', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'customer_informed',
            'name' => __('Customer informed', 'grcmanager'), 'datatype' => 'bool', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'quantity', 'name' => __('Quantity or batch', 'grcmanager'),
            'datatype' => 'string',
        ];
        $tab[] = [
            'id' => 11, 'table' => Nonconformity::getTable(), 'field' => 'title',
            'linkfield' => 'nonconformities_id', 'name' => Nonconformity::getTypeName(1),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 12, 'table' => $table, 'field' => 'description', 'name' => __('Description'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 13, 'table' => $table, 'field' => 'justification', 'name' => __('Justification', 'grcmanager'),
            'datatype' => 'text', 'massiveaction' => false,
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'status') {
            $status = Rules::status($value);

            return self::badge(self::statusLabels()[$status], Rules::statusStyle($status));
        }
        if ($field === 'decision') {
            $decision = Rules::decision($value);

            return $decision === ''
                ? ''
                : self::badge(self::decisionLabels()[$decision], Rules::decisionStyle($decision));
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $choices = match ($field) {
            'status'   => self::statusLabels(),
            'decision' => self::decisionLabels(),
            default    => null,
        };
        if ($choices === null) {
            return parent::getSpecificValueToSelect($field, $name, $values, $options);
        }
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return Dropdown::showFromArray($name, $choices, ['display' => false, 'value' => $value] + $options);
    }

    /** @param array{color: string, icon: string} $style */
    private static function badge(string $label, array $style): string
    {
        return TemplateRenderer::getInstance()->render('@grcmanager/_badge.html.twig', [
            'label' => $label,
            'class' => sprintf('bg-%1$s-subtle text-%1$s-emphasis', $style['color']),
            'icon'  => $style['icon'],
        ]);
    }

    /**
     * Ligne mise en forme (onglet de la non-conformité).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function describe(array $row): array
    {
        $status = Rules::status($row['status'] ?? '');
        $decision = Rules::decision($row['decision'] ?? '');

        return [
            'id'             => (int) $row['id'],
            'name'           => (string) $row['name'],
            'url'            => self::getFormURLWithID((int) $row['id']),
            'detection_date' => (string) ($row['detection_date'] ?? ''),
            'quantity'       => (string) ($row['quantity'] ?? ''),
            'status'         => $status,
            'status_label'   => self::statusLabels()[$status],
            'status_style'   => Rules::statusStyle($status),
            'decision_label' => $decision === '' ? '' : self::decisionLabels()[$decision],
            'decision_style' => Rules::decisionStyle($decision),
            'customer'       => (int) ($row['customer_informed'] ?? 0) === 1,
        ];
    }

    /**
     * Nombre d'éléments par statut, des entités de la session ; rien sans le droit de la page.
     *
     * @return array<string, int>
     */
    public static function counts(): array
    {
        global $DB;

        $counts = array_fill_keys(Rules::STATUSES, 0);
        if (!self::canView()) {
            return $counts;
        }
        foreach (
            $DB->request([
                'SELECT'  => ['status', 'COUNT' => 'id AS total'],
                'FROM'    => self::getTable(),
                'WHERE'   => EntityPerimeter::criteria(self::getTable()),
                'GROUPBY' => ['status'],
            ]) as $row
        ) {
            $counts[Rules::status($row['status'])] += (int) $row['total'];
        }

        return $counts;
    }

    /** Adresse de la liste filtrée sur un statut ($operator 'equals' ou 'notequals'), ou de toute la liste. */
    public static function listUrl(string $status = '', string $operator = 'equals'): string
    {
        if ($status === '') {
            return self::getSearchURL();
        }

        return self::getSearchURL() . '?' . http_build_query([
            'criteria' => [['field' => self::SEARCH_STATUS, 'searchtype' => $operator, 'value' => $status]],
            'reset'    => 'reset',
        ]);
    }

    /** Encadré de la liste : un compteur par statut, chacun menant à la liste filtrée. */
    public static function showOverview(): void
    {
        $counts = self::counts();
        $cards = [];
        foreach (Rules::STATUSES as $status) {
            $cards[] = [
                'label' => self::statusLabels()[$status],
                'count' => $counts[$status],
                'style' => Rules::statusStyle($status),
                'url'   => self::listUrl($status),
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/nonconforming_output_overview.html.twig', [
            'cards'   => $cards,
            'add_url' => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /**
     * Carte « Éléments de sortie non conformes ouverts » (ouverts ou décidés, pas clos). Sans le droit
     * de la rubrique, l'accès à ISO 9001 ou la norme active, elle reste vide.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function openCard(array $params = []): array
    {
        $counts = self::counts();

        return [
            'number' => $counts[Rules::STATUS_OPEN] + $counts[Rules::STATUS_DECIDED],
            'url'    => self::canView() ? self::listUrl(Rules::STATUS_CLOSED, 'notequals') : '',
            'label'  => $params['label'] ?? __('Open nonconforming outputs', 'grcmanager'),
            'icon'   => 'ti ti-package-off',
        ];
    }

    // ------------------------------------------------------------------
    // Purge
    // ------------------------------------------------------------------

    /**
     * Hooks::ITEM_PURGE (hook.php) : un élément de GLPI supprimé définitivement n'est plus lié ; le
     * produit ou service reste au registre sous son nom.
     */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if (!in_array($item::class, self::ITEMTYPES, true) || !$DB->tableExists(self::getTable())) {
            return;
        }
        $DB->update(
            self::getTable(),
            ['itemtype' => '', 'items_id' => 0],
            ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]
        );
    }
}
