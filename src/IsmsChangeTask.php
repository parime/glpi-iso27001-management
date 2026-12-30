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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\IsmsChangeTaskBase;
use GlpiPlugin\Grcmanager\Install\IsmsChangeTables;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsChangeRules as Rules;
use Html;
use Log;
use Session;

/**
 * Issue #1864 : tâche de mise à jour d'une modification du SMSI, issue de l'analyse d'impact (un
 * domaine touché : périmètre, contexte, risques, SoA, politiques, responsabilités, formation,
 * communication, autre). Onglet « Analyse d'impact » de la modification ; ni menu ni liste propres.
 *
 * Droits : ceux de la modification (droit de la rubrique, entité de la modification, copiée sur la
 * tâche). Chaque ajout, modification ou suppression est aussi écrit dans l'historique de la
 * modification.
 */
class IsmsChangeTask extends IsmsChangeTaskBase
{
    public const RIGHTNAME = SectionRights::IMPROVEMENT;

    public const FK = 'plugin_grcmanager_ismschanges_id';

    public static function getTable($classname = null)
    {
        return IsmsChangeTables::TASKS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('ISMS change update task', 'ISMS change update tasks', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Rules::TASK_OPEN      => __('To do', 'grcmanager'),
            Rules::TASK_DONE      => __('Updated', 'grcmanager'),
            Rules::TASK_JUSTIFIED => __('Not needed (justified)', 'grcmanager'),
        ];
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
        $change = self::parentChange((int) ($input[self::FK] ?? 0));
        if ($change === null) {
            return false;
        }
        // Entité et visibilité de la modification : la tâche suit toujours son parent.
        $input['entities_id'] = (int) $change->fields['entities_id'];
        $input['is_recursive'] = (int) $change->fields['is_recursive'];
        $input['area'] = Rules::area($input['area'] ?? '');
        if (trim((string) ($input['name'] ?? '')) === '') {
            $input['name'] = IsmsChange::areas()[$input['area']]['label'];
        }

        return $this->checkInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        // Une tâche reste attachée à sa modification, dans son entité.
        unset($input[self::FK], $input['entities_id'], $input['is_recursive']);
        if (array_key_exists('area', $input)) {
            $input['area'] = Rules::area($input['area']);
        }

        return $this->checkInput($input);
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
                Session::addMessageAfterRedirect(
                    htmlescape(__('Say what must be updated.', 'grcmanager')),
                    false,
                    ERROR
                );

                return false;
            }
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
        }
        if (array_key_exists('date_due', $input)) {
            $input['date_due'] = Rules::date($input['date_due']);
        }
        $status = Rules::taskStatus($input['status'] ?? $this->fields['status'] ?? Rules::TASK_OPEN);
        $input['status'] = $status;
        if (array_key_exists('justification', $input)) {
            $input['justification'] = trim((string) $input['justification']);
        }
        $error = Rules::taskError($status, (string) ($input['justification'] ?? $this->fields['justification'] ?? ''));
        if ($error !== '') {
            Session::addMessageAfterRedirect(htmlescape(IsmsChange::errorMessage($error)), false, ERROR);

            return false;
        }
        if ($status === Rules::TASK_OPEN) {
            $input['date_done'] = null;
        } elseif (empty($this->fields['date_done']) || ($this->fields['status'] ?? '') === Rules::TASK_OPEN) {
            $input['date_done'] = date('Y-m-d');
        }

        return $input;
    }

    private static function parentChange(int $changeId): ?IsmsChange
    {
        $change = new IsmsChange();
        if ($changeId <= 0 || !$change->getFromDB($changeId)) {
            Session::addMessageAfterRedirect(htmlescape(__('ISMS change not found.', 'grcmanager')), false, ERROR);

            return null;
        }

        return $change;
    }

    public function post_addItem()
    {
        $this->logOnChange(Log::HISTORY_ADD_SUBITEM);
    }

    public function post_updateItem($history = true)
    {
        if ($this->updates !== []) {
            $this->logOnChange(Log::HISTORY_UPDATE_SUBITEM);
        }
    }

    public function post_purgeItem()
    {
        $this->logOnChange(Log::HISTORY_DELETE_SUBITEM);
    }

    /** Historique de la modification : la tâche ajoutée, modifiée ou supprimée (comme CommonDBChild). */
    private function logOnChange(int $action): void
    {
        $changeId = (int) ($this->fields[self::FK] ?? 0);
        if ($changeId <= 0) {
            return;
        }
        $status = self::statusLabels()[Rules::taskStatus($this->fields['status'] ?? '')];
        $label = sprintf('%s (%s)', (string) $this->fields['name'], $status);
        Log::history($changeId, IsmsChange::class, [0, '', $label], self::class, $action);
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Tâches d'une modification, dans l'ordre des domaines puis de création.
     *
     * @return list<array<string, mixed>>
     */
    public static function forChange(int $changeId): array
    {
        return self::forChanges([$changeId])[$changeId] ?? [];
    }

    /**
     * Tâches de plusieurs modifications, par identifiant de modification.
     *
     * @param list<int> $changeIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function forChanges(array $changeIds): array
    {
        global $DB;

        $changeIds = array_values(array_filter($changeIds, static fn (int $id): bool => $id > 0));
        if ($changeIds === []) {
            return [];
        }
        $order = array_flip(Rules::AREAS);
        $byChange = [];
        $request = ['FROM' => self::getTable(), 'WHERE' => [self::FK => $changeIds], 'ORDER' => ['id ASC']];
        foreach ($DB->request($request) as $row) {
            $byChange[(int) $row[self::FK]][] = $row;
        }
        foreach ($byChange as &$rows) {
            usort($rows, static fn (array $a, array $b): int => [$order[Rules::area($a['area'])], (int) $a['id']]
                <=> [$order[Rules::area($b['area'])], (int) $b['id']]);
        }
        unset($rows);

        return $byChange;
    }

    /** Purge d'une modification : ses tâches partent avec elle. */
    public static function purgeForChange(int $changeId): void
    {
        global $DB;

        $DB->delete(self::getTable(), [self::FK => $changeId]);
    }

    /** Liste déroulante du responsable d'une tâche (personnes de l'entité de la modification). */
    private static function userDropdown(int $value, int $entity): string
    {
        return (string) \User::dropdown([
            'name'    => 'users_id',
            'value'   => $value,
            'right'   => 'all',
            'entity'  => $entity,
            'width'   => '100%',
            'display' => false,
            'rand'    => random_int(1, mt_getrandmax()),
        ]);
    }

    // ------------------------------------------------------------------
    // Onglet « Analyse d'impact » de la modification
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof IsmsChange || $item->isNewItem() || !IsmsChange::canView()) {
            return '';
        }
        $tasks = self::forChange((int) $item->getID());
        $open = count(array_filter($tasks, static fn (array $t): bool => !Rules::taskClosed($t)));

        return self::createTabEntry(__('Impact analysis', 'grcmanager'), $open, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof IsmsChange || $item->isNewItem() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        $changeId = (int) $item->getID();
        $tasks = self::forChange($changeId);
        $areas = IsmsChange::areas();
        $today = date('Y-m-d');
        $rows = [];
        foreach ($tasks as $task) {
            $status = Rules::taskStatus($task['status'] ?? '');
            $style = Rules::taskStatusStyle($status);
            $area = Rules::area($task['area'] ?? '');
            $due = Rules::date($task['date_due'] ?? null);
            $rows[] = [
                'id'            => (int) $task['id'],
                'area'          => $area,
                'area_label'    => $areas[$area]['label'],
                'area_icon'     => $areas[$area]['icon'],
                'screen'        => IsmsChange::areaScreen($area),
                'name'          => (string) $task['name'],
                'users_id'      => (int) $task['users_id'],
                'user'          => (int) $task['users_id'] > 0 ? getUserName((int) $task['users_id']) : '',
                'date_due'      => $due ?? '',
                'due_label'     => $due === null ? '' : Html::convDate($due),
                'overdue'       => $due !== null && $due < $today && $status === Rules::TASK_OPEN,
                'status'        => $status,
                'status_label'  => self::statusLabels()[$status],
                'status_style'  => $style,
                'justification' => (string) ($task['justification'] ?? ''),
                'date_done'     => Html::convDate($task['date_done'] ?? null),
                'user_dropdown' => self::userDropdown((int) $task['users_id'], (int) $item->fields['entities_id']),
            ];
        }
        $choices = [];
        $existing = array_map(static fn (array $t): string => Rules::area($t['area']), $tasks);
        foreach (Rules::areasWithoutTask($existing) as $area) {
            $choices[$area] = $areas[$area] + ['screen' => IsmsChange::areaScreen($area)];
        }
        $canEdit = $item->can($item->getID(), UPDATE) && self::canUpdate();

        TemplateRenderer::getInstance()->display('@grcmanager/tabs/isms_change_tasks.html.twig', [
            'change_id'    => $changeId,
            'fk'           => self::FK,
            'rows'         => $rows,
            'choices'      => $choices,
            'statuses'     => self::statusLabels(),
            'can_create'   => $canEdit && self::canCreate(),
            'can_edit'     => $canEdit,
            'can_purge'    => $item->can($item->getID(), UPDATE) && self::canPurge(),
            'action'       => self::getFormURL(),
            'closed'       => Rules::tasksClosed($tasks),
            'user_dropdown' => self::userDropdown(0, (int) $item->fields['entities_id']),
        ]);

        return true;
    }
}
