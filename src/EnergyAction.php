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

use Document_Item;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Base\EnergyActionBase;
use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyActionRules as Rules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as NumberRules;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\Traits\Iso50001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Log;

/**
 * Issue #1812 : plans d'action énergie (ISO 50001:2018, exigences 6.2 et 10.2), page de la rubrique
 * « Énergie (ISO 50001) ».
 *
 * Une action par fiche : description, usage énergétique et indicateur visés, objectif lié (objectifs
 * communs aux normes, comme ceux des autres plans), responsable, échéance, statut (mêmes statuts que
 * les plans de traitement des risques et les actions de revue de direction : TreatmentPlanRules),
 * gains attendus et constatés en kWh par an, méthode de vérification du résultat. La date de
 * réalisation est posée quand l'action passe à « Fait », comme pour les autres plans d'action.
 *
 * Aucun texte de norme n'est repris. Droits : ceux de la rubrique (SectionRights::ENERGY), l'accès à
 * ISO 50001 et la norme active (Iso50001ScopedTrait), les entités de la session.
 */
class EnergyAction extends EnergyActionBase
{
    use Iso50001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::ENERGY;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '6.2';

    public const OBJECTIVE_FK = 'plugin_grcmanager_objectives_id';

    /** Options de recherche des filtres. */
    public const SEARCH_STATUS = 3;
    public const SEARCH_DUE = 4;

    public static function getTable($classname = null)
    {
        return EnergyTables::ACTIONS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Energy action', 'Energy actions', $nb, 'grcmanager');
    }

