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

use CronTask;
use GlpiPlugin\Grcmanager\Compat\Base\RiskTreatmentActionBase;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialExposureRules;
use GlpiPlugin\Grcmanager\Services\Risk\OverdueTreatmentActionService;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\Services\Ui\Badge;
use Session;

/**
 * One concrete action carrying out a risk's `mitigate`/`transfer` treatment decision (issue #31,
 * ISO 27001 clause 8.3/6.1.3: the treatment plan must actually be IMPLEMENTED and TRACKED, not just
 * decided). A real child itemtype/table (glpi_plugin_grcmanager_risktreatmentactions), not a flat
 * set of fields on Risk itself: unlike a non-conformity's CAPA (exactly one
 * corrective action + one preventive action, see Nonconformity), a real risk
 * treatment plan is very often more than one action ("patch the system" AND "add monitoring" AND
 * "train staff"), each independently tracked to completion with its own owner/due date/status - a
 * genuine one-to-many relationship this plugin already has a comfortable convention for (see
 * ObjectiveMeasurement, issue #32, the closest existing template: a child itemtype
 * that only ever exists as a row added/deleted inline from its parent's own form, with no menu
 * entry, no own search screen, no rawSearchOptions() of its own).
 *
 * `plugin_grcmanager_risks_id` is not a real GLPI foreign key (no native `ON DELETE CASCADE` here),
 * same simplification assumed for ObjectiveMeasurement's own
 * `plugin_grcmanager_objectives_id` (see TECH_DEBT.md issue #32) - EXCEPT that
 * Risk::post_purgeItem() already exists (issue #25, cleaning up
 * glpi_plugin_grcmanager_risks_items) and is extended here to also delete this itemtype's own rows,
 * since the marginal cost is a single extra $DB->delete() call and, unlike a measurement history
 * kept for its own sake, an orphaned treatment action would otherwise never be visible or
 * cleanable again (no menu entry, no own search screen).
 *
 * Issue #1198 : les actions ont désormais leur liste en lecture (rubrique « Risques », recherche
 * GLPI standard), pour ouvrir par exemple les actions en retard que compte le tableau de bord. Elles
 * se créent et se modifient toujours depuis la fiche de leur risque.
 *
 * A treatment plan is only relevant for `treatment` = `mitigate`/`transfer` (see
 * TreatmentPlanRules::isTreatmentPlanRelevant(), and Risk::showForm()/
 * showTreatmentPlan() for where this itemtype is actually surfaced): `accept` has no treatment plan
 * by definition, `avoid` eliminates the risk source entirely, nothing ongoing to track either.
 */
class RiskTreatmentAction extends RiskTreatmentActionBase
{
    // Issue #1481 : droit de la rubrique « Risques » (repris du droit des registres sensibles).
    public const RIGHTNAME = SectionRights::RISK;

    /**
     * GLPI notification event name (see inc/notificationtargetrisktreatmentaction.class.php and
     * src/Services/Risk/OverdueTreatmentActionService.php), same single-source-of-truth pattern as
     * Nonconformity::CAPA_OVERDUE_EVENT.
     */
    public const OVERDUE_EVENT = 'treatment_action_overdue';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_risktreatmentactions';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Risk treatment action', 'Risk treatment actions', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    // ------------------------------------------------------------------ Liste (issue #1198).

    /** Issue #1198 : options de recherche citées par les liens des chiffres. */
    public const SEARCH_RISK = 1;
    public const SEARCH_ID = 2;
    public const SEARCH_DUE_DATE = 5;
    public const SEARCH_STATUS = 6;

    /** Colonnes par défaut de la liste (sans préférence d'affichage, voir SearchPage). */
    public const DEFAULT_COLUMNS = [2, 3, 1, 4, 5, 6, 7, 80];

