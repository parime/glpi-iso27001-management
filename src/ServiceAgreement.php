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
use Contact;
use Contract;
use Document_Item;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\ServiceAgreementBase;
use GlpiPlugin\Grcmanager\Install\ServiceAgreementTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementConfig;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceAgreementRules as Rules;
use GlpiPlugin\Grcmanager\Services\Itsm\ServiceCustomerScope;
use GlpiPlugin\Grcmanager\Traits\FrameworkGatedRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\ServiceAgreementFormTrait;
use Log;
use Session;
use SLA;
use SLM;
use Supplier;
use User;

/**
 * Issue #1901 : accord de service passé avec un client (ISO/IEC 20000-1, 8.3.3) : services couverts
 * (applications de GLPI), engagements (SLA de GLPI et objectif convenu), interlocuteurs, contrat,
 * fréquence des rapports et des revues. Existe tant que le référentiel ISO/IEC 20000-1 est actif.
 *
 * Le client est une entité de GLPI, un fournisseur ou un contact, choisi à la création et jamais changé
 * ensuite. Quand c'est une entité, l'accord, ses rapports et ses revues y sont rangés : les droits
 * d'entité de GLPI séparent alors les clients. is_recursive reste à 0.
 */
class ServiceAgreement extends ServiceAgreementBase
{
    use FrameworkGatedRegisterTrait {
        getMenuContent as private registerMenu;
    }
    use ServiceAgreementFormTrait;

    public const RIGHTNAME = SectionRights::REGULATION;

    public const FK = 'plugin_grcmanager_serviceagreements_id';

    /** Objets de GLPI qu'un accord peut citer. */
    public const LINKED_TYPES = [Appliance::class, SLA::class];

    /** Type de client => classe de GLPI. */
    public const CUSTOMER_TYPES = [
        Rules::CUSTOMER_ENTITY   => Entity::class,
        Rules::CUSTOMER_SUPPLIER => Supplier::class,
        Rules::CUSTOMER_CONTACT  => Contact::class,
    ];

    /** Champs fixés à la création ou calculés, ignorés à la modification. */
    private const FIXED_FIELDS = [
        'entities_id', 'is_recursive', 'customer_type', 'customer_items_id', 'users_id', 'next_report_date',
        'next_review_date',
    ];

    public static function getTable($classname = null)
    {
        return ServiceAgreementTables::AGREEMENTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Service agreement', 'Service agreements', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-heart-handshake';
    }

