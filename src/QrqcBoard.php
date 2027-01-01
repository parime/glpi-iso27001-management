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

use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\QrqcBoardBase;
use GlpiPlugin\Grcmanager\Install\QrqcTables;
use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules as Rules;
use GlpiPlugin\Grcmanager\Traits\DocumentLogTabsTrait;
use GlpiPlugin\Grcmanager\Traits\Iso45001ScopedTrait;
use Group;
use Location;
use Session;

/**
 * Issue #1832 : tableau QRQC d'équipe, page de la rubrique « Santé et sécurité au travail
 * (ISO 45001) ».
 *
 * La fiche porte les réglages d'un tableau : équipe (groupe de GLPI), lieu et unité de travail qui
 * relient le tableau au registre des accidents, incidents et presque-accidents (WorkIncident), et
 * l'indicateur de performance suivi (nom, unité, cible, sens attendu, objectif mesuré lié). Le tableau
 * lui-même (sécurité, objectifs, performance, actions de la semaine) est affiché par QrqcBoardView ;
 * il réutilise le registre des accidents et les non-conformités au lieu de les recopier.
 *
 * Droits : celui de la rubrique (SectionRights::HSE), l'accès à ISO 45001 et la norme active
 * (Iso45001ScopedTrait), les entités de la session.
 */
class QrqcBoard extends QrqcBoardBase
{
    use DocumentLogTabsTrait;
    use Iso45001ScopedTrait;

    public const RIGHTNAME = SectionRights::HSE;

    public const OBJECTIVE_FK = 'plugin_grcmanager_objectives_id';

    public static function getTable($classname = null)
    {
        return QrqcTables::BOARDS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Team QRQC board', 'Team QRQC boards', $nb, 'grcmanager');
    }

