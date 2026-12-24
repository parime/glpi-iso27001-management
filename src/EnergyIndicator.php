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
use GlpiPlugin\Grcmanager\Compat\Base\EnergyIndicatorBase;
use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyIndicatorRules as EnergyRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso50001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Location;
use Log;
use Session;

/**
 * Issue #1812 : indicateurs de performance énergétique (IPÉ) et situation énergétique de référence
 * (ISO 50001:2018, exigences 6.4, 6.5 et 9.1.1), page de la rubrique « Énergie (ISO 50001) ».
 *
 * Un indicateur par fiche : usage énergétique suivi, unité, sens attendu, situation de référence
 * (valeur et période), variables pertinentes et normalisation, cible et son échéance, périodicité de
 * mesure, dernière valeur et sa date, source des données et plan de collecte (6.6), objectif lié.
 * Mêmes règles de mesure que les indicateurs environnementaux d'ISO 14001 (EnvironmentalIndicatorRules) :
 * une nouvelle valeur garde la précédente (évolution) et s'ajoute aux mesures de l'objectif lié quand
 * la session peut le modifier ; prochaine mesure et cible atteinte recalculées à chaque
 * enregistrement. L'écart à la référence est affiché en pourcentage.
 *
 * Aucun texte de norme n'est repris. Droits : ceux de la rubrique (SectionRights::ENERGY), l'accès à
 * ISO 50001 et la norme active (Iso50001ScopedTrait), les entités de la session.
 */
class EnergyIndicator extends EnergyIndicatorBase
{
    use Iso50001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::ENERGY;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '9.1.1';

    public const FK = 'energyindicators_id';
    public const OBJECTIVE_FK = 'plugin_grcmanager_objectives_id';

    /** Options de recherche des filtres. */
    public const SEARCH_NEXT = 3;
    public const SEARCH_REACHED = 5;

    /** Plus grande valeur reprise dans les mesures d'un objectif (colonne decimal(10,2)). */
    private const OBJECTIVE_MAX = 99999999.99;

    /** Nouvelle valeur datée apportée par le dernier ajout ou la dernière modification. */
    private bool $newMeasure = false;

    public static function getTable($classname = null)
    {
        return EnergyTables::INDICATORS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Energy performance indicator', 'Energy performance indicators', $nb, 'grcmanager');
    }

