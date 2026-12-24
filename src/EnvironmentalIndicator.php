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
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Compat\Base\EnvironmentalIndicatorBase;
use GlpiPlugin\Grcmanager\Install\EnvironmentalIndicatorTables;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalAspectRules as AspectRules;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as Rules;
use GlpiPlugin\Grcmanager\Traits\Iso14001ScopedTrait;
use GlpiPlugin\Grcmanager\Traits\QualityRegisterTrait;
use Html;
use Location;
use Log;
use Session;

/**
 * Issue #1506 (lot 3) : indicateurs de performance environnementale rattachés aux objectifs
 * (ISO 14001, exigences 6.2 et 9.1.1), page de la rubrique « Environnement (ISO 14001) ».
 *
 * Un indicateur par fiche : domaine (indicateurs de base EMAS), unité, sens attendu (baisse ou hausse),
 * aspect environnemental suivi, objectif lié (objectifs communs aux normes, lus avec leurs propres
 * droits), valeur de départ, cible, périodicité de mesure, dernière valeur et sa date. Une nouvelle
 * valeur garde la précédente (évolution) et s'ajoute aux mesures de l'objectif lié quand la session
 * peut modifier cet objectif : la trajectoire de l'objectif reste l'historique des mesures. La
 * prochaine mesure et l'atteinte de la cible sont recalculées à chaque enregistrement (filtres de la
 * liste).
 *
 * Sources publiques et choix par défaut : EnvironmentalIndicatorRules (règlement EMAS, annexe IV).
 * Aucun texte de norme n'est repris. Droits : ceux de la rubrique (SectionRights::ENVIRONMENT),
 * l'accès à ISO 14001 et la norme active (Iso14001ScopedTrait), les entités de la session.
 */
class EnvironmentalIndicator extends EnvironmentalIndicatorBase
{
    use Iso14001ScopedTrait;
    use QualityRegisterTrait;

    public const RIGHTNAME = SectionRights::ENVIRONMENT;

    /** Exigence de la norme reprise dans la non-conformité créée. */
    public const CLAUSE = '9.1.1';

    public const ASPECT_FK = 'environmentalaspects_id';
    public const OBJECTIVE_FK = 'plugin_grcmanager_objectives_id';

    /** Options de recherche des filtres. */
    public const SEARCH_NEXT = 3;
    public const SEARCH_AREA = 4;
    public const SEARCH_REACHED = 5;

    /** Plus grande valeur reprise dans les mesures d'un objectif (colonne decimal(10,2)). */
    private const OBJECTIVE_MAX = 99999999.99;

    /** Nouvelle valeur datée apportée par le dernier ajout ou la dernière modification. */
    private bool $newMeasure = false;

    public static function getTable($classname = null)
    {
        return EnvironmentalIndicatorTables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Environmental indicator', 'Environmental indicators', $nb, 'grcmanager');
    }

