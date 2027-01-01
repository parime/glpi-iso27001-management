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

namespace GlpiPlugin\Grcmanager;

use Document_Item;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\ManagementReviewBase;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use GlpiPlugin\Grcmanager\Traits\StandardFilteredTrait;

/**
 * Management review record (ISO 27001 clause 9.3): evidence that top management periodically
 * reviews the whole ISMS, with attendees, the agenda/topics actually covered, and the decisions
 * or action items that came out of it.
 *
 * Attendees are a many-to-many link to real GLPI `User`s
 * (glpi_plugin_grcmanager_managementreviews_users), same "direct $DB access, not a real
 * CommonDBRelation" simplification already assumed for every other many-to-many link in this
 * plugin family (see TECH_DEBT.md Sprint 3/4, and Audit::getLinkedControls()/
 * syncLinkedControls() for the closest prior art: a plain link table with no extra columns).
 * Decisions/action items are kept as a single free-text field rather than hard-linked to the
 * existing CAPA/non-conformity mechanism (Nonconformity): a management review
 * decision is not always a corrective action tied to an audit finding (it might be a budget
 * approval, a policy change, a risk acceptance...), forcing every decision through the CAPA
 * workflow would misrepresent what clause 9.3 actually asks for. See TECH_DEBT.md Sprint 6.
 *
 * Issue #32 (objectifs ISMS et suivi de KPI dans le temps, clause 6.2) adds a light many-to-many
 * link to `Objective` (glpi_plugin_grcmanager_managementreviews_objectives, same
 * "direct $DB access, not a real CommonDBRelation" convention as the attendees link above):
 * ISO 27001 clause 9.3 lists "the extent to which the information security objectives have been
 * met" among the required management review inputs, and issue #32 itself calls out that a
 * management review is exactly where the ISMS's trajectory toward its objectives gets discussed.
 * Kept separate from `decisions` (free text) rather than folded into it: an objective reviewed
 * here is a structured reference to a real Objective row (clickable, filterable),
 * not prose.
 */
class ManagementReview extends ManagementReviewBase
{
    // Issue #1529 : filtré par les normes de la session (ItemStandard).
    use StandardFilteredTrait;

    public const RIGHTNAME = SectionRights::IMPROVEMENT;

    private const ATTENDEES_TABLE = 'glpi_plugin_grcmanager_managementreviews_users';

