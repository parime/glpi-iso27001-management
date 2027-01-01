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

use DocumentCategory;
use Dropdown;
use Entity;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Compat\Base\RetentionRuleBase;
use GlpiPlugin\Grcmanager\Config\Block\RetentionScheduleBlock;
use GlpiPlugin\Grcmanager\Install\RetentionTables;
use GlpiPlugin\Grcmanager\Services\Privacy\DataBreachRules;
use GlpiPlugin\Grcmanager\Services\Privacy\ProcessingActivityRules;
use GlpiPlugin\Grcmanager\Services\Privacy\RetentionPeriod as Period;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDisposal;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionStarterSet;
use GlpiPlugin\Grcmanager\Traits\GdprScopedTrait;
use Html;
use Session;

/**
 * Issue #1907 : ligne du référentiel des durées de conservation (RGPD, article 5.1.e) : catégorie de
 * données, texte de référence, point de départ, durée en jours, mois ou années sans plafond, sort final.
 *
 * Réglée dans la page de configuration du plugin (RetentionScheduleBlock), lue dans la rubrique « Vie
 * privée (RGPD) » (front/retentionrule.php) avec le droit du registre des traitements et l'entité de la
 * ligne. Le sort final est une indication : rien n'est
 * effacé sans un aperçu préparé et confirmé par une personne (RetentionDisposal).
 */
class RetentionRule extends RetentionRuleBase
{
    // Issue #1531 : proposé seulement quand la norme RGPD est active.
    use GdprScopedTrait;

    public const RIGHTNAME = ProcessingActivity::RIGHTNAME;

    /** Champ du formulaire d'un traitement : lignes du référentiel qui s'y appliquent. */
    public const ACTIVITY_FIELD = '_retention_rules';

    private const ACTIVITY_FK = 'plugin_grcmanager_processingactivities_id';

    private const RULE_FK = 'plugin_grcmanager_retentionrules_id';

