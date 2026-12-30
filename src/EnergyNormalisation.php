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
use Config;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\EnergyBaselineTables as Tables;
use GlpiPlugin\Grcmanager\Install\EnergyTables;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyBaselineModel as Model;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyBaselineReport as Report;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyMonthlyReadings as Monthly;
use GlpiPlugin\Grcmanager\Services\Energy\EnergyVariableCsv as Csv;
use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules as NumberRules;
use Html;
use Log;
use Session;

/**
 * Issue #1902 : onglet « Référence normalisée » d'un indicateur de performance énergétique (ISO 50001).
 *
 * Variables pertinentes de l'indicateur et leur valeur de chaque mois (saisie ou CSV), modèles calculés
 * par régression sur la période de référence de l'indicateur (EnergyBaselineModel), référence validée
 * par une personne, figée et versionnée, puis consommation attendue et amélioration des mois suivants
 * (EnergyBaselineReport). La référence simple de l'indicateur n'est ni remplacée ni modifiée.
 *
 * Consommation : relevés en kWh de l'usage suivi, dans l'entité de l'indicateur. Le même résultat est
 * donc donné à toutes les personnes qui lisent l'indicateur ; les relevés d'autres entités ne sont
 * jamais comptés, et leur nombre est signalé à qui peut les lire.
 *
 * Une référence validée n'est pas un objet GLPI : aucun écran, action en masse ni API ne la modifie.
 * Droits : ceux de l'indicateur (rubrique Énergie, norme ISO 50001 active et accessible, entité).
 *
 * @phpstan-import-type Frozen from Report
 * @phpstan-import-type Line from Report
 * @phpstan-import-type Observation from Model
 * @phpstan-import-type Reading from Monthly
 * @phpstan-type Variable array{name: string, unit: string}
 * @phpstan-type Dataset array{variables: array<int, Variable>, readings: list<Reading>,
 *     values: array<int, array<string, float>>, use: int}
 */
