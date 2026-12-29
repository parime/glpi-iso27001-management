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
use Document_Item;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\CustomerQuestionnaireBase;
use GlpiPlugin\Grcmanager\Install\CustomerQuestionnaireTables as Tables;
use GlpiPlugin\Grcmanager\Services\ApprovedApplication\ApprovedApplicationRules;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules;
use Log;
use Session;
use Supplier;
use User;

/**
 * Issue #544 : questionnaire de sécurité reçu d'un client. Le client est un fournisseur de GLPI
 * (tiers tenu dans le registre des fournisseurs) ou une entité de GLPI (client interne ou filiale) :
 * l'historique de ses questionnaires est un onglet de la fiche du fournisseur ou de l'entité.
 *
 * Les questions viennent du fichier CSV du client (CustomerQuestionnaireQuestion) ; chacune reçoit
 * une réponse, reprise de la bibliothèque (QuestionnaireAnswer) puis complétée, et le questionnaire
 * rempli est exporté dans le format du client. Sens inverse des questionnaires envoyés aux
 * fournisseurs (SupplierEvaluation), qui restent à part. Droit général du plugin, entités de la session.
 */
class CustomerQuestionnaire extends CustomerQuestionnaireBase
{
    public const RIGHTNAME = 'plugin_grcmanager';

    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SENT = 'sent';

    public const CUSTOMER_SUPPLIER = 'supplier';
    public const CUSTOMER_ENTITY = 'entity';

    public const SEARCH_STATUS = 3;

    /** Champs écrits seulement par l'import du fichier (jamais depuis le formulaire). */
    public const IMPORT_FIELDS = [
        'source_name', 'source_header', 'column_code', 'column_section', 'column_question', 'column_answer',
    ];
    public const IMPORT_MARKER = '_grc_import';

    public static function getTable($classname = null)
    {
        return Tables::QUESTIONNAIRES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Customer questionnaire', 'Customer questionnaires', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-clipboard-list';
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_IN_PROGRESS => __('In progress', 'grcmanager'),
            self::STATUS_SENT        => __('Sent to the customer', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function customerTypeLabels(): array
    {
        return [
            ''                      => __('Not specified', 'grcmanager'),
            self::CUSTOMER_SUPPLIER => __('A supplier of GLPI', 'grcmanager'),
            self::CUSTOMER_ENTITY   => __('An entity of GLPI', 'grcmanager'),
        ];
    }

    public static function sanitizeCustomerType(mixed $type): string
    {
        return is_string($type) && isset(self::customerTypeLabels()[$type]) ? $type : '';
    }

    public static function sanitizeStatus(mixed $status): string
    {
        return is_string($status) && isset(self::statusLabels()[$status]) ? $status : self::STATUS_IN_PROGRESS;
    }

    /** @return array{label: string, class: string, icon: string} */
    public static function statusBadge(string $status): array
    {
        $status = self::sanitizeStatus($status);

        return [
            'label' => self::statusLabels()[$status],
            'class' => $status === self::STATUS_SENT ? 'bg-green-lt' : 'bg-blue-lt',
            'icon'  => $status === self::STATUS_SENT ? 'ti-send' : 'ti-loader',
        ];
    }

    // ------------------------------------------------------------------ Onglets.

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::canView() || !$item instanceof CommonDBTM || $item->isNewItem()) {
            return '';
        }
        if ($item instanceof self) {
            return self::createTabEntry(
                _n('Question', 'Questions', Session::getPluralNumber(), 'grcmanager'),
                CustomerQuestionnaireQuestion::counts($item->getID())['total'],
                null,
                'ti ti-list-details'
            );
        }
        $field = self::customerField($item);
        if ($field === null) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(Session::getPluralNumber()),
            count(self::forCustomer($field, $item->getID())),
            null,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : mêmes contrôles.
        if (!self::canView() || !$item instanceof CommonDBTM || $item->isNewItem()) {
            return false;
        }
        if ($item instanceof self) {
            if (!$item->can($item->getID(), READ)) {
                return false;
            }
            CustomerQuestionnaireQuestion::showTab($item);

            return true;
        }
        $field = self::customerField($item);
        if ($field === null || !$item->can($item->getID(), READ)) {
            return false;
        }
        self::showHistory($item, $field);

        return true;
    }

    /** Champ du client selon l'objet du cœur (fournisseur ou entité), null sinon. */
    private static function customerField(CommonDBTM $item): ?string
    {
        return match (true) {
            $item instanceof Supplier => 'suppliers_id',
            $item instanceof Entity   => 'customer_entities_id',
            default                   => null,
        };
    }