    /**
     * Issue #1198 : liste de toutes les actions de traitement (rubrique « Risques »), pour ouvrir
     * par exemple les actions en retard que compte le tableau de bord. Les actions se créent et se
     * modifient toujours depuis la fiche de leur risque : la liste ne propose pas d'en ajouter.
     */
    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/risktreatmentaction.php';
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
        ];
    }

    /**
     * Les plus proches échéances d'abord.
     *
     * @return array<string, mixed>
     */
    public static function getDefaultSearchRequest(): array
    {
        return ['sort' => self::SEARCH_DUE_DATE, 'order' => 'ASC'];
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => self::getTypeName(1),
        ];
        // Le risque traité : son titre ouvre sa fiche, où se trouve le plan de traitement.
        $tab[] = [
            'id'       => self::SEARCH_RISK,
            'table'    => Risk::getTable(),
            'field'    => 'title',
            'name'     => Risk::getTypeName(1),
            'datatype' => 'itemlink',
            'itemtype' => Risk::class,
        ];
        $tab[] = [
            'id'       => self::SEARCH_ID,
            'table'    => $this->getTable(),
            'field'    => 'id',
            'name'     => __('ID'),
            'datatype' => 'itemlink',
            'itemtype' => self::class,
        ];
        $tab[] = [
            'id'            => 3,
            'table'         => $this->getTable(),
            'field'         => 'description',
            'name'          => __('Description'),
            'datatype'      => 'text',
            'massiveaction' => false,
        ];
        $tab[] = [
            'id'       => 4,
            'table'    => 'glpi_users',
            'field'    => 'name',
            'name'     => _x('owner', 'Owner', 'grcmanager'),
            'datatype' => 'dropdown',
            'right'    => 'all',
        ];
        $tab[] = [
            'id'       => self::SEARCH_DUE_DATE,
            'table'    => $this->getTable(),
            'field'    => 'due_date',
            'name'     => __('Due date', 'grcmanager'),
            'datatype' => 'date',
        ];
        $tab[] = [
            'id'         => self::SEARCH_STATUS,
            'table'      => $this->getTable(),
            'field'      => 'status',
            'name'       => __('Status', 'grcmanager'),
            'datatype'   => 'specific',
            'searchtype' => ['equals', 'notequals'],
        ];
        $tab[] = [
            'id'       => 7,
            'table'    => $this->getTable(),
            'field'    => 'completion_date',
            'name'     => __('Completion date', 'grcmanager'),
            'datatype' => 'date',
        ];
        foreach (EntityPerimeter::searchOptions($this->getTable()) as $option) {
            $tab[] = $option;
        }

        return $tab;
    }

    /**
     * @param array<string, mixed>|string $values
     * @param array<string, mixed>        $options
     */
    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        if ($field === 'status') {
            return self::statusBadge((string) ($values[$field] ?? ''));
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * @param array<string, mixed>|string $values
     * @param array<string, mixed>        $options
     */
    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        if ($field === 'status') {
            $options['display'] = false;
            $options['value'] = $values[$field] ?? '';

            return \Dropdown::showFromArray($name, self::getStatuses(), $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }

    /**
     * @return array<string, string>
     */
    public static function getStatuses(): array
    {
        return [
            TreatmentPlanRules::STATUS_PLANNED     => __('Planned', 'grcmanager'),
            TreatmentPlanRules::STATUS_IN_PROGRESS => __('In progress', 'grcmanager'),
            TreatmentPlanRules::STATUS_DONE        => __('Done', 'grcmanager'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        return $this->validateAndNormalize($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForUpdate($input)
    {
        return $this->validateAndNormalize($input);
    }

    /**
     * Refuses an action with no real parent risk (same defensive posture as
     * ObjectiveMeasurement::prepareInputForAdd()'s own "Objectif introuvable."
     * check), normalizes `status` against TreatmentPlanRules::ALLOWED_STATUSES, and auto-stamps
     * `completion_date` with today as soon as `status` reaches `done` without one already set -
     * same "auto-populate a real date rather than force an extra manual step" choice as
     * Nonconformity's own `closure_verification_date`.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function validateAndNormalize(array $input)
    {
        $riskId = (int) ($input['plugin_grcmanager_risks_id'] ?? ($this->fields['plugin_grcmanager_risks_id'] ?? 0));

        $risk = new Risk();
        if ($riskId <= 0 || !$risk->getFromDB($riskId)) {
            Session::addMessageAfterRedirect(__('Risk not found.', 'grcmanager'), false, ERROR);

            return false;
        }
        // Issue #536 : une action suit l'entité de son risque, qu'il faut pouvoir modifier (les
        // risques d'une autre entité restent fermés, même en forçant le formulaire).
        if (EntityPerimeter::hasSession() && !$risk->can($riskId, UPDATE)) {
            Session::addMessageAfterRedirect(
                __('You cannot change the treatment plan of this risk.', 'grcmanager'),
                false,
                ERROR
            );

            return false;
        }
        $input['entities_id']  = (int) $risk->fields['entities_id'];
        $input['is_recursive'] = (int) $risk->fields['is_recursive'];

        // Issue #1200 : élément lié (projet GLPI, politique, procédure). À la création, la saisie
        // est résolue et vérifiée ; ensuite le lien ne change plus (supprimer la ligne et la
        // recréer) et le statut suit l'élément, jamais la liste déroulante.
        if (!isset($this->fields['id']) || (int) $this->fields['id'] <= 0) {
            $input = RiskTreatmentItem::resolveInput($input);
            if ($input === false) {
                return false;
            }
        } else {
            unset($input['itemtype'], $input['items_id']);
            if ((string) ($this->fields['itemtype'] ?? '') !== '') {
                $input['status'] = $this->fields['status'] ?? null;
            }
        }

        $input['status'] = TreatmentPlanRules::normalizeStatus(
            $input['status'] ?? ($this->fields['status'] ?? null)
        );

        // Html::showDateField()'s native <input type="date"> submits '' (not absent) when left
        // empty, and due_date is a nullable DATE column: an empty string reaches MySQL as-is and
        // strict mode rejects it ("Incorrect date value: '' for column `due_date`"), so a due date
        // is not actually optional in practice without this. completion_date has no such path: no
        // form field ever submits it directly, it is only ever auto-stamped below.
        if (array_key_exists('due_date', $input) && $input['due_date'] === '') {
            $input['due_date'] = null;
        }

        // Issue #541 : coût et part de la réduction du risque (vides : non chiffrés), saisis dans
        // l'onglet « Estimation financière » du risque.
        // Issue #1865 : seule une personne qui a le droit « Budget du SMSI » saisit un coût.
        if (EntityPerimeter::hasSession() && !IsmsResources::canEditAmounts()) {
            unset($input['cost']);
        }
        foreach (['cost' => FinancialExposureRules::AMOUNT_MAX, 'reduction_share' => 100.0] as $field => $max) {
            if (array_key_exists($field, $input)) {
                $input[$field] = FinancialExposureRules::parseNumber($input[$field], $max)[0];
            }
        }

        $completionDate = $input['completion_date'] ?? ($this->fields['completion_date'] ?? null);
        if ($input['status'] === TreatmentPlanRules::STATUS_DONE && empty($completionDate)) {
            $input['completion_date'] = date('Y-m-d');
        }

        return $input;
    }

    /**
     * Issue #1865 : l'API de GLPI ne rend pas le coût sans le droit « Budget du SMSI ».
     */
    public static function unsetUndisclosedFields(&$fields)
    {
        parent::unsetUndisclosedFields($fields);
        if (!IsmsResources::canSeeAmounts()) {
            unset($fields['cost']);
        }
    }

    /** Issue #1865 : action supprimée définitivement, avec ses ressources. */
    public function post_purgeItem()
    {
        parent::post_purgeItem();
        IsmsResourceTab::forget(self::class, (int) $this->fields['id']);
    }

    public static function statusBadge(?string $value): string
    {
        ['class' => $class, 'icon' => $icon, 'label' => $label] = self::statusBadgeParts($value);

        return Badge::html($class, $icon, $label);
    }

    /**
     * Statut à rendre par `_badge.html.twig` : le gabarit échappe les textes, aucun HTML ne passe
     * de PHP au gabarit.
     *
     * @return array{class: string, icon: string, label: string}
     */
    public static function statusBadgeParts(?string $value): array
    {
        $map = [
            TreatmentPlanRules::STATUS_PLANNED     =>
                ['bg-secondary-lt', 'ti-player-play', __('Planned', 'grcmanager')],
            TreatmentPlanRules::STATUS_IN_PROGRESS => ['bg-blue-lt', 'ti-tool', __('In progress', 'grcmanager')],
            TreatmentPlanRules::STATUS_DONE        => ['bg-green-lt', 'ti-check', __('Done', 'grcmanager')],
        ];

        [$class, $icon, $label] = $map[$value] ?? ['bg-secondary-lt', 'ti-help', (string) $value];

        return ['class' => $class, 'icon' => $icon, 'label' => $label];
    }

    /**
     * @return array<int, array<string, mixed>> raw DB rows for every treatment action of one risk,
     *         soonest due date first, for Risk::showTreatmentPlan().
     */
    public static function getActionsForRisk(int $riskId): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => ['plugin_grcmanager_risks_id' => $riskId],
                'ORDER' => 'due_date ASC, id ASC',
            ]) as $row
        ) {
            $rows[] = $row;
        }

        // Issue #1200 : l'état des projets et des textes liés est recopié à chaque lecture du plan.
        return RiskTreatmentItem::refresh($rows);
    }

    /**
     * Issue 2042 : getActionsForRisk() pour plusieurs risques, en une requête.
     *
     * @param list<int> $riskIds
     * @return array<int, list<array<string, mixed>>> par risque ; un risque sans action est absent
     */
    public static function getActionsForRisks(array $riskIds): array
    {
        return array_map(
            RiskTreatmentItem::refresh(...),
            LinkedItems::rowsBy(
                self::getTable(),
                'plugin_grcmanager_risks_id',
                $riskIds,
                [],
                ['due_date ASC', 'id ASC']
            )
        );
    }

    /**
     * Used by Risk's own closure validation (a risk being mitigated/transferred
     * cannot be closed with zero recorded treatment actions, see its own docblock) - a plain COUNT
     * rather than getActionsForRisk() to avoid fetching every row just to check "at least one".
     */
    /**
     * Issue #536 : les actions suivent le risque quand il change d'entité (entité et visibilité
     * seulement ; statut, responsable et échéance ne bougent pas).
     */
    public static function followRisk(int $riskId, int $entityId, int $isRecursive): void
    {
        global $DB;

        $DB->update(self::getTable(), [
            'entities_id'  => $entityId,
            'is_recursive' => $isRecursive,
        ], ['plugin_grcmanager_risks_id' => $riskId]);
        // Issue #1865 : les ressources saisies suivent l'action.
        IsmsResourceTab::followActions(
            array_map('intval', array_column(self::getActionsForRisk($riskId), 'id')),
            $entityId
        );
    }

    public static function countForRisk(int $riskId): int
    {
        global $DB;

        return (int) $DB->request([
            'COUNT' => 'c',
            'FROM'  => self::getTable(),
            'WHERE' => ['plugin_grcmanager_risks_id' => $riskId],
        ])->current()['c'];
    }

    /**
     * GLPI Cron entry point, registered via CronTask::Register() in the plugin installer
     * (src/Install/Installer.php), same structure as
     * Nonconformity::cronOverduecapa(). Finds treatment actions whose due date has
     * passed and that are not yet marked done, and raises a real GLPI Notification for each (see
     * OverdueTreatmentActionService, inc/notificationtargetrisktreatmentaction.class.php).
     *
     * @return int 0 if no treatment action was overdue, 1 otherwise
     */
    public static function cronOverduetreatmentaction(CronTask $task): int
    {
        $result = (new OverdueTreatmentActionService())->notify();

        $task->addVolume($result->getNotified());
        $task->log(sprintf(
            __('%d overdue risk treatment action(s), %d notification(s) raised.', 'grcmanager'),
            $result->getDue(),
            $result->getNotified()
        ));

        return $result->getDue() > 0 ? 1 : 0;
    }

    /**
     * Libellé de l'action automatique dans la liste de GLPI.
     *
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === 'overduetreatmentaction'
            ? ['description' => __('Reminds the person in charge of each overdue risk treatment action', 'grcmanager')]
            : [];
    }
}
