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
use Computer;
use Document;
use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\EntrustedPropertyBase;
use GlpiPlugin\Grcmanager\Install\EntrustedPropertyTables;
use GlpiPlugin\Grcmanager\Services\Quality\EntrustedPropertyRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso9001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRecordsTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use GlpiPlugin\Grcmanager\Traits\QualityStatusListTrait;
use Html;
use Log;
use Monitor;
use NetworkEquipment;
use Peripheral;
use Phone;
use Printer;
use Session;
use Software;
use Supplier;

/**
 * Issue #1691 : biens appartenant aux clients ou aux prestataires externes (ISO 9001, 8.5.3).
 *
 * Registre des biens confiés, page de la rubrique « Qualité (ISO 9001) ». Un bien est identifié par
 * son propriétaire (client ou prestataire : fournisseur de GLPI, ou nom quand le client n'est pas un
 * fournisseur de GLPI) et, s'il est au parc, par l'élément de GLPI (matériel, logiciel, document) :
 * le parc n'a pas de champ « propriétaire » (l'usager, le groupe et le fournisseur d'achat de la
 * gestion financière désignent autre chose), il n'est donc pas recopié mais lié. Le bien est vérifié
 * à la réception (état constaté), protégé (conditions convenues), puis restitué ; chaque perte,
 * dommage ou bien inutilisable est un événement daté, avec la date à laquelle le propriétaire a été
 * prévenu. Les preuves sont des documents GLPI joints au bien ; une non-conformité se crée depuis le
 * bien, rattachée à ISO 9001, ou s'y lie. Les éléments du parc et les fournisseurs ont un onglet qui
 * liste leurs biens confiés.
 *
 * Droits : celui de la rubrique (SectionRights::QUALITY), l'accès à ISO 9001 et la norme active
 * (Iso9001ScopedTrait), les entités de la session. Rien ne change automatiquement : le statut est
 * choisi par l'utilisateur, EntrustedPropertyRules refuse seulement un statut incohérent.
 */
class EntrustedProperty extends EntrustedPropertyBase
{
    use Iso9001ScopedTrait;
    use QualityRegisterTrait;
    use QualityStatusListTrait;
    use QualityRecordsTrait {
        handleRequest as handleRecordsRequest;
    }

    public const RIGHTNAME = SectionRights::QUALITY;

    public const FK = 'plugin_grcmanager_entrustedproperties_id';

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '8.5.3';

    /** Éléments du parc GLPI qui peuvent être un bien confié (onglet sur leur fiche). */
    public const ITEMTYPES = [
        Computer::class, Monitor::class, Peripheral::class, NetworkEquipment::class, Phone::class,
        Printer::class, Software::class, Document::class,
    ];

    /** Option de recherche du statut (liste, carte du tableau de bord). */
    public const SEARCH_STATUS = 3;

    public static function getTable($classname = null)
    {
        return EntrustedPropertyTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n(
            'Customer or external provider property',
            'Customer or external provider property',
            $nb,
            'grcmanager'
        );
    }

