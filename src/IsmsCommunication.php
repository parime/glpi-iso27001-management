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
use CronTask;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\IsmsCommunicationBase;
use GlpiPlugin\Grcmanager\Install\IsmsCommunicationTables;
use GlpiPlugin\Grcmanager\Services\Context\ContextItemRules;
use GlpiPlugin\Grcmanager\Services\Evidence\EvidenceRecurrenceRules as Recurrence;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationConfig as Settings;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsCommunicationRules as Rules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use Group;
use Html;
use Log;
use Session;
use Supplier;

/**
 * Issue #1866 : plan de communication du système de management (exigence 7.4) : sur quoi, à qui, par
 * quel canal, par qui et à quel rythme on communique.
 *
 * - Chaque échéance d'une communication active donne une occurrence à réaliser
 *   (IsmsCommunicationOccurrence), rappelée à l'émetteur dans « Mon espace GRC », donc aussi dans le
 *   récapitulatif personnel. Le rythme est celui des preuves récurrentes (issue #886).
 * - Le plugin n'envoie rien au public : l'émetteur communique lui-même, puis l'enregistre.
 * - Public : groupes, parties intéressées du contexte (dont les contacts officiels), fournisseurs, et
 *   un texte libre. Seuls les éléments que la personne peut lire sont proposés, ajoutés ou retirés.
 *
 * Droit de la rubrique « Organisation du SMSI », entités de la session.
 */
class IsmsCommunication extends IsmsCommunicationBase
{
    public const RIGHTNAME = SectionRights::ORGANISATION;

    /** Exigence couverte (catalogue des clauses, preuve sur la fiche de l'exigence). */
    public const CLAUSE = '7.4';

    public const CRON_NAME = 'ismscommunications';

    /** Marqueur du formulaire : une liste vide n'envoie rien, seul lui remplace le public. */
    public const AUDIENCE_MARKER = '_audience_defined';

    /** Champ du formulaire => type du public. */
    public const AUDIENCE_FIELDS = [
        '_audience_groups'    => Group::class,
        '_audience_parties'   => ContextItem::class,
        '_audience_suppliers' => Supplier::class,
    ];

    public const SEARCH_ACTIVE = 8;

    private const SCHEDULE_FIELDS = ['period_unit', 'period_count', 'date_first'];

    public static function getTable($classname = null)
    {
        return IsmsCommunicationTables::COMMUNICATIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Planned communication', 'Communication plan', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-speakerphone';
    }

