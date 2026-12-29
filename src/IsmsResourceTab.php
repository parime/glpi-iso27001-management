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
use Dropdown;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\IsmsResourceTables as Tables;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceRules as Rules;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceSettings as Settings;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Session;

/**
 * Issue #1865 : onglet « Ressources » de la fiche d'un risque (coût prévu, coût réel, charge, exercice
 * et financement de chaque action de son plan) et de la fiche d'une mesure (une ligne par exercice).
 *
 * Lecture : celle du risque ou de la mesure, et l'accès au SMSI ; les montants seulement avec le droit
 * « Budget du SMSI ». Saisie : droit de modifier le budget ET le risque (ou les mesures).
 */
class IsmsResourceTab extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return __('Resources', 'grcmanager');
    }

    public static function getIcon()
    {
        return IsmsResources::getIcon();
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/ismsresource.form.php';
    }

    public static function riskUrl(int $riskId): string
    {
        return Risk::getFormURLWithID($riskId) . '&forcetab=' . rawurlencode(self::class . '$1');
    }

    public static function controlUrl(int $controlId): string
    {
        return Control::getFormURLWithID($controlId) . '&forcetab=' . rawurlencode(self::class . '$1');
    }

    private static function canRead(CommonGLPI $item): bool
    {
        return ($item instanceof Risk || $item instanceof Control)
            && !$item->isNewItem()
            && StandardRights::has(StandardRules::ISO27001)
            && (bool) $item->can($item->getID(), READ);
    }

    /** Une mesure de la SoA commune se lit depuis une sous-entité, qui y saisit ses propres coûts. */
    public static function canEdit(CommonDBTM $item): bool
    {
        if (!self::canRead($item) || !IsmsResources::canEditAmounts()) {
            return false;
        }

        return $item instanceof Control
            ? (bool) Session::haveRight(Control::RIGHTNAME, UPDATE)
            : (bool) $item->can($item->getID(), UPDATE);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return self::canRead($item)
            ? self::createTabEntry(self::getTypeName(1), 0, $item::class, self::getIcon())
            : '';
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits vérifiés ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!self::canRead($item)) {
            return false;
        }
        if ($item instanceof Risk) {
            TemplateRenderer::getInstance()->display(
                '@grcmanager/tabs/isms_resource_risk.html.twig',
                self::riskData($item)
            );
        } elseif ($item instanceof Control) {
            TemplateRenderer::getInstance()->display(
                '@grcmanager/tabs/isms_resource_control.html.twig',
                self::controlData($item)
            );
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private static function common(CommonDBTM $item): array
    {
        return [
            'items_id'    => $item->getID(),
            'form_action' => self::getFormURL(),
            'can_edit'    => self::canEdit($item),
            'can_amounts' => IsmsResources::canSeeAmounts(),
            'currency'    => FinancialEstimateSettings::currency(),
            'years'       => IsmsResources::years(),
            'page_url'    => IsmsResources::canView() ? IsmsResources::getSearchURL() : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function riskData(Risk $risk): array
    {
        $amounts = IsmsResources::canSeeAmounts();
        $actions = RiskTreatmentAction::getActionsForRisk($risk->getID());
        $resources = IsmsResources::actionResources(array_map('intval', array_column($actions, 'id')));
        $projects = self::sharedProjectCosts($actions);
        $rows = [];
        $lines = [];
        foreach ($actions as $action) {
            $id = (int) $action['id'];
            $resource = $resources[$id] ?? null;
            $isProject = IsmsResources::isProject($action);
            $line = [
                'planned' => IsmsResources::nullableFloat($action['cost'] ?? null),
                'actual'  => $isProject
                    ? (isset($projects[$id]) ? round(array_sum($projects[$id]), 2) : null)
                    : IsmsResources::nullableFloat($resource['actual_cost'] ?? null),
                'effort'  => IsmsResources::nullableFloat($resource['effort_days'] ?? null),
                'funded'  => (bool) ($resource['is_funded'] ?? false),
                'closed'  => (string) $action['status'] === TreatmentPlanRules::STATUS_DONE,
            ];
            $lines[] = $line;
            $rows[] = [
                'id'          => $id,
                'description' => (string) ($action['description'] ?? ''),
                'status'      => RiskTreatmentAction::statusBadgeParts((string) $action['status']),
                'planned'     => $amounts ? IsmsResources::number($line['planned']) : '',
                'actual'      => $amounts ? IsmsResources::number($line['actual']) : '',
                'actual_text' => IsmsResources::money($line['actual']),
                'effort'      => IsmsResources::number($line['effort']),
                'funded'      => $line['funded'],
                'year'        => Rules::normalizeYear($resource['fiscal_year'] ?? null),
                'due_year'    => Rules::yearOf($action['due_date'] ?? null, Settings::startMonth()),
                'project'     => $isProject,
                'project_url' => $isProject && IsmsResources::projectReadable((int) $action['items_id'])
                    ? \Project::getFormURLWithID((int) $action['items_id'])
                        . '&forcetab=' . rawurlencode('ProjectCost$1')
                    : '',
            ];
        }
        $total = Rules::total($lines);

        return self::common($risk) + [
            'rows'          => $rows,
            'total_planned' => IsmsResources::money($total['planned']),
            'total_spent'   => IsmsResources::money($total['spent']),
            'total_effort'  => IsmsResources::number($total['effort']),
            'plan_relevant' => TreatmentPlanRules::isTreatmentPlanRelevant((string) ($risk->fields['treatment'] ?? '')),
        ];
    }

    /**
     * Part des coûts de projet qui revient aux actions de ce risque : même répartition que la page des
     * ressources (toutes les actions de la session reliées au même projet).
     *
     * @param array<int, array<string, mixed>> $actions
     * @return array<int, array<int, float>>
     */
    private static function sharedProjectCosts(array $actions): array
    {
        $projects = [];
        foreach ($actions as $action) {
            if (IsmsResources::isProject($action)) {
                $projects[] = (int) $action['items_id'];
            }
        }
        if ($projects === []) {
            return [];
        }
        $all = array_column(
            IsmsResources::actionRows(['itemtype' => \Project::class, 'items_id' => $projects]),
            null,
            'id'
        ) + array_column($actions, null, 'id');

        return IsmsResources::projectCosts($all);
    }

    /**
     * Lignes d'une mesure, dans les entités de la session.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function controlResources(int $controlId): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::RESOURCES,
                'WHERE' => array_merge(
                    ['itemtype' => Control::class, 'items_id' => $controlId],
                    EntityPerimeter::criteria(Tables::RESOURCES, false)
                ),
                'ORDER' => ['fiscal_year DESC', 'entities_id ASC'],
            ]) as $row
        ) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public static function controlData(Control $control): array
    {
        $amounts = IsmsResources::canSeeAmounts();
        $rows = [];
        foreach (self::controlResources($control->getID()) as $id => $row) {
            $rows[] = [
                'id'      => $id,
                'entity'  => (string) Dropdown::getDropdownName(Entity::getTable(), (int) $row['entities_id']),
                'year'    => Rules::normalizeYear($row['fiscal_year']),
                'planned' => $amounts ? IsmsResources::number(IsmsResources::nullableFloat($row['planned_cost'])) : '',
                'actual'  => $amounts ? IsmsResources::number(IsmsResources::nullableFloat($row['actual_cost'])) : '',
                'effort'  => IsmsResources::number(IsmsResources::nullableFloat($row['effort_days'])),
                'funded'  => (bool) $row['is_funded'],
            ];
        }

        return self::common($control) + [
            'rows'          => $rows,
            'current_year'  => Settings::currentYear(),
            'active_entity' => (string) Dropdown::getDropdownName(Entity::getTable(), EntityPerimeter::activeEntity()),
        ];
    }

    // ---------------------------------------------------------------------------------------------
    // Saisie. L'appelant a vérifié canEdit().
    // ---------------------------------------------------------------------------------------------

    /**
     * Valeurs d'une ligne saisie ; null, avec un message, si l'une est invalide.
     *
     * @param array<string, mixed> $input
     * @return array{planned: ?float, actual: ?float, effort: ?float, year: ?int, funded: int}|null
     */
    private static function readRow(array $input): ?array
    {
        $numbers = [];
        $limits = ['planned' => Rules::AMOUNT_MAX, 'actual' => Rules::AMOUNT_MAX, 'effort' => Rules::DAYS_MAX];
        foreach ($limits as $key => $max) {
            $number = IsmsResources::parse($input[$key] ?? null, $max);
            if ($number === false) {
                return null;
            }
            $numbers[$key] = $number;
        }

        return [
            'planned' => $numbers['planned'],
            'actual'  => $numbers['actual'],
            'effort'  => $numbers['effort'],
            'year'    => Rules::normalizeYear($input['year'] ?? null),
            'funded'  => empty($input['funded']) ? 0 : 1,
        ];
    }

    /**
     * Enregistre les ressources des actions du plan d'un risque : tout ou rien.
     *
     * @param array<string, mixed> $post
     */
    public static function saveRisk(Risk $risk, array $post): bool
    {
        global $DB;

        $input = is_array($post['resource'] ?? null) ? $post['resource'] : [];
        $updates = [];
        foreach (RiskTreatmentAction::getActionsForRisk($risk->getID()) as $action) {
            $id = (int) $action['id'];
            if (!is_array($input[$id] ?? null)) {
                continue;
            }
            $values = self::readRow($input[$id]);
            if ($values === null) {
                return false;
            }
            $updates[$id] = [$action, $values];
        }
        $now = date('Y-m-d H:i:s');
        $user = (int) Session::getLoginUserID();
        foreach ($updates as $id => [$action, $values]) {
            // Coût prévu : une seule valeur, celle de l'action (partagée avec l'estimation financière).
            if (IsmsResources::nullableFloat($action['cost'] ?? null) !== $values['planned']) {
                (new RiskTreatmentAction())->update(['id' => $id, 'cost' => $values['planned']]);
            }
            $where = ['itemtype' => RiskTreatmentAction::class, 'items_id' => $id];
            $row = [
                'entities_id'          => (int) $action['entities_id'],
                'fiscal_year'          => $values['year'],
                'effort_days'          => $values['effort'],
                'is_funded'            => $values['funded'],
                'users_id_lastupdater' => $user,
                'date_mod'             => $now,
            ];
            // Le coût réel d'un projet GLPI se saisit dans le projet.
            if (!IsmsResources::isProject($action)) {
                $row['actual_cost'] = $values['actual'];
            }
            if (countElementsInTable(Tables::RESOURCES, $where) > 0) {
                $DB->update(Tables::RESOURCES, $row, $where);
            } else {
                $DB->insert(Tables::RESOURCES, $row + $where + ['date_creation' => $now]);
            }
        }
        if ($updates !== []) {
            AuditLog::record('update', self::class, $risk->getID(), 0, 'success', [
                'actions' => array_keys($updates),
            ], (int) $risk->fields['entities_id']);
        }

        return true;
    }

    /**
     * Enregistre les lignes d'une mesure (une par exercice et par entité) et la ligne « new ».
     *
     * @param array<string, mixed> $post
     */
    public static function saveControl(Control $control, array $post): bool
    {
        global $DB;

        $input = is_array($post['resource'] ?? null) ? $post['resource'] : [];
        $existing = self::controlResources($control->getID());
        $rows = [];
        $used = [];
        foreach ($existing + ['new' => null] as $key => $current) {
            $sent = is_array($input[$key] ?? null) ? $input[$key] : null;
            if ($current === null && ($sent === null || !self::isFilled($sent))) {
                continue;
            }
            $entityId = $current === null ? EntityPerimeter::activeEntity() : (int) $current['entities_id'];
            $year = (int) ($current['fiscal_year'] ?? 0);
            if ($sent !== null) {
                $values = self::readRow($sent);
                if ($values === null) {
                    return false;
                }
                if ($values['year'] === null) {
                    Session::addMessageAfterRedirect(
                        htmlescape(__('Choose the budget year.', 'grcmanager')),
                        false,
                        ERROR
                    );

                    return false;
                }
                $year = $values['year'];
                $rows[$key] = [$entityId, $values];
            }
            if (isset($used[$entityId . '-' . $year])) {
                Session::addMessageAfterRedirect(
                    htmlescape(__(
                        'This control already has a line for this budget year: change that line.',
                        'grcmanager'
                    )),
                    false,
                    ERROR
                );

                return false;
            }
            $used[$entityId . '-' . $year] = true;
        }
        $now = date('Y-m-d H:i:s');
        // Deux lignes peuvent échanger leur exercice : libérer la clé unique avant de les écrire.
        $kept = array_filter(array_keys($rows), 'is_int');
        if ($kept !== []) {
            $DB->update(Tables::RESOURCES, ['fiscal_year' => null], ['id' => $kept]);
        }
        foreach ($rows as $key => [$entityId, $values]) {
            $row = [
                'fiscal_year'          => $values['year'],
                'planned_cost'         => $values['planned'],
                'actual_cost'          => $values['actual'],
                'effort_days'          => $values['effort'],
                'is_funded'            => $values['funded'],
                'users_id_lastupdater' => (int) Session::getLoginUserID(),
                'date_mod'             => $now,
            ];
            if (is_int($key)) {
                $DB->update(Tables::RESOURCES, $row, ['id' => $key]);
            } else {
                $DB->insert(Tables::RESOURCES, $row + [
                    'itemtype'      => Control::class,
                    'items_id'      => $control->getID(),
                    'entities_id'   => $entityId,
                    'date_creation' => $now,
                ]);
            }
        }
        if ($rows !== []) {
            AuditLog::record('update', self::class, $control->getID(), 0, 'success', [
                'lines' => count($rows),
            ], (int) $control->fields['entities_id']);
        }

        return true;
    }

    /** @param array<string, mixed> $row */
    private static function isFilled(array $row): bool
    {
        foreach (['planned', 'actual', 'effort'] as $key) {
            if (trim((string) ($row[$key] ?? '')) !== '') {
                return true;
            }
        }

        return !empty($row['funded']);
    }

    /** Retire une ligne d'une mesure, seulement dans les entités de la session. */
    public static function removeControlRow(Control $control, int $id): bool
    {
        global $DB;

        if (!isset(self::controlResources($control->getID())[$id])) {
            return false;
        }
        AuditLog::record('purge', self::class, $control->getID(), 0, 'success', [
            'lines' => 1,
        ], (int) $control->fields['entities_id']);

        return (bool) $DB->delete(Tables::RESOURCES, ['id' => $id]);
    }

    /**
     * Les ressources des actions suivent leur entité, celle de leur risque.
     *
     * @param list<int> $actionIds
     */
    public static function followActions(array $actionIds, int $entityId): void
    {
        global $DB;

        if ($actionIds !== []) {
            $DB->update(
                Tables::RESOURCES,
                ['entities_id' => $entityId],
                ['itemtype' => RiskTreatmentAction::class, 'items_id' => $actionIds]
            );
        }
    }

    /**
     * Élément supprimé définitivement : ses ressources partent avec lui.
     *
     * @param int|list<int> $itemsId
     */
    public static function forget(string $itemtype, int|array $itemsId): void
    {
        global $DB;

        if ($itemsId !== []) {
            $DB->delete(Tables::RESOURCES, ['itemtype' => $itemtype, 'items_id' => $itemsId]);
        }
    }
}