    public static function getIcon()
    {
        return 'ti ti-package-import';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::STATUS_HELD     => __('Held, under our responsibility', 'grcmanager'),
            Rules::STATUS_RETURNED => __('Returned to its owner', 'grcmanager'),
            Rules::STATUS_LOST     => __('Lost or unusable', 'grcmanager'),
        ];
    }

    protected static function statusOf(mixed $value): string
    {
        return Rules::status($value);
    }

    protected static function statusStyleOf(string $status): array
    {
        return Rules::statusStyle($status);
    }

    /** @return array<string, string> */
    public static function ownerLabels(): array
    {
        return [
            Rules::OWNER_CUSTOMER => __('Customer', 'grcmanager'),
            Rules::OWNER_PROVIDER => __('External provider', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function eventLabels(): array
    {
        return [
            Rules::EVENT_LOSS     => __('Loss', 'grcmanager'),
            Rules::EVENT_DAMAGE   => __('Damage', 'grcmanager'),
            Rules::EVENT_UNUSABLE => __('Unusable', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    private static function errorLabels(): array
    {
        return [
            Rules::ERROR_OWNER                     => __(
                'Name the owner: a GLPI supplier, or the name of the customer.',
                'grcmanager'
            ),
            Rules::ERROR_RETURN_BEFORE_RECEPTION   => __(
                'The planned return cannot precede the reception.',
                'grcmanager'
            ),
            Rules::ERROR_RETURNED_DATE             => __('Give the date of the return.', 'grcmanager'),
            Rules::ERROR_RETURNED_BEFORE_RECEPTION => __('The return cannot precede the reception.', 'grcmanager'),
            Rules::ERROR_LOST_WITHOUT_EVENT        => __(
                'Record the loss or the unusable property in the events tab first.',
                'grcmanager'
            ),
            Rules::ERROR_OWNER_NOT_INFORMED        => __(
                'Record when the owner was informed of each event first.',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, string> */
    private static function eventErrorLabels(): array
    {
        return [
            Rules::EVENT_MISSING_KIND        => __('Choose what happened.', 'grcmanager'),
            Rules::EVENT_MISSING_DATE        => __('Give the date.', 'grcmanager'),
            Rules::EVENT_DATE_FUTURE         => __('The date cannot be in the future.', 'grcmanager'),
            Rules::EVENT_MISSING_DESCRIPTION => __('Describe what happened and what is done.', 'grcmanager'),
            Rules::EVENT_INFORMED_FUTURE     => __('The owner cannot be informed in the future.', 'grcmanager'),
            Rules::EVENT_INFORMED_BEFORE     => __('The owner cannot be informed before the event.', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------
    // Saisie du bien
    // ------------------------------------------------------------------

    protected static function fixedFields(): array
    {
        return ['users_id'];
    }

    protected static function selectChoices(): array
    {
        return ['status' => self::statusLabels(), 'owner_type' => self::ownerLabels()];
    }

    /**
     * Éléments du parc que la session peut lire (choix de la fiche).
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

    /**
     * Normalise et vérifie la saisie : désignation, propriétaire, fournisseur, élément du parc et
     * non-conformité lisibles, dates et statut cohérents.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = $this->checkLinkedItem(self::normalize($input, $isAdd));
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Describe the property entrusted.', 'grcmanager'));
        }
        if ($this->linksUnreadable($input, 'suppliers_id', Supplier::class)) {
            return self::refuse(__('Choose a supplier you can view.', 'grcmanager'));
        }
        if ($this->linksUnreadable($input, 'nonconformities_id', Nonconformity::class)) {
            return self::refuse(__('Choose a nonconformity you can view.', 'grcmanager'));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        $errors = Rules::errors($merged, $isAdd ? [] : self::records((int) $this->getID()));
        if ($errors !== []) {
            return self::refuse(implode(' ', array_map(
                static fn (string $error): string => self::errorLabels()[$error],
                $errors
            )));
        }

        return $input;
    }

    /**
     * Valeurs reçues remises en forme (texte coupé, listes, dates, nombres).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function normalize(array $input, bool $isAdd): array
    {
        foreach (['name', 'owner_name'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, 255);
            }
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::status($input['status'] ?? Rules::STATUS_HELD);
        }
        if ($isAdd || array_key_exists('owner_type', $input)) {
            $input['owner_type'] = Rules::owner($input['owner_type'] ?? Rules::OWNER_CUSTOMER);
        }
        foreach (['received_date', 'return_date', 'returned_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        foreach (['suppliers_id', 'users_id_manager', 'nonconformities_id'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }

        return $input;
    }

    /**
     * Élément du parc : type de la liste ITEMTYPES et élément lisible, sinon aucun lien. Un lien déjà
     * enregistré et inchangé est gardé.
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
        $kept = $itemtype === (string) ($this->fields['itemtype'] ?? '')
            && $itemsId === (int) ($this->fields['items_id'] ?? 0);
        if (!$kept && self::readableItem($itemtype, $itemsId) === null) {
            $itemsId = 0;
        }
        $input['itemtype'] = $itemsId > 0 ? $itemtype : '';
        $input['items_id'] = $itemsId;

        return $input;
    }

    /** Élément du parc de la liste ITEMTYPES, lisible par la session ; null sinon. */
    private static function readableItem(string $itemtype, int $itemsId): ?CommonDBTM
    {
        if (!in_array($itemtype, self::ITEMTYPES, true) || FormPreset::readableId($itemtype, $itemsId) === 0) {
            return null;
        }
        $item = new $itemtype();
        $item->getFromDB($itemsId);

        return $item;
    }

    // ------------------------------------------------------------------
    // Événements (perte, dommage, bien inutilisable)
    // ------------------------------------------------------------------

    protected static function recordsTable(): string
    {
        return EntrustedPropertyTables::EVENTS;
    }

    protected static function recordsDateField(): string
    {
        return 'event_date';
    }

    protected static function recordAddedMessage(): string
    {
        return __('Event recorded for the property.', 'grcmanager');
    }

    /**
     * Ajoute un événement au bien (droit de modification vérifié par l'appelant).
     *
     * @param array<string, mixed> $input
     * @return int identifiant, 0 si refusé (message affiché)
     */
    public static function addRecord(self $parent, array $input): int
    {
        $event = [
            'kind'                => Rules::event($input['kind'] ?? ''),
            'event_date'          => Rules::date($input['event_date'] ?? null),
            'description'         => trim((string) ($input['description'] ?? '')),
            'owner_informed_date' => Rules::date($input['owner_informed_date'] ?? null),
        ];
        $errors = Rules::eventErrors($event, CalibrationPlan::today());
        if ($errors !== []) {
            return self::refuseRecord($errors, self::eventErrorLabels());
        }

        return self::insertRecord($parent, $event, sprintf(
            '%s, %s',
            self::eventLabels()[$event['kind']],
            Html::convDate((string) $event['event_date'])
        ));
    }

    /**
     * Le propriétaire a été prévenu d'un événement du bien (droit de modification vérifié par
     * l'appelant) : date d'information enregistrée si elle est valable.
     */
    public static function informOwner(self $parent, int $eventId, mixed $date): bool
    {
        global $DB;

        $row = null;
        foreach (self::records((int) $parent->getID()) as $candidate) {
            if ((int) $candidate['id'] === $eventId) {
                $row = $candidate;
            }
        }
        if ($row === null) {
            return false;
        }
        $row['owner_informed_date'] = Rules::date($date);
        $errors = $row['owner_informed_date'] === null
            ? [Rules::EVENT_MISSING_DATE]
            : Rules::eventErrors($row, CalibrationPlan::today());
        if ($errors !== []) {
            return (bool) self::refuseRecord($errors, self::eventErrorLabels());
        }

        return (bool) $DB->update(
            EntrustedPropertyTables::EVENTS,
            ['owner_informed_date' => $row['owner_informed_date']],
            ['id' => $eventId, self::FK => (int) $parent->getID()]
        );
    }

    /**
     * Événement mis en forme (onglet du bien).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function describeRecord(array $row): array
    {
        $kind = Rules::event($row['kind'] ?? '');

        return [
            'id'          => (int) $row['id'],
            'kind_label'  => $kind === '' ? '' : self::eventLabels()[$kind],
            'kind_style'  => Rules::eventStyle($kind),
            'date'        => (string) ($row['event_date'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'informed'    => (string) ($row['owner_informed_date'] ?? ''),
        ];
    }

    // ------------------------------------------------------------------
    // Non-conformité liée
    // ------------------------------------------------------------------

    /**
     * Crée la non-conformité du bien, rattachée à ISO 9001 (exigence 8.5.3), une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        $lines = [
            sprintf(__('Property entrusted: %s', 'grcmanager'), (string) $this->fields['name']),
            sprintf(__('Owner: %s', 'grcmanager'), self::ownerName($this->fields)),
        ];
        $events = self::records((int) $this->getID());
        if ($events !== []) {
            $event = self::describeRecord($events[0]);
            $lines[] = sprintf(
                __('%1$s of %2$s: %3$s', 'grcmanager'),
                $event['kind_label'],
                Html::convDate($event['date']),
                $event['description']
            );
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Customer or external provider property: %s', 'grcmanager'), (string) $this->fields['name']),
            $lines,
            (int) $this->fields['users_id_manager']
        );
    }

    /**
     * Nom du propriétaire : fournisseur de GLPI lisible, sinon le nom saisi.
     *
     * @param array<string, mixed> $fields
     */
    public static function ownerName(array $fields): string
    {
        $suppliersId = FormPreset::readableId(Supplier::class, (int) ($fields['suppliers_id'] ?? 0));
        if ($suppliersId > 0) {
            $supplier = new Supplier();
            $supplier->getFromDB($suppliersId);

            return (string) $supplier->getName();
        }

        return (string) ($fields['owner_name'] ?? '');
    }

    // ------------------------------------------------------------------
    // Onglets (bien, éléments du parc et fournisseurs)
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(self::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    /** Critère des biens liés à $item (élément du parc ou fournisseur propriétaire), [] sinon. */
    private static function criteriaFor(CommonGLPI $item): array
    {
        if (!$item instanceof CommonDBTM || $item->isNewItem()) {
            return [];
        }
        if ($item instanceof Supplier) {
            return ['suppliers_id' => (int) $item->getID()];
        }
        if (in_array($item::class, self::ITEMTYPES, true)) {
            return ['itemtype' => $item::class, 'items_id' => (int) $item->getID()];
        }

        return [];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!self::canView() || !$item instanceof CommonDBTM || $item->isNewItem()) {
            return '';
        }
        if ($item instanceof self) {
            return self::createTabEntry(
                __('Losses, damage and unusable property', 'grcmanager'),
                count(self::records((int) $item->getID())),
                self::class,
                'ti ti-alert-triangle'
            );
        }
        $criteria = self::criteriaFor($item);
        if ($criteria === []) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(2),
            count(self::linkedTo($criteria)),
            $item::class,
            self::getIcon()
        );
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!self::canView()) {
            return false;
        }
        if ($item instanceof self) {
            if ($item->isNewItem() || !$item->can((int) $item->getID(), READ)) {
                return false;
            }
            TemplateRenderer::getInstance()->display('@grcmanager/tabs/entrusted_property_events.html.twig', [
                'property' => $item,
                'events'   => array_map(self::describeRecord(...), self::records((int) $item->getID())),
                'can_edit' => (bool) $item->can((int) $item->getID(), UPDATE),
                'kinds'    => self::eventLabels(),
                'action'   => self::getFormURL(),
                'today'    => CalibrationPlan::today(),
            ]);

            return true;
        }
        $criteria = self::criteriaFor($item);
        if ($criteria === [] || !$item instanceof CommonDBTM) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/entrusted_property_item.html.twig', [
            'rows'    => self::linkedTo($criteria),
            'add_url' => self::canCreate() && (bool) $item->can((int) $item->getID(), READ)
                ? self::getFormURL() . '?' . http_build_query($criteria)
                : '',
        ]);

        return true;
    }

    /**
     * Biens liés au critère (élément du parc ou fournisseur), des entités de la session.
     *
     * @param array<string, mixed> $criteria
     * @return list<array<string, mixed>>
     */
    public static function linkedTo(array $criteria): array
    {
        global $DB;

        if ($criteria === [] || !self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => array_merge($criteria, EntityPerimeter::criteria(self::getTable())),
                'ORDER' => ['id DESC'],
            ]) as $row
        ) {
            $rows[] = self::describe($row);
        }

        return $rows;
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            $this->presetNew($options);
        }
        $ncId = (int) ($this->fields['nonconformities_id'] ?? 0);
        $events = $this->isNewItem() ? [] : self::records((int) $this->getID());
        $item = self::readableItem((string) ($this->fields['itemtype'] ?? ''), (int) ($this->fields['items_id'] ?? 0));

        TemplateRenderer::getInstance()->display('@grcmanager/entrusted_property_form.html.twig', [
            'item'          => $this,
            'params'        => $options,
            'statuses'      => self::statusLabels(),
            'owners'        => self::ownerLabels(),
            'itemtypes'     => self::readableItemtypes(),
            'linked'        => $item === null ? null : [
                'name' => (string) $item->getName(),
                'type' => (string) $item::getTypeName(1),
                'url'  => $item::getFormURLWithID((int) $item->getID()),
            ],
            'can_view_suppliers' => (bool) Supplier::canView(),
            'uninformed'    => Rules::uninformed($events),
            'overdue'       => Rules::isOverdue($this->fields, CalibrationPlan::today()),
            'nonconformities' => NonconformingOutput::nonconformityChoices($ncId),
            'nc'            => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc' => $this->canCreateNonconformity(),
        ]);

        return true;
    }

    /**
     * Nouveau bien : détenu, responsable la personne connectée, réception aujourd'hui ; élément du parc
     * ou fournisseur repris de l'adresse seulement s'il est lisible.
     *
     * @param array<string, mixed> $options
     */
    private function presetNew(array $options): void
    {
        FormPreset::forget($this, ['nonconformities_id', 'suppliers_id', 'itemtype', 'items_id']);
        $this->fields['status'] = Rules::STATUS_HELD;
        $this->fields['owner_type'] = Rules::OWNER_CUSTOMER;
        $this->fields['users_id_manager'] = (int) Session::getLoginUserID();
        $this->fields['received_date'] = CalibrationPlan::today();
        $item = self::readableItem((string) ($options['itemtype'] ?? ''), (int) ($options['items_id'] ?? 0));
        if ($item !== null) {
            $this->fields['itemtype'] = $item::class;
            $this->fields['items_id'] = (int) $item->getID();
            $this->fields['name'] = (string) $item->getName();
            $this->fields['entities_id'] = (int) $item->fields['entities_id'];
        }
        $suppliersId = FormPreset::readableId(Supplier::class, (int) ($options['suppliers_id'] ?? 0));
        if ($suppliersId > 0) {
            $this->fields['suppliers_id'] = $suppliersId;
            $this->fields['owner_type'] = Rules::OWNER_PROVIDER;
        }
    }

    /**
     * Hooks::ITEM_PURGE (hook.php) : un élément du parc ou un fournisseur supprimé définitivement n'est
     * plus lié ; le bien reste au registre sous sa désignation (et le nom du fournisseur est gardé).
     */
    public static function forgetItem(CommonDBTM $item): void
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return;
        }
        if ($item instanceof Supplier) {
            $DB->update(
                self::getTable(),
                ['suppliers_id' => 0, 'owner_name' => mb_substr((string) $item->getName(), 0, 255)],
                ['suppliers_id' => (int) $item->getID()]
            );

            return;
        }
        if (in_array($item::class, self::ITEMTYPES, true)) {
            $DB->update(
                self::getTable(),
                ['itemtype' => '', 'items_id' => 0],
                ['itemtype' => $item::class, 'items_id' => (int) $item->getID()]
            );
        }
    }

    // ------------------------------------------------------------------
    // Recherche, liste et tableau de bord
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = self::statusSearchOptions();
        $tab[] = [
            'id' => 4, 'table' => $table, 'field' => 'owner_type', 'name' => __('Owner type', 'grcmanager'),
            'datatype' => 'specific', 'searchtype' => ['equals', 'notequals'], 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 5, 'table' => Supplier::getTable(), 'field' => 'name', 'linkfield' => 'suppliers_id',
            'name' => __('Owner (GLPI supplier)', 'grcmanager'), 'datatype' => 'itemlink',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 6, 'table' => $table, 'field' => 'owner_name', 'name' => __('Owner (name)', 'grcmanager'),
            'datatype' => 'string', 'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 7, 'table' => $table, 'field' => 'received_date', 'name' => __('Received on', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 8, 'table' => $table, 'field' => 'return_date', 'name' => __('Planned return', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 9, 'table' => $table, 'field' => 'returned_date', 'name' => __('Returned on', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id' => 10, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_manager',
            'name' => __('Person responsible', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 11, 'table' => Nonconformity::getTable(), 'field' => 'title',
            'linkfield' => 'nonconformities_id', 'name' => Nonconformity::getTypeName(1),
            'datatype' => 'itemlink', 'massiveaction' => false,
        ];

        return array_merge($tab, EntityPerimeter::searchOptions($table));
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;

        return match ($field) {
            'status'     => self::statusBadge($value),
            'owner_type' => self::ownerLabels()[Rules::owner($value)],
            default      => parent::getSpecificValueToDisplay($field, $values, $options),
        };
    }

    /**
     * Ligne mise en forme (onglets des éléments du parc et des fournisseurs).
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function describe(array $row): array
    {
        $status = Rules::status($row['status'] ?? '');

        return [
            'id'           => (int) $row['id'],
            'name'         => (string) $row['name'],
            'url'          => self::getFormURLWithID((int) $row['id']),
            'owner'        => self::ownerName($row),
            'owner_type'   => self::ownerLabels()[Rules::owner($row['owner_type'] ?? '')],
            'return_date'  => (string) ($row['return_date'] ?? ''),
            'overdue'      => Rules::isOverdue($row, CalibrationPlan::today()),
            'status_label' => self::statusLabels()[$status],
            'status_style' => Rules::statusStyle($status),
        ];
    }

    /** Encadré de la liste : un compteur par statut, chacun menant à la liste filtrée. */
    public static function showOverview(): void
    {
        self::displayStatusOverview('@grcmanager/entrusted_property_overview.html.twig');
    }

    /**
     * Carte « Biens confiés détenus ». Sans le droit de la rubrique, l'accès à ISO 9001 ou la norme
     * active, elle reste vide.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function heldCard(array $params = []): array
    {
        return [
            'number' => self::counts()[Rules::STATUS_HELD],
            'url'    => self::canView() ? self::listUrl(Rules::STATUS_HELD) : '',
            'label'  => $params['label'] ?? __('Entrusted property held', 'grcmanager'),
            'icon'   => 'ti ti-package-import',
        ];
    }

    /**
     * Envois de la fiche (front/entrustedproperty.form.php) : propriétaire prévenu d'un événement,
     * sinon événements et registre (QualityRecordsTrait). Droit ET entité du bien visé (check) pour
     * chaque écriture ; jeton CSRF vérifié par GLPI.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $displayOptions
     */
    public static function handleRequest(array $post, array $displayOptions): void
    {
        if (isset($post['inform_owner'])) {
            $property = new self();
            $property->check((int) ($post['id'] ?? 0), UPDATE);
            self::informOwner($property, (int) ($post['records_id'] ?? 0), $post['owner_informed_date'] ?? null);
            Html::back();
        }
        self::handleRecordsRequest($post, $displayOptions);
    }
}
