<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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
use GlpiPlugin\Grcmanager\Compat\Base\RegulatoryChangeTaskBase;
use GlpiPlugin\Grcmanager\Install\RegulatoryWatchTables;
use GlpiPlugin\Grcmanager\Services\Regulatory\RegulatoryChangeRules as Rules;
use Html;
use Log;
use Session;

/**
 * Issue #1869 : action qui découle d'une évolution réglementaire applicable (mettre à jour une
 * obligation, une politique, une mesure, la SoA...). Onglet « Actions » de l'évolution, sans menu ni
 * liste propres ; le responsable la retrouve dans « Mon espace ». Clore une action ne modifie jamais
 * l'objet à mettre à jour.
 *
 * Droits et entité : ceux de l'évolution. Chaque ajout, modification ou suppression est aussi écrit
 * dans l'historique de l'évolution.
 */
class RegulatoryChangeTask extends RegulatoryChangeTaskBase
{
    public const RIGHTNAME = SectionRights::REGULATION;

    public const FK = RegulatoryChange::FK;

    /** Préfixe d'un choix « mettre à jour cette obligation » : obligation:<identifiant>. */
    private const OBLIGATION_PREFIX = Rules::AREA_OBLIGATION . ':';

    public static function getTable($classname = null)
    {
        return RegulatoryWatchTables::TASKS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Regulatory watch action', 'Regulatory watch actions', $nb, 'grcmanager');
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
            Rules::TASK_DONE      => _x('regulatory action', 'Done', 'grcmanager'),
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
        $change = new RegulatoryChange();
        $changeId = (int) ($input[self::FK] ?? 0);
        if ($changeId <= 0 || !$change->getFromDB($changeId)) {
            return self::refuse(__('Regulatory change not found.', 'grcmanager'));
        }
        if (Rules::status($change->fields['status']) !== Rules::STATUS_APPLICABLE) {
            return self::refuse(RegulatoryChange::errorMessage(Rules::ERROR_NOT_APPLICABLE_YET));
        }
        // Entité et visibilité de l'évolution : l'action suit toujours son parent.
        $input['entities_id'] = (int) $change->fields['entities_id'];
        $input['is_recursive'] = (int) $change->fields['is_recursive'];
        $input['area'] = Rules::area($input['area'] ?? '');
        $input[RegulatoryChange::OBLIGATION_FK] = $input['area'] === Rules::AREA_OBLIGATION
            ? FormPreset::readableId(
                ComplianceObligation::class,
                (int) ($input[RegulatoryChange::OBLIGATION_FK] ?? 0)
            ) : 0;
        if (trim((string) ($input['name'] ?? '')) === '') {
            $input['name'] = RegulatoryChange::areas()[$input['area']]['label'];
        }

        return $this->checkInput($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        // Une action reste attachée à son évolution, dans son entité, pour le même objet.
        unset(
            $input[self::FK],
            $input['entities_id'],
            $input['is_recursive'],
            $input['area'],
            $input[RegulatoryChange::OBLIGATION_FK]
        );
        $change = new RegulatoryChange();
        if (
            $change->getFromDB((int) $this->fields[self::FK])
            && Rules::status($change->fields['status']) !== Rules::STATUS_APPLICABLE
        ) {
            return self::refuse(RegulatoryChange::errorMessage(Rules::ERROR_NOT_APPLICABLE_YET));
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
                return self::refuse(__('Say what must be done.', 'grcmanager'));
            }
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
        }
        if (array_key_exists('date_due', $input)) {
            $input['date_due'] = Rules::date($input['date_due']);
        }
        if (array_key_exists('justification', $input)) {
            $input['justification'] = trim((string) $input['justification']);
        }
        $input['status'] = Rules::taskStatus($input['status'] ?? $this->fields['status'] ?? '');
        $error = Rules::taskError(
            $input['status'],
            (string) ($input['justification'] ?? $this->fields['justification'] ?? '')
        );
        if ($error !== '') {
            return self::refuse(RegulatoryChange::errorMessage($error));
        }
        if ($input['status'] === Rules::TASK_OPEN) {
            $input['date_done'] = null;
        } elseif (empty($this->fields['date_done'])) {
            $input['date_done'] = date('Y-m-d');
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

    private function logOnChange(int $action): void
    {
        MySpace::forgetCount();
        $status = self::statusLabels()[Rules::taskStatus($this->fields['status'] ?? '')];
        $label = sprintf('%s (%s)', (string) $this->fields['name'], $status);
        Log::history((int) $this->fields[self::FK], RegulatoryChange::class, [0, '', $label], self::class, $action);
    }

    /**
     * Crée une action par domaine coché (« policy », « obligation:12 »...), sauf si elle existe déjà.
     *
     * @param array<mixed> $choices
     */
    public static function createFor(RegulatoryChange $change, array $choices): int
    {
        $changeId = (int) $change->getID();
        $offered = self::choices($changeId);
        $created = 0;
        foreach (array_unique(array_filter($choices, 'is_string')) as $choice) {
            if (!isset($offered[$choice])) {
                continue;
            }
            $created += (new self())->add([
                self::FK => $changeId,
                'area'   => explode(':', $choice)[0],
                'name'   => $offered[$choice]['label'],
                RegulatoryChange::OBLIGATION_FK => $offered[$choice]['obligation'],
            ]) ? 1 : 0;
        }

        return $created;
    }

    /**
     * Actions proposées à la création : une par obligation liée, puis une par domaine, sans celles qui
     * existent déjà.
     *
     * @return array<string, array{label: string, icon: string, obligation: int}>
     */
    private static function choices(int $changeId): array
    {
        $taken = [];
        foreach (self::forChange($changeId) as $task) {
            $obligation = (int) $task[RegulatoryChange::OBLIGATION_FK];
            $taken[$obligation > 0 ? self::OBLIGATION_PREFIX . $obligation : (string) $task['area']] = true;
        }
        $areas = RegulatoryChange::areas();
        $choices = [];
        foreach (RegulatoryChange::obligations($changeId) as $id => $obligation) {
            $choices[self::OBLIGATION_PREFIX . $id] = [
                'label'      => mb_substr(sprintf(
                    __('Update the obligation: %s', 'grcmanager'),
                    $obligation['name']
                ), 0, 255),
                'icon'       => $areas[Rules::AREA_OBLIGATION]['icon'],
                'obligation' => $id,
            ];
        }
        unset($areas[Rules::AREA_OTHER]);
        foreach ($areas as $area => $info) {
            $choices[$area] = ['label' => $info['label'], 'icon' => $info['icon'], 'obligation' => 0];
        }

        return array_diff_key($choices, $taken);
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public static function forChange(int $changeId): array
    {
        return self::forChanges([$changeId])[$changeId] ?? [];
    }

    /**
     * @param list<int> $changeIds
     * @return array<int, list<array<string, mixed>>> par identifiant d'évolution
     */
    public static function forChanges(array $changeIds): array
    {
        global $DB;

        $changeIds = array_values(array_filter($changeIds, static fn (int $id): bool => $id > 0));
        if ($changeIds === []) {
            return [];
        }
        $byChange = [];
        $request = ['FROM' => self::getTable(), 'WHERE' => [self::FK => $changeIds], 'ORDER' => ['id ASC']];
        foreach ($DB->request($request) as $row) {
            $byChange[(int) $row[self::FK]][] = $row;
        }

        return $byChange;
    }

    /** Purge d'une évolution : ses actions partent avec elle. */
    public static function purgeForChange(int $changeId): void
    {
        global $DB;

        $DB->delete(self::getTable(), [self::FK => $changeId]);
    }

    /**
     * « Mon espace » : actions ouvertes confiées à la personne, sur les évolutions qu'elle peut lire.
     *
     * @return list<array{id: int, name: string, due: string|null, url: string, change: string}>
     */
    public static function awaiting(int $usersId): array
    {
        $names = array_column(RegulatoryChange::rows(['status' => Rules::STATUS_APPLICABLE]), 'name', 'id');
        $list = [];
        foreach (self::forChanges(array_map('intval', array_keys($names))) as $changeId => $tasks) {
            foreach ($tasks as $task) {
                if ((int) $task['users_id'] !== $usersId || Rules::taskClosed($task)) {
                    continue;
                }
                $list[] = [
                    'id'     => (int) $task['id'],
                    'name'   => (string) $task['name'],
                    'due'    => $task['date_due'] !== null ? (string) $task['date_due'] : null,
                    'url'    => TabLink::forItem(RegulatoryChange::class, $changeId, self::class),
                    'change' => (string) $names[$changeId],
                ];
            }
        }

        return $list;
    }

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
    // Onglet « Actions » de l'évolution
    // ------------------------------------------------------------------

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof RegulatoryChange || $item->isNewItem() || !RegulatoryChange::canView()) {
            return '';
        }

        return self::createTabEntry(
            _n('Action', 'Actions', 2),
            Rules::openTasks(self::forChange((int) $item->getID())),
            $item::class,
            self::getIcon()
        );
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof RegulatoryChange || $item->isNewItem() || !$item->can((int) $item->getID(), READ)) {
            return false;
        }
        $changeId = (int) $item->getID();
        $entity = (int) $item->fields['entities_id'];
        $applicable = Rules::status($item->fields['status']) === Rules::STATUS_APPLICABLE;
        $canEdit = $applicable && $item->can($item->getID(), UPDATE) && self::canUpdate();
        $areas = RegulatoryChange::areas();
        $today = date('Y-m-d');
        $rows = [];
        foreach (self::forChange($changeId) as $task) {
            $status = Rules::taskStatus($task['status']);
            $area = Rules::area($task['area']);
            $due = Rules::date($task['date_due']);
            $obligationId = (int) $task[RegulatoryChange::OBLIGATION_FK];
            $obligation = $obligationId > 0 ? RegulatoryChange::obligationName($obligationId) : null;
            $rows[] = [
                'id'            => (int) $task['id'],
                'area_label'    => $areas[$area]['label'],
                'area_icon'     => $areas[$area]['icon'],
                'screen'        => $obligation === null ? RegulatoryChange::areaScreen($area) : [
                    'label' => $obligation, 'url' => ComplianceObligation::getFormURLWithID($obligationId),
                ],
                'name'          => (string) $task['name'],
                'user'          => (int) $task['users_id'] > 0 ? getUserName((int) $task['users_id']) : '',
                'date_due'      => $due ?? '',
                'due_label'     => Html::convDate($due),
                'overdue'       => $due !== null && $due < $today && $status === Rules::TASK_OPEN,
                'status'        => $status,
                'status_label'  => self::statusLabels()[$status],
                'status_style'  => Rules::taskStatusStyle($status),
                'justification' => (string) ($task['justification'] ?? ''),
                'date_done'     => Html::convDate($task['date_done']),
                'user_dropdown' => $canEdit ? self::userDropdown((int) $task['users_id'], $entity) : '',
            ];
        }
        $canCreate = $canEdit && self::canCreate();

        TemplateRenderer::getInstance()->display('@grcmanager/tabs/regulatory_change_tasks.html.twig', [
            'change_id'     => $changeId,
            'fk'            => self::FK,
            'applicable'    => $applicable,
            'rows'          => $rows,
            'choices'       => $canCreate ? self::choices($changeId) : [],
            'statuses'      => self::statusLabels(),
            'can_create'    => $canCreate,
            'can_edit'      => $canEdit,
            'can_purge'     => $canEdit && self::canPurge(),
            'action'        => self::getFormURL(),
            'user_dropdown' => $canCreate ? self::userDropdown(0, $entity) : '',
        ]);

        return true;
    }
}
