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

use CommonGLPI;
use Config;
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\DataDisclosureBase;
use GlpiPlugin\Grcmanager\Install\DataDisclosureTables;
use GlpiPlugin\Grcmanager\Services\Privacy\DataBreachRules;
use GlpiPlugin\Grcmanager\Services\Privacy\DataDisclosureRules as Rules;
use GlpiPlugin\Grcmanager\Services\Privacy\ProcessingActivityRules;
use GlpiPlugin\Grcmanager\Traits\DocumentLogTabsTrait;
use GlpiPlugin\Grcmanager\Traits\GdprScopedTrait;
use GlpiPlugin\Grcmanager\Traits\LinkedProcessingActivitiesTrait;
use Html;
use Session;
use Supplier;
use Ticket;

/**
 * Issue #1899 : registre des communications ponctuelles de données personnelles à des tiers et aux
 * autorités (ISO/IEC 27701) : à qui, quand, quoi, pourquoi, qui a décidé, personnes et client informés.
 *
 * Une demande d'autorité est sensible : droit « Protection des données personnelles » et entité de la
 * fiche partout, y compris pour l'onglet du ticket et son compteur, les documents joints
 * (RestrictedDocument) et la preuve sur la mesure. Aucune notification, carte de tableau de bord ni
 * recherche globale. Le plugin ne conclut jamais sur la licéité : il signale ce qui manque.
 */
class DataDisclosure extends DataDisclosureBase
{
    use DocumentLogTabsTrait;
    // Issue #1531 : proposé seulement quand la norme RGPD est active.
    use GdprScopedTrait;
    use LinkedProcessingActivitiesTrait;

    public const RIGHTNAME = ProcessingActivity::RIGHTNAME;

    public const CONTACT_FK = 'plugin_grcmanager_contextitems_id';

    /** Traitements concernés (registre des activités de traitement). */
    public const ACTIVITIES_TABLE = DataDisclosureTables::ACTIVITIES;

    public const ACTIVITIES_FIELD = '_processing_activities';

    /** Marqueur du formulaire : une liste vide n'envoie rien, seul lui la remplace. */
    public const LISTS_MARKER = '_disclosure_lists_defined';

    public const CONFIG_CONTEXT = 'plugin:grcmanager';

    public const RETENTION_KEY = 'data_disclosure_retention_years';

    /** Champs listes (JSON) et leur catalogue. */
    private const LIST_FIELDS = [
        'data_subjects'   => ProcessingActivityRules::DATA_SUBJECTS,
        'data_categories' => ProcessingActivityRules::DATA_CATEGORIES,
    ];

    private const DATE_FIELDS = [
        'date_requested', 'date_disclosed', 'decision_date', 'date_subjects_informed', 'date_customer_informed',
    ];