    private const OBJECTIVES_TABLE = 'glpi_plugin_grcmanager_managementreviews_objectives';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_managementreviews';
    }

    /**
     * Recette des parcours de certification : le titre tient lieu de nom ; sans cela, l'en-tête
     * de la fiche et les listes déroulantes affichaient « N/A » (même correctif que Risk).
     */
    public static function getNameField()
    {
        return 'title';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Management review', 'Management reviews', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-users-group';
    }

    /**
     * @return array<string, string>
     */
    public static function getStatuses(): array
    {
        return [
            'planned'   => __('Planned', 'grcmanager'),
            'completed' => _x('feminine', 'Completed', 'grcmanager'),
        ];
    }

    /**
     * Auto-populates `review_date` the first time a save sets `status` to "completed" without
     * providing one explicitly, same "auto-populate a real date rather than force an extra manual
     * step" lesson as Audit's own `actual_date` (see normalizeInput() there).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        // Issue #536, lot 3 : entité du nouvel élément (par défaut l'entité active), refusée hors
        // des entités de la session.
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }

        return $this->normalizeInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareInputForUpdate($input)
    {
        // Issue #536, lot 3 : changement d'entité vers une entité de la session seulement.
        $input = EntityPerimeter::guardUpdate($input);

        return $this->normalizeInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function normalizeInput(array $input): array
    {
        $status     = (string) ($input['status'] ?? ($this->fields['status'] ?? 'planned'));
        $reviewDate = $input['review_date'] ?? ($this->fields['review_date'] ?? null);

        if ($status === 'completed' && empty($reviewDate)) {
            $input['review_date'] = date('Y-m-d');
        }

        return $input;
    }

    /**
     * Issue #542 : onglet du dossier préparatoire (et des actions décidées), et documents de la
     * revue (dossiers archivés, compte rendu signé...).
     */
    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(ManagementReviewDossier::class, $tabs, $options)
            ->addStandardTab(Document_Item::class, $tabs, $options);

        return $tabs;
    }

    /**
     * Issue #542 : les actions et l'historique des dossiers partent avec la revue.
     */
    public function cleanDBonPurge()
    {
        // Issue #1529 : rattachements aux normes.
        ItemStandard::forget(static::class, (int) $this->getID());
        ManagementReviewAction::purgeForReview((int) $this->getID());
        ManagementReviewDossier::purgeForReview((int) $this->getID());
    }

    public function post_addItem()
    {
        parent::post_addItem();

        if (array_key_exists('attendees', $this->input)) {
            self::syncAttendees((int) $this->fields['id'], (array) $this->input['attendees']);
        }

        if (array_key_exists('linked_objectives', $this->input)) {
            self::syncLinkedObjectives((int) $this->fields['id'], (array) $this->input['linked_objectives']);
        }
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);

        if (array_key_exists('attendees', $this->input)) {
            self::syncAttendees((int) $this->fields['id'], (array) $this->input['attendees']);
        }

        if (array_key_exists('linked_objectives', $this->input)) {
            self::syncLinkedObjectives((int) $this->fields['id'], (array) $this->input['linked_objectives']);
        }
    }

    /**
     * @return array<int, string> user id => display name, for every attendee of this review.
     */
    public static function getAttendees(int $reviewId): array
    {
        global $DB;

        $attendees = [];

        $rows = $DB->request([
            'SELECT'     => ['links.users_id', 'u.name'],
            'FROM'       => self::ATTENDEES_TABLE . ' AS links',
            'INNER JOIN' => [
                'glpi_users AS u' => [
                    'FKEY' => ['links' => 'users_id', 'u' => 'id'],
                ],
            ],
            'WHERE'      => ['links.plugin_grcmanager_managementreviews_id' => $reviewId],
            'ORDER'      => 'u.name ASC',
        ]);

        foreach ($rows as $row) {
            $attendees[(int) $row['users_id']] = (string) $row['name'];
        }

        return $attendees;
    }

    /**
     * @return array<int, int> the linked attendee user IDs only, for pre-selecting the form's
     *                          multi-select.
     */
    public static function getAttendeeIds(int $reviewId): array
    {
        return array_keys(self::getAttendees($reviewId));
    }

    /**
     * Replaces the full set of attendees linked to this review with exactly $userIds (delete then
     * re-insert), same simplification as Audit::syncLinkedControls().
     *
     * @param array<int, int> $userIds
     */
    private static function syncAttendees(int $reviewId, array $userIds): void
    {
        global $DB;

        $DB->delete(self::ATTENDEES_TABLE, ['plugin_grcmanager_managementreviews_id' => $reviewId]);

        $userIds = array_unique(array_filter(array_map('intval', $userIds), static fn ($id) => $id > 0));

        foreach ($userIds as $userId) {
            $DB->insert(self::ATTENDEES_TABLE, [
                'plugin_grcmanager_managementreviews_id' => $reviewId,
                'users_id'                                => $userId,
                'date_creation'                           => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * @return array<int, string> objective id => title, for every objective linked (as "discussed")
     *         to this review.
     */
    public static function getLinkedObjectives(int $reviewId): array
    {
        global $DB;

        $objectives = [];

        $rows = $DB->request([
            'SELECT'     => ['objectives.id', 'objectives.title'],
            'FROM'       => self::OBJECTIVES_TABLE . ' AS links',
            'INNER JOIN' => [
                Objective::getTable() . ' AS objectives' => [
                    'FKEY' => [
                        'links'      => 'plugin_grcmanager_objectives_id',
                        'objectives' => 'id',
                    ],
                ],
            ],
            'WHERE'      => ['links.plugin_grcmanager_managementreviews_id' => $reviewId],
        ]);

        foreach ($rows as $row) {
            $objectives[(int) $row['id']] = $row['title'];
        }

        return $objectives;
    }

    /**
     * @return array<int, int> the linked objective IDs only, for pre-selecting the form's
     *                          multi-select.
     */
    public static function getLinkedObjectiveIds(int $reviewId): array
    {
        return array_keys(self::getLinkedObjectives($reviewId));
    }

    /**
     * Replaces the full set of objectives linked to this review with exactly $objectiveIds (delete
     * then re-insert), same simplification as syncAttendees() above.
     *
     * @param array<int, int> $objectiveIds
     */
    private static function syncLinkedObjectives(int $reviewId, array $objectiveIds): void
    {
        global $DB;

        // Issue #536, lot 3 : seuls les objectifs lisibles se choisissent ; les liens vers des
        // objectifs hors des entités de la session sont conservés tels quels. Issue #1505 (lot 3) :
        // de même pour les objectifs hors des normes de la revue.
        $selectable = array_keys(StandardRights::withinStandards(
            ItemStandard::of(self::class, $reviewId),
            static fn (): array => self::selectableObjectives()
        ));
        $hidden = array_diff(self::getLinkedObjectiveIds($reviewId), $selectable);
        $DB->delete(self::OBJECTIVES_TABLE, ['plugin_grcmanager_managementreviews_id' => $reviewId]);

        $objectiveIds = array_unique(array_merge(
            array_intersect(
                array_filter(array_map('intval', $objectiveIds), static fn ($id) => $id > 0),
                $selectable
            ),
            $hidden
        ));

        foreach ($objectiveIds as $objectiveId) {
            $DB->insert(self::OBJECTIVES_TABLE, [
                'plugin_grcmanager_managementreviews_id' => $reviewId,
                'plugin_grcmanager_objectives_id'        => $objectiveId,
                'date_creation'                          => date('Y-m-d H:i:s'),
            ]);
        }
    }

    /**
     * Issue #536, lot 3 : objectifs des entités de la session (tous hors session). Issue #1505
     * (lot 3) : et des normes de la session (celles de la revue, appelé dans withinStandards()).
     *
     * @return array<int, string> id => titre
     */
    private static function selectableObjectives(): array
    {
        global $DB;

        $titles = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => Objective::getTable(),
                'WHERE'  => array_merge(
                    EntityPerimeter::criteria(Objective::getTable()),
                    ItemStandard::sessionCriteria(Objective::class)
                ),
            ]) as $row
        ) {
            $titles[(int) $row['id']] = (string) $row['title'];
        }

        return $titles;
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => self::getTypeName(1),
        ];

        $tab[] = [
            'id'       => 1,
            'table'    => $this->getTable(),
            'field'    => 'title',
            'name'     => __('Title', 'grcmanager'),
            'datatype' => 'itemlink',
            'itemtype' => self::class,
        ];

        $tab[] = [
            'id'       => 2,
            'table'    => $this->getTable(),
            'field'    => 'status',
            'name'     => __('Status', 'grcmanager'),
            'datatype' => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];

        $tab[] = [
            'id'       => 3,
            'table'    => $this->getTable(),
            'field'    => 'review_date',
            'name'     => __('Review date', 'grcmanager'),
            'datatype' => 'date',
        ];

        $tab[] = [
            'id'       => 4,
            'table'    => $this->getTable(),
            'field'    => 'agenda',
            'name'     => __('Agenda', 'grcmanager'),
            'datatype' => 'text',
        ];

        $tab[] = [
            'id'       => 5,
            'table'    => $this->getTable(),
            'field'    => 'decisions',
            'name'     => __('Decisions and actions', 'grcmanager'),
            'datatype' => 'text',
        ];

        // Row link, same "a list with no way back to showForm() is not self-explanatory" lesson
        // already applied throughout this plugin family.
        $tab[] = [
            'id'       => 6,
            'table'    => $this->getTable(),
            'field'    => 'id',
            'name'     => __('ID'),
            'datatype' => 'itemlink',
            'itemtype' => self::class,
        ];

        // Issue #536, lot 3 : entité de l'élément et visibilité dans les sous-entités.
        foreach (EntityPerimeter::searchOptions(self::getTable()) as $option) {
            $tab[] = $option;
        }

        // Issue #1505 (lot 2) : normes rattachées (recherche, colonne et exports).
        array_push($tab, ...ItemStandardSearch::optionsFor(self::class));

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        switch ($field) {
            case 'status':
                return self::statusBadge($values[$field] ?? null);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Real `<select>` filter widget for `status`, same lesson as every other fixed-enum column in
     * this plugin family.
     */
    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        $options['display'] = false;
        $options['name']    = $name;
        $options['value']   = $values[$field] ?? '';

        switch ($field) {
            case 'status':
                return Dropdown::showFromArray($name, self::getStatuses(), $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    private static function statusBadge(?string $value): string
    {
        $map = [
            'planned'   => ['bg-secondary-lt', 'ti-calendar-event', __('Planned', 'grcmanager')],
            'completed' => ['bg-green-lt', 'ti-check', _x('feminine', 'Completed', 'grcmanager')],
        ];

        [$class, $icon, $label] = $map[$value] ?? ['bg-secondary-lt', 'ti-help', (string) $value];

        return Badge::html($class, $icon, $label);
    }

    public function showForm($ID, array $options = []): bool
    {
        global $DB;

        $this->initForm($ID, $options);

        // Issue #32 (clause 6.2/9.3) : objectifs ISMS effectivement abordés lors de cette revue.
        // Issue #536, lot 3 : objectifs des entités de la session.
        // Issue #1505 (lot 3) : objectifs et contexte des normes de la revue.
        $standards = $this->isNewID($ID) ? [] : ItemStandard::of(self::class, (int) $ID);
        [$objectiveTitles, $context] = StandardRights::withinStandards($standards, fn (): array => [
            self::selectableObjectives(),
            ContextItem::canView() ? ContextItem::summary($this->previousReviewDate()) : null,
        ]);

        TemplateRenderer::getInstance()->display('@grcmanager/management_review_form.html.twig', [
            'item'              => $this,
            'params'            => $options,
            'statuses'          => self::getStatuses(),
            'attendees'         => $this->isNewID($ID) ? [] : self::getAttendeeIds((int) $ID),
            'objectives'        => $objectiveTitles,
            'linked_objectives' => $this->isNewID($ID) ? [] : self::getLinkedObjectiveIds((int) $ID),
            // Issue #608 : changements du contexte depuis la revue précédente (9.3.2 b et c).
            'context'           => $context,
        ]);

        return true;
    }

    /**
     * Date de la revue de direction précédente (avant celle-ci, ou avant aujourd'hui pour une
     * nouvelle revue), null s'il n'y en a pas.
     */
    public function previousReviewDate(): ?string
    {
        global $DB;

        $before = (string) ($this->fields['review_date'] ?? '');
        if ($before === '' || str_starts_with($before, '0000')) {
            $before = date('Y-m-d');
        }
        // Recette des parcours de certification : une revue datée dans le futur n'a pas encore eu
        // lieu ; elle ne peut pas ouvrir la période du dossier (sinon une période d'un seul jour).
        $before = min($before, date('Y-m-d', strtotime('+1 day')));
        // Issue #536, lot 3 : revue précédente du même périmètre (entité de la revue).
        $where = [
            'review_date' => ['<', $before],
            'entities_id' => (int) ($this->fields['entities_id'] ?? EntityPerimeter::activeEntity()),
        ];
        if (!$this->isNewItem()) {
            $where['id'] = ['<>', (int) $this->getID()];
        }
        $row = $DB->request([
            'SELECT' => ['MAX' => 'review_date AS previous'],
            'FROM'   => self::getTable(),
            'WHERE'  => $where,
        ])->current();

        return empty($row['previous']) ? null : (string) $row['previous'];
    }
}