    public static function getMenuName()
    {
        return __('Energy performance indicators', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-chart-line';
    }

    /**
     * Libellés de la colonne target_reached (0 ou 1) : PHP range les clés '1' et '0' en entiers.
     *
     * @return array<int, string>
     */
    private static function reachedLabels(): array
    {
        return [1 => __('Target reached', 'grcmanager'), 0 => __('Target not reached', 'grcmanager')];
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
        return [
            'direction'      => EnvironmentalIndicator::directionLabels(),
            'target_reached' => self::reachedLabels(),
        ];
    }

    /**
     * Normalise et vérifie la saisie ; garde la valeur précédente quand une nouvelle valeur arrive,
     * puis recalcule la prochaine mesure et l'atteinte de la cible.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function checkInput(array $input, bool $isAdd): array|false
    {
        $this->newMeasure = false;
        $input = self::cleanInput($input, $isAdd);
        if (($isAdd || array_key_exists('name', $input)) && ($input['name'] ?? '') === '') {
            return self::refuse(__('Name the indicator.', 'grcmanager'));
        }
        $merged = $input + ($isAdd ? [] : $this->fields);
        $errors = [
            Rules::ERROR_MEASURE_FUTURE        => __(
                'The date of the measurement cannot be in the future.',
                'grcmanager'
            ),
            Rules::ERROR_VALUE_WITHOUT_DATE    => __('Give the date of the measurement with its value.', 'grcmanager'),
            Rules::ERROR_DATE_WITHOUT_VALUE    => __('Give the value of the measurement with its date.', 'grcmanager'),
            Rules::ERROR_OUT_OF_RANGE          => __('This value is too large.', 'grcmanager'),
            EnergyRules::ERROR_BASELINE_PERIOD => __('The baseline period must start before it ends.', 'grcmanager'),
            EnergyRules::ERROR_BASELINE_FUTURE => __('The baseline period cannot be in the future.', 'grcmanager'),
        ];
        $error = EnergyRules::error($merged, CalibrationPlan::today());
        $message = $error !== '' ? $errors[$error] : $this->unreadableLinkMessage($input, [
            EnergyUse::FK        => [EnergyUse::class, __('Choose an energy use you can view.', 'grcmanager')],
            self::OBJECTIVE_FK   => [Objective::class, __('Choose an objective you can view.', 'grcmanager')],
            'locations_id'       => [Location::class, __('Choose a location you can view.', 'grcmanager')],
            'nonconformities_id' => [Nonconformity::class, __('Choose a nonconformity you can view.', 'grcmanager')],
        ]);
        if ($message !== '') {
            return self::refuse($message);
        }
        $this->newMeasure = $this->isNewMeasure($merged, $isAdd);
        if ($this->newMeasure && !$isAdd) {
            $input['previous_value'] = Rules::number($this->fields['last_value'] ?? null);
        }
        $input['next_measure_date'] = Rules::nextMeasure(
            Rules::date($merged['last_measure_date'] ?? null),
            Rules::months($merged['measure_months'] ?? null)
        );
        $input['target_reached'] = Rules::targetReached($merged);

        return $input;
    }

    /**
     * Une valeur datée arrive-t-elle (ajout avec une valeur, ou valeur ou date changée) ?
     *
     * @param array<string, mixed> $merged
     */
    private function isNewMeasure(array $merged, bool $isAdd): bool
    {
        $value = Rules::number($merged['last_value'] ?? null);
        $date = Rules::date($merged['last_measure_date'] ?? null);
        if ($value === null || $date === null) {
            return false;
        }
        if ($isAdd) {
            return true;
        }
        $before = Rules::number($this->fields['last_value'] ?? null);

        return $date !== Rules::date($this->fields['last_measure_date'] ?? null)
            || $before === null
            || abs($before - $value) >= 0.0005;
    }

    /**
     * Saisie remise en forme : textes coupés, sens, nombres, périodicité, dates, identifiants.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function cleanInput(array $input, bool $isAdd): array
    {
        foreach (['name' => 255, 'unit' => 64] as $field => $length) {
            if (array_key_exists($field, $input)) {
                $input[$field] = mb_substr(trim((string) $input[$field]), 0, $length);
            }
        }
        if ($isAdd || array_key_exists('direction', $input)) {
            $input['direction'] = Rules::direction($input['direction'] ?? '');
        }
        if ($isAdd || array_key_exists('measure_months', $input)) {
            $input['measure_months'] = Rules::months($input['measure_months'] ?? null);
        }
        foreach (['baseline_value', 'target_value', 'last_value'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::number($input[$field]);
            }
        }
        foreach (['baseline_start', 'baseline_end', 'target_date', 'last_measure_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        $links = [EnergyUse::FK, self::OBJECTIVE_FK, 'locations_id', 'users_id_owner', 'nonconformities_id'];
        foreach (array_intersect($links, array_keys($input)) as $field) {
            $input[$field] = AspectRules::id($input[$field]);
        }
        // Calculés à chaque enregistrement, jamais saisis.
        unset($input['previous_value'], $input['next_measure_date'], $input['target_reached']);

        return $input;
    }

    public function post_addItem()
    {
        $this->addObjectiveMeasurement();
    }

    public function post_updateItem($history = true)
    {
        $this->addObjectiveMeasurement();
    }

    /** Indicateur supprimé : les plans d'action qui le citaient ne le citent plus. */
    public function cleanDBonPurge()
    {
        global $DB;

        $DB->update(EnergyTables::ACTIONS, [self::FK => 0], [self::FK => (int) $this->getID()]);
    }

    /** Objectif supprimé : les indicateurs et les plans d'action énergie ne le citent plus. */
    public static function forgetObjective(int $objectiveId): void
    {
        global $DB;

        foreach ([EnergyTables::INDICATORS, EnergyTables::ACTIONS] as $table) {
            $DB->update($table, [self::OBJECTIVE_FK => 0], [self::OBJECTIVE_FK => $objectiveId]);
        }
    }

    /**
     * Nouvelle valeur : ajoutée aux mesures de l'objectif lié si la session peut modifier cet objectif
     * (mêmes contrôles que la saisie d'une mesure depuis l'objectif).
     */
    private function addObjectiveMeasurement(): void
    {
        if (!$this->newMeasure) {
            return;
        }
        $this->newMeasure = false;
        $objectiveId = (int) ($this->fields[self::OBJECTIVE_FK] ?? 0);
        $value = Rules::number($this->fields['last_value'] ?? null);
        $objective = new Objective();
        if (
            $objectiveId <= 0 || $value === null || abs($value) > self::OBJECTIVE_MAX
            || !$objective->getFromDB($objectiveId) || !$objective->can($objectiveId, UPDATE)
        ) {
            return;
        }
        $added = (new ObjectiveMeasurement())->add([
            'plugin_grcmanager_objectives_id' => $objectiveId,
            'measurement_date'                => (string) $this->fields['last_measure_date'],
            'value'                           => round($value, 2),
            'comment'                         => sprintf(
                __('Energy performance indicator: %s', 'grcmanager'),
                (string) $this->fields['name']
            ),
        ]);
        if ($added) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Measurement added to the objective %s.', 'grcmanager'),
                (string) $objective->fields['title']
            )));
        }
    }

    /**
     * Crée la non-conformité de l'indicateur (cible manquée, mesure non faite), rattachée à
     * ISO 50001 (9.1.1), une seule fois, et l'y lie.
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
        $unit = (string) ($fields['unit'] ?? '');
        $lines = [sprintf(__('State: %s', 'grcmanager'), EnvironmentalIndicator::stateLabels()[$state])];
        foreach (
            [
                'last_value'     => __('Last value: %s', 'grcmanager'),
                'baseline_value' => __('Baseline: %s', 'grcmanager'),
                'target_value'   => __('Target: %s', 'grcmanager'),
            ] as $field => $format
        ) {
            $number = Rules::number($fields[$field] ?? null);
            if ($number !== null) {
                $lines[] = sprintf($format, trim(EnvironmentalIndicator::formatNumber($number) . ' ' . $unit));
            }
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Energy performance indicator: %s', 'grcmanager'), (string) $fields['name']),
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
            // Usage repris de l'adresse (bouton de la fiche de l'usage) seulement s'il est lisible.
            FormPreset::forget($this, ['nonconformities_id', self::OBJECTIVE_FK]);
            $useId = FormPreset::readableId(EnergyUse::class, (int) ($options[EnergyUse::FK] ?? 0));
            $this->fields[EnergyUse::FK] = $useId;
            $this->fields['measure_months'] = Rules::DEFAULT_MONTHS;
            $this->fields['direction'] = Rules::DIRECTION_DECREASE;
            $this->fields['unit'] = 'kWh';
            if ($useId > 0) {
                $use = new EnergyUse();
                $use->getFromDB($useId);
                $this->fields['locations_id'] = (int) $use->fields['locations_id'];
            }
        }
        $fields = $this->fields;
        $state = Rules::state($fields, CalibrationPlan::today());
        $trend = Rules::trend($fields);
        $useId = (int) ($fields[EnergyUse::FK] ?? 0);
        $objectiveId = (int) ($fields[self::OBJECTIVE_FK] ?? 0);
        $ncId = (int) ($fields['nonconformities_id'] ?? 0);
        $next = Rules::date($fields['next_measure_date'] ?? null);
        $previous = Rules::number($fields['previous_value'] ?? null);
        $change = EnergyRules::changeFromBaseline($fields);

        TemplateRenderer::getInstance()->display('@grcmanager/energy_indicator_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'use_fk'          => EnergyUse::FK,
            'objective_fk'    => self::OBJECTIVE_FK,
            'use_label'       => EnergyUse::getTypeName(1),
            'objective_label' => Objective::getTypeName(1),
            'uses'            => EnergyUse::linkChoices(EnergyUse::class, $useId),
            'use'             => EnergyUse::linked(EnergyUse::class, $useId),
            'objectives'      => EnvironmentalIndicator::objectiveChoices($objectiveId),
            'objective'       => EnvironmentalIndicator::linkedObjective($objectiveId),
            'can_objectives'  => (bool) Objective::canView(),
            'directions'      => EnvironmentalIndicator::directionLabels(),
            'max_months'      => Rules::MAX_MONTHS,
            'state_label'     => EnvironmentalIndicator::stateLabels()[$state],
            'state_style'     => Rules::stateStyle($state),
            'trend_label'     => EnvironmentalIndicator::trendLabels()[$trend] ?? '',
            'trend_style'     => Rules::trendStyle($trend),
            'change'          => $change === null ? '' : sprintf('%+d %%', $change),
            'change_style'    => $change === null ? '' : self::changeColor($change, (string) $fields['direction']),
            'previous_value'  => $previous === null ? '' : EnvironmentalIndicator::formatNumber($previous),
            'next_measure'    => $next === null ? '' : Html::convDate($next),
            'can_locations'   => (bool) Location::canView(),
            'location_label'  => Location::getTypeName(1),
            'nonconformities' => NonconformingOutput::nonconformityChoices($ncId),
            'nc'              => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'   => $this->canCreateNonconformity(),
            'action_url'      => !$this->isNewItem() && EnergyAction::canCreate()
                ? EnergyAction::getFormURL() . '?' . http_build_query([self::FK => (int) $this->getID()])
                : '',
        ]);

        return true;
    }

    /** Couleur de l'écart à la référence : vert s'il va dans le sens attendu. */
    private static function changeColor(int $change, string $direction): string
    {
        if ($change === 0) {
            return 'secondary';
        }

        return ($change > 0) === (Rules::direction($direction) === Rules::DIRECTION_INCREASE) ? 'green' : 'red';
    }

    // ------------------------------------------------------------------
    // Recherche, liste et indicateurs
    // ------------------------------------------------------------------

    public function rawSearchOptions()
    {
        $decimal = ['massiveaction' => false];

        return [
            ['id' => 'common', 'name' => self::getTypeName(1)],
            self::columnOption(1, 'name', __('Indicator', 'grcmanager'), 'itemlink'),
            self::columnOption(2, 'id', __('ID'), 'number'),
            self::columnOption(self::SEARCH_NEXT, 'next_measure_date', __('Next measurement', 'grcmanager'), 'date'),
            [
                'id' => 4, 'table' => EnergyUse::getTable(), 'field' => 'name',
                'linkfield' => EnergyUse::FK, 'name' => EnergyUse::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            self::columnOption(self::SEARCH_REACHED, 'target_reached', __('Target', 'grcmanager'), 'specific'),
            self::columnOption(6, 'last_value', __('Last value', 'grcmanager'), 'decimal', $decimal),
            self::columnOption(7, 'unit', __('Unit', 'grcmanager'), 'string'),
            self::columnOption(8, 'last_measure_date', __('Measured on', 'grcmanager'), 'date'),
            self::columnOption(9, 'target_value', __('Target value', 'grcmanager'), 'decimal', $decimal),
            self::columnOption(10, 'baseline_value', __('Energy baseline', 'grcmanager'), 'decimal', $decimal),
            self::columnOption(11, 'direction', __('Expected direction', 'grcmanager'), 'specific'),
            self::columnOption(12, 'target_date', __('Target date', 'grcmanager'), 'date'),
            self::columnOption(13, 'data_source', __('Data source and collection plan', 'grcmanager'), 'text'),
            [
                'id' => 14, 'table' => Objective::getTable(), 'field' => 'title',
                'linkfield' => self::OBJECTIVE_FK, 'name' => Objective::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            ...self::followUpOptions(15, __('Responsible for the measurement', 'grcmanager')),
        ];
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $value = is_array($values) ? ($values[$field] ?? '') : $values;
        if ($field === 'target_reached') {
            if ($value === null || $value === '') {
                return '';
            }
            $state = (int) $value === 1 ? Rules::STATE_ON_TARGET : Rules::STATE_OFF_TARGET;

            return self::badge(EnvironmentalIndicator::stateLabels()[$state], Rules::stateStyle($state));
        }
        if ($field === 'direction') {
            return htmlescape(EnvironmentalIndicator::directionLabels()[Rules::direction($value)]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Compteurs, entités de la session : indicateurs, jamais mesurés, mesure en retard, cible non
     * atteinte (mesure à jour), sans situation de référence. Rien sans le droit.
     *
     * @return array{total: int, never: int, overdue: int, off_target: int, no_baseline: int}
     */
    public static function indicators(): array
    {
        $keys = ['total', 'never', 'overdue', 'off_target', 'no_baseline'];
        if (!self::canView()) {
            return array_fill_keys($keys, 0);
        }
        $today = CalibrationPlan::today();

        return [
            'total'       => self::countIn([]),
            'never'       => self::countIn(['last_measure_date' => null]),
            'overdue'     => self::countIn(['next_measure_date' => ['<', $today]]),
            'off_target'  => self::countIn(['target_reached' => 0, 'next_measure_date' => ['>=', $today]]),
            'no_baseline' => self::countIn(['baseline_value' => null]),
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

    /** Encadré de la liste : mesures à faire, cibles non atteintes, indicateurs sans référence. */
    public static function showOverview(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/energy_indicator_overview.html.twig', [
            'counts'  => self::indicators(),
            'due_url' => self::dueUrl(),
            'off_url' => self::getSearchURL() . '?' . http_build_query([
                'reset'    => 'reset',
                'criteria' => [['field' => self::SEARCH_REACHED, 'searchtype' => 'equals', 'value' => '0']],
            ]),
            'add_url' => self::canCreate() ? self::getFormURL() : '',
        ]);
    }

    /** Liste des indicateurs jamais mesurés (pas de prochaine mesure) ou en retard. */
    public static function dueUrl(): string
    {
        return self::getSearchURL() . '?' . http_build_query([
            'reset'    => 'reset',
            'criteria' => [
                ['field' => self::SEARCH_NEXT, 'searchtype' => 'contains', 'value' => 'NULL'],
                [
                    'link'  => 'OR', 'field' => self::SEARCH_NEXT, 'searchtype' => 'lessthan',
                    'value' => CalibrationPlan::today(),
                ],
            ],
        ]);
    }

    /**
     * Carte « Indicateurs énergétiques à mesurer » : jamais mesurés ou en retard. Vide sans le droit
     * de la rubrique, l'accès à ISO 50001 ou la norme active.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function measuresDueCard(array $params = []): array
    {
        $counts = self::indicators();

        return [
            'number' => $counts['never'] + $counts['overdue'],
            'url'    => self::canView() ? self::dueUrl() : '',
            'label'  => $params['label'] ?? __('Energy indicators to measure', 'grcmanager'),
            'icon'   => 'ti ti-chart-line',
        ];
    }
}
