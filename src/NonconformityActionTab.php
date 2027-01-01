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
use GlpiPlugin\Grcmanager\Services\Capa\EffectivenessRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use Html;
use Session;

/**
 * Issue #2060 : onglet « Actions » d'une non-conformité : ses actions, puis la vérification de leur
 * efficacité. Écritures par front/nonconformityaction.form.php.
 */
class NonconformityActionTab extends CommonGLPI
{
    /** Saisie refusée, rendue au formulaire une seule fois. */
    private const KEPT_INPUT = 'grcmanager_nonconformity_action_input';

    public const FORM_ACTION = 'action';
    public const FORM_EDIT = 'edit';
    public const FORM_PLAN = 'plan';
    public const FORM_RESULT = 'result';

    public static function getTypeName($nb = 0)
    {
        return __('Actions', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-list-check';
    }

    public static function formUrl(): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/grcmanager/front/nonconformityaction.form.php';
    }

    public static function url(int $findingId): string
    {
        return TabLink::forItem(Nonconformity::class, $findingId, self::class);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof Nonconformity || $item->isNewItem()) {
            return '';
        }
        $count = (bool) ($_SESSION['glpishow_count_on_tabs'] ?? false)
            ? countElementsInTable(NonconformityAction::TABLE, [NonconformityAction::FK => $item->getID()]) : 0;

        return self::createTabEntry(self::getTypeName(), $count, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php ne passe pas par getTabNameForItem() : le droit est revérifié ici. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Nonconformity || $item->isNewItem() || !$item->can($item->getID(), READ)) {
            return false;
        }
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/nonconformity_actions.html.twig',
            self::data($item)
        );

        return true;
    }

    /** @return array<string, mixed> */
    public static function data(Nonconformity $item): array
    {
        $id = (int) $item->getID();
        $today = substr(Session::getCurrentTime(), 0, 10);
        $status = (string) $item->fields['status'];
        $canEdit = (bool) $item->can($id, UPDATE);
        $actions = NonconformityAction::forFinding($id);
        $owner = (int) $item->fields['users_id'];
        $planned = EffectivenessReview::planned($id);
        $history = EffectivenessReview::decorate(EffectivenessReview::concluded($id), $actions, $owner);
        $locked = NonconformityAction::isLocked($item);

        return [
            'finding_id'    => $id,
            'entities_id'   => (int) $item->fields['entities_id'],
            'action_url'    => self::formUrl(),
            'can_edit'      => $canEdit,
            'locked'        => $locked,
            'actions'       => NonconformityAction::decorate(
                $actions,
                !in_array($status, Nonconformity::CLOSED_STATUSES, true),
                $today
            ),
            'unfinished'    => Rules::unfinished($actions),
            'planned'       => $planned === null
                ? null : EffectivenessReview::decorate([$planned], $actions, $owner)[0] + [
                    'overdue' => !$locked && $planned['planned_date'] !== null && $planned['planned_date'] < $today,
                ],
            'history'       => $history,
            'old_verified'  => $locked && $history === [],
            'old_date'      => (string) Html::convDate($item->fields['closure_verification_date'] ?? null),
            'separation'    => EffectivenessReview::separationRequired(),
            'today'         => $today,
            'results'       => EffectivenessReview::results(),
            'new_action'    => self::kept(self::FORM_ACTION, $id) + [
                'action_type' => Rules::TYPE_CORRECTIVE, 'description' => '', 'users_id' => 0, 'due_date' => '',
                'action_status' => TreatmentPlanRules::STATUS_PLANNED, 'documents_id' => 0,
            ],
            'plan'          => self::kept(self::FORM_PLAN, $id) + ($planned ?? [
                'planned_date' => '', 'criterion' => '', 'users_id_reviewer' => 0,
            ]),
            'outcome'       => self::kept(self::FORM_RESULT, $id) + [
                'result' => '', 'comment' => '', 'review_date' => $today, 'mark_verified' => '1',
                'users_id_reviewer' => (int) ($planned['users_id_reviewer'] ?? 0),
            ],
        ] + ($canEdit && !$locked ? self::choices($item) : []);
    }

    /**
     * Listes du formulaire d'une action.
     *
     * @return array<string, mixed>
     */
    public static function choices(Nonconformity $item): array
    {
        return [
            'action_types' => array_map(
                static fn (array $type): string => $type['label'],
                NonconformityAction::types()
            ),
            'statuses'     => RiskTreatmentAction::getStatuses(),
            'documents'    => NonconformityAction::documentChoices($item),
        ];
    }

    /** @param array<string, mixed> $values */
    public static function keep(string $form, int $id, array $values): void
    {
        unset($values['_glpi_csrf_token']);
        $_SESSION[self::KEPT_INPUT] = [
            'form' => $form, 'id' => $id, 'values' => array_filter($values, 'is_scalar'),
        ];
    }

    /** @return array<string, mixed> */
    public static function kept(string $form, int $id): array
    {
        $kept = $_SESSION[self::KEPT_INPUT] ?? null;
        if (!is_array($kept) || ($kept['form'] ?? '') !== $form || ($kept['id'] ?? 0) !== $id) {
            return [];
        }
        unset($_SESSION[self::KEPT_INPUT]);

        return $form === self::FORM_RESULT ? $kept['values'] + ['mark_verified' => ''] : $kept['values'];
    }
}