    /**
     * Questionnaires d'un client, dans les entités de la session, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public static function forCustomer(string $field, int $customerId): array
    {
        global $DB;

        if ($customerId < 0 || ($customerId === 0 && $field === 'suppliers_id') || !self::canView()) {
            return [];
        }

        return array_values(iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => array_merge(
                [
                    $field          => $customerId,
                    'customer_type' => $field === 'suppliers_id' ? self::CUSTOMER_SUPPLIER : self::CUSTOMER_ENTITY,
                ],
                EntityPerimeter::criteria(self::getTable())
            ),
            'ORDER' => ['date_received DESC', 'id DESC'],
        ]), false));
    }

    /**
     * Onglet « Questionnaires clients » d'un fournisseur ou d'une entité : historique des
     * questionnaires de ce client.
     */
    private static function showHistory(CommonDBTM $customer, string $field): void
    {
        $rows = [];
        foreach (self::forCustomer($field, $customer->getID()) as $row) {
            $counts = CustomerQuestionnaireQuestion::counts((int) $row['id']);
            $rows[] = [
                'name'     => (string) $row['name'],
                'url'      => self::getFormURLWithID((int) $row['id']),
                'status'   => self::statusBadge((string) $row['status']),
                'received' => (string) ($row['date_received'] ?? ''),
                'due'      => (string) ($row['date_due'] ?? ''),
                'sent'     => (string) ($row['date_sent'] ?? ''),
                'answered' => $counts['answered'],
                'total'    => $counts['total'],
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/customer_questionnaire_history.html.twig', [
            'rows'    => $rows,
            'add_url' => self::canCreate()
                ? self::getFormURL() . '?' . http_build_query([
                    'customer_type' => $field === 'suppliers_id' ? self::CUSTOMER_SUPPLIER : self::CUSTOMER_ENTITY,
                    $field          => $customer->getID(),
                ])
                : '',
        ]);
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        foreach (self::IMPORT_FIELDS as $field) {
            unset($input[$field]);
        }

        return $this->checkInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        if (!isset($input[self::IMPORT_MARKER])) {
            foreach (self::IMPORT_FIELDS as $field) {
                unset($input[$field]);
            }
        }
        unset($input[self::IMPORT_MARKER]);

        return $this->checkInput($input, false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        if ($isAdd || array_key_exists('name', $input)) {
            $input['name'] = AnswerLibraryRules::cleanText($input['name'] ?? '', AnswerLibraryRules::MAX_NAME_LENGTH);
            if ($input['name'] === '') {
                return self::refuse(__('Give the name of the questionnaire.', 'grcmanager'));
            }
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = self::sanitizeStatus($input['status'] ?? '');
        }
        foreach (['date_received', 'date_due', 'date_sent'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = ApprovedApplicationRules::sanitizeDate($input[$field]);
            }
        }
        $status = (string) ($input['status'] ?? $this->fields['status'] ?? '');
        $sent = $input['date_sent'] ?? ($this->fields['date_sent'] ?? null);
        if ($status === self::STATUS_SENT && ($sent === null || $sent === '')) {
            $input['date_sent'] = date('Y-m-d');
        }
        if (array_key_exists('comment', $input)) {
            $input['comment'] = AnswerLibraryRules::cleanText($input['comment']);
        }
        $currentSupplier = $isAdd ? 0 : (int) ($this->fields['suppliers_id'] ?? 0);
        if (FormPreset::isHidden(Supplier::class, $currentSupplier)) {
            // Client enregistré que la personne ne peut pas lire : gardé, avec son type.
            unset($input['customer_type'], $input['suppliers_id'], $input['customer_entities_id']);
        }
        if ($isAdd || array_key_exists('customer_type', $input)) {
            $input['customer_type'] = self::sanitizeCustomerType($input['customer_type'] ?? '');
        }
        $type = (string) ($input['customer_type'] ?? $this->fields['customer_type'] ?? '');
        // Un seul client : celui du type choisi, l'autre champ est remis à zéro.
        if ($type !== self::CUSTOMER_SUPPLIER && ($isAdd || array_key_exists('customer_type', $input))) {
            $input['suppliers_id'] = 0;
        }
        if ($type !== self::CUSTOMER_ENTITY && ($isAdd || array_key_exists('customer_type', $input))) {
            $input['customer_entities_id'] = 0;
        }
        if (array_key_exists('suppliers_id', $input)) {
            $input['suppliers_id'] = max(0, (int) $input['suppliers_id']);
            $supplier = new Supplier();
            if (
                $input['suppliers_id'] > 0 && $input['suppliers_id'] !== $currentSupplier
                && !$supplier->can($input['suppliers_id'], READ)
            ) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }
        if (array_key_exists('customer_entities_id', $input) || ($isAdd && $type === self::CUSTOMER_ENTITY)) {
            $input['customer_entities_id'] = max(0, (int) ($input['customer_entities_id'] ?? 0));
            if (
                $type === self::CUSTOMER_ENTITY
                && !Session::haveAccessToEntity($input['customer_entities_id'])
            ) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }
        $supplierId = (int) ($input['suppliers_id'] ?? $this->fields['suppliers_id'] ?? 0);
        if ($type === self::CUSTOMER_SUPPLIER && $supplierId <= 0) {
            return self::refuse(__('Choose the supplier who is the customer.', 'grcmanager'));
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
            if ($input['users_id'] > 0 && !(new User())->getFromDB($input['users_id'])) {
                return self::refuse(__('A linked item cannot be found.', 'grcmanager'));
            }
        }

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(Tables::QUESTIONS, [Tables::QUESTIONNAIRE_FK => $this->getID()]);
    }

    // ------------------------------------------------------------------ Fiche.

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->fields['status'] = self::STATUS_IN_PROGRESS;
            $this->fields['users_id'] = (int) Session::getLoginUserID();
            $this->fields['date_received'] = date('Y-m-d');
            // Issue #1534 : client reçu dans l'URL repris seulement s'il est lisible dans la session.
            FormPreset::forget($this, ['customer_type', 'suppliers_id', 'customer_entities_id']);
            $type = self::sanitizeCustomerType($options['customer_type'] ?? '');
            $supplierId = FormPreset::readableId(Supplier::class, (int) ($options['suppliers_id'] ?? 0));
            if ($type === self::CUSTOMER_SUPPLIER && $supplierId > 0) {
                $this->fields['customer_type'] = $type;
                $this->fields['suppliers_id'] = $supplierId;
            }
            $entityId = (int) ($options['customer_entities_id'] ?? 0);
            if ($type === self::CUSTOMER_ENTITY && FormPreset::isSessionEntity($entityId)) {
                $this->fields['customer_type'] = $type;
                $this->fields['customer_entities_id'] = $entityId;
            }
        }
        $summary = null;
        if (!$this->isNewItem()) {
            $counts = CustomerQuestionnaireQuestion::counts($this->getID());
            $summary = [
                'status'      => self::statusBadge((string) $this->fields['status']),
                'answered'    => $counts['answered'],
                'total'       => $counts['total'],
                'answers_url' => CustomerQuestionnaireQuestion::pageURL($this->getID()),
                'source'      => (string) ($this->fields['source_name'] ?? ''),
            ];
        }
        TemplateRenderer::getInstance()->display('@grcmanager/customer_questionnaire_form.html.twig', [
            'item'           => $this,
            'params'         => $options,
            'statuses'       => self::statusLabels(),
            'customer_types' => self::customerTypeLabels(),
            'summary'        => $summary,
            'show_suppliers' => FormPreset::canChoose(Supplier::class, (int) ($this->fields['suppliers_id'] ?? 0)),
        ]);