final class EnergyNormalisation extends CommonGLPI
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';
    public const CONFIG_MIN_R2 = 'energy_baseline_min_r2';

    /** Mois suivants comparés à la référence, au plus (vingt ans). */
    private const MAX_REPORT_MONTHS = 240;

    /** Lignes refusées d'un fichier CSV détaillées à l'écran, au plus. */
    private const MAX_CSV_ERRORS = 10;

    public static function getTypeName($nb = 0)
    {
        return __('Normalised baseline', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-math-function';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/energynormalisation.form.php';
    }

    // ------------------------------------------------------------------ Réglage.

    public static function minR2(): float
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_MIN_R2]);

        return Model::minR2($values[self::CONFIG_MIN_R2] ?? null);
    }

    public static function saveMinR2(mixed $value): void
    {
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::CONFIG_MIN_R2 => (string) Model::minR2($value)]);
    }

    // ------------------------------------------------------------------ Onglet.

    private static function canViewIndicator(CommonGLPI $item): bool
    {
        return $item instanceof EnergyIndicator
            && !$item->isNewItem()
            && EnergyIndicator::canView()
            && (bool) $item->can($item->getID(), READ);
    }

    /** @return string */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof EnergyIndicator || !self::canViewIndicator($item)) {
            return '';
        }
        $count = ($_SESSION['glpishow_count_on_tabs'] ?? false) ? count(self::versions((int) $item->getID())) : 0;

        return self::createTabEntry(self::getTypeName(), $count, $item::class, self::getIcon());
    }

    /** ajax/common.tabs.php sert ce contenu sans passer par getTabNameForItem() : droits revérifiés. */
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof EnergyIndicator || !self::canViewIndicator($item)) {
            return false;
        }
        PageHelp::show('energynormalisation');
        TemplateRenderer::getInstance()->display(
            '@grcmanager/tabs/energy_normalisation.html.twig',
            self::tabData($item)
        );

        return true;
    }

    /** @return array<string, mixed> */
    public static function tabData(EnergyIndicator $indicator): array
    {
        $dataset = self::dataset($indicator);
        $months = self::baselineMonths($indicator);
        $series = Monthly::seriesIn($dataset['readings'], $months);
        $observations = self::observations($dataset, $months, $series);
        $versions = self::versions((int) $indicator->getID());
        $current = $versions[0] ?? null;
        $followed = $current === null ? null : self::followUp($indicator, $dataset, $current);

        return [
            'item_id'        => (int) $indicator->getID(),
            'action'         => self::getFormURL(),
            'can_edit'       => (bool) $indicator->can((int) $indicator->getID(), UPDATE),
            'blockers'       => self::blockers($indicator, $dataset, $months),
            'other_readings' => self::readingsElsewhere($indicator),
            'readings_url'   => EnergyConsumption::getSearchURL(),
            'variables'      => self::describeVariables($dataset, $current),
            'max_variables'  => Model::MAX_VARIABLES,
            'csv_example'    => self::csvExample($dataset['variables']),
            'months'         => self::describeMonths($dataset, $observations, $followed['observations'] ?? []),
            'models'         => self::describeModels($dataset, $observations, $series),
            'baseline_count' => count($months),
            'min_r2'         => self::percent(self::minR2()),
            'today'          => CalibrationPlan::today(),
            'current'        => $current === null ? null : self::describeVersion($current),
            'review'         => array_map(
                static fn (string $code): string => self::reviewLabels()[$code],
                $followed['review'] ?? []
            ),
            'lines'          => array_reverse(self::describeLines($followed['lines'] ?? [], $current)),
            'years'          => self::describeYears($followed['lines'] ?? []),
            'chart'          => $current === null ? null : self::chart($current, $followed['lines'] ?? []),
            'versions'       => array_map(self::describeVersion(...), $versions),
        ];
    }

    /**
     * Version en vigueur et besoin de revue, pour l'en-tête de la fiche ; null sans référence validée.
     *
     * @return array{version: int, review: bool}|null
     */
    public static function badge(EnergyIndicator $indicator): ?array
    {
        $current = self::versions((int) $indicator->getID())[0] ?? null;
        if ($current === null) {
            return null;
        }
        $followed = self::followUp($indicator, self::dataset($indicator), $current);

        return ['version' => $current['version'], 'review' => $followed['review'] !== []];
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * Variables de l'indicateur, dans l'ordre de leur ajout.
     *
     * @return array<int, Variable>
     */
    public static function variables(int $indicatorId): array
    {
        global $DB;

        $variables = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::VARIABLES,
                'WHERE' => ['energyindicators_id' => $indicatorId],
                'ORDER' => 'id',
            ]) as $row
        ) {
            $variables[(int) $row['id']] = ['name' => (string) $row['name'], 'unit' => (string) $row['unit']];
        }

        return $variables;
    }

    /** @return Dataset */
    private static function dataset(EnergyIndicator $indicator): array
    {
        global $DB;

        $variables = self::variables((int) $indicator->getID());
        $values = array_fill_keys(array_keys($variables), []);
        if ($variables !== []) {
            foreach (
                $DB->request([
                    'FROM'  => Tables::VALUES,
                    'WHERE' => ['energyvariables_id' => array_keys($variables)],
                    'ORDER' => ['month', 'id'],
                ]) as $row
            ) {
                $values[(int) $row['energyvariables_id']][(string) $row['month']] = (float) $row['value'];
            }
        }

        return [
            'variables' => $variables,
            'readings'  => self::readings($indicator),
            'values'    => $values,
            'use'       => (int) $indicator->fields[EnergyUse::FK],
        ];
    }

    /** @return list<Reading> relevés de l'usage suivi, dans l'entité de l'indicateur */
    private static function readings(EnergyIndicator $indicator): array
    {
        global $DB;

        $useId = (int) $indicator->fields[EnergyUse::FK];
        if ($useId <= 0) {
            return [];
        }
        $readings = [];
        foreach (
            $DB->request([
                'FROM'  => EnergyTables::CONSUMPTIONS,
                'WHERE' => [
                    EnergyUse::FK => $useId,
                    'entities_id' => (int) $indicator->fields['entities_id'],
                    'NOT'         => ['OR' => ['kwh' => null, 'period_start' => null, 'period_end' => null]],
                ],
                'ORDER' => ['period_start', 'id'],
            ]) as $row
        ) {
            $readings[] = [
                'series' => Monthly::series(
                    (string) $row['energy_type'],
                    (int) $row['locations_id'],
                    (string) $row['itemtype'],
                    (int) $row['items_id']
                ),
                'start'  => (string) $row['period_start'],
                'end'    => (string) $row['period_end'],
                'kwh'    => (float) $row['kwh'],
            ];
        }

        return $readings;
    }

    /** Relevés du même usage que la session peut lire dans d'autres entités : non comptés, signalés. */
    private static function readingsElsewhere(EnergyIndicator $indicator): int
    {
        $useId = (int) $indicator->fields[EnergyUse::FK];

        return $useId <= 0 ? 0 : EntityPerimeter::count(EnergyTables::CONSUMPTIONS, [
            EnergyUse::FK => $useId,
            'entities_id' => ['<>', (int) $indicator->fields['entities_id']],
        ]);
    }

    /** @return list<string> mois entiers de la période de référence de l'indicateur */
    private static function baselineMonths(EnergyIndicator $indicator): array
    {
        $start = NumberRules::date($indicator->fields['baseline_start'] ?? null);
        $end = NumberRules::date($indicator->fields['baseline_end'] ?? null);

        $months = $start === null || $end === null ? [] : Monthly::wholeMonths($start, $end, Model::MAX_MONTHS + 1);

        // Période trop longue : refusée et expliquée (blockers), jamais raccourcie en silence.
        return count($months) > Model::MAX_MONTHS ? [] : $months;
    }

    /**
     * @param Dataset $dataset
     * @param list<string> $months
     * @param list<string> $series compteurs attendus chaque mois
     * @return list<Observation>
     */
    private static function observations(array $dataset, array $months, array $series): array
    {
        $observations = [];
        foreach (Monthly::months($dataset['readings'], $months, $series) as $month => $consumption) {
            $values = [];
            foreach ($dataset['values'] as $id => $byMonth) {
                $values[$id] = $byMonth[$month] ?? null;
            }
            $observations[] = ['month' => $month] + $consumption + ['values' => $values];
        }

        return $observations;
    }

    /**
     * Références validées, la version en vigueur en premier.
     *
     * @return list<array{version: int, start: string, end: string, frozen: Frozen, comment: string,
     *     users_id: int, date: string, change_date: string, change_comment: string, id: int}>
     */
    private static function versions(int $indicatorId): array
    {
        global $DB;

        $versions = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::BASELINES,
                'WHERE' => ['energyindicators_id' => $indicatorId],
                'ORDER' => 'id DESC',
            ]) as $row
        ) {
            $frozen = json_decode((string) $row['model'], true);
            if (!is_array($frozen)) {
                continue;
            }
            /** @var Frozen $frozen écrit par validate(), jamais modifié ensuite */
            $versions[] = [
                'id'             => (int) $row['id'],
                'version'        => (int) $row['version'],
                'start'          => (string) $row['period_start'],
                'end'            => (string) $row['period_end'],
                'frozen'         => $frozen,
                'comment'        => (string) $row['comment'],
                'users_id'       => (int) $row['users_id'],
                'date'           => (string) $row['date_creation'],
                'change_date'    => (string) $row['change_date'],
                'change_comment' => (string) $row['change_comment'],
            ];
        }

        return $versions;
    }

    /**
     * Mois qui suivent la période de la référence en vigueur, comparés à elle, et raisons de la revoir.
     *
     * @param Dataset $dataset
     * @param array{start: string, end: string, frozen: Frozen, change_date: string} $current
     * @return array{observations: list<Observation>, lines: list<Line>, review: list<string>}
     */
    private static function followUp(EnergyIndicator $indicator, array $dataset, array $current): array
    {
        $frozen = $current['frozen'];
        $next = (new \DateTimeImmutable($current['end']))->modify('+1 day')->format('Y-m-d');
        $months = Monthly::wholeMonths($next, CalibrationPlan::today(), self::MAX_REPORT_MONTHS);
        $observations = self::observations($dataset, $months, $frozen['series']);
        $lines = Report::report($frozen, $observations);
        $training = self::observations($dataset, array_column($frozen['data'], 'month'), $frozen['series']);
        $useChanged = $dataset['use'] !== $frozen['energyuses_id'];

        return [
            'observations' => $observations,
            'lines'        => $lines,
            'review'       => Report::reviewReasons($frozen, $lines, [
                'period_changed' => $current['start'] !== (string) $indicator->fields['baseline_start']
                    || $current['end'] !== (string) $indicator->fields['baseline_end'],
                'use_changed'    => $useChanged,
                // Autre usage : ses relevés diffèrent forcément, une seule raison suffit.
                'data_changed'   => !$useChanged && Report::dataChanged($frozen, $training),
                'series'         => $useChanged ? [] : Monthly::seriesIn($dataset['readings'], $months),
                'major_change'   => $current['change_date'] !== '',
            ]),
        ];
    }

    // ------------------------------------------------------------------ Écriture.
    // Le droit de modifier l'indicateur est vérifié par front/energynormalisation.form.php (check).

    private static function refuse(string $message): bool
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    private static function inform(string $message): void
    {
        Session::addMessageAfterRedirect(htmlescape($message));
    }

    private static function log(int $indicatorId, string $message): void
    {
        Log::history(
            $indicatorId,
            EnergyIndicator::class,
            [0, '', mb_substr($message, 0, 250)],
            '',
            Log::HISTORY_LOG_SIMPLE_MESSAGE
        );
    }

    /** @return array{users_id: int, date_creation: string} */
    private static function author(): array
    {
        return [
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')),
        ];
    }

    public static function addVariable(EnergyIndicator $indicator, mixed $name, mixed $unit): bool
    {
        global $DB;

        $id = (int) $indicator->getID();
        $name = is_string($name) ? mb_substr(trim($name), 0, 100) : '';
        $unit = is_string($unit) ? mb_substr(trim($unit), 0, 64) : '';
        $key = Csv::columnKey($name);
        if ($key === '') {
            return self::refuse(__(
                'Give the variable a name with letters or digits, other than "month" or "date".',
                'grcmanager'
            ));
        }
        $variables = self::variables($id);
        if (count($variables) >= Model::MAX_VARIABLES) {
            return self::refuse(sprintf(
                __('An indicator has %d variables at most.', 'grcmanager'),
                Model::MAX_VARIABLES
            ));
        }
        if (in_array($key, array_map(Csv::columnKey(...), array_column($variables, 'name')), true)) {
            return self::refuse(__('This indicator already has a variable with this name.', 'grcmanager'));
        }
        $DB->insert(Tables::VARIABLES, [
            'energyindicators_id' => $id, 'name' => $name, 'unit' => $unit,
        ] + self::author());
        self::log($id, sprintf(__('Relevant variable added: %s', 'grcmanager'), $name));

        return true;
    }

    /** Une variable de la référence en vigueur ne se retire pas : ses mois suivants ne se calculeraient plus. */
    public static function deleteVariable(EnergyIndicator $indicator, int $variableId): bool
    {
        global $DB;

        $id = (int) $indicator->getID();
        $variables = self::variables($id);
        if (!isset($variables[$variableId])) {
            return false;
        }
        $current = self::versions($id)[0] ?? null;
        if ($current !== null && self::isUsed($current['frozen'], $variableId)) {
            return self::refuse(__(
                'The baseline in force uses this variable: validate another baseline without it first.',
                'grcmanager'
            ));
        }
        $DB->delete(Tables::VALUES, ['energyvariables_id' => $variableId]);
        $DB->delete(Tables::VARIABLES, ['id' => $variableId]);
        self::log($id, sprintf(__('Relevant variable removed: %s', 'grcmanager'), $variables[$variableId]['name']));

        return true;
    }

    /** @param Frozen $frozen */
    private static function isUsed(array $frozen, int $variableId): bool
    {
        return in_array($variableId, array_column($frozen['variables'], 'id'), true);
    }

    /**
     * Valeurs d'un mois saisies à la main ; une case vide ne change rien.
     *
     * @param array<int|string, mixed> $input identifiant de variable => valeur
     */
    public static function saveMonth(EnergyIndicator $indicator, mixed $month, array $input): bool
    {
        $month = Csv::month($month);
        if ($month === null || $month > Monthly::monthOf(CalibrationPlan::today())) {
            return self::refuse(__('Choose a month that is not in the future.', 'grcmanager'));
        }
        $values = [];
        foreach (array_keys(self::variables((int) $indicator->getID())) as $variableId) {
            $raw = $input[$variableId] ?? '';
            if (!is_string($raw) || trim($raw) === '') {
                continue;
            }
            $value = Csv::value($raw);
            if ($value === null) {
                return self::refuse(__('This value is not a number, or it is too large.', 'grcmanager'));
            }
            $values[$variableId] = $value;
        }
        if ($values === []) {
            return self::refuse(__('Give the value of at least one variable.', 'grcmanager'));
        }
        self::store($indicator, [['month' => $month, 'values' => $values]], false);

        return true;
    }

    public static function deleteMonth(EnergyIndicator $indicator, mixed $month): bool
    {
        global $DB;

        $month = Csv::month($month);
        $variables = self::variables((int) $indicator->getID());
        if ($month === null || $variables === []) {
            return false;
        }
        $DB->delete(Tables::VALUES, ['energyvariables_id' => array_keys($variables), 'month' => $month]);
        self::log((int) $indicator->getID(), sprintf(__('Variable values removed for %s', 'grcmanager'), $month));

        return true;
    }

    /**
     * Enregistre des valeurs ; une valeur déjà présente et différente est remplacée.
     *
     * @param list<array{month: string, values: array<int, float>}> $rows
     * @return array{added: int, replaced: int, unchanged: int}
     */
    private static function store(EnergyIndicator $indicator, array $rows, bool $simulate): array
    {
        global $DB;

        $known = self::dataset($indicator)['values'];
        $count = ['added' => 0, 'replaced' => 0, 'unchanged' => 0];
        foreach ($rows as $row) {
            foreach ($row['values'] as $variableId => $value) {
                $before = $known[$variableId][$row['month']] ?? null;
                if ($before !== null && abs($before - $value) < 0.0005) {
                    $count['unchanged']++;
                    continue;
                }
                $count[$before === null ? 'added' : 'replaced']++;
                $known[$variableId][$row['month']] = $value;
                if (!$simulate) {
                    $key = ['energyvariables_id' => $variableId, 'month' => $row['month']];
                    $DB->updateOrInsert(Tables::VALUES, ['value' => $value] + self::author(), $key);
                }
            }
        }
        if (!$simulate && $count['added'] + $count['replaced'] > 0) {
            self::log((int) $indicator->getID(), sprintf(
                __('Variable values: %1$d added, %2$d replaced', 'grcmanager'),
                $count['added'],
                $count['replaced']
            ));
        }

        return $count;
    }

    /**
     * Import CSV des valeurs mensuelles ; en simulation, rien n'est écrit.
     *
     * @return array{added: int, replaced: int, unchanged: int, errors: list<array{line: int, message: string}>}
     */
    public static function importCsv(EnergyIndicator $indicator, string $content, bool $simulate): array
    {
        $names = array_map(
            static fn (array $variable): string => $variable['name'],
            self::variables((int) $indicator->getID())
        );
        $parsed = Csv::parse($content, $names, CalibrationPlan::today());
        $count = self::store($indicator, $parsed['rows'], $simulate);
        self::inform(sprintf(
            $simulate
                ? __('Simulation: %1$d values would be added, %2$d replaced, %3$d unchanged.', 'grcmanager')
                : __('Import finished: %1$d values added, %2$d replaced, %3$d unchanged.', 'grcmanager'),
            $count['added'],
            $count['replaced'],
            $count['unchanged']
        ));
        $labels = self::csvErrorLabels();
        foreach (array_slice($parsed['errors'], 0, self::MAX_CSV_ERRORS) as $error) {
            self::refuse(sprintf(
                __('Line %1$d: %2$s', 'grcmanager'),
                $error['line'],
                $labels[$error['message']] ?? $error['message']
            ));
        }
        $more = count($parsed['errors']) - self::MAX_CSV_ERRORS;
        if ($more > 0) {
            self::refuse(sprintf(_n('%d other line skipped.', '%d other lines skipped.', $more, 'grcmanager'), $more));
        }

        return $count + ['errors' => $parsed['errors']];
    }

    /**
     * Valide la référence calculée avec ces variables : nouvelle version, figée. Le calcul est refait
     * ici ; $fingerprint est celui du modèle affiché, pour ne valider que ce que la personne a lu.
     *
     * @param list<int> $variableIds
     */
    public static function validate(
        EnergyIndicator $indicator,
        array $variableIds,
        mixed $fingerprint,
        mixed $comment
    ): bool {
        global $DB;

        $id = (int) $indicator->getID();
        $dataset = self::dataset($indicator);
        $chosen = array_values(array_intersect(array_keys($dataset['variables']), $variableIds));
        $months = self::baselineMonths($indicator);
        $series = Monthly::seriesIn($dataset['readings'], $months);
        $observations = self::observations($dataset, $months, $series);
        $minR2 = self::minR2();
        $frozen = $chosen === [] ? null : Report::freeze(
            Model::model($observations, $chosen, $minR2),
            $dataset['variables'],
            $observations,
            $series,
            $dataset['use'],
            $minR2
        );
        if ($frozen === null) {
            return self::refuse(__('This baseline cannot be calculated: nothing was validated.', 'grcmanager'));
        }
        $json = self::encode($frozen);
        if ($fingerprint !== hash('sha256', $json)) {
            return self::refuse(__(
                'The data changed since the calculation was displayed: read the new result before validating it.',
                'grcmanager'
            ));
        }
        $comment = is_string($comment) ? mb_substr(trim($comment), 0, 5000) : '';
        if ($frozen['status'] !== Model::STATUS_VALID && $comment === '') {
            return self::refuse(__('Explain why you accept this fragile result.', 'grcmanager'));
        }
        $version = (self::versions($id)[0]['version'] ?? 0) + 1;
        $DB->insert(Tables::BASELINES, [
            'energyindicators_id' => $id,
            'version'             => $version,
            'period_start'        => $indicator->fields['baseline_start'],
            'period_end'          => $indicator->fields['baseline_end'],
            'model'               => $json,
            'comment'             => $comment,
        ] + self::author());
        self::log($id, sprintf(
            __('Normalised baseline validated: version %1$d, %2$s', 'grcmanager'),
            $version,
            self::equation($frozen)
        ));
        self::inform(sprintf(__('Normalised baseline validated: version %d.', 'grcmanager'), $version));

        return true;
    }

    /** @param Frozen $frozen */
    private static function encode(array $frozen): string
    {
        return json_encode($frozen, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE);
    }

    /** Changement majeur du site : la référence en vigueur est à revoir, son modèle ne change pas. */
    public static function reportChange(EnergyIndicator $indicator, mixed $date, mixed $comment): bool
    {
        global $DB;

        $current = self::versions((int) $indicator->getID())[0] ?? null;
        if ($current === null || $current['change_date'] !== '') {
            return false;
        }
        $date = NumberRules::date($date);
        $comment = is_string($comment) ? mb_substr(trim($comment), 0, 5000) : '';
        if ($date === null || $date > CalibrationPlan::today() || $comment === '') {
            return self::refuse(__('Give the date of the change, not in the future, and describe it.', 'grcmanager'));
        }
        $DB->update(Tables::BASELINES, [
            'change_date'     => $date,
            'change_comment'  => $comment,
            'users_id_change' => (int) Session::getLoginUserID(),
        ], ['id' => $current['id']]);
        self::log((int) $indicator->getID(), sprintf(
            __('Major change on %1$s, baseline version %2$d to review', 'grcmanager'),
            $date,
            $current['version']
        ));

        return true;
    }

    /** Indicateur supprimé : ses variables, leurs valeurs et ses références aussi. */
    public static function forgetIndicator(int $indicatorId): void
    {
        global $DB;

        $variables = array_keys(self::variables($indicatorId));
        if ($variables !== []) {
            $DB->delete(Tables::VALUES, ['energyvariables_id' => $variables]);
        }
        foreach ([Tables::VARIABLES, Tables::BASELINES] as $table) {
            $DB->delete($table, ['energyindicators_id' => $indicatorId]);
        }
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * Preuve des exigences 6.4, 6.5 et 9.1.1 : indicateurs des entités de la session, ceux qui ont une
     * référence normalisée validée, et ceux dont un changement majeur demande la revue. Null sans droit
     * ou sans référence validée.
     *
     * @return array{total: int, validated: int, review: int}|null
     */
    public static function evidence(): ?array
    {
        global $DB;

        if (!EnergyIndicator::canView()) {
            return null;
        }
        $changed = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    Tables::BASELINES . '.energyindicators_id', Tables::BASELINES . '.change_date',
                ],
                'FROM'       => Tables::BASELINES,
                'INNER JOIN' => [
                    EnergyTables::INDICATORS => [
                        'ON' => [Tables::BASELINES => 'energyindicators_id', EnergyTables::INDICATORS => 'id'],
                    ],
                ],
                'WHERE'      => EntityPerimeter::criteria(EnergyTables::INDICATORS),
                'ORDER'      => Tables::BASELINES . '.id',
            ]) as $row
        ) {
            // La dernière ligne d'un indicateur est sa version en vigueur.
            $changed[(int) $row['energyindicators_id']] = (string) $row['change_date'] !== '';
        }

        return $changed === [] ? null : [
            'total'     => EntityPerimeter::count(EnergyTables::INDICATORS),
            'validated' => count($changed),
            'review'    => count(array_filter($changed)),
        ];
    }

    // ------------------------------------------------------------------ Libellés.

    /** @return array<string, string> */
    private static function csvErrorLabels(): array
    {
        return [
            'empty'           => __('Empty file.', 'grcmanager'),
            'missing_columns' => __('Header without a "month" column.', 'grcmanager'),
            Csv::ERROR_MONTH  => __('Unreadable month: use YYYY-MM or MM/YYYY.', 'grcmanager'),
            Csv::ERROR_FUTURE => __('This month is in the future.', 'grcmanager'),
            Csv::ERROR_NUMBER => __('This value is not a number, or it is too large.', 'grcmanager'),
            Csv::ERROR_NO_VALUE => __(
                'No value for a variable of this indicator: check the names of the columns.',
                'grcmanager'
            ),
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            Model::STATUS_VALID      => __('Reliable', 'grcmanager'),
            Model::STATUS_FRAGILE    => __('Fragile', 'grcmanager'),
            Model::STATUS_IMPOSSIBLE => __('Cannot be calculated', 'grcmanager'),
        ];
    }

    /** @return array<string, string> */
    public static function reviewLabels(): array
    {
        return [
            Report::REVIEW_CHANGE => __('A major change was reported since this baseline.', 'grcmanager'),
            Report::REVIEW_PERIOD => __('The baseline period of the indicator was changed.', 'grcmanager'),
            Report::REVIEW_USE    => __('The indicator now follows another energy use.', 'grcmanager'),
            Report::REVIEW_DATA   => __(
                'Readings or variable values of the baseline period were changed after the validation.',
                'grcmanager'
            ),
            Report::REVIEW_METERS => __(
                'Readings come from a meter (energy, location or item) that the baseline did not include.',
                'grcmanager'
            ),
            Report::REVIEW_RANGE  => sprintf(
                __(
                    'At least %d of the last 12 months are outside the range observed during the baseline period.',
                    'grcmanager'
                ),
                Report::RANGE_ALERT_MONTHS
            ),
        ];
    }

    /**
     * Phrase simple pour une raison d'un modèle.
     *
     * @param array{code: string, variable: int} $reason
     * @param array<int, string> $names
     */
    private static function reasonLabel(array $reason, array $names, int $months, int $variables): string
    {
        $name = $names[$reason['variable']] ?? '';

        return match ($reason['code']) {
            'too_few' => sprintf(
                __('Only %1$d complete months: at least %2$d are needed with these variables.', 'grcmanager'),
                $months,
                Model::minimumMonths($variables)
            ),
            'constant_variable' => sprintf(
                __('"%s" has the same value every month: its effect cannot be measured.', 'grcmanager'),
                $name
            ),
            'constant_result' => __(
                'The consumption is the same every month: there is nothing to explain.',
                'grcmanager'
            ),
            'linked' => sprintf(
                __('"%s" can be deduced from the other variables: keep only one of them.', 'grcmanager'),
                $name
            ),
            Model::REASON_FEW_MONTHS => sprintf(
                __('Less than %d months: the seasons are not all covered.', 'grcmanager'),
                Model::RECOMMENDED_MONTHS
            ),
            Model::REASON_EXCLUDED => __(
                'Some months of the baseline period are incomplete and were left out.',
                'grcmanager'
            ),
            Model::REASON_LOW_R2 => __(
                'The variables explain too little of the consumption: R² is under the threshold.',
                'grcmanager'
            ),
            Model::REASON_MODEL_P => __('The result could be due to chance.', 'grcmanager'),
            Model::REASON_NO_STRONG_VARIABLE => __('No variable has a clear effect.', 'grcmanager'),
            Model::REASON_VARIABLE_P => sprintf(
                __('The effect of "%s" could be due to chance: try without it.', 'grcmanager'),
                $name
            ),
            Model::REASON_VIF => sprintf(
                __('"%s" varies almost like the other variables: their effects cannot be told apart.', 'grcmanager'),
                $name
            ),
            default => __('The calculation is not possible with these data.', 'grcmanager'),
        };
    }

    /** @return array<string, string> état des relevés d'un mois */
    private static function readingLabels(): array
    {
        return [
            Monthly::STATE_OK       => '',
            Monthly::STATE_NONE     => __('No reading', 'grcmanager'),
            Monthly::STATE_PARTIAL  => __('Days or a meter without a reading', 'grcmanager'),
            Monthly::STATE_OVERLAP  => __('Overlapping readings', 'grcmanager'),
            Monthly::STATE_SPANNING => __('Reading over several months: split it', 'grcmanager'),
        ];
    }

    // ------------------------------------------------------------------ Mise en forme.

    /**
     * Ce qui manque avant tout calcul.
     *
     * @param Dataset $dataset
     * @param list<string> $months
     * @return list<string>
     */
    private static function blockers(EnergyIndicator $indicator, array $dataset, array $months): array
    {
        $blockers = [];
        if ($dataset['use'] <= 0) {
            $blockers[] = __(
                'Choose the energy use followed by the indicator: its readings give the consumption.',
                'grcmanager'
            );
        } elseif ($dataset['readings'] === []) {
            $blockers[] = __(
                'Record the consumption readings of the energy use, in the entity of the indicator.',
                'grcmanager'
            );
        }
        if ($months === []) {
            $blockers[] = sprintf(
                __('Give the baseline period of the indicator: whole months, %d at most.', 'grcmanager'),
                Model::MAX_MONTHS
            );
        }
        if ($dataset['variables'] === []) {
            $blockers[] = __(
                'Add at least one relevant variable below, for example degree days or production.',
                'grcmanager'
            );
        }

        return $blockers;
    }

    /** Nombre à quatre chiffres significatifs, pour les coefficients de toute grandeur. */
    private static function significant(float $value): string
    {
        $decimals = $value === 0.0 ? 0 : 3 - (int) floor(log10(abs($value)));

        return (string) Html::formatNumber($value, false, max(0, min(12, $decimals)));
    }

    private static function kwh(?float $value): string
    {
        return $value === null ? '' : (string) Html::formatNumber($value, false, 0);
    }

    private static function percent(float $ratio): string
    {
        return EnvironmentalIndicator::formatNumber(round(100 * $ratio, 1));
    }

    private static function chance(float $p): string
    {
        return $p < 0.001
            ? '< ' . EnvironmentalIndicator::formatNumber(0.001)
            : EnvironmentalIndicator::formatNumber(round($p, 3));
    }

    /** @param Frozen $frozen */
    private static function equation(array $frozen): string
    {
        $equation = self::significant($frozen['intercept']);
        foreach ($frozen['variables'] as $variable) {
            $equation .= sprintf(
                ' %s %s x %s',
                $variable['coefficient'] < 0 ? '-' : '+',
                self::significant(abs((float) $variable['coefficient'])),
                $variable['name']
            );
        }

        return sprintf(__('Expected consumption (kWh a month) = %s', 'grcmanager'), $equation);
    }

    /**
     * @param Frozen $frozen
     * @return array<string, mixed>
     */
    private static function describeFrozen(array $frozen): array
    {
        $names = array_column($frozen['variables'], 'name', 'id');
        $variables = [];
        foreach ($frozen['variables'] as $variable) {
            $variables[] = [
                'name'   => $variable['name'],
                'unit'   => $variable['unit'],
                'effect' => ($variable['coefficient'] < 0 ? '-' : '+')
                    . self::significant(abs((float) $variable['coefficient'])),
                'p'      => self::chance((float) $variable['p']),
                'min'    => EnvironmentalIndicator::formatNumber((float) $variable['min']),
                'max'    => EnvironmentalIndicator::formatNumber((float) $variable['max']),
            ];
        }

        return self::describeStatus($frozen['status']) + [
            'names'     => implode(' + ', $names),
            'equation'  => self::equation($frozen),
            'r2'        => self::percent((float) $frozen['r2']),
            'months'    => $frozen['n'],
            'model_p'   => self::chance((float) $frozen['f_p']),
            'variables' => $variables,
            'reasons'   => self::reasons($frozen['reasons'], $names, $frozen['n'], count($names)),
        ];
    }

    /** @return array{status: string, status_label: string, status_style: array{color: string, icon: string}} */
    private static function describeStatus(string $status): array
    {
        return [
            'status'       => $status,
            'status_label' => self::statusLabels()[$status],
            'status_style' => match ($status) {
                Model::STATUS_VALID   => ['color' => 'green', 'icon' => 'ti-circle-check'],
                Model::STATUS_FRAGILE => ['color' => 'orange', 'icon' => 'ti-alert-triangle'],
                default               => ['color' => 'secondary', 'icon' => 'ti-ban'],
            },
        ];
    }

    /**
     * @param list<array{code: string, variable: int}> $reasons
     * @param array<int, string> $names
     * @return list<string>
     */
    private static function reasons(array $reasons, array $names, int $months, int $variables): array
    {
        return array_map(
            static fn (array $reason): string => self::reasonLabel($reason, $names, $months, $variables),
            $reasons
        );
    }

    /**
     * Modèles calculés, le plus prometteur en premier ; un modèle impossible n'a que ses raisons.
     *
     * @param Dataset $dataset
     * @param list<Observation> $observations
     * @param list<string> $series
     * @return list<array<string, mixed>>
     */
    private static function describeModels(array $dataset, array $observations, array $series): array
    {
        if ($observations === [] || $dataset['readings'] === []) {
            return [];
        }
        $minR2 = self::minR2();
        $allNames = array_map(static fn (array $variable): string => $variable['name'], $dataset['variables']);
        $models = [];
        foreach (Model::candidates($observations, array_keys($dataset['variables']), $minR2) as $model) {
            $frozen = Report::freeze($model, $dataset['variables'], $observations, $series, $dataset['use'], $minR2);
            $models[] = ['ids' => $model['variables']] + ($frozen !== null
                ? self::describeFrozen($frozen) + ['fingerprint' => hash('sha256', self::encode($frozen))]
                : self::describeStatus($model['status']) + [
                    'names'       => implode(' + ', array_intersect_key($allNames, array_flip($model['variables']))),
                    'reasons'     => self::reasons(
                        $model['reasons'],
                        $allNames,
                        count($model['months']),
                        count($model['variables'])
                    ),
                    'fingerprint' => '',
                ]);
        }

        return $models;
    }

    /**
     * @param array{version: int, start: string, end: string, frozen: Frozen, comment: string, users_id: int,
     *     date: string, change_date: string, change_comment: string} $version
     * @return array<string, mixed>
     */
    private static function describeVersion(array $version): array
    {
        $data = [];
        foreach ($version['frozen']['data'] as $row) {
            $data[] = [
                'month'  => $row['month'],
                'kwh'    => self::kwh((float) $row['kwh']),
                'values' => array_map(
                    static fn (array $variable): string
                        => EnvironmentalIndicator::formatNumber((float) $row['values'][$variable['id']]),
                    $version['frozen']['variables']
                ),
            ];
        }

        return self::describeFrozen($version['frozen']) + [
            'version'        => $version['version'],
            'start'          => Html::convDate($version['start']),
            'end'            => Html::convDate($version['end']),
            'comment'        => $version['comment'],
            'author'         => $version['users_id'] > 0 ? (string) getUserName($version['users_id']) : '',
            'date'           => Html::convDate(substr($version['date'], 0, 10)),
            'change_date'    => $version['change_date'] === '' ? '' : Html::convDate($version['change_date']),
            'change_comment' => $version['change_comment'],
            'data'           => $data,
        ];
    }

    /**
     * @param Dataset $dataset
     * @param array{frozen: Frozen}|null $current
     * @return array<int, array{name: string, unit: string, used: bool}>
     */
    private static function describeVariables(array $dataset, ?array $current): array
    {
        $variables = [];
        foreach ($dataset['variables'] as $id => $variable) {
            $variables[$id] = $variable + ['used' => $current !== null && self::isUsed($current['frozen'], $id)];
        }

        return $variables;
    }

    /** @param array<int, Variable> $variables */
    private static function csvExample(array $variables): string
    {
        $names = array_map(
            static fn (string $name): string => str_replace([';', '"'], ' ', $name),
            array_column($variables, 'name')
        );

        return implode("\n", [
            implode(';', ['month', ...$names]),
            implode(';', ['2026-01', ...array_fill(0, count($names), '320')]),
            implode(';', ['2026-02', ...array_fill(0, count($names), '275,5')]),
        ]);
    }

    /**
     * Données de chaque mois : période de référence, mois suivants, et mois où seule une variable est saisie.
     *
     * @param Dataset $dataset
     * @param list<Observation> $baseline
     * @param list<Observation> $after
     * @return list<array{month: string, baseline: bool, kwh: string, problem: string, values: list<string>,
     *     has_value: bool}> du plus récent au plus ancien
     */
    private static function describeMonths(array $dataset, array $baseline, array $after): array
    {
        $rows = [];
        $isBaseline = array_fill_keys(array_column($baseline, 'month'), true);
        $byMonth = array_column($baseline, null, 'month') + array_column($after, null, 'month');
        $entered = array_keys(array_merge([], ...array_values($dataset['values'])));
        $others = array_values(array_diff($entered, array_keys($byMonth)));
        $byMonth += array_column(
            self::observations($dataset, $others, Monthly::seriesIn($dataset['readings'], $others)),
            null,
            'month'
        );
        krsort($byMonth);
        foreach ($byMonth as $month => $observation) {
            $known = array_filter($observation['values'], static fn (?float $value): bool => $value !== null);
            $rows[] = [
                'month'     => (string) $month,
                'baseline'  => isset($isBaseline[$month]),
                'kwh'       => self::kwh($observation['kwh']),
                'problem'   => self::readingLabels()[$observation['state']],
                'values'    => array_map(
                    static fn (?float $value): string
                        => $value === null ? '' : EnvironmentalIndicator::formatNumber($value),
                    array_values($observation['values'])
                ),
                'has_value' => $known !== [],
            ];
        }

        return $rows;
    }

    /**
     * @param list<Line> $lines
     * @param array{frozen: Frozen}|null $current
     * @return list<array<string, mixed>>
     */
    private static function describeLines(array $lines, ?array $current): array
    {
        $names = $current === null ? [] : array_column($current['frozen']['variables'], 'name', 'id');
        $rows = [];
        foreach ($lines as $line) {
            $about = implode(', ', array_intersect_key($names, array_flip($line['variables'])));
            $rows[] = [
                'month'    => $line['month'],
                'kwh'      => self::kwh($line['kwh']),
                'expected' => self::kwh($line['expected']),
                'saving'   => self::kwh($line['saving']),
                'better'   => $line['saving'] !== null && $line['saving'] >= 0,
                'why'      => match ($line['state']) {
                    Report::STATE_NO_VARIABLE    => sprintf(__('Missing value: %s', 'grcmanager'), $about),
                    Report::STATE_OUT_OF_RANGE   => sprintf(
                        __('Outside the range observed during the baseline period: %s', 'grcmanager'),
                        $about
                    ),
                    Report::STATE_NO_CONSUMPTION => self::readingLabels()[$line['reading_state']],
                    Report::STATE_NOT_MEANINGFUL => __(
                        'The equation gives a consumption that makes no sense for this month.',
                        'grcmanager'
                    ),
                    default                      => '',
                },
            ];
        }

        return $rows;
    }

    /**
     * @param list<Line> $lines
     * @return list<array<string, mixed>>
     */
    private static function describeYears(array $lines): array
    {
        $rows = [];
        foreach (Report::years($lines) as $year => $total) {
            $rows[] = [
                'year'     => $year,
                'months'   => $total['months'],
                'skipped'  => $total['skipped'],
                'kwh'      => self::kwh($total['kwh']),
                'expected' => self::kwh($total['expected']),
                'saving'   => self::kwh($total['saving']),
                'better'   => $total['saving'] >= 0,
                'percent'  => $total['percent'] === null
                    ? ''
                    : EnvironmentalIndicator::formatNumber(round($total['percent'], 1)),
            ];
        }

        return $rows;
    }

    /**
     * Courbes mesurée et attendue : période de référence (données figées), puis mois suivants. Un mois
     * non comparable laisse un vide, jamais une valeur inventée.
     *
     * @param array{frozen: Frozen} $current
     * @param list<Line> $lines
     * @return array<string, mixed>
     */
    private static function chart(array $current, array $lines): array
    {
        $training = [];
        foreach ($current['frozen']['data'] as $row) {
            $training[] = ['month' => $row['month'], 'state' => Monthly::STATE_OK] + $row;
        }
        $all = [...Report::report($current['frozen'], $training), ...$lines];
        $round = static fn (?float $value): ?float => $value === null ? null : round($value, 1);

        return [
            'months'          => array_column($all, 'month'),
            'measured'        => array_map($round, array_column($all, 'kwh')),
            'expected'        => array_map($round, array_column($all, 'expected')),
            'measured_label'  => __('Measured', 'grcmanager'),
            'expected_label'  => __('Expected', 'grcmanager'),
            'baseline_label'  => __('Baseline period', 'grcmanager'),
            'baseline_months' => count($training),
        ];
    }
}