    public static function getTable($classname = null)
    {
        return DataDisclosureTables::DISCLOSURES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Data disclosure', 'Data disclosures', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-file-export';
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(Session::getPluralNumber()),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
            'links' => [
                'search' => self::getSearchURL(false),
                'add'    => self::canCreate() ? self::getFormURL(false) : '',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getRecipientTypes(): array
    {
        return [
            Rules::RECIPIENT_SUPPLIER  => __('Supplier or partner', 'grcmanager'),
            Rules::RECIPIENT_AUTHORITY => __('Public authority', 'grcmanager'),
            Rules::RECIPIENT_OTHER     => __('Other third party', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getGrounds(): array
    {
        return [
            ''                 => __('Not determined yet', 'grcmanager'),
            'legal_obligation' => __('Obligation set by law', 'grcmanager'),
            'binding_request'  => __('Legally binding request from an authority', 'grcmanager'),
            'contract'         => __('Contract', 'grcmanager'),
            'consent'          => __('Consent of the people concerned', 'grcmanager'),
            'other'            => __('Other ground, to be detailed', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getDecisions(): array
    {
        return [
            'pending'  => __('Decision pending', 'grcmanager'),
            'approved' => __('Disclosure accepted', 'grcmanager'),
            'partial'  => __('Accepted for part of the data', 'grcmanager'),
            'refused'  => __('Disclosure refused', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getSubjectsDecisions(): array
    {
        return DataBreach::getSubjectsDecisions();
    }

    /**
     * @return array<string, string>
     */
    public static function getCustomerDecisions(): array
    {
        return [
            'not_applicable' => __('Not applicable: we are not a processor for these data', 'grcmanager'),
            'pending'        => __('Decision pending', 'grcmanager'),
            'informed'       => __('Customer informed', 'grcmanager'),
            'not_informed'   => __('Customer not informed', 'grcmanager'),
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @return array{state: string, class: string, icon: string, label: string}
     */
    public static function stateOf(array $fields): array
    {
        $state = Rules::state($fields);
        [$class, $icon, $label] = match ($state) {
            Rules::STATE_DISCLOSED   => [
                'bg-green-subtle text-green-emphasis', 'ti-circle-check', __('Data disclosed', 'grcmanager'),
            ],
            Rules::STATE_REFUSED     => [
                'bg-secondary-subtle text-secondary-emphasis', 'ti-ban', __('Disclosure refused', 'grcmanager'),
            ],
            Rules::STATE_TO_DISCLOSE => [
                'bg-blue-subtle text-blue-emphasis', 'ti-send', __('Accepted, not disclosed yet', 'grcmanager'),
            ],
            default                  => [
                'bg-orange-subtle text-orange-emphasis', 'ti-clock', __('Decision pending', 'grcmanager'),
            ],
        };

        return ['state' => $state, 'class' => $class, 'icon' => $icon, 'label' => $label];
    }

    public static function getCheckLabel(string $check): string
    {
        return match ($check) {
            Rules::CHECK_NO_GROUND        => __('The ground of the disclosure is not given.', 'grcmanager'),
            Rules::CHECK_NO_ACTIVITY      => __('No processing activity is linked.', 'grcmanager'),
            Rules::CHECK_NO_DATA          => __('The data concerned are not described.', 'grcmanager'),
            Rules::CHECK_WITHOUT_DECISION => __('Data disclosed, but no decision is recorded.', 'grcmanager'),
            Rules::CHECK_BEFORE_DECISION  => __('The disclosure is dated before the decision.', 'grcmanager'),
            Rules::CHECK_SUBJECTS_PENDING => __(
                'Data disclosed: record whether the people concerned are informed.',
                'grcmanager'
            ),
            Rules::CHECK_CUSTOMER_PENDING => __('Record whether the customer is informed.', 'grcmanager'),
            default                       => $check,
        };
    }

    private static function problemLabel(string $problem): string
    {
        return match ($problem) {
            Rules::PROBLEM_NO_RECIPIENT             => __(
                'Give the recipient of the data: choose it or enter its name.',
                'grcmanager'
            ),
            Rules::PROBLEM_NO_VALIDATOR             => __('Give the person who made the decision.', 'grcmanager'),
            Rules::PROBLEM_NO_DECISION_DATE         => __('Give the date of the decision.', 'grcmanager'),
            Rules::PROBLEM_NO_DECISION_REASON       => __(
                'Give the reason of a refusal or of a partial acceptance.',
                'grcmanager'
            ),
            Rules::PROBLEM_REFUSED_BUT_DISCLOSED    => __(
                'A refused disclosure has no disclosure date: correct the decision or clear the date.',
                'grcmanager'
            ),
            Rules::PROBLEM_DISCLOSED_BEFORE_REQUEST => __(
                'The disclosure cannot be dated before the request.',
                'grcmanager'
            ),
            Rules::PROBLEM_NO_SUBJECTS_DATE         => __(
                'Give the date on which the people concerned were informed.',
                'grcmanager'
            ),
            Rules::PROBLEM_NO_SUBJECTS_REASON       => __(
                'Give the reason why the people concerned are not informed.',
                'grcmanager'
            ),
            Rules::PROBLEM_NO_CUSTOMER_DATE         => __(
                'Give the date on which the customer was informed.',
                'grcmanager'
            ),
            Rules::PROBLEM_NO_CUSTOMER_REASON       => __(
                'Give the reason why the customer is not informed.',
                'grcmanager'
            ),
            default                                 => $problem,
        };
    }

    public function prepareInputForAdd($input)
    {
        // Seul un ticket que la personne peut lire ; il n'est jamais modifié.
        $ticket = self::readableTicket((int) ($input['tickets_id'] ?? 0));
        $input['tickets_id'] = $ticket === null ? 0 : (int) $ticket->getID();
        // Sans entité dans la saisie : celle du ticket si la personne la voit, sinon l'entité active.
        if (!isset($input['entities_id']) && $ticket !== null) {
            $entity = (int) $ticket->fields['entities_id'];
            if (Session::haveAccessToEntity($entity)) {
                $input['entities_id'] = $entity;
            }
        }
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }
        // Une entité à la fois : une demande d'autorité ne descend jamais dans les sous-entités.
        unset($input['is_recursive']);
        $input += [
            'recipient_type'    => Rules::RECIPIENT_OTHER,
            'decision'          => Rules::DEFAULT_DECISION,
            'subjects_decision' => Rules::DEFAULT_DECISION,
            'customer_decision' => Rules::DEFAULT_CUSTOMER_DECISION,
        ];
        foreach (array_keys(self::LIST_FIELDS) as $field) {
            $input[$field] ??= [];
        }

        return $this->normalizeInput($input, []);
    }

    public function prepareInputForUpdate($input)
    {
        // Jamais déplacée vers une entité que la personne ne voit pas ; le ticket d'origine ne change pas.
        $input = EntityPerimeter::guardUpdate($input);
        unset($input['tickets_id']);

        return $this->normalizeInput($input, $this->fields);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current fiche enregistrée, vide à la création
     * @return array<string, mixed>|false
     */
    private function normalizeInput(array $input, array $current): array|false
    {
        $enums = [
            'recipient_type'    => Rules::normalizeRecipientType(...),
            'legal_ground'      => Rules::normalizeGround(...),
            'decision'          => Rules::normalizeDecision(...),
            'subjects_decision' => Rules::normalizeSubjectsDecision(...),
            'customer_decision' => Rules::normalizeCustomerDecision(...),
        ];
        foreach ($enums as $field => $normalize) {
            if (array_key_exists($field, $input)) {
                $input[$field] = $normalize($input[$field]);
            }
        }
        foreach (self::LIST_FIELDS as $field => $catalog) {
            if (array_key_exists($field, $input) || isset($input[self::LISTS_MARKER])) {
                $input[$field] = ProcessingActivityRules::encodeList($input[$field] ?? [], $catalog);
            }
        }
        foreach (self::DATE_FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = DataBreachRules::normalizeDate($input[$field]);
            }
        }
        if (array_key_exists('subjects_count', $input)) {
            $input['subjects_count'] = DataBreachRules::normalizeCount($input['subjects_count']);
        }
        $input = self::resolveRecipient($input, $current);
        if ($input === false) {
            return false;
        }

        $merged = $input + $current;
        $problems = Rules::problems($merged);
        if ($problems !== []) {
            foreach ($problems as $problem) {
                self::refuse(self::problemLabel($problem));
            }

            return false;
        }
        if (DataBreachRules::isBlank($merged['name'] ?? null)) {
            $input['name'] = mb_substr(
                sprintf(__('Disclosure to %s', 'grcmanager'), (string) $merged['recipient_name']),
                0,
                255
            );
        }

        return $input;
    }

    /**
     * Destinataire : fournisseur GLPI, contact officiel ou nom saisi, selon le type choisi. Le nom est
     * gardé sur la fiche : elle reste lisible si le fournisseur ou le contact est supprimé. Un lien déjà
     * enregistré reste en place même si la personne ne peut pas lire l'élément lié ; un nouveau lien exige
     * de pouvoir le lire.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current
     * @return array<string, mixed>|false
     */
    private static function resolveRecipient(array $input, array $current): array|false
    {
        $merged = $input + $current;
        $type = Rules::normalizeRecipientType($merged['recipient_type'] ?? null);
        $links = [
            'suppliers_id'   => [Rules::RECIPIENT_SUPPLIER, Supplier::class],
            self::CONTACT_FK => [Rules::RECIPIENT_AUTHORITY, ContextItem::class],
        ];
        foreach ($links as $field => [$linkType, $itemtype]) {
            $id = $type === $linkType ? max(0, (int) ($merged[$field] ?? 0)) : 0;
            if ($type === $linkType && FormPreset::isHidden($itemtype, (int) ($current[$field] ?? 0))) {
                // Destinataire enregistré que la personne ne peut pas lire : gardé.
                $id = (int) $current[$field];
            }
            $input[$field] = $id;
            if ($id === 0) {
                continue;
            }
            if ($id === (int) ($current[$field] ?? 0)) {
                $input['recipient_name'] = (string) ($current['recipient_name'] ?? '');
                continue;
            }
            $item = $itemtype === Supplier::class ? new Supplier() : new ContextItem();
            $readable = $item->can($id, READ)
                && ($itemtype === Supplier::class || !empty($item->fields['is_official_contact']));
            if (!$readable) {
                return self::refuse(__(
                    'This supplier or official contact cannot be found: enter the name of the recipient instead.',
                    'grcmanager'
                ));
            }
            $input['recipient_name'] = (string) $item->fields['name'];
        }
        if (array_key_exists('recipient_name', $input)) {
            $input['recipient_name'] = mb_substr(trim((string) $input['recipient_name']), 0, 255);
        }

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    public function post_addItem()
    {
        parent::post_addItem();
        $this->syncActivitiesFromInput();
        AuditLog::record('create', self::class, (int) $this->getID());
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        $this->syncActivitiesFromInput();
        if ($this->updates !== []) {
            AuditLog::record('update', self::class, (int) $this->getID(), 0, 'success', [
                'fields' => array_values($this->updates),
            ]);
        }
    }

    public function post_deleteItem()
    {
        parent::post_deleteItem();
        AuditLog::record('delete', self::class, (int) $this->getID());
    }

    public function post_restoreItem()
    {
        parent::post_restoreItem();
        AuditLog::record('restore', self::class, (int) $this->getID());
    }

    public function post_purgeItem()
    {
        global $DB;

        parent::post_purgeItem();
        $DB->delete(self::ACTIVITIES_TABLE, [self::getForeignKeyField() => (int) $this->getID()]);
        AuditLog::record('purge', self::class, (int) $this->getID(), entitiesId: (int) $this->fields['entities_id']);
    }

    // ------------------------------------------------------------------ Ticket d'origine.

    private static function readableTicket(int $ticketId): ?Ticket
    {
        $ticket = new Ticket();

        return $ticketId > 0 && $ticket->can($ticketId, READ) ? $ticket : null;
    }

    /**
     * Hooks::ITEM_PURGE : la communication reste au registre, sans lien vers le ticket supprimé.
     */
    public static function forgetTicket(CommonGLPI $item): void
    {
        global $DB;

        if ($item instanceof Ticket && $DB->tableExists(self::getTable())) {
            $DB->update(self::getTable(), ['tickets_id' => 0], ['tickets_id' => (int) $item->getID()]);
        }
    }

    /**
     * Valeurs proposées pour une fiche créée depuis un ticket : à relire et compléter, rien n'est inscrit
     * sans l'action de la personne. Le ticket reste inchangé.
     *
     * @return array<string, mixed>
     */
    public static function prefillFromTicket(int $ticketId): array
    {
        $ticket = self::readableTicket($ticketId);
        if ($ticket === null) {
            return [];
        }

        return [
            'tickets_id'     => $ticketId,
            'entities_id'    => (int) $ticket->fields['entities_id'],
            'name'           => (string) $ticket->fields['name'],
            'date_requested' => substr((string) ($ticket->fields['date'] ?? ''), 0, 10),
        ];
    }

    /**
     * Communications nées de ce ticket que la personne peut lire. Une fiche qu'elle ne peut pas lire n'est
     * ni nommée ni comptée.
     *
     * @return list<array<string, mixed>>
     */
    private static function readableForTicket(int $ticketId): array
    {
        $rows = [];
        foreach ((new self())->find(['tickets_id' => $ticketId, 'is_deleted' => 0], ['id DESC']) as $row) {
            if ((new self())->can((int) $row['id'], READ)) {
                $rows[] = [
                    'name'      => (string) $row['name'],
                    'url'       => self::getFormURLWithID((int) $row['id']),
                    'recipient' => (string) $row['recipient_name'],
                    'state'     => self::stateOf($row),
                ];
            }
        }

        return $rows;
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Ticket || $item->isNewItem() || !self::canView()) {
            return '';
        }

        return self::createTabEntry(
            self::getTypeName(Session::getPluralNumber()),
            count(self::readableForTicket((int) $item->getID())),
            null,
            self::getIcon()
        );
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        // ajax/common.tabs.php sert le contenu sans passer par getTabNameForItem() : même contrôle ici,
        // plus la lecture du ticket lui-même.
        if (!$item instanceof Ticket || !self::canView() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/tabs/ticket_data_disclosures.html.twig', [
            'rows'    => self::readableForTicket((int) $item->getID()),
            'add_url' => self::canCreate()
                ? self::getFormURL() . '?tickets_id=' . (int) $item->getID() : '',
        ]);

        return true;
    }

    // ------------------------------------------------------------------ Fiche.

    /**
     * Contacts officiels proposés. Un contact déjà choisi que la personne ne peut pas lire garde le nom
     * enregistré sur la fiche.
     *
     * @return array<int, string>
     */
    private function contactChoices(): array
    {
        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (OfficialContact::visibleContacts() as $row) {
            $choices[(int) $row['id']] = (string) $row['name'];
        }
        $selected = (int) ($this->fields[self::CONTACT_FK] ?? 0);
        if ($selected > 0) {
            $choices[$selected] ??= (string) $this->fields['recipient_name'];
        }

        return $choices;
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        $prefill = $isNew ? self::prefillFromTicket((int) ($options['tickets_id'] ?? 0)) : [];
        $this->fields = $prefill + $this->fields;
        $choices = self::activityChoices();
        // Les liens vers des fiches invisibles pour la personne ne sont pas nommés.
        $linked = $isNew ? [] : self::getActivityIds((int) $ID);
        $ticketId = (int) ($this->fields['tickets_id'] ?? 0);
        $ticket = self::readableTicket($ticketId);

        TemplateRenderer::getInstance()->display('@grcmanager/data_disclosure_form.html.twig', [
            'item'               => $this,
            'params'             => $options,
            'show_supplier'      => FormPreset::canChoose(
                Supplier::class,
                (int) ($this->fields['suppliers_id'] ?? 0)
            ),
            'supplier_name'      => FormPreset::linkName(Supplier::class, (int) ($this->fields['suppliers_id'] ?? 0)),
            'prefilled'          => $prefill !== [],
            'state'              => self::stateOf($this->fields),
            'checks'             => $isNew ? [] : array_map(
                self::getCheckLabel(...),
                Rules::checks($this->fields, $linked !== [])
            ),
            'expired'            => !$isNew && self::isExpired($this->fields),
            'ticket_name'        => $ticket === null ? '' : (string) $ticket->fields['name'],
            'ticket_url'         => $ticket === null ? '' : Ticket::getFormURLWithID($ticketId),
            'ticket_hidden'      => $ticketId > 0 && $ticket === null,
            'recipient_types'    => self::getRecipientTypes(),
            'contacts'           => $this->contactChoices(),
            'contact_fk'         => self::CONTACT_FK,
            'grounds'            => self::getGrounds(),
            'decisions'          => self::getDecisions(),
            'subjects_decisions' => self::getSubjectsDecisions(),
            'customer_decisions' => self::getCustomerDecisions(),
            'data_subjects'      => ProcessingActivity::getDataSubjects(),
            'data_categories'    => ProcessingActivity::getDataCategories(),
            'values'             => [
                'data_subjects'   => self::listValues($this->fields, 'data_subjects'),
                'data_categories' => self::listValues($this->fields, 'data_categories'),
            ],
            'lists_marker'       => self::LISTS_MARKER,
            'activities_field'   => self::ACTIVITIES_FIELD,
            'activity_choices'   => $choices,
            'activity_values'    => array_values(array_intersect($linked, array_keys($choices))),
            'hidden_activities'  => $isNew ? 0 : self::getVisibleActivities((int) $ID)['hidden'],
        ]);

        return true;
    }

    /**
     * @param array<string, mixed> $fields
     * @return list<string>
     */
    private static function listValues(array $fields, string $field): array
    {
        return ProcessingActivityRules::decodeList($fields[$field] ?? '', self::LIST_FIELDS[$field]);
    }

    // ------------------------------------------------------------------ Conservation.

    public static function retentionYears(): int
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::RETENTION_KEY]);

        return Rules::normalizeRetention($values[self::RETENTION_KEY] ?? null);
    }

    /** @return bool vrai si la durée a changé */
    public static function saveRetention(mixed $years): bool
    {
        $before = self::retentionYears();
        $after = Rules::normalizeRetention($years);
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::RETENTION_KEY => $after]);

        return $before !== $after;
    }

    /** @param array<string, mixed> $fields */
    private static function isExpired(array $fields): bool
    {
        return Rules::isExpired($fields, self::retentionYears(), date('Y-m-d'));
    }

    /**
     * Encadré de la liste : fiches dont la durée de conservation est passée. Elles sont seulement
     * signalées, la suppression reste une action de la personne.
     */
    public static function showOverview(): void
    {
        $years = self::retentionYears();
        $expired = [];
        foreach ($years > 0 ? self::visibleRows() : [] as $row) {
            if (self::isExpired($row)) {
                $expired[] = [
                    'name' => (string) $row['name'],
                    'url'  => self::getFormURLWithID((int) $row['id']),
                ];
            }
        }
        TemplateRenderer::getInstance()->display('@grcmanager/data_disclosure_overview.html.twig', [
            'expired' => $expired,
            'years'   => $years,
        ]);
    }

    // ------------------------------------------------------------------ Liste.

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $tab = [['id' => 'common', 'name' => self::getTypeName(1)]];
        // [identifiant, champ, libellé, type, autres clés]
        $specific = ['searchtype' => ['equals', 'notequals'], 'massiveaction' => false];
        $options = [
            [1, 'name', __('Name'), 'itemlink', ['massiveaction' => false]],
            [2, 'id', __('ID'), 'number', ['massiveaction' => false]],
            [3, 'date_disclosed', __('Disclosed on', 'grcmanager'), 'date', ['massiveaction' => false]],
            [4, 'recipient_name', __('Recipient', 'grcmanager'), 'string', ['massiveaction' => false]],
            [5, 'recipient_type', __('Type of recipient', 'grcmanager'), 'specific', $specific],
            [6, 'legal_ground', __('Ground of the disclosure', 'grcmanager'), 'specific', $specific],
            [7, 'decision', __('Decision', 'grcmanager'), 'specific',
                $specific + ['additionalfields' => ['date_disclosed']]],
            [8, 'subjects_decision', __('Information of the people concerned', 'grcmanager'), 'specific', $specific],
            [9, 'customer_decision', __('Information of the customer', 'grcmanager'), 'specific', $specific],
            [10, 'date_requested', __('Requested on', 'grcmanager'), 'date', ['massiveaction' => false]],
            [11, 'request_reference', __('Reference of the request', 'grcmanager'), 'string', []],
            [12, 'subjects_count', __('People concerned (approx.)', 'grcmanager'), 'number', []],
            [13, 'decision_date', __('Decision date', 'grcmanager'), 'date', ['massiveaction' => false]],
        ];
        foreach ($options as [$id, $field, $label, $datatype, $extra]) {
            $tab[] = ['id' => $id, 'table' => $table, 'field' => $field, 'name' => $label, 'datatype' => $datatype]
                + $extra;
        }
        $tab[] = [
            'id' => 14, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id_validator',
            'name' => __('Decided by', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => Entity::getTypeName(1),
            'datatype' => 'dropdown', 'massiveaction' => false,
        ];

        return $tab;
    }

    /**
     * Libellés d'un champ à valeurs fixes, null pour un autre champ.
     *
     * @return array<string, string>|null
     */
    private static function choicesOf(string $field): ?array
    {
        return match ($field) {
            'recipient_type'    => self::getRecipientTypes(),
            'legal_ground'      => self::getGrounds(),
            'decision'          => self::getDecisions(),
            'subjects_decision' => self::getSubjectsDecisions(),
            'customer_decision' => self::getCustomerDecisions(),
            default             => null,
        };
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $values = is_array($values) ? $values : [$field => $values];
        if ($field === 'decision') {
            return TemplateRenderer::getInstance()->render(
                '@grcmanager/_data_breach_state.html.twig',
                ['state' => self::stateOf($values)]
            );
        }
        $choices = self::choicesOf((string) $field);

        return $choices === null
            ? parent::getSpecificValueToDisplay($field, $values, $options)
            : htmlescape($choices[(string) ($values[$field] ?? '')] ?? '');
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        $values = is_array($values) ? $values : [$field => $values];
        $choices = self::choicesOf((string) $field);

        return $choices === null
            ? parent::getSpecificValueToSelect($field, $name, $values, $options)
            : Dropdown::showFromArray($name, $choices, ['value' => $values[$field] ?? '', 'display' => false]);
    }

    // ------------------------------------------------------------------ Preuve et export.

    /**
     * Fiches des entités de la session, hors corbeille, la plus récente d'abord.
     *
     * @return list<array<string, mixed>>
     */
    private static function visibleRows(): array
    {
        global $DB;

        $table = self::getTable();
        if (!self::canView()) {
            return [];
        }

        return array_values(iterator_to_array($DB->request([
            'FROM'  => $table,
            'WHERE' => ["$table.is_deleted" => 0] + getEntitiesRestrictCriteria($table),
            'ORDER' => ['date_disclosed DESC', 'id DESC'],
        ]), false));
    }

    /**
     * Preuve de la mesure A.5.34 (vie privée), citée par les objectifs A.1.5 et A.2.5 d'ISO/IEC 27701.
     * Rien, pas même un nombre, sans le droit du registre.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== 'A.5.34' || !self::canView()) {
            return null;
        }

        return Rules::summary(self::visibleRows()) + [
            'date' => (string) Html::convDateTime(Session::getCurrentTime() ?? date('Y-m-d H:i:s')),
            'url'  => self::getSearchURL(),
        ];
    }

    /**
     * Fiches du registre pour l'export (PDF ou CSV) ; un traitement que la personne ne peut pas lire n'est
     * pas nommé.
     *
     * @return list<array<string, string>>
     */
    public static function registerRows(): array
    {
        return array_map(self::registerRow(...), self::visibleRows());
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private static function registerRow(array $row): array
    {
        $date = static fn (string $field): string => empty($row[$field])
            ? '' : (string) Html::convDate((string) $row[$field]);
        $choice = static fn (string $field): string
            => self::choicesOf($field)[(string) ($row[$field] ?? '')] ?? '';
        $list = static fn (string $field, array $labels): string => implode(', ', array_map(
            static fn (string $key): string => $labels[$key] ?? $key,
            self::listValues($row, $field)
        ));
        $validator = (int) $row['users_id_validator'];

        return [
            'id'                => (string) (int) $row['id'],
            'name'              => (string) $row['name'],
            'entity'            => (string) Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
            'state'             => self::stateOf($row)['label'],
            'recipient_type'    => $choice('recipient_type'),
            'recipient_name'    => (string) $row['recipient_name'],
            'request_reference' => (string) $row['request_reference'],
            'date_requested'    => $date('date_requested'),
            'date_disclosed'    => $date('date_disclosed'),
            'means'             => (string) $row['means'],
            'legal_ground'      => $choice('legal_ground'),
            'ground_detail'     => (string) $row['ground_detail'],
            'activities'        => implode(
                ', ',
                array_column(self::getVisibleActivities((int) $row['id'])['visible'], 'name')
            ),
            'data_subjects'     => $list('data_subjects', ProcessingActivity::getDataSubjects()),
            'subjects_count'    => $row['subjects_count'] === null ? '' : (string) (int) $row['subjects_count'],
            'data_categories'   => $list('data_categories', ProcessingActivity::getDataCategories()),
            'data_details'      => (string) $row['data_details'],
            'decision'          => $choice('decision'),
            'validator'         => $validator > 0 ? (string) getUserName($validator) : '',
            'decision_date'     => $date('decision_date'),
            'decision_reason'   => (string) $row['decision_reason'],
            'subjects'          => $choice('subjects_decision'),
            'subjects_date'     => $date('date_subjects_informed'),
            'subjects_reason'   => (string) $row['subjects_reason'],
            'customer'          => $choice('customer_decision'),
            'customer_name'     => (string) $row['customer_name'],
            'customer_date'     => $date('date_customer_informed'),
            'customer_reason'   => (string) $row['customer_reason'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function registerColumns(): array
    {
        return [
            'id'                => __('ID'),
            'name'              => __('Name'),
            'entity'            => Entity::getTypeName(1),
            'state'             => __('Situation', 'grcmanager'),
            'recipient_type'    => __('Type of recipient', 'grcmanager'),
            'recipient_name'    => __('Recipient', 'grcmanager'),
            'request_reference' => __('Reference of the request', 'grcmanager'),
            'date_requested'    => __('Requested on', 'grcmanager'),
            'date_disclosed'    => __('Disclosed on', 'grcmanager'),
            'means'             => __('Means of transmission', 'grcmanager'),
            'legal_ground'      => __('Ground of the disclosure', 'grcmanager'),
            'ground_detail'     => __('Details of the ground', 'grcmanager'),
            'activities'        => __('Processing activities concerned', 'grcmanager'),
            'data_subjects'     => __('Categories of people concerned', 'grcmanager'),
            'subjects_count'    => __('People concerned (approx.)', 'grcmanager'),
            'data_categories'   => __('Categories of personal data', 'grcmanager'),
            'data_details'      => __('Details of the data', 'grcmanager'),
            'decision'          => __('Decision', 'grcmanager'),
            'validator'         => __('Decided by', 'grcmanager'),
            'decision_date'     => __('Decision date', 'grcmanager'),
            'decision_reason'   => __('Reason for the decision', 'grcmanager'),
            'subjects'          => __('Information of the people concerned', 'grcmanager'),
            'subjects_date'     => __('People informed on', 'grcmanager'),
            'subjects_reason'   => __('Reason for not informing them', 'grcmanager'),
            'customer'          => __('Information of the customer', 'grcmanager'),
            'customer_name'     => __('Customer concerned', 'grcmanager'),
            'customer_date'     => __('Customer informed on', 'grcmanager'),
            'customer_reason'   => __('Reason for not informing the customer', 'grcmanager'),
        ];
    }

    public static function getExportURL(string $format): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/datadisclosure.export.php?format=' . $format;
    }
}