    /** Onglet replié de la rubrique : plan de communication et contacts officiels. */
    public static function tabGroup(): string
    {
        return __('Communication and contacts', 'grcmanager');
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function directionLabels(): array
    {
        return [
            Rules::DIRECTION_INTERNAL => __('Internal', 'grcmanager'),
            Rules::DIRECTION_EXTERNAL => __('External', 'grcmanager'),
            Rules::DIRECTION_BOTH     => __('Internal and external', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function channelLabels(): array
    {
        return [
            'meeting'            => __('Meeting or committee', 'grcmanager'),
            'email'              => __('Email or newsletter', 'grcmanager'),
            'report'             => __('Written report', 'grcmanager'),
            'intranet'           => __('Intranet or display', 'grcmanager'),
            'training'           => __('Training or awareness session', 'grcmanager'),
            'letter'             => __('Official letter', 'grcmanager'),
            'portal'             => __('Website or online portal', 'grcmanager'),
            Rules::CHANNEL_OTHER => __('Other', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function unitLabels(): array
    {
        return [Recurrence::UNIT_NONE => __('Once, or when needed', 'grcmanager')]
            + EvidenceRecurrence::unitOptions();
    }

    /** Rythme en clair : « Tous les mois », « Intervalle de 3 mois », « Une fois, ou au besoin ». */
    public static function rhythmLabel(string $unit, int $count): string
    {
        $unit = Rules::unit($unit);
        if ($unit === Recurrence::UNIT_NONE) {
            return self::unitLabels()[$unit];
        }
        $count = Recurrence::normalizeCount($count);
        if ($count === 1 && $unit === Recurrence::UNIT_MONTH) {
            return __('Monthly', 'grcmanager');
        }
        if ($count === 1 && $unit === Recurrence::UNIT_YEAR) {
            return __('Yearly', 'grcmanager');
        }

        return sprintf(
            __('Every %1$d %2$s', 'grcmanager'),
            $count,
            self::unitLabels()[$unit]
        );
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            Rules::ERROR_NAME          => __('Say what the communication is about.', 'grcmanager'),
            Rules::ERROR_SENDER        => __(
                'Choose the person who communicates before activating this communication.',
                'grcmanager'
            ),
            Rules::ERROR_FIRST_DATE    => __(
                'Give the first due date before activating a recurring communication.',
                'grcmanager'
            ),
            Rules::ERROR_DATE          => __(
                'Give the date on which the communication really took place.',
                'grcmanager'
            ),
            Rules::ERROR_FUTURE        => __('The communication cannot have taken place in the future.', 'grcmanager'),
            Rules::ERROR_ATTACHMENT    => __(
                'Attach a file that shows the communication took place: minutes, email, presentation...',
                'grcmanager'
            ),
            Rules::ERROR_JUSTIFICATION => __('Say why this communication will not take place.', 'grcmanager'),
            default                    => __('The communication could not be recorded.', 'grcmanager'),
        };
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
        $input['generate_from'] = date('Y-m-d');
        $input += ['name' => '', 'is_active' => 0];

        return $this->checkInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate($input);
        unset($input['generate_from']);
        $input = $this->checkInput($input);
        if ($input !== false && $this->scheduleChanges($input)) {
            // Rythme modifié ou plan réactivé : aucune échéance n'est inventée pour le passé.
            $input['generate_from'] = date('Y-m-d');
        }

        return $input;
    }

    /** @param array<string, mixed> $input champs normalisés */
    private function scheduleChanges(array $input): bool
    {
        foreach (self::SCHEDULE_FIELDS as $field) {
            if (
                array_key_exists($field, $input)
                && (string) $input[$field] !== (string) ($this->fields[$field] ?? '')
            ) {
                return true;
            }
        }

        return !empty($input['is_active']) && empty($this->fields['is_active']);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input): array|false
    {
        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
            if ($input['name'] === '') {
                return self::refuse(Rules::ERROR_NAME);
            }
        }
        $normalizers = [
            'direction'    => Rules::direction(...),
            'channel'      => Rules::channel(...),
            'period_unit'  => Rules::unit(...),
            'period_count' => static fn (mixed $v): int => Recurrence::normalizeCount((int) $v),
            'date_first'   => Rules::date(...),
            'users_id'     => static fn (mixed $v): int => max(0, (int) $v),
            'is_active'    => static fn (mixed $v): int => empty($v) ? 0 : 1,
        ];
        foreach ($normalizers as $field => $normalize) {
            if (array_key_exists($field, $input)) {
                $input[$field] = $normalize($input[$field]);
            }
        }
        $merged = $input + $this->fields;
        $sender = (int) ($merged['users_id'] ?? 0);
        $entity = (int) ($merged['entities_id'] ?? 0);
        $senderChanged = $sender !== (int) ($this->fields['users_id'] ?? 0)
            || $entity !== (int) ($this->fields['entities_id'] ?? $entity);
        if (
            $sender > 0 && $senderChanged
            && !EntityPerimeter::userReachesEntity($sender, $entity, (bool) ($merged['is_recursive'] ?? false))
        ) {
            Session::addMessageAfterRedirect(
                htmlescape(__('This person has no profile in the entity of the communication.', 'grcmanager')),
                false,
                ERROR
            );

            return false;
        }
        if (!empty($merged['is_active'])) {
            foreach (Rules::missing($merged) as $error) {
                return self::refuse($error);
            }
        }

        return $input;
    }

    private static function refuse(string $error): false
    {
        Session::addMessageAfterRedirect(htmlescape(self::errorMessage($error)), false, ERROR);

        return false;
    }

    public function post_addItem()
    {
        parent::post_addItem();
        $this->syncAudience();
        $this->createOccurrences(date('Y-m-d'));
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        $this->syncAudience();
        $updates = $this->updates;
        if (array_intersect(['entities_id', 'is_recursive'], $updates) !== []) {
            IsmsCommunicationOccurrence::moveWith($this);
        }
        if (array_intersect(array_merge(self::SCHEDULE_FIELDS, ['is_active']), $updates) !== []) {
            // Les échéances à venir de l'ancien rythme laissent la place aux nouvelles ; retards et
            // occurrences closes restent. Une communication unique n'a que son échéance : même passée,
            // elle suit la nouvelle date.
            $before = (string) ($this->oldvalues['period_unit'] ?? $this->fields['period_unit']);
            IsmsCommunicationOccurrence::dropPlanned(
                (int) $this->getID(),
                $before === Recurrence::UNIT_NONE ? null : date('Y-m-d')
            );
        }
        $this->createOccurrences(date('Y-m-d'));
    }

    public function cleanDBonPurge()
    {
        global $DB;

        $DB->delete(IsmsCommunicationTables::AUDIENCES, [
            IsmsCommunicationOccurrence::FK => (int) $this->getID(),
        ]);
        IsmsCommunicationOccurrence::purgeForCommunication((int) $this->getID());
    }

    // ------------------------------------------------------------------
    // Public
    // ------------------------------------------------------------------

    /**
     * Identifiants du public, pour un type.
     *
     * @return list<int>
     */
    public static function audienceIds(int $id, string $itemtype): array
    {
        global $DB;

        if ($id <= 0) {
            return [];
        }
        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['items_id'],
                'FROM'   => IsmsCommunicationTables::AUDIENCES,
                'WHERE'  => [IsmsCommunicationOccurrence::FK => $id, 'itemtype' => $itemtype],
                'ORDER'  => 'id',
            ]) as $row
        ) {
            $ids[] = (int) $row['items_id'];
        }

        return $ids;
    }

    /** Élément que la personne peut mettre au public ou en retirer. */
    private static function isAudience(string $itemtype, int $id): bool
    {
        if (FormPreset::readableId($itemtype, $id) === 0) {
            return false;
        }
        if ($itemtype !== ContextItem::class) {
            return true;
        }
        $party = new ContextItem();

        return $party->getFromDB($id) && $party->fields['kind'] === ContextItemRules::KIND_PARTY;
    }

    private function syncAudience(): void
    {
        global $DB;

        if (!isset($this->input[self::AUDIENCE_MARKER])) {
            return;
        }
        $id = (int) $this->getID();
        foreach (self::AUDIENCE_FIELDS as $field => $itemtype) {
            $received = array_filter((array) ($this->input[$field] ?? []), 'is_numeric');
            $wanted = array_unique(array_map('intval', $received));
            $existing = self::audienceIds($id, $itemtype);
            $row = [IsmsCommunicationOccurrence::FK => $id, 'itemtype' => $itemtype];
            foreach (array_diff($existing, $wanted) as $itemsId) {
                if (self::isAudience($itemtype, $itemsId)) {
                    $DB->delete(IsmsCommunicationTables::AUDIENCES, $row + ['items_id' => $itemsId]);
                }
            }
            foreach (array_diff($wanted, $existing) as $itemsId) {
                if (self::isAudience($itemtype, $itemsId)) {
                    $DB->insert(IsmsCommunicationTables::AUDIENCES, $row + ['items_id' => $itemsId]);
                }
            }
        }
    }

    /**
     * Public d'une communication : éléments nommés, et nombre de ceux que la personne ne peut pas lire.
     * $forSender : l'émetteur doit savoir à qui il s'adresse, même sans droit de lire chaque fiche.
     *
     * @return array{items: list<array{name: string, type: string, icon: string, url: string}>, hidden: int}
     */
    public static function audience(int $id, bool $forSender = false): array
    {
        $result = ['items' => [], 'hidden' => 0];
        foreach (self::AUDIENCE_FIELDS as $itemtype) {
            foreach (self::audienceIds($id, $itemtype) as $itemsId) {
                $item = getItemForItemtype($itemtype);
                if (!$item instanceof CommonDBTM || !$item->getFromDB($itemsId)) {
                    continue;
                }
                $readable = FormPreset::readableId($itemtype, $itemsId) > 0;
                if (!$readable && !$forSender) {
                    $result['hidden']++;
                    continue;
                }
                $official = !empty($item->fields['is_official_contact']);
                $result['items'][] = [
                    'name' => (string) $item->fields[$itemtype === Group::class ? 'completename' : 'name'],
                    'type' => $official ? OfficialContact::getTypeName(1) : match ($itemtype) {
                        ContextItem::class => ContextItem::getKinds()[ContextItemRules::KIND_PARTY],
                        default            => (string) $itemtype::getTypeName(1),
                    },
                    'icon' => $official ? OfficialContact::getIcon() : match ($itemtype) {
                        Group::class    => 'ti ti-users-group',
                        Supplier::class => 'ti ti-truck',
                        default         => 'ti ti-building-community',
                    },
                    'url'  => $readable ? $itemtype::getFormURLWithID($itemsId) : '',
                ];
            }
        }

        return $result;
    }

    /**
     * Parties intéressées et contacts officiels que la personne peut lire (entités et normes de la
     * session).
     *
     * @return array<int, string>
     */
    public static function partyChoices(): array
    {
        global $DB;

        if (!ContextItem::canView()) {
            return [];
        }
        $table = ContextItem::getTable();
        $choices = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'is_official_contact'],
                'FROM'   => $table,
                'WHERE'  => array_merge(
                    ['is_deleted' => 0, 'kind' => ContextItemRules::KIND_PARTY],
                    EntityPerimeter::criteria($table),
                    ItemStandard::sessionCriteria(ContextItem::class, $table)
                ),
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $choices[(int) $row['id']] = empty($row['is_official_contact'])
                ? (string) $row['name']
                : sprintf('%s (%s)', (string) $row['name'], OfficialContact::getTypeName(1));
        }

        return $choices;
    }