        return true;
    }

    // ------------------------------------------------------------------ Recherche.

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [];
        $tab[] = ['id' => 'common', 'name' => self::getTypeName(1)];
        $tab[] = [
            'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Name'),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];
        $tab[] = ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number'];
        $tab[] = [
            'id' => self::SEARCH_STATUS, 'table' => $table, 'field' => 'status', 'name' => __('Status'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 4, 'table' => 'glpi_suppliers', 'field' => 'name', 'linkfield' => 'suppliers_id',
            'name' => __('Customer (supplier)', 'grcmanager'), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => 'glpi_entities', 'field' => 'completename', 'linkfield' => 'customer_entities_id',
            'name' => __('Customer (entity)', 'grcmanager'), 'datatype' => 'dropdown', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'date_received', 'name' => __('Date received', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'date_due', 'name' => __('Due date', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'date_sent', 'name' => __('Sent on', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 9, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
            'name' => __('In charge', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 11, 'table' => $table, 'field' => 'customer_type', 'name' => __('Type of customer', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id' => 10, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update'),
            'datatype' => 'datetime', 'massiveaction' => false,
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if ($field === 'status') {
            return htmlescape(self::statusLabels()[self::sanitizeStatus($values[$field] ?? '')]);
        }
        if ($field === 'customer_type') {
            return htmlescape(self::customerTypeLabels()[self::sanitizeCustomerType($values[$field] ?? '')]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field === 'status') {
            return Dropdown::showFromArray($name, self::statusLabels(), ['display' => false] + $options);
        }
        if ($field === 'customer_type') {
            return Dropdown::showFromArray($name, self::customerTypeLabels(), ['display' => false] + $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }
}