    public static function getTable($classname = null)
    {
        return RetentionTables::RULES;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Data retention period', 'Data retention periods', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-calendar-time';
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
            'links' => ['search' => self::getSearchURL(false)],
        ];
    }

    /** Une ligne se consulte sur la page du référentiel ; elle se modifie dans la configuration. */
    public static function getFormURL($full = true)
    {
        return self::getSearchURL($full);
    }

    public static function getFormURLWithID($id = 0, $full = true)
    {
        return self::getSearchURL($full) . '?rule=' . (int) $id;
    }

    /**
     * @return array<string, string>
     */
    public static function getUnits(): array
    {
        return [
            Period::DAY   => __('days', 'grcmanager'),
            Period::MONTH => __('months', 'grcmanager'),
            Period::YEAR  => __('years', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getFinalActions(): array
    {
        return [
            'review'    => __('To be decided case by case', 'grcmanager'),
            'delete'    => __('Deletion', 'grcmanager'),
            'anonymize' => __('Anonymization', 'grcmanager'),
            'archive'   => __('Intermediate archiving', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getSources(): array
    {
        return [
            ''         => __('None: data kept outside GLPI', 'grcmanager'),
            'ticket'   => __('Closed tickets, from their closing date', 'grcmanager'),
            'user'     => __('Disabled accounts, from the last change of the account', 'grcmanager'),
            'document' => __('Documents of a heading, from the date they were added', 'grcmanager'),
        ];
    }

    /** @param array<string, mixed> $fields */
    public static function periodLabel(array $fields): string
    {
        if (($fields['duration_value'] ?? null) === null || ($fields['duration_unit'] ?? null) === null) {
            return __('Period to be set', 'grcmanager');
        }
        $value = (int) $fields['duration_value'];

        return match ((string) $fields['duration_unit']) {
            Period::DAY   => sprintf(_n('%d day', '%d days', $value, 'grcmanager'), $value),
            Period::MONTH => sprintf(_n('%d month', '%d months', $value, 'grcmanager'), $value),
            default       => sprintf(_n('%d year', '%d years', $value, 'grcmanager'), $value),
        };
    }

    // ------------------------------------------------------------------ Saisie.

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd($input);
        if ($input === false) {
            return false;
        }

        return $this->normalizeInput($input + ['name' => ''], []);
    }

    public function prepareInputForUpdate($input)
    {
        unset($input['starter_key']);

        return $this->normalizeInput(EntityPerimeter::guardUpdate($input), $this->fields);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current ligne enregistrée, vide à la création
     * @return array<string, mixed>|false
     */
    private function normalizeInput(array $input, array $current): array|false
    {
        foreach (['name', 'start_point', 'reference_url'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = trim((string) $input[$field]);
            }
        }
        if (($input['name'] ?? $current['name'] ?? '') === '') {
            return self::refuse(__('Give the category of data.', 'grcmanager'));
        }
        if (mb_strlen($input['name'] ?? '') > 255 || mb_strlen($input['start_point'] ?? '') > 255) {
            return self::refuse(__('The category and the starting point are limited to 255 characters.', 'grcmanager'));
        }
        $url = $input['reference_url'] ?? '';
        if (mb_strlen($url) > 255 || !Period::isValidUrl($url)) {
            return self::refuse(__(
                'The link to the reference text must be a full address (https://...) of 255 characters at most.',
                'grcmanager'
            ));
        }
        if (array_key_exists('duration_value', $input)) {
            $value = Period::normalizeValue($input['duration_value']);
            if ($value === false) {
                return self::refuse(__(
                    'The period is a whole number of days, months or years, at least 1. '
                    . 'Leave it empty if it is not set.',
                    'grcmanager'
                ));
            }
            $input['duration_value'] = $value;
        }
        $catalogs = [
            'duration_unit' => [Period::UNITS, Period::YEAR],
            'final_action'  => [Period::ACTIONS, 'review'],
            'source'        => [array_keys(Period::SOURCES), ''],
        ];
        foreach ($catalogs as $field => [$catalog, $default]) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Period::oneOf($input[$field], $catalog, $default);
            }
        }
        $merged = $input + $current;
        $category = (int) ($merged['documentcategories_id'] ?? 0);
        if (($merged['source'] ?? '') !== 'document') {
            $input['documentcategories_id'] = 0;
        } elseif ($category <= 0 || !(new DocumentCategory())->getFromDB($category)) {
            return self::refuse(__('Choose the document heading to follow.', 'grcmanager'));
        }
        if (array_key_exists('last_review_date', $input)) {
            $input['last_review_date'] = DataBreachRules::normalizeDate($input['last_review_date']);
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
        AuditLog::record('create', self::class, (int) $this->getID());
    }

    public function post_updateItem($history = true)
    {
        parent::post_updateItem($history);
        if ($this->updates !== []) {
            AuditLog::record('update', self::class, (int) $this->getID(), 0, 'success', [
                'fields' => array_values($this->updates),
                // Une durée raccourcie ou allongée se justifie : l'ancienne valeur reste au journal.
                'before' => array_intersect_key(
                    $this->oldvalues,
                    ['duration_value' => 1, 'duration_unit' => 1, 'final_action' => 1]
                ),
            ]);
        }
    }

    public function post_purgeItem()
    {
        global $DB;

        parent::post_purgeItem();
        $DB->delete(RetentionTables::ACTIVITIES, [self::RULE_FK => (int) $this->getID()]);
        AuditLog::record('purge', self::class, (int) $this->getID(), entitiesId: (int) $this->fields['entities_id']);
    }

    /**
     * Ajoute à l'entité active les lignes du jeu de départ qui n'y sont pas. Aucune ligne existante n'est
     * modifiée. L'appelant a vérifié le droit de créer.
     *
     * @return int nombre de lignes ajoutées
     */
    public static function loadStarterSet(): int
    {
        $entity = Session::getActiveEntity();
        $added = 0;
        foreach (RetentionStarterSet::lines() as $key => $line) {
            if (
                countElementsInTable(self::getTable(), ['entities_id' => $entity, 'starter_key' => $key]) === 0
                && (new self())->add(
                    $line + ['starter_key' => $key, 'entities_id' => $entity, 'is_recursive' => 1]
                )
            ) {
                $added++;
            }
        }

        return $added;
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Lignes que la personne peut lire : entités de la session, et lignes des entités parentes qui
     * s'appliquent à leurs sous-entités.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function readable(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $table = self::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => getEntitiesRestrictCriteria($table, '', '', true),
                'ORDER' => ['name', 'id'],
            ]) as $row
        ) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    /**
     * Lignes lisibles, prêtes à afficher.
     *
     * @return list<array<string, mixed>>
     */
    public static function viewRows(): array
    {
        $rules = self::readable();
        $counts = self::activityCounts();
        $entities = EntityPerimeter::isMultiEntity();
        $canUpdate = (bool) self::canUpdate();
        $rows = [];
        foreach ($rules as $id => $rule) {
            $rows[] = [
                'id'         => $id,
                'name'       => (string) $rule['name'],
                'entity'     => $entities
                    ? (string) Dropdown::getDropdownName(Entity::getTable(), (int) $rule['entities_id']) : '',
                'reference'  => (string) $rule['reference'],
                'url'        => (string) $rule['reference_url'],
                'start'      => (string) $rule['start_point'],
                'period'     => self::periodLabel($rule),
                'is_set'     => $rule['duration_value'] !== null,
                'action'     => self::getFinalActions()[(string) $rule['final_action']] ?? '',
                'reviewed'   => $rule['last_review_date'] === null
                    ? '' : (string) Html::convDate((string) $rule['last_review_date']),
                'activities' => $counts[$id] ?? 0,
                'source'     => (string) $rule['source'],
                'due_url'    => self::getFormURLWithID($id),
                'can_edit'   => $canUpdate && Session::haveAccessToEntity((int) $rule['entities_id']),
                'edit_url'   => RetentionScheduleBlock::url($id),
            ];
        }

        return $rows;
    }

    // ------------------------------------------------------------------ Traitements reliés.

    /**
     * Nombre de traitements lisibles (hors corbeille) par ligne.
     *
     * @return array<int, int>
     */
    private static function activityCounts(): array
    {
        global $DB;

        $activities = ProcessingActivity::getTable();
        $links = RetentionTables::ACTIVITIES;
        $counts = [];
        foreach (
            $DB->request([
                'SELECT'     => ["$links." . self::RULE_FK, 'COUNT' => "$links.id AS cpt"],
                'FROM'       => $links,
                'INNER JOIN' => [$activities => ['ON' => [$links => self::ACTIVITY_FK, $activities => 'id']]],
                'WHERE'      => ["$activities.is_deleted" => 0]
                    + getEntitiesRestrictCriteria($activities, '', '', true),
                'GROUPBY'    => "$links." . self::RULE_FK,
            ]) as $row
        ) {
            $counts[(int) $row[self::RULE_FK]] = (int) $row['cpt'];
        }

        return $counts;
    }

    /**
     * Lignes reliées à un traitement, lisibles ou non.
     *
     * @return list<int>
     */
    private static function linkedIds(int $activityId): array
    {
        global $DB;

        $ids = [];
        if ($activityId > 0) {
            foreach (
                $DB->request([
                    'SELECT' => [self::RULE_FK],
                    'FROM'   => RetentionTables::ACTIVITIES,
                    'WHERE'  => [self::ACTIVITY_FK => $activityId],
                ]) as $row
            ) {
                $ids[] = (int) $row[self::RULE_FK];
            }
        }

        return $ids;
    }

    /**
     * Choix proposés sur la fiche d'un traitement, choix enregistrés, et nombre de lignes reliées que la
     * personne ne peut pas lire (jamais nommées).
     *
     * @return array{field: string, choices: array<int, string>, values: list<int>, hidden: int}
     */
    public static function activityForm(int $activityId): array
    {
        $choices = array_map(
            static fn (array $rule): string => $rule['name'] . ' (' . self::periodLabel($rule) . ')',
            self::readable()
        );
        $linked = self::linkedIds($activityId);
        $values = array_values(array_intersect($linked, array_keys($choices)));

        return [
            'field'   => self::ACTIVITY_FIELD,
            'choices' => $choices,
            'values'  => $values,
            'hidden'  => count($linked) - count($values),
        ];
    }

    /**
     * Remplace les lignes reliées à un traitement par celles choisies. Les liens vers des lignes que la
     * personne ne peut pas lire restent en place, et une ligne qu'elle ne peut pas lire n'est pas ajoutée.
     */
    public static function syncActivity(int $activityId, mixed $submitted): void
    {
        global $DB;

        $readable = array_keys(self::readable());
        $wanted = array_values(array_intersect(
            $readable,
            array_map('intval', is_array($submitted) ? $submitted : [])
        ));
        $current = array_values(array_intersect($readable, self::linkedIds($activityId)));
        $added = array_diff($wanted, $current);
        $removed = array_diff($current, $wanted);
        foreach ($added as $id) {
            $DB->insert(RetentionTables::ACTIVITIES, [self::RULE_FK => $id, self::ACTIVITY_FK => $activityId]);
        }
        if ($removed !== []) {
            $DB->delete(RetentionTables::ACTIVITIES, [
                self::ACTIVITY_FK => $activityId,
                self::RULE_FK     => array_values($removed),
            ]);
        }
        if ($added !== [] || $removed !== []) {
            AuditLog::record('update', ProcessingActivity::class, $activityId, 0, 'success', [
                'fields'  => ['retention_rules'],
                'added'   => array_values($added),
                'removed' => array_values($removed),
            ]);
        }
    }

    /** Traitement supprimé définitivement : ses liens disparaissent, le référentiel reste. */
    public static function forgetActivity(int $activityId): void
    {
        global $DB;

        $DB->delete(RetentionTables::ACTIVITIES, [self::ACTIVITY_FK => $activityId]);
    }

    /**
     * Issue 2042 : durées de conservation de plusieurs traitements, lues ensemble : lignes reliées que
     * la personne peut lire (retentionText()) et présence d'une durée fixée (hasPeriodFor()).
     *
     * @param list<int> $activityIds
     * @return array<int, array{rules: array<int, array<string, mixed>>, has_period: bool}>
     */
    public static function registerData(array $activityIds): array
    {
        $links = LinkedItems::rowsBy(RetentionTables::ACTIVITIES, self::ACTIVITY_FK, $activityIds);
        $readable = $links === [] ? [] : self::readable();
        $fixed = LinkedItems::rowsBy(
            self::getTable(),
            'id',
            array_column(array_merge(...$links), self::RULE_FK),
            ['NOT' => ['duration_value' => null]]
        );
        $data = [];
        foreach ($activityIds as $activityId) {
            $linked = array_flip(array_map('intval', array_column($links[$activityId] ?? [], self::RULE_FK)));
            $data[$activityId] = [
                'rules'      => array_intersect_key($readable, $linked),
                'has_period' => array_intersect_key($fixed, $linked) !== [],
            ];
        }

        return $data;
    }

    /** Une ligne reliée au traitement a-t-elle une durée fixée ? (contrôle « Durée de conservation absente ») */
    public static function hasPeriodFor(int $activityId): bool
    {
        $linked = self::linkedIds($activityId);

        return $linked !== []
            && countElementsInTable(self::getTable(), [
                'id' => $linked, 'NOT' => ['duration_value' => null],
            ]) > 0;
    }

    /**
     * Texte de conservation d'un traitement pour les exports du registre : le texte libre, inchangé, puis
     * les lignes du référentiel que la personne peut lire.
     *
     * @param array<int, array<string, mixed>>|null $rules lignes déjà lues (registerData())
     */
    public static function retentionText(string $freeText, int $activityId, ?array $rules = null): string
    {
        $lines = trim($freeText) === '' ? [] : [$freeText];
        foreach ($rules ?? self::registerData([$activityId])[$activityId]['rules'] as $rule) {
            $lines[] = $rule['name'] . ' : ' . self::periodLabel($rule)
                . ((string) $rule['start_point'] !== '' ? ' (' . $rule['start_point'] . ')' : '');
        }

        return implode("\n", $lines);
    }

    /**
     * Preuve de la mesure A.5.34 : durées fixées et revues depuis moins d'un an, part des traitements
     * reliés. Aucun parcours des tickets, comptes ou documents ici.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if ($code !== 'A.5.34' || !self::canView()) {
            return null;
        }
        $rules = self::readable();
        $today = date('Y-m-d');
        $activities = ProcessingActivity::getTable();
        $current = ['is_deleted' => 0, 'NOT' => ['status' => 'archived']];

        return [
            'total'      => count($rules),
            'set'        => count(array_filter(
                $rules,
                static fn (array $rule): bool => $rule['duration_value'] !== null
            )),
            'reviewed'   => count(array_filter(
                $rules,
                static fn (array $rule): bool
                    => !ProcessingActivityRules::isReviewOverdue($rule['last_review_date'], $today)
            )),
            'activities' => EntityPerimeter::count($activities, $current),
            'linked'     => EntityPerimeter::count($activities, $current + [
                "$activities.id" => new QuerySubQuery([
                    'SELECT' => self::ACTIVITY_FK,
                    'FROM'   => RetentionTables::ACTIVITIES,
                ]),
            ]),
            'url'        => self::getSearchURL(),
        ] + RetentionDisposal::evidence();
    }
}