    // ------------------------------------------------------------------
    // Occurrences
    // ------------------------------------------------------------------

    /**
     * Crée les occurrences manquantes de cette communication ; rejouable sans doublon. Aucun courriel.
     *
     * @param array<string, string>|null $statuses échéances déjà créées (date => état), si elles sont déjà lues
     */
    public function createOccurrences(string $today, ?array $statuses = null, ?int $leadDays = null): int
    {
        if (empty($this->fields['is_active'])) {
            return 0;
        }
        $id = (int) $this->getID();
        $created = 0;
        foreach (
            Rules::datesToCreate(
                $this->fields,
                $statuses ?? IsmsCommunicationOccurrence::statusByDate($id),
                $today,
                $leadDays ?? Settings::leadDays(),
                EvidenceRecurrence::holidays()
            ) as $date
        ) {
            if (IsmsCommunicationOccurrence::createFor($this, $date, false) > 0) {
                $created++;
            }
        }
        if ($created > 0) {
            MySpace::forgetCount();
        }

        return $created;
    }

    /** Occurrences de toutes les communications actives, toutes entités (tâche automatique). */
    public static function createAllOccurrences(string $today): int
    {
        global $DB;

        $created = 0;
        $where = ['is_active' => 1];
        // Issue #2042 : communications et échéances déjà créées lues ensemble.
        $rows = iterator_to_array($DB->request(['FROM' => self::getTable(), 'WHERE' => $where]), false);
        $statuses = IsmsCommunicationOccurrence::statusesByDate(array_column($rows, 'id'));
        $leadDays = Settings::leadDays();
        foreach ($rows as $row) {
            $created += LinkedItems::fromRow(self::class, $row)
                ->createOccurrences($today, $statuses[(int) $row['id']] ?? [], $leadDays);
        }

        return $created;
    }