    /** Onglet de la rubrique et menu : le nom de la page, pas celui d'un tableau. */
    public static function getMenuName()
    {
        return __('Team QRQC boards', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-layout-board';
    }

    /** @return array<string, string> */
    public static function directionLabels(): array
    {
        return [
            Rules::DIRECTION_ABOVE => __('At or above the target', 'grcmanager'),
            Rules::DIRECTION_BELOW => __('At or below the target', 'grcmanager'),
        ];
    }

    /** @return array<string, string> zone du tableau => nom, dans l'ordre de la réunion */
    public static function zoneLabels(): array
    {
        return [
            'safety'      => __('Safety', 'grcmanager'),
            'goals'       => __('Objectives of the week', 'grcmanager'),
            'performance' => __('Performance', 'grcmanager'),
            'actions'     => __('Actions', 'grcmanager'),
            'mood'        => __('State of mind', 'grcmanager'),
        ];
    }

    /** Adresse du tableau de la semaine $week (semaine du jour si vide). */
    public static function boardUrl(int $id, string $week = ''): string
    {
        global $CFG_GLPI;

        $query = ['id' => $id] + ($week === '' ? [] : ['week' => $week]);

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/qrqcboard.view.php?' . http_build_query($query);
    }

    /** Adresse du compte rendu de la semaine $week. */
    public static function reportUrl(int $id, string $week): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/qrqcboard.report.php?'
            . http_build_query(['id' => $id, 'week' => $week]);
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    public function prepareInputForAdd($input)
    {
        $input = EntityPerimeter::prepareAdd(is_array($input) ? $input : []);
        if ($input === false) {
            return false;
        }
        $input = $this->checkInput($input, true);
        if ($input === false) {
            return false;
        }
        $input['users_id'] = (int) Session::getLoginUserID();

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        $input = EntityPerimeter::guardUpdate(is_array($input) ? $input : []);
        unset($input['users_id']);

        return $this->checkInput($input, false);
    }

    /**
     * Normalise et vérifie la saisie : nom de l'équipe, lieu ou unité de travail (pour relier le
     * registre des accidents), groupe, lieu et objectif lisibles, cible et sens de l'indicateur.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = NumberInput::clean($input, ['perf_target' => __('Target', 'grcmanager')]);
        if ($input === false) {
            return false;
        }
        foreach (['name' => 255, 'work_unit' => 255, 'perf_name' => 255, 'perf_unit' => 64] as $field => $length) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, $length);
            }
        }
        foreach (['groups_id', 'locations_id', self::OBJECTIVE_FK] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = max(0, (int) $input[$field]);
            }
        }
        if ($isAdd || array_key_exists('perf_direction', $input)) {
            $input['perf_direction'] = Rules::direction($input['perf_direction'] ?? '');
        }
        if (array_key_exists('perf_target', $input)) {
            $input['perf_target'] = Rules::number($input['perf_target']);
        }
        if ($isAdd || array_key_exists('zone_minutes', $input)) {
            $input['zone_minutes'] = implode(',', Rules::zoneMinutes($input['zone_minutes'] ?? null));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        if (trim((string) ($merged['name'] ?? '')) === '') {
            return self::refuse(__('Name the team.', 'grcmanager'));
        }
        if ((int) ($merged['locations_id'] ?? 0) === 0 && trim((string) ($merged['work_unit'] ?? '')) === '') {
            return self::refuse(__(
                'Give the location or the work unit of the team: the board shows the accidents and incidents '
                    . 'recorded there.',
                'grcmanager'
            ));
        }
        $links = [
            'groups_id'        => [Group::class, __('Choose a group you can view.', 'grcmanager')],
            'locations_id'     => [Location::class, __('Choose a location you can view.', 'grcmanager')],
            self::OBJECTIVE_FK => [Objective::class, __('Choose an objective you can view.', 'grcmanager')],
        ];
        foreach ($links as $field => [$itemtype, $message]) {
            $id = (int) ($input[$field] ?? 0);
            if ($id > 0 && $id !== (int) ($this->fields[$field] ?? 0) && FormPreset::readableId($itemtype, $id) === 0) {
                return self::refuse($message);
            }
        }

        return $input;
    }

    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /** Jours, objectifs, liens vers les actions, votes et réunions du tableau supprimés avec lui. */
    public function cleanDBonPurge()
    {
        global $DB;

        $children = [QrqcTables::DAYS, QrqcTables::GOALS, QrqcTables::ACTIONS, QrqcTables::MOODS, QrqcTables::MEETINGS];
        foreach ($children as $table) {
            $DB->delete($table, [QrqcTables::BOARD_FK => (int) $this->getID()]);
        }
    }

    /** Non-conformité purgée : elle n'est plus suivie par les tableaux. */
    public static function forgetNonconformity(int $nonconformityId): void
    {
        global $DB;

        $DB->delete(QrqcTables::ACTIONS, ['nonconformities_id' => $nonconformityId]);
    }

    /** Objectif purgé : les tableaux et objectifs de la semaine ne le citent plus. */
    public static function forgetObjective(int $objectiveId): void
    {
        global $DB;

        foreach ([QrqcTables::BOARDS, QrqcTables::GOALS] as $table) {
            $DB->update($table, [self::OBJECTIVE_FK => 0], [self::OBJECTIVE_FK => $objectiveId]);
        }
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            FormPreset::forget($this, ['groups_id', 'locations_id', self::OBJECTIVE_FK]);
            $this->fields['perf_direction'] = Rules::DIRECTION_ABOVE;
        }
        $objectiveId = (int) ($this->fields[self::OBJECTIVE_FK] ?? 0);

        TemplateRenderer::getInstance()->display('@grcmanager/qrqc_board_form.html.twig', [
            'item'           => $this,
            'params'         => $options,
            'directions'     => self::directionLabels(),
            'objective_fk'   => self::OBJECTIVE_FK,
            'objectives'     => EnvironmentalIndicator::objectiveChoices($objectiveId),
            'objective'      => EnvironmentalIndicator::linkedObjective($objectiveId),
            'can_objectives' => (bool) Objective::canView(),
            'can_groups'     => (bool) Group::canView(),
            'can_locations'  => (bool) Location::canView(),
            'location_label' => Location::getTypeName(1),
            'group_label'    => Group::getTypeName(1),
            'board_url'      => $this->isNewItem() ? '' : self::boardUrl((int) $this->getID()),
            'zones'          => array_combine(
                array_values(self::zoneLabels()),
                Rules::zoneMinutes($this->fields['zone_minutes'] ?? null)
            ),
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Recherche et liste
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $table = self::getTable();

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            [
                'id' => 1, 'table' => $table, 'field' => 'name', 'name' => __('Team', 'grcmanager'),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            ['id' => 2, 'table' => $table, 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number',
                'massiveaction' => false],
            [
                'id' => 3, 'table' => 'glpi_groups', 'field' => 'completename', 'linkfield' => 'groups_id',
                'name' => Group::getTypeName(1), 'datatype' => 'dropdown',
            ],
            [
                'id' => 4, 'table' => 'glpi_locations', 'field' => 'completename', 'linkfield' => 'locations_id',
                'name' => Location::getTypeName(1), 'datatype' => 'dropdown',
            ],
            ['id' => 5, 'table' => $table, 'field' => 'work_unit', 'name' => __('Work unit', 'grcmanager'),
                'datatype' => 'string'],
            ['id' => 6, 'table' => $table, 'field' => 'perf_name', 'name' => __('Performance indicator', 'grcmanager'),
                'datatype' => 'string'],
            ['id' => 7, 'table' => $table, 'field' => 'date_mod', 'name' => __('Last update'),
                'datatype' => 'datetime', 'massiveaction' => false],
            ...EntityPerimeter::searchOptions($table),
        ];
    }

    /**
     * Tableaux lisibles par la session (200 au plus) : nom, équipe, lieu ou unité de travail et
     * adresse du tableau de la semaine.
     *
     * @return list<array{name: string, team: string, place: string, url: string}>
     */
    public static function readableBoards(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $table = self::getTable();
        $boards = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name', 'groups_id', 'locations_id', 'work_unit'],
                'FROM'   => $table,
                'WHERE'  => EntityPerimeter::criteria($table),
                'ORDER'  => ['name ASC'],
                'LIMIT'  => 200,
            ]) as $row
        ) {
            $places = array_filter([
                (int) $row['locations_id'] > 0
                    ? Dropdown::getDropdownName('glpi_locations', (int) $row['locations_id'])
                    : '',
                (string) $row['work_unit'],
            ], static fn (string $part): bool => $part !== '');
            $boards[] = [
                'name'  => (string) $row['name'],
                'team'  => (int) $row['groups_id'] > 0
                    ? Dropdown::getDropdownName('glpi_groups', (int) $row['groups_id'])
                    : '',
                'place' => implode(' - ', $places),
                'url'   => self::boardUrl((int) $row['id']),
            ];
        }

        return $boards;
    }

    /** Encadré de la liste : un bouton par tableau pour l'ouvrir directement, et la création. */
    public static function showOverview(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/qrqc_board_overview.html.twig', [
            'boards'  => self::readableBoards(),
            'add_url' => self::canCreate() ? self::getFormURL() : '',
        ]);
    }
}