    public static function isModuleEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::ISO20000);
    }

    /** Entrée « Assistance > Accords de service », avec les rapports et les revues en onglets. */
    public static function getMenuContent()
    {
        return self::isModuleEnabled() ? Menu::withSubPages(self::class, self::registerMenu()) : false;
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_DRAFT  => __('Draft', 'grcmanager'),
            Rules::STATUS_ACTIVE => __('In force', 'grcmanager'),
            Rules::STATUS_ENDED  => __('Ended', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function customerLabels(): array
    {
        return [
            Rules::CUSTOMER_ENTITY   => __('A GLPI entity (figures measured automatically)', 'grcmanager'),
            Rules::CUSTOMER_SUPPLIER => __('A company of the supplier list', 'grcmanager'),
            Rules::CUSTOMER_CONTACT  => __('A contact', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        $type = (string) ($input['customer_type'] ?? Rules::CUSTOMER_ENTITY);
        if (!isset(self::CUSTOMER_TYPES[$type])) {
            return self::refuse(__('Choose the customer.', 'grcmanager'));
        }
        // Champ propre à chaque type dans la fiche ; customer_items_id reste accepté (API, tests).
        $customer = (int) ($input['customer_' . $type] ?? $input['customer_items_id'] ?? 0);
        if ($type === Rules::CUSTOMER_ENTITY) {
            $input['entities_id'] = (int) ($input['customer_entity'] ?? $input['entities_id'] ?? 0);
            $customer = 0;
        } elseif (!ServiceCustomerScope::isReadable(self::CUSTOMER_TYPES[$type], $customer)) {
            return self::refuse(__('Choose a customer you can view.', 'grcmanager'));
        }
        $input['is_recursive'] = 0;
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }

        return $this->checkInput([
            'customer_type' => $type, 'customer_items_id' => $customer, 'next_report_date' => null,
            'next_review_date' => null, 'users_id' => (int) Session::getLoginUserID(),
        ] + $input + ['status' => Rules::STATUS_DRAFT, 'name' => ''], []);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->checkInput(array_diff_key($input, array_flip(self::FIXED_FIELDS)), $this->fields);
    }

    /**
     * Contrôle des champs envoyés. Refus avec un message, sans rien enregistrer.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $saved champs déjà enregistrés, vide à la création
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, array $saved): array|false
    {
        $input = self::normalize($input);
        $merged = $input + $saved;
        if ($merged['customer_type'] !== Rules::CUSTOMER_ENTITY) {
            $input['with_children'] = 0;
        }
        $start = Rules::date($merged['start_date'] ?? null);
        $end = Rules::date($merged['end_date'] ?? null);
        $error = match (true) {
            ($merged['name'] ?? '') === ''                          => __('Name the agreement.', 'grcmanager'),
            !in_array($merged['status'], Rules::STATUSES, true)     => __('Choose a status.', 'grcmanager'),
            $start !== null && $end !== null && $end < $start       => __(
                'The end date cannot precede the start date.',
                'grcmanager'
            ),
            self::changed($input, $saved, 'contracts_id')
                && !ServiceCustomerScope::accepts(Contract::class, $input['contracts_id'], $merged) => __(
                    'Choose a contract you can view, which belongs to this customer.',
                    'grcmanager'
                ),
            self::changed($input, $saved, 'users_id_owner')
                && !self::canSeeLinkedItem(User::class, $input['users_id_owner']) => __(
                    'A linked item cannot be found.',
                    'grcmanager'
                ),
            default                                                 => '',
        };

        return $error === '' ? $input : self::refuse($error);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalize(array $input): array
    {
        $input = self::trimTexts($input, ['customer_contacts', 'comment']);
        $formats = [
            'start_date'     => Rules::date(...),
            'end_date'       => Rules::date(...),
            'report_months'  => Rules::months(...),
            'review_months'  => Rules::months(...),
            'with_children'  => static fn (mixed $value): int => (int) (bool) $value,
            'contracts_id'   => static fn (mixed $value): int => max(0, (int) $value),
            'users_id_owner' => static fn (mixed $value): int => max(0, (int) $value),
        ];
        foreach ($formats as $field => $format) {
            if (array_key_exists($field, $input)) {
                $input[$field] = $format($input[$field]);
            }
        }

        return $input;
    }

    /**
     * Lien nouveau ou changé vers un objet ? Un lien déjà enregistré est gardé.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $saved
     */
    private static function changed(array $input, array $saved, string $field): bool
    {
        return ($input[$field] ?? 0) > 0 && $input[$field] !== (int) ($saved[$field] ?? 0);
    }

    public function post_addItem()
    {
        $this->refreshDates();
        parent::post_addItem();
    }

    public function post_updateItem($history = true)
    {
        $this->refreshDates();
        parent::post_updateItem($history);
    }

    /** Recalcule les prochaines échéances : dernier rapport émis, dernière revue close, fréquences. */
    public function refreshDates(): void
    {
        global $DB;

        $id = (int) $this->getID();
        if (!$this->getFromDB($id)) {
            return;
        }
        $start = Rules::date($this->fields['start_date'] ?? null);
        $status = (string) $this->fields['status'];
        $dates = [
            'next_report_date' => Rules::nextDate(
                $status,
                ServiceReport::lastFrozenDate($id, 'period_end'),
                $start,
                (int) $this->fields['report_months']
            ),
            'next_review_date' => Rules::nextDate(
                $status,
                ServiceReview::lastFrozenDate($id, 'review_date'),
                $start,
                (int) $this->fields['review_months']
            ),
        ];
        $DB->update(self::getTable(), $dates, ['id' => $id]);
        $this->fields = $dates + $this->fields;
    }

    // ------------------------------------------------------------------ Suppression.

    /** Un accord qui a un rapport émis ou une revue close reste : ce sont des enregistrements. */
    public function hasFrozenRecords(): bool
    {
        $id = (int) $this->getID();

        return $id > 0 && (ServiceReport::lastFrozenDate($id, 'period_end') !== null
            || ServiceReview::lastFrozenDate($id, 'review_date') !== null);
    }

    public function canPurgeItem(): bool
    {
        return !$this->hasFrozenRecords() && (bool) parent::canPurgeItem();
    }

    public function pre_deleteItem()
    {
        return $this->hasFrozenRecords() ? self::refuse(__(
            'This agreement has an issued report or a closed review: set its status to Ended instead of deleting it.',
            'grcmanager'
        )) : true;
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(ServiceAgreementTables::ITEMS, [self::FK => (int) $this->getID()]);
        foreach ([new ServiceReport(), new ServiceReview()] as $record) {
            $record->deleteByCriteria([self::FK => (int) $this->getID()], true);
        }
    }

    // ------------------------------------------------------------------ Client.

    /** Client de l'accord, à figer dans un rapport. @return array{type: string, id: int, name: string} */
    public function customerSnapshot(): array
    {
        $type = (string) $this->fields['customer_type'];
        $itemtype = self::CUSTOMER_TYPES[$type] ?? Entity::class;
        $id = (int) $this->fields[$type === Rules::CUSTOMER_ENTITY ? 'entities_id' : 'customer_items_id'];
        $customer = getItemForItemtype($itemtype);

        return [
            'type' => $type,
            'id'   => $id,
            'name' => $customer instanceof CommonDBTM && $customer->getFromDB($id) ? (string) $customer->getName() : '',
        ];
    }

    /**
     * Client prêt à afficher : nom vide s'il n'est pas lisible par la personne. L'entité est toujours
     * lisible ici, puisque c'est elle qui ouvre l'accord.
     *
     * @param array{type: string, id: int, name: string} $customer
     * @return array{name: string, url: string}
     */
    public static function customerLink(array $customer): array
    {
        $itemtype = self::CUSTOMER_TYPES[$customer['type']] ?? Entity::class;

        return $itemtype === Entity::class
            ? ['name' => $customer['name'], 'url' => '']
            : ServiceCustomerScope::link($itemtype, $customer['id'], $customer['name']);
    }

    // ------------------------------------------------------------------ Services et engagements.

    /** @return list<array{id: int, items_id: int, target_rate: float|null}> */
    public function linkedItems(string $itemtype): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => ServiceAgreementTables::ITEMS,
                'WHERE' => [self::FK => (int) $this->getID(), 'itemtype' => $itemtype],
                'ORDER' => 'id',
            ]) as $row
        ) {
            $rows[] = [
                'id'          => (int) $row['id'],
                'items_id'    => (int) $row['items_id'],
                'target_rate' => $row['target_rate'] === null ? null : (float) $row['target_rate'],
            ];
        }

        return $rows;
    }

    /** Ajoute un service ou un SLA à l'accord (droit de modification vérifié par l'appelant). */
    public function addLinkedItem(string $itemtype, int $itemsId, mixed $target): bool
    {
        global $DB;

        if (
            !in_array($itemtype, self::LINKED_TYPES, true)
            || !ServiceCustomerScope::accepts($itemtype, $itemsId, $this->fields)
        ) {
            return self::refuse(__('Choose an item you can view, which belongs to this customer.', 'grcmanager'));
        }
        if (in_array($itemsId, array_column($this->linkedItems($itemtype), 'items_id'), true)) {
            return self::refuse(__('This item is already in the agreement.', 'grcmanager'));
        }
        $rate = Rules::target($target);
        if ($rate === null && is_scalar($target) && trim((string) $target) !== '') {
            return self::refuse(__('Give a target between 0 and 100 percent, or leave it empty.', 'grcmanager'));
        }
        $DB->insert(ServiceAgreementTables::ITEMS, [
            self::FK      => (int) $this->getID(),
            'itemtype'    => $itemtype,
            'items_id'    => $itemsId,
            'target_rate' => $itemtype === SLA::class ? $rate : null,
        ]);
        $this->logItem(__('Added to the agreement: %1$s %2$d', 'grcmanager'), $itemtype, $itemsId);

        return true;
    }

    public function deleteLinkedItem(int $linkId): bool
    {
        global $DB;

        foreach (self::LINKED_TYPES as $itemtype) {
            foreach ($this->linkedItems($itemtype) as $link) {
                if ($link['id'] === $linkId) {
                    $DB->delete(ServiceAgreementTables::ITEMS, ['id' => $linkId]);
                    $this->logItem(
                        __('Removed from the agreement: %1$s %2$d', 'grcmanager'),
                        $itemtype,
                        $link['items_id']
                    );

                    return true;
                }
            }
        }

        return false;
    }

    /** Historique : le type et le numéro, jamais le nom, que tout lecteur de l'accord verrait. */
    private function logItem(string $format, string $itemtype, int $itemsId): void
    {
        Log::history(
            (int) $this->getID(),
            self::class,
            [0, '', sprintf($format, $itemtype::getTypeName(1), $itemsId)],
            '',
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
    }

    protected static function formActions(): array
    {
        return [
            'add_service'    => static fn (self $item, array $post): bool => $item->addLinkedItem(
                Appliance::class,
                (int) ($post['appliances_id'] ?? 0),
                ''
            ),
            'add_commitment' => static fn (self $item, array $post): bool => $item->addLinkedItem(
                SLA::class,
                (int) ($post['slas_id'] ?? 0),
                $post['target_rate'] ?? ''
            ),
            'delete_link'    => static fn (self $item, array $post): bool => $item->deleteLinkedItem(
                (int) $post['delete_link']
            ),
        ];
    }

    // ------------------------------------------------------------------ Fiche et onglets.

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        if ($isNew) {
            FormPreset::forget($this, ['customer_type', 'customer_items_id', 'contracts_id', 'users_id_owner']);
            $defaults = ServiceAgreementConfig::load();
            $this->fields = [
                'customer_type'  => Rules::CUSTOMER_ENTITY,
                'status'         => Rules::STATUS_DRAFT,
                'report_months'  => $defaults['report_months'],
                'review_months'  => $defaults['review_months'],
                'users_id_owner' => (int) Session::getLoginUserID(),
            ] + $this->fields;
        }
        $contractId = (int) $this->fields['contracts_id'];
        $perimeter = $isNew ? null : ServiceCustomerScope::perimeter($this->fields);

        TemplateRenderer::getInstance()->display('@grcmanager/service_agreement_form.html.twig', [
            'item'           => $this,
            'params'         => $options,
            'is_new'         => $isNew,
            'statuses'       => self::statusLabels(),
            'customer_types' => self::availableCustomerTypes(),
            'customer'       => $isNew ? null : self::customerLink($this->customerSnapshot()),
            'customer_label' => $isNew ? '' : self::customerLabels()[$this->fields['customer_type']],
            'is_entity'      => $this->fields['customer_type'] === Rules::CUSTOMER_ENTITY,
            'can_contract'   => (bool) Contract::canView(),
            'contract'       => $contractId > 0 ? ServiceCustomerScope::link(Contract::class, $contractId) : null,
            'perimeter'      => $perimeter,
            'max_months'     => Rules::MAX_MONTHS,
        ]);

        return true;
    }

    /** Types de client que la personne peut choisir. @return array<string, string> */
    private static function availableCustomerTypes(): array
    {
        return array_filter(
            self::customerLabels(),
            static fn (string $type): bool => $type === Rules::CUSTOMER_ENTITY
                || (bool) self::CUSTOMER_TYPES[$type]::canView(),
            ARRAY_FILTER_USE_KEY
        );
    }

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(ServiceReport::class, $tabs, $options)
            ->addStandardTab(ServiceReview::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::isModuleEnabled() || !$item instanceof self || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(
            __('Services and service levels', 'grcmanager'),
            count($item->linkedItems(Appliance::class)) + count($item->linkedItems(SLA::class)),
            self::class,
            'ti ti-gauge'
        );
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof self || $item->isNewItem() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        $describe = static fn (string $itemtype): array => array_map(
            static fn (array $row): array => $row + ServiceCustomerScope::link($itemtype, $row['items_id']),
            $item->linkedItems($itemtype)
        );
        $default = ServiceAgreementConfig::load()['target_rate'];
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/service_agreement_items.html.twig', [
            'agreement'       => $item,
            'services'        => $describe(Appliance::class),
            'commitments'     => $describe(SLA::class),
            'can_edit'        => (bool) $item->can((int) $item->getID(), UPDATE),
            'can_appliance'   => (bool) Appliance::canView(),
            'can_sla'         => (bool) SLA::canView(),
            'default_target'  => $default,
            'action'          => self::getFormURL(),
            'slm_url'         => SLM::getSearchURL(),
        ]);

        return true;
    }

    /** Accords modifiables de la session, pour créer un rapport ou une revue. @return array<int, string> */
    public static function editableChoices(): array
    {
        global $DB;

        $choices = [];
        if (!self::canUpdate()) {
            return $choices;
        }
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => self::getTable(),
                'WHERE'  => EntityPerimeter::criteria(self::getTable()),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }

        return $choices;
    }

    public function rawSearchOptions()
    {
        return [...self::listOptions([
            3 => ['start_date', __('Start date'), 'date'],
            4 => ['end_date', __('End date'), 'date'],
            5 => ['next_report_date', __('Next service report', 'grcmanager'), 'date'],
            6 => ['next_review_date', __('Next service review', 'grcmanager'), 'date'],
            8 => ['date_mod', __('Last update'), 'datetime'],
        ]), [
            'id' => 7, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_owner',
            'name' => __('Owner', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all', 'massiveaction' => false,
        ]];
    }
}