    /** @param string $name */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Creates the communications to make from the communication plan', 'grcmanager')]
            : [];
    }

    public static function cronIsmscommunications(CronTask $task): int
    {
        $created = self::createAllOccurrences(date('Y-m-d'));
        $task->addVolume($created);

        return $created > 0 ? 1 : 0;
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(IsmsCommunicationOccurrence::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        $isNew = $this->isNewItem();
        $id = $isNew ? 0 : (int) $this->getID();
        $values = [];
        foreach (self::AUDIENCE_FIELDS as $field => $itemtype) {
            $values[$field] = array_values(array_filter(
                self::audienceIds($id, $itemtype),
                static fn (int $itemsId): bool => FormPreset::readableId($itemtype, $itemsId) > 0
            ));
        }
        $next = $isNew || empty($this->fields['is_active']) ? null : Rules::nextDate(
            $this->fields,
            IsmsCommunicationOccurrence::statusByDate($id),
            date('Y-m-d'),
            EvidenceRecurrence::holidays()
        );

        TemplateRenderer::getInstance()->display('@grcmanager/isms_communication_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'is_new'          => $isNew,
            'directions'      => self::directionLabels(),
            'channels'        => self::channelLabels(),
            'units'           => self::unitLabels(),
            'max_count'       => Recurrence::MAX_COUNT,
            'audience_marker' => self::AUDIENCE_MARKER,
            'audience_values' => $values,
            'audience_hidden' => self::audience($id)['hidden'],
            'parties'         => self::partyChoices(),
            'can_groups'      => (bool) Group::canView(),
            'can_parties'     => ContextItem::canView(),
            'can_suppliers'   => (bool) Supplier::canView(),
            'missing'         => $isNew ? [] : array_map(self::errorMessage(...), Rules::missing($this->fields)),
            'next_date'       => $next,
            'lead_days'       => Settings::leadDays(),
            'occurrences_url' => $isNew
                ? '' : TabLink::forItem(self::class, $id, IsmsCommunicationOccurrence::class),
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Recherche et liste
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();
        $specific = ['datatype' => 'specific', 'searchtype' => ['equals', 'notequals']];
        $tab = [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            [
                'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Topic', 'grcmanager'),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            [
                'id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
                'massiveaction' => false,
            ],
            [
                'id' => 3, 'table' => $table, 'field' => 'direction',
                'name' => __('Internal or external', 'grcmanager'),
            ] + $specific,
            [
                'id' => 4, 'table' => $table, 'field' => 'channel', 'name' => __('Channel', 'grcmanager'),
            ] + $specific,
            [
                'id' => 5, 'table' => 'glpi_users', 'field' => 'name', 'linkfield' => 'users_id',
                'name' => __('Person who communicates', 'grcmanager'), 'datatype' => 'dropdown', 'right' => 'all',
            ],
            [
                'id' => 6, 'table' => $table, 'field' => 'period_unit', 'name' => __('Rhythm', 'grcmanager'),
                'additionalfields' => ['period_count'], 'massiveaction' => false,
            ] + $specific,
            [
                'id' => 7, 'table' => $table, 'field' => 'date_first', 'name' => __('First due date', 'grcmanager'),
                'datatype' => 'date', 'massiveaction' => false,
            ],
            [
                'id' => self::SEARCH_ACTIVE, 'table' => $table, 'field' => 'is_active', 'name' => __('Active'),
                'datatype' => 'bool',
            ],
            [
                'id' => 9, 'table' => $table, 'field' => 'audience', 'name' => __('Audience', 'grcmanager'),
                'datatype' => 'text', 'massiveaction' => false,
            ],
            [
                'id' => 10, 'table' => $table, 'field' => 'content',
                'name' => __('What is communicated', 'grcmanager'), 'datatype' => 'text', 'massiveaction' => false,
            ],
            // Calculé par la base, comme les échéances des tests des mesures (Control).
            [
                'id' => 11, 'table' => $table, 'field' => 'id',
                'name' => __('Next communication to make', 'grcmanager'), 'datatype' => 'date',
                'massiveaction' => false,
                'computation' => '(SELECT MIN(`o`.`date_due`)'
                    . ' FROM `' . IsmsCommunicationTables::OCCURRENCES . '` AS `o`'
                    . ' WHERE `o`.`' . IsmsCommunicationOccurrence::FK . '` = TABLE.`id`'
                    . " AND `o`.`status` = '" . Rules::STATUS_OPEN . "')",
            ],
        ];
        foreach (EntityPerimeter::searchOptions($table) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    /** @return array<string, array<string, string>> */
    private static function enumLabels(): array
    {
        return [
            'direction'   => self::directionLabels(),
            'channel'     => self::channelLabels(),
            'period_unit' => self::unitLabels(),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $values = is_array($values) ? $values : [$field => $values];
        $value = (string) ($values[$field] ?? '');
        if ($field === 'direction') {
            $value = Rules::direction($value);

            return Badge::html(
                $value === Rules::DIRECTION_INTERNAL ? 'bg-azure-lt' : 'bg-purple-lt',
                $value === Rules::DIRECTION_INTERNAL ? 'ti-building' : 'ti-world',
                self::directionLabels()[$value]
            );
        }
        if ($field === 'period_unit') {
            return htmlescape(self::rhythmLabel($value, (int) ($values['period_count'] ?? 1)));
        }
        if ($field === 'channel') {
            return htmlescape(self::channelLabels()[Rules::channel($value)]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (isset(self::enumLabels()[$field])) {
            $options['display'] = false;
            $options['value'] = is_array($values) ? ($values[$field] ?? '') : $values;

            return Dropdown::showFromArray($name, self::enumLabels()[$field], $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /** Encadré de la liste : synthèse, communications à compléter, occurrences à réaliser. */
    public static function showOverview(): void
    {
        $today = date('Y-m-d');
        TemplateRenderer::getInstance()->display('@grcmanager/isms_communication_overview.html.twig', [
            'summary'     => self::summary($today),
            'todo'        => IsmsCommunicationOccurrence::todoRows($today, 10),
            'multi'       => EntityPerimeter::isMultiEntity(),
            'add_url'     => self::canCreate() ? self::getFormURL() : '',
            'draft_url'   => self::getSearchURL() . '?' . http_build_query([
                'criteria' => [['field' => self::SEARCH_ACTIVE, 'searchtype' => 'equals', 'value' => 0]],
                'reset'    => 'reset',
            ]),
        ]);
    }

    // ------------------------------------------------------------------
    // Synthèse : preuve de 7.4 et tableau de bord
    // ------------------------------------------------------------------

    /**
     * Plan et occurrences des entités de la session, sur les douze derniers mois.
     *
     * @return array<string, mixed>
     */
    public static function summary(string $today): array
    {
        return Rules::summarize(
            IsmsCommunicationOccurrence::visibleRows(),
            Rules::evidenceStart($today),
            $today
        ) + [
            'active'   => self::canView() ? EntityPerimeter::count(self::getTable(), ['is_active' => 1]) : 0,
            'inactive' => self::canView() ? EntityPerimeter::count(self::getTable(), ['is_active' => 0]) : 0,
        ];
    }

    /**
     * Cadre de preuve de l'exigence 7.4, null pour une autre exigence ou sans le droit de lire le plan.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== self::CLAUSE || !self::canView()) {
            return null;
        }
        $today = date('Y-m-d');

        return self::summary($today) + ['date' => Html::convDate($today), 'url' => self::getSearchURL()];
    }

    /**
     * Carte « Communications du SMSI en retard ». Vide sans le droit.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function overdueCard(array $params = []): array
    {
        $allowed = self::canView();
        $summary = self::summary(date('Y-m-d'));

        return [
            'number' => $allowed ? $summary['overdue'] : 0,
            'url'    => $allowed ? self::getSearchURL() : '',
            'label'  => $params['label'] ?? __('Planned communications overdue', 'grcmanager'),
            'icon'   => self::getIcon(),
            'alt'    => $summary['on_time_rate'] === null
                ? '' : sprintf(__('Made on time over 12 months: %d%%', 'grcmanager'), $summary['on_time_rate']),
        ];
    }
}