    public static function getMenuName()
    {
        return __('Energy action plans', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-checklist';
    }

    /** @return array<string, string> mêmes statuts que les autres plans d'action */
    public static function statusLabels(): array
    {
        return ManagementReviewAction::getStatuses();
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            Rules::STATE_PLANNED        => __('On schedule', 'grcmanager'),
            Rules::STATE_OVERDUE        => __('Overdue', 'grcmanager'),
            Rules::STATE_DONE_TO_VERIFY => __('Done, savings to verify', 'grcmanager'),
            Rules::STATE_VERIFIED       => __('Done, savings verified', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    protected static function fixedFields(): array
    {
        return ['users_id'];
    }

    protected static function selectChoices(): array
    {
        return ['status' => self::statusLabels()];
    }

    /**
     * Normalise et vérifie la saisie ; pose la date de réalisation au passage à « Fait ».
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $input = self::cleanInput($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Name the action.', 'grcmanager'));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        $errors = [
            Rules::ERROR_NEGATIVE     => __('The savings cannot be negative.', 'grcmanager'),
            Rules::ERROR_OUT_OF_RANGE => __('This value is too large.', 'grcmanager'),
        ];
        $error = Rules::error($merged);
        $message = $error !== '' ? $errors[$error] : $this->unreadableLinkMessage($input, [
            EnergyUse::FK        => [EnergyUse::class, __('Choose an energy use you can view.', 'grcmanager')],
            EnergyIndicator::FK  => [EnergyIndicator::class, __('Choose an indicator you can view.', 'grcmanager')],
            self::OBJECTIVE_FK   => [Objective::class, __('Choose an objective you can view.', 'grcmanager')],
            'nonconformities_id' => [Nonconformity::class, __('Choose a nonconformity you can view.', 'grcmanager')],
        ]);
        if ($message !== '') {
            return self::refuse($message);
        }
        $done = Rules::status($merged['status'] ?? '') === TreatmentPlanRules::STATUS_DONE;
        if (!$done) {
            $input['done_date'] = null;
        } elseif (NumberRules::date($merged['done_date'] ?? null) === null) {
            $input['done_date'] = CalibrationPlan::today();
        }

        return $input;
    }

    /**
     * Saisie remise en forme : textes coupés, statut, nombres, dates, identifiants.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function cleanInput(array $input, bool $isAdd): array
    {
        if (array_key_exists('name', $input)) {
            $input['name'] = mb_substr(trim((string) $input['name']), 0, 255);
        }
        if ($isAdd || array_key_exists('status', $input)) {
            $input['status'] = Rules::status($input['status'] ?? '');
        }
        foreach (['expected_savings', 'verified_savings'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = NumberRules::number($input[$field]);
            }
        }
        foreach (['due_date', 'done_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = NumberRules::date($input[$field]);
            }
        }
        $links = [EnergyUse::FK, EnergyIndicator::FK, self::OBJECTIVE_FK, 'users_id_owner', 'nonconformities_id'];
        foreach (array_intersect($links, array_keys($input)) as $field) {
            $input[$field] = AspectRules::id($input[$field]);
        }

        return $input;
    }

    /**
     * Crée la non-conformité de l'action (en retard, gain non obtenu), rattachée à ISO 50001 (6.2),
     * une seule fois, et l'y lie.
     *
     * @return int identifiant de la non-conformité, 0 si refusé
     */
    public function createNonconformity(): int
    {
        if (!$this->canCreateNonconformity()) {
            return 0;
        }
        $fields = $this->fields;
        $state = Rules::state($fields, CalibrationPlan::today());
        $lines = [sprintf(__('State: %s', 'grcmanager'), self::stateLabels()[$state])];
        $due = NumberRules::date($fields['due_date'] ?? null);
        if ($due !== null) {
            $lines[] = sprintf(__('Due date: %s', 'grcmanager'), Html::convDate($due));
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Energy action: %s', 'grcmanager'), (string) $fields['name']),
            $lines,
            (int) $fields['users_id_owner']
        );
    }

    // ------------------------------------------------------------------
    // Fiche
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function showForm($ID, array $options = [])
    {
        $this->initForm($ID, $options);
        if ($this->isNewItem()) {
            // Usage et indicateur repris de l'adresse (boutons de leurs fiches) seulement s'ils sont lisibles.
            FormPreset::forget($this, ['nonconformities_id', self::OBJECTIVE_FK]);
            $indicatorId = FormPreset::readableId(EnergyIndicator::class, (int) ($options[EnergyIndicator::FK] ?? 0));
            $useId = FormPreset::readableId(EnergyUse::class, (int) ($options[EnergyUse::FK] ?? 0));
            if ($indicatorId > 0 && $useId === 0) {
                $indicator = new EnergyIndicator();
                $indicator->getFromDB($indicatorId);
                $useId = FormPreset::readableId(EnergyUse::class, (int) $indicator->fields[EnergyUse::FK]);
            }
            $this->fields[EnergyIndicator::FK] = $indicatorId;
            $this->fields[EnergyUse::FK] = $useId;
            $this->fields['status'] = TreatmentPlanRules::STATUS_PLANNED;
        }
        $fields = $this->fields;
        $state = Rules::state($fields, CalibrationPlan::today());
        $useId = (int) ($fields[EnergyUse::FK] ?? 0);
        $indicatorId = (int) ($fields[EnergyIndicator::FK] ?? 0);
        $objectiveId = (int) ($fields[self::OBJECTIVE_FK] ?? 0);
        $ncId = (int) ($fields['nonconformities_id'] ?? 0);
        $done = NumberRules::date($fields['done_date'] ?? null);

        TemplateRenderer::getInstance()->display('@grcmanager/energy_action_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'use_fk'          => EnergyUse::FK,
            'indicator_fk'    => EnergyIndicator::FK,
            'objective_fk'    => self::OBJECTIVE_FK,
            'use_label'       => EnergyUse::getTypeName(1),
            'indicator_label' => EnergyIndicator::getTypeName(1),
            'objective_label' => Objective::getTypeName(1),
            'uses'            => EnergyUse::linkChoices(EnergyUse::class, $useId),
            'use'             => EnergyUse::linked(EnergyUse::class, $useId),
            'indicators'      => EnergyUse::linkChoices(EnergyIndicator::class, $indicatorId),
            'indicator'       => EnergyUse::linked(EnergyIndicator::class, $indicatorId),
            'objectives'      => EnvironmentalIndicator::objectiveChoices($objectiveId),
            'objective'       => EnvironmentalIndicator::linkedObjective($objectiveId),
            'can_objectives'  => (bool) Objective::canView(),
            'statuses'        => self::statusLabels(),
            'state_label'     => self::stateLabels()[$state],
            'state_style'     => Rules::stateStyle($state),
            'done_date'       => $done === null ? '' : Html::convDate($done),
            'nonconformities' => NonconformingOutput::nonconformityChoices($ncId),
            'nc'              => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'   => $this->canCreateNonconformity(),
        ]);

        return true;
    }

    // ------------------------------------------------------------------
    // Recherche, liste et indicateurs
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $decimal = ['massiveaction' => false];

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            self::columnOption(1, 'name', self::getTypeName(1), 'itemlink'),
            self::columnOption(2, 'id', __('ID'), 'number'),
            self::columnOption(self::SEARCH_STATUS, 'status', __('Status'), 'specific'),
            self::columnOption(self::SEARCH_DUE, 'due_date', __('Due date', 'grcmanager'), 'date'),
            [
                'id' => 5, 'table' => EnergyUse::getTable(), 'field' => 'name',
                'linkfield' => EnergyUse::FK, 'name' => EnergyUse::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            [
                'id' => 6, 'table' => EnergyIndicator::getTable(), 'field' => 'name',
                'linkfield' => EnergyIndicator::FK, 'name' => EnergyIndicator::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            self::columnOption(
                7,
                'expected_savings',
                __('Expected savings (kWh per year)', 'grcmanager'),
                'decimal',
                $decimal
            ),
            self::columnOption(
                8,
                'verified_savings',
                __('Verified savings (kWh per year)', 'grcmanager'),
                'decimal',
                $decimal
            ),
            self::columnOption(9, 'done_date', __('Done on', 'grcmanager'), 'date'),
            [
                'id' => 10, 'table' => Objective::getTable(), 'field' => 'title',
                'linkfield' => self::OBJECTIVE_FK, 'name' => Objective::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            ...self::followUpOptions(11, __('Responsible for the action', 'grcmanager')),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'status') {
            $status = Rules::status($value);
            $style = match ($status) {
                TreatmentPlanRules::STATUS_DONE        => ['color' => 'green', 'icon' => 'ti-circle-check'],
                TreatmentPlanRules::STATUS_IN_PROGRESS => ['color' => 'blue', 'icon' => 'ti-progress'],
                default                                => ['color' => 'secondary', 'icon' => 'ti-calendar-event'],
            };

            return self::badge(self::statusLabels()[$status] ?? $status, $style);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Compteurs, entités de la session : actions ouvertes, en retard, faites sans gain constaté,
     * gains attendus des actions ouvertes et gains constatés (kWh par an). Rien sans le droit.
     *
     * @return array{open: int, overdue: int, to_verify: int, expected_kwh: float, verified_kwh: float}
     */
    public static function indicators(): array
    {
        if (!self::canView()) {
            return ['open' => 0, 'overdue' => 0, 'to_verify' => 0, 'expected_kwh' => 0.0, 'verified_kwh' => 0.0];
        }
        $open = ['NOT' => ['status' => TreatmentPlanRules::STATUS_DONE]];
        $done = ['status' => TreatmentPlanRules::STATUS_DONE];

        return [
            'open'         => self::countIn($open),
            'overdue'      => self::countIn($open + ['due_date' => ['<', CalibrationPlan::today()]]),
            'to_verify'    => self::countIn($done + ['verified_savings' => null]),
            'expected_kwh' => self::sumIn('expected_savings', $open),
            'verified_kwh' => self::sumIn('verified_savings', $done),
        ];
    }

    /** @param array<int|string, mixed> $where */
    private static function countIn(array $where): int
    {
        global $DB;

        $table = self::getTable();
        $row = $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => $table,
            'WHERE' => array_merge($where, EntityPerimeter::criteria($table)),
        ])->current();

        return (int) ($row['cpt'] ?? 0);
    }

    /** @param array<int|string, mixed> $where */
    private static function sumIn(string $field, array $where): float
    {
        global $DB;

        $table = self::getTable();
        $row = $DB->request([
            'SELECT' => ['SUM' => $field . ' AS total'],
            'FROM'   => $table,
            'WHERE'  => array_merge($where, EntityPerimeter::criteria($table)),
        ])->current();

        return (float) ($row['total'] ?? 0);
    }

    /** Liste filtrée : actions ouvertes en retard. */
    public static function overdueUrl(): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'reset'    => 'reset',
            'criteria' => [
                [
                    'field' => self::SEARCH_STATUS, 'searchtype' => 'notequals',
                    'value' => TreatmentPlanRules::STATUS_DONE,
                ],
                [
                    'link'  => 'AND', 'field' => self::SEARCH_DUE, 'searchtype' => 'lessthan',
                    'value' => CalibrationPlan::today(),
                ],
            ],
        ]);
    }

    /** Encadré de la liste : actions ouvertes, en retard, à vérifier, gains attendus et constatés. */
    public static function showOverview(): void
    {
        $counts = self::indicators();

        TemplateRenderer::getInstance()->display('@grcmanager/energy_action_overview.html.twig', [
            'counts'       => $counts,
            'expected_kwh' => EnvironmentalIndicator::formatNumber($counts['expected_kwh']),
            'verified_kwh' => EnvironmentalIndicator::formatNumber($counts['verified_kwh']),
            'overdue_url'  => self::overdueUrl(),
            'add_url'      => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /**
     * Carte « Actions énergie en retard ». Vide sans le droit de la rubrique, l'accès à ISO 50001 ou
     * la norme active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function overdueCard(array $params = []): array
    {
        $visible = self::canView();

        return [
            'number' => $visible ? self::indicators()['overdue'] : 0,
            'url'    => $visible ? self::overdueUrl() : '',
            'label'  => $params['label'] ?? __('Overdue energy actions', 'grcmanager'),
            'icon'   => 'ti ti-checklist',
        ];
    }
}