    public static function getMenuName()
    {
        return __('Environmental performance indicators', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-chart-line';
    }

    // ------------------------------------------------------------------
    // Libellés
    // ------------------------------------------------------------------

    /** @return array<string, string> */
    public static function areaLabels(): array
    {
        return [
            Rules::AREA_ENERGY       => __('Energy', 'grcmanager'),
            Rules::AREA_MATERIALS    => __('Materials', 'grcmanager'),
            Rules::AREA_WATER        => __('Water', 'grcmanager'),
            Rules::AREA_WASTE        => __('Waste', 'grcmanager'),
            Rules::AREA_BIODIVERSITY => __('Land use and biodiversity', 'grcmanager'),
            Rules::AREA_EMISSIONS    => __('Emissions (greenhouse gases, air)', 'grcmanager'),
            Rules::AREA_OTHER        => __('Other', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function directionLabels(): array
    {
        return [
            Rules::DIRECTION_DECREASE => __('Lower is better', 'grcmanager'),
            Rules::DIRECTION_INCREASE => __('Higher is better', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function stateLabels(): array
    {
        return [
            Rules::STATE_NO_DATA    => __('Never measured', 'grcmanager'),
            Rules::STATE_OVERDUE    => __('Measurement overdue', 'grcmanager'),
            Rules::STATE_OFF_TARGET => __('Target not reached', 'grcmanager'),
            Rules::STATE_ON_TARGET  => __('Target reached', 'grcmanager'),
            Rules::STATE_NO_TARGET  => __('No numeric target', 'grcmanager'),
        ];
    }

    /** @return array<string, string> évolutions affichées (rien sans deux mesures) */
    public static function trendLabels(): array
    {
        return [
            Rules::TREND_BETTER => __('Better than the previous measurement', 'grcmanager'),
            Rules::TREND_WORSE  => __('Worse than the previous measurement', 'grcmanager'),
            Rules::TREND_STABLE => __('Same as the previous measurement', 'grcmanager'),
        ];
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
            'area'           => self::areaLabels(),
            'direction'      => self::directionLabels(),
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
            Rules::ERROR_MEASURE_FUTURE     => __('The date of the measurement cannot be in the future.', 'grcmanager'),
            Rules::ERROR_VALUE_WITHOUT_DATE => __('Give the date of the measurement with its value.', 'grcmanager'),
            Rules::ERROR_DATE_WITHOUT_VALUE => __('Give the value of the measurement with its date.', 'grcmanager'),
            Rules::ERROR_OUT_OF_RANGE       => __('This value is too large.', 'grcmanager'),
        ];
        $error = Rules::error($merged, CalibrationPlan::today());
        $message = $error !== '' ? $errors[$error] : $this->unreadableLinkMessage($input, [
            self::ASPECT_FK      => [
                EnvironmentalAspect::class,
                __('Choose an environmental aspect you can view.', 'grcmanager'),
            ],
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
     * Saisie remise en forme : textes coupés, listes fermées, nombres, périodicité, dates, identifiants.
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
        if ($isAdd || array_key_exists('area', $input)) {
            $input['area'] = Rules::area($input['area'] ?? '');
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
        foreach (['baseline_date', 'last_measure_date'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = Rules::date($input[$field]);
            }
        }
        $links = [self::ASPECT_FK, self::OBJECTIVE_FK, 'locations_id', 'users_id_owner', 'nonconformities_id'];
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
                __('Environmental indicator: %s', 'grcmanager'),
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

    // ------------------------------------------------------------------
    // Objets liés
    // ------------------------------------------------------------------

    /**
     * Objectifs que la session peut lire (entités et normes), avec l'objectif déjà lié.
     *
     * @return array<int, string>
     */
    public static function objectiveChoices(int $current = 0): array
    {
        global $DB;

        $choices = [0 => Dropdown::EMPTY_VALUE];
        if (!Objective::canView()) {
            return $choices;
        }
        $table = Objective::getTable();
        $criteria = [
            'SELECT' => ['id', 'title'],
            'FROM'   => $table,
            'WHERE'  => ItemStandard::perimeter(Objective::class, $table),
            'ORDER'  => ['title ASC'],
            'LIMIT'  => 500,
        ];
        foreach ($DB->request($criteria) as $row) {
            $choices[(int) $row['id']] = (string) $row['title'];
        }
        $linked = self::linkedObjective($current);
        if ($linked !== null) {
            $choices[$current] = $linked['name'];
        }

        return $choices;
    }

    /**
     * Objectif lié lisible par la session : titre, adresse et cible ; null sinon.
     *
     * @return array{name: string, url: string, target: string}|null
     */
    public static function linkedObjective(int $id): ?array
    {
        if (FormPreset::readableId(Objective::class, $id) === 0) {
            return null;
        }
        $objective = new Objective();
        $objective->getFromDB($id);
        $targetValue = Rules::number($objective->fields['target_value'] ?? null);
        $parts = array_filter([
            $targetValue === null ? '' : self::formatNumber($targetValue),
            trim((string) ($objective->fields['target_description'] ?? '')),
        ], static fn (string $part): bool => $part !== '');

        return [
            'name'   => (string) $objective->fields['title'],
            'url'    => Objective::getFormURLWithID($id),
            'target' => implode(' - ', $parts),
        ];
    }

    /** Aspect supprimé : les indicateurs qui le suivaient ne le citent plus. */
    public static function forgetAspect(EnvironmentalAspect $aspect): void
    {
        global $DB;

        $DB->update(self::getTable(), [self::ASPECT_FK => 0], [self::ASPECT_FK => (int) $aspect->getID()]);
    }

    /** Objectif supprimé : les indicateurs qui y étaient rattachés ne le citent plus. */
    public static function forgetObjective(int $objectiveId): void
    {
        global $DB;

        $DB->update(self::getTable(), [self::OBJECTIVE_FK => 0], [self::OBJECTIVE_FK => $objectiveId]);
    }

    // ------------------------------------------------------------------
    // Non-conformité liée
    // ------------------------------------------------------------------

    /**
     * Crée la non-conformité de l'indicateur (cible manquée, mesure non faite), rattachée à ISO 14001
     * (9.1.1), une seule fois, et l'y lie.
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
        $lines = [sprintf(__('State: %s', 'grcmanager'), self::stateLabels()[$state])];
        $value = Rules::number($fields['last_value'] ?? null);
        if ($value !== null) {
            $lines[] = sprintf(
                __('Last value: %1$s %2$s on %3$s', 'grcmanager'),
                self::formatNumber($value),
                $unit,
                Html::convDate((string) $fields['last_measure_date'])
            );
        }
        $target = Rules::number($fields['target_value'] ?? null);
        if ($target !== null) {
            $lines[] = sprintf(
                __('Target: %1$s %2$s (%3$s)', 'grcmanager'),
                self::formatNumber($target),
                $unit,
                self::directionLabels()[Rules::direction($fields['direction'] ?? '')]
            );
        }

        return $this->addLinkedNonconformity(
            sprintf(__('Environmental indicator: %s', 'grcmanager'), (string) $fields['name']),
            $lines,
            (int) $fields['users_id_owner']
        );
    }

    /** Nombre affiché avec les décimales utiles seulement (1 250,5 et non 1 250,500). */
    public static function formatNumber(float $value): string
    {
        $decimals = strlen(rtrim(substr(sprintf('%.3f', abs($value)), -3), '0'));

        return Html::formatNumber($value, false, $decimals);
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
            // Aspect repris de l'adresse (bouton de la fiche de l'aspect) seulement s'il est lisible.
            FormPreset::forget($this, ['nonconformities_id', self::OBJECTIVE_FK]);
            $aspectId = FormPreset::readableId(EnvironmentalAspect::class, (int) ($options[self::ASPECT_FK] ?? 0));
            $this->fields[self::ASPECT_FK] = $aspectId;
            $this->fields['measure_months'] = Rules::DEFAULT_MONTHS;
            $this->fields['direction'] = Rules::DIRECTION_DECREASE;
            if ($aspectId > 0) {
                $aspect = new EnvironmentalAspect();
                $aspect->getFromDB($aspectId);
                $this->fields['area'] = self::areaForCategory((string) $aspect->fields['aspect_category']);
                $this->fields['locations_id'] = (int) $aspect->fields['locations_id'];
            }
        }
        $fields = $this->fields;
        $state = Rules::state($fields, CalibrationPlan::today());
        $trend = Rules::trend($fields);
        $aspectId = (int) ($fields[self::ASPECT_FK] ?? 0);
        $objectiveId = (int) ($fields[self::OBJECTIVE_FK] ?? 0);
        $ncId = (int) ($fields['nonconformities_id'] ?? 0);
        $next = Rules::date($fields['next_measure_date'] ?? null);
        $previous = Rules::number($fields['previous_value'] ?? null);

        TemplateRenderer::getInstance()->display('@grcmanager/environmental_indicator_form.html.twig', [
            'item'            => $this,
            'params'          => $options,
            'aspect_fk'       => self::ASPECT_FK,
            'objective_fk'    => self::OBJECTIVE_FK,
            'aspect_label'    => EnvironmentalAspect::getTypeName(1),
            'objective_label' => Objective::getTypeName(1),
            'aspects'         => EnvironmentalEmergency::linkChoices(EnvironmentalAspect::class, $aspectId),
            'aspect'          => EnvironmentalEmergency::linked(EnvironmentalAspect::class, $aspectId),
            'objectives'      => self::objectiveChoices($objectiveId),
            'objective'       => self::linkedObjective($objectiveId),
            'can_objectives'  => (bool) Objective::canView(),
            'areas'           => self::areaLabels(),
            'directions'      => self::directionLabels(),
            'max_months'      => Rules::MAX_MONTHS,
            'state_label'     => self::stateLabels()[$state],
            'state_style'     => Rules::stateStyle($state),
            'trend_label'     => self::trendLabels()[$trend] ?? '',
            'trend_style'     => Rules::trendStyle($trend),
            'previous_value'  => $previous === null ? '' : self::formatNumber($previous),
            'next_measure'    => $next === null ? '' : Html::convDate($next),
            'can_locations'   => (bool) Location::canView(),
            'location_label'  => Location::getTypeName(1),
            'nonconformities' => NonconformingOutput::nonconformityChoices($ncId),
            'nc'              => NonconformingOutput::readableNonconformity($ncId),
            'can_create_nc'   => $this->canCreateNonconformity(),
        ]);

        return true;
    }

    /** Domaine EMAS proposé pour la famille d'un aspect (fiche ouverte depuis l'aspect). */
    public static function areaForCategory(string $category): string
    {
        return match (AspectRules::category($category)) {
            AspectRules::CATEGORY_ENERGY    => Rules::AREA_ENERGY,
            AspectRules::CATEGORY_RESOURCES,
            AspectRules::CATEGORY_WATER     => Rules::AREA_WATER,
            AspectRules::CATEGORY_MATERIALS => Rules::AREA_MATERIALS,
            AspectRules::CATEGORY_WASTE     => Rules::AREA_WASTE,
            AspectRules::CATEGORY_LAND      => Rules::AREA_BIODIVERSITY,
            AspectRules::CATEGORY_AIR,
            AspectRules::CATEGORY_TRANSPORT => Rules::AREA_EMISSIONS,
            default                         => Rules::AREA_OTHER,
        };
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
            self::columnOption(self::SEARCH_AREA, 'area', __('Area', 'grcmanager'), 'specific'),
            self::columnOption(self::SEARCH_REACHED, 'target_reached', __('Target', 'grcmanager'), 'specific'),
            self::columnOption(6, 'last_value', __('Last value', 'grcmanager'), 'decimal', $decimal),
            self::columnOption(7, 'unit', __('Unit', 'grcmanager'), 'string'),
            self::columnOption(8, 'last_measure_date', __('Measured on', 'grcmanager'), 'date'),
            self::columnOption(9, 'target_value', __('Target value', 'grcmanager'), 'decimal', $decimal),
            self::columnOption(10, 'baseline_value', __('Baseline value', 'grcmanager'), 'decimal', $decimal),
            self::columnOption(11, 'direction', __('Expected direction', 'grcmanager'), 'specific'),
            self::columnOption(12, 'measure_months', __('Measure every (months)', 'grcmanager'), 'number'),
            self::columnOption(13, 'data_source', __('Data source and calculation', 'grcmanager'), 'text'),
            [
                'id' => 14, 'table' => EnvironmentalAspect::getTable(), 'field' => 'name',
                'linkfield' => self::ASPECT_FK, 'name' => EnvironmentalAspect::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            [
                'id' => 15, 'table' => Objective::getTable(), 'field' => 'title',
                'linkfield' => self::OBJECTIVE_FK, 'name' => Objective::getTypeName(1),
                'datatype' => 'itemlink', 'massiveaction' => false,
            ],
            ...self::followUpOptions(16, __('Responsible for the measurement', 'grcmanager')),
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

            return self::badge(self::stateLabels()[$state], Rules::stateStyle($state));
        }
        if ($field === 'area') {
            return htmlescape(self::areaLabels()[Rules::area($value)]);
        }
        if ($field === 'direction') {
            return htmlescape(self::directionLabels()[Rules::direction($value)]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    /**
     * Indicateurs, entités de la session : indicateurs suivis, jamais mesurés, mesure en retard, cible
     * non atteinte (mesure à jour), sans objectif, aspects significatifs sans indicateur. Rien sans le
     * droit.
     *
     * @return array{total: int, never: int, overdue: int, off_target: int, no_objective: int, uncovered: int}
     */
    public static function indicators(): array
    {
        $keys = ['total', 'never', 'overdue', 'off_target', 'no_objective', 'uncovered'];
        if (!self::canView()) {
            return array_fill_keys($keys, 0);
        }
        $table = self::getTable();
        $today = CalibrationPlan::today();
        $counts = [
            'total'        => self::countIn($table, []),
            'never'        => self::countIn($table, ['last_measure_date' => null]),
            'overdue'      => self::countIn($table, ['next_measure_date' => ['<', $today]]),
            'off_target'   => self::countIn($table, ['target_reached' => 0, 'next_measure_date' => ['>=', $today]]),
            'no_objective' => self::countIn($table, [self::OBJECTIVE_FK => 0]),
        ];
        $aspects = EnvironmentalAspect::getTable();
        $counts['uncovered'] = EnvironmentalAspect::canView() ? self::countIn($aspects, [
            'is_significant' => 1,
            'NOT'            => [
                'id' => new QuerySubQuery([
                    'SELECT' => self::ASPECT_FK,
                    'FROM'   => $table,
                    'WHERE'  => EntityPerimeter::criteria($table),
                ]),
            ],
        ]) : 0;

        return $counts;
    }

    /** @param array<int|string, mixed> $where */
    private static function countIn(string $table, array $where): int
    {
        global $DB;

        $row = $DB->request([
            'COUNT' => 'cpt',
            'FROM'  => $table,
            'WHERE' => array_merge($where, EntityPerimeter::criteria($table)),
        ])->current();

        return (int) ($row['cpt'] ?? 0);
    }

    /** Encadré de la liste : mesures à faire, cibles non atteintes, sans objectif, aspects non suivis. */
    public static function showOverview(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/environmental_indicator_overview.html.twig', [
            'counts'      => self::indicators(),
            'due_url'     => self::dueUrl(),
            'off_url'     => self::getSearchURL() . '?' . http_build_query([
                'reset'    => 'reset',
                'criteria' => [['field' => self::SEARCH_REACHED, 'searchtype' => 'equals', 'value' => '0']],
            ]),
            'aspects_url' => EnvironmentalAspect::filteredUrl(EnvironmentalAspect::SEARCH_SIGNIFICANT, '1'),
            'add_url'     => self::canCreate() ? self::getFormURL() : '',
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
     * Carte « Indicateurs environnementaux à mesurer » : jamais mesurés ou en retard. Vide sans le
     * droit de la rubrique, l'accès à ISO 14001 ou la norme active.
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
            'label'  => $params['label'] ?? __('Environmental indicators to measure', 'grcmanager'),
            'icon'   => 'ti ti-chart-line',
        ];
    }
}
