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
use GlpiPlugin\Grcmanager\Config\Block\MonteCarloBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Install\RiskSimulationTables;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialExposureRules;
use GlpiPlugin\Grcmanager\Services\Risk\LossEventRules;
use GlpiPlugin\Grcmanager\Services\Risk\MonteCarloRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\MonteCarloSettings;
use Html;
use Session;

/**
 * Issue #1183, dernier lot : simulation de Monte-Carlo de la perte annuelle, par risque et pour le
 * portefeuille (rubrique « Analyses de risques »).
 *
 * Données de chaque risque non clos des entités de la session (MonteCarloRules pour la méthode) :
 * - estimation financière (#541, RiskFinancialEstimate) si elle est activée et saisie : fréquence et
 *   fourchette de perte avant et, si elles sont données, après traitement ;
 * - sinon, pertes réelles des trois dernières années (LossEvent::recentEventsByRisk()).
 * Un risque sans l'une ni l'autre n'est pas simulé.
 *
 * Le calcul se lance à la demande (droit de modifier le registre des risques) et son résultat est
 * gardé par périmètre (entités de la session) : l'ouverture de la page ne calcule ni n'écrit rien,
 * elle montre le dernier résultat, signalé s'il est antérieur à une modification des risques ou des
 * événements de perte. Lecture avec le droit du registre des risques ; un risque n'est nommé que
 * s'il est visible dans les entités de la session.
 */
class RiskSimulation extends CommonGLPI
{
    public const RIGHTNAME = Risk::RIGHTNAME;

    /** Statut d'un risque qui n'est plus simulé. */
    private const CLOSED_STATUS = 'closed';

    public static function getTypeName($nb = 0)
    {
        return __('Loss simulation', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-chart-area-line';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/risksimulation.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    /** Lancer le calcul enregistre son résultat : droit de modifier le registre des risques. */
    public static function canRun(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /**
     * Empreinte du périmètre : les entités de la session, triées.
     */
    public static function perimeter(): string
    {
        $entities = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
        sort($entities);

        // Issue #1498 : clé du cache des simulations (colonne perimeter), ni secret ni preuve ;
        // changer d'algorithme rendrait orphelines les simulations déjà enregistrées.
        return sha1(implode(',', $entities)); // NOSONAR : clé de cache non sécuritaire
    }

    /**
     * Données des risques non clos du périmètre, prêtes pour MonteCarloRules::simulate(), et
     * décompte par origine.
     *
     * @return array{risks: list<array{id: int, source: string, before: array{frequency: float,
     *     severity: array<string, float|string>}, after: array{frequency: float,
     *     severity: array<string, float|string>}|null}>, estimate: int, history: int, without: int}
     */
    public static function inputs(?string $today = null): array
    {
        global $DB;

        $today ??= date('Y-m-d');
        $events = LossEvent::recentEventsByRisk($today);
        $useEstimate = FinancialEstimateSettings::enabled();
        $table = Risk::getTable();
        $inputs = ['risks' => [], 'estimate' => 0, 'history' => 0, 'without' => 0];
        foreach (
            $DB->request([
                'SELECT' => array_merge(['id'], FinancialExposureRules::inputFields()),
                'FROM'   => $table,
                'WHERE'  => array_merge(
                    [['NOT' => ['status' => self::CLOSED_STATUS]]],
                    EntityPerimeter::criteria($table)
                ),
                'ORDER'  => 'id',
            ]) as $row
        ) {
            $id = (int) $row['id'];
            $before = $useEstimate ? FinancialExposureRules::effectiveBefore($row) : null;
            if ($before !== null) {
                $after = FinancialExposureRules::effectiveAfter($row, $before);
                $inputs['risks'][] = [
                    'id'     => $id,
                    'source' => Rules::SOURCE_ESTIMATE,
                    'before' => Rules::estimateModel($before),
                    'after'  => $after !== null ? Rules::estimateModel($after) : null,
                ];
                $inputs['estimate']++;
                continue;
            }
            $history = Rules::historyModel($events[$id] ?? [], $today);
            if ($history === null) {
                $inputs['without']++;
                continue;
            }
            $inputs['risks'][] = [
                'id'     => $id,
                'source' => Rules::SOURCE_HISTORY,
                'before' => ['frequency' => $history['frequency'], 'severity' => $history['severity']],
                'after'  => null,
            ];
            $inputs['history']++;
        }

        return $inputs;
    }

    /**
     * Lance la simulation du périmètre de la session et garde son résultat (le précédent du même
     * périmètre est remplacé). L'appelant a vérifié canRun().
     *
     * @return array<string, mixed> résultat enregistré
     */
    public static function run(?string $today = null): array
    {
        global $DB;

        $today ??= date('Y-m-d');
        $settings = MonteCarloSettings::load();
        $inputs = self::inputs($today);
        $result = Rules::simulate($inputs['risks'], $settings['iterations'], $settings['seed']) + [
            'today'    => $today,
            'estimate' => $inputs['estimate'],
            'history'  => $inputs['history'],
            'without'  => $inputs['without'],
        ];
        $perimeter = self::perimeter();
        $DB->delete(RiskSimulationTables::SIMULATIONS, ['perimeter' => $perimeter]);
        $DB->insert(RiskSimulationTables::SIMULATIONS, [
            'entities_id'   => Session::getActiveEntity(),
            'perimeter'     => $perimeter,
            'iterations'    => $result['iterations'],
            'seed'          => $result['seed'],
            'risks_count'   => count($result['risks']),
            'result'        => json_encode($result, JSON_THROW_ON_ERROR),
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => date('Y-m-d H:i:s'),
        ]);

        return $result;
    }

    /**
     * Dernier résultat du périmètre de la session, null s'il n'y en a pas (lecture seule).
     *
     * @return array{date: string, users_id: int, result: array<string, mixed>}|null
     */
    public static function latest(): ?array
    {
        global $DB;

        foreach (
            $DB->request([
                'FROM'  => RiskSimulationTables::SIMULATIONS,
                'WHERE' => ['perimeter' => self::perimeter()],
                'ORDER' => 'id DESC',
                'LIMIT' => 1,
            ]) as $row
        ) {
            $result = json_decode((string) $row['result'], true);
            if (!is_array($result) || !isset($result['portfolio'], $result['risks'])) {
                return null;
            }

            return [
                'date'     => (string) $row['date_creation'],
                'users_id' => (int) $row['users_id'],
                'result'   => $result,
            ];
        }

        return null;
    }

    /**
     * Dernière modification des risques ou des événements de perte du périmètre (vide sans aucune).
     */
    public static function lastChange(): string
    {
        global $DB;

        $last = '';
        foreach ([Risk::getTable(), LossEvent::getTable()] as $table) {
            foreach (
                $DB->request([
                    'SELECT' => ['MAX' => 'date_mod AS last'],
                    'FROM'   => $table,
                    'WHERE'  => EntityPerimeter::criteria($table),
                ]) as $row
            ) {
                $last = max($last, (string) ($row['last'] ?? ''));
            }
        }

        return $last;
    }

    /**
     * Variables du gabarit de la page.
     *
     * @return array<string, mixed>
     */
    public static function pageData(): array
    {
        $settings = MonteCarloSettings::load();
        $latest = self::latest();
        $data = [
            'can_run'        => self::canRun(),
            'run_url'        => self::getSearchURL(),
            'iterations'     => Html::formatNumber($settings['iterations'], false, 0),
            'seed'           => $settings['seed'],
            'years'          => LossEventRules::WINDOW_YEARS,
            'estimate_on'    => FinancialEstimateSettings::enabled(),
            'loss_event_url' => LossEvent::getSearchURL(),
            'config_url'     => Session::haveRight(Installer::RIGHT_NAME, READ)
                ? ConfigTabs::anchorUrl(MonteCarloBlock::ANCHOR) : '',
            'result'         => null,
        ];
        if ($latest === null) {
            return $data;
        }
        $result = $latest['result'];
        $lastChange = self::lastChange();

        return ['result' => self::resultView($result) + [
            'date'          => Html::convDateTime($latest['date']),
            'user'          => $latest['users_id'] > 0 ? getUserName($latest['users_id']) : '',
            'stale'         => $lastChange !== '' && $lastChange > $latest['date'],
            'other_settings' => (int) ($result['requested_iterations'] ?? 0) !== $settings['iterations']
                || (int) ($result['seed'] ?? 0) !== $settings['seed'],
        ]] + $data;
    }

    /**
     * Textes du résultat enregistré : portefeuille, risques visibles et données du graphique.
     *
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    public static function resultView(array $result): array
    {
        $before = (array) $result['portfolio']['before'];
        $after = (array) $result['portfolio']['after'];
        $rows = [];
        foreach (self::metrics() as $key => $label) {
            $rows[] = [
                'label'  => $label,
                'key'    => $key,
                'before' => FinancialEstimateSettings::format((float) $before[$key]),
                'after'  => FinancialEstimateSettings::format((float) $after[$key]),
                'saved'  => FinancialEstimateSettings::format(round((float) $before[$key] - (float) $after[$key], 2)),
            ];
        }
        $titles = self::visibleTitles(array_map(
            static fn(array $risk): int => (int) $risk['id'],
            (array) $result['risks']
        ));
        $risks = [];
        $curves = ['portfolio' => ['before' => $before['curve'], 'after' => $after['curve']]];
        $choices = [['value' => 'portfolio', 'label' => __('All the simulated risks', 'grcmanager')]];
        foreach ((array) $result['risks'] as $risk) {
            $id = (int) $risk['id'];
            if (!isset($titles[$id])) {
                continue;
            }
            $estimate = $risk['source'] === Rules::SOURCE_ESTIMATE;
            $risks[] = [
                'id'          => $id,
                'title'       => $titles[$id],
                'url'         => Risk::getFormURLWithID($id),
                'source'      => $estimate ? __('Financial estimate', 'grcmanager') : __('Loss history', 'grcmanager'),
                'source_icon' => $estimate ? 'ti ti-report-money' : 'ti ti-receipt-2',
                'source_class' => $estimate
                    ? 'bg-blue-subtle text-blue-emphasis' : 'bg-purple-subtle text-purple-emphasis',
                'frequency'   => Html::formatNumber((float) $risk['frequency'], false, 2),
                'treated'     => (bool) $risk['treated'],
                'p95_value'   => (float) $risk['before']['p95'],
                'mean_before' => FinancialEstimateSettings::format((float) $risk['before']['mean']),
                'p95_before'  => FinancialEstimateSettings::format((float) $risk['before']['p95']),
                'p99_before'  => FinancialEstimateSettings::format((float) $risk['before']['p99']),
                'mean_after'  => FinancialEstimateSettings::format((float) $risk['after']['mean']),
                'p95_after'   => FinancialEstimateSettings::format((float) $risk['after']['p95']),
                'probability' => Html::formatNumber((float) $risk['before']['loss_probability'], false, 0),
            ];
            $curves[(string) $id] = ['before' => $risk['before']['curve'], 'after' => $risk['after']['curve']];
        }
        usort($risks, static fn(array $a, array $b): int => $b['p95_value'] <=> $a['p95_value']);
        foreach ($risks as $risk) {
            $choices[] = ['value' => (string) $risk['id'], 'label' => $risk['title']];
        }

        return [
            'iterations'    => Html::formatNumber((int) $result['iterations'], false, 0),
            'reduced'       => (int) $result['iterations'] < (int) ($result['requested_iterations'] ?? 0),
            'seed'          => (int) $result['seed'],
            'estimate'      => (int) ($result['estimate'] ?? 0),
            'history'       => (int) ($result['history'] ?? 0),
            'without'       => (int) ($result['without'] ?? 0),
            'treated'       => (int) ($result['portfolio']['treated'] ?? 0),
            'simulated'     => count((array) $result['risks']),
            'rows'          => $rows,
            'probability_before' => Html::formatNumber((float) $before['loss_probability'], false, 0),
            'probability_after'  => Html::formatNumber((float) $after['loss_probability'], false, 0),
            'risks'         => $risks,
            'hidden'        => count((array) $result['risks']) - count($risks),
            'choices'       => $choices,
            'chart'         => [
                'curves'       => $curves,
                'before_label' => __('Before treatment', 'grcmanager'),
                'after_label'  => __('After treatment', 'grcmanager'),
                'x_label'      => sprintf(__('Annual loss (%s)', 'grcmanager'), FinancialEstimateSettings::currency()),
                'y_label'      => __('Probability of exceeding it (%)', 'grcmanager'),
            ],
        ];
    }

    /**
     * Repères du portefeuille, en langage simple.
     *
     * @return array<string, string>
     */
    public static function metrics(): array
    {
        return [
            'mean' => __('Average year', 'grcmanager'),
            'p50'  => __('One year in two (P50, median)', 'grcmanager'),
            'p90'  => __('Bad year, one in ten (P90)', 'grcmanager'),
            'p95'  => __('Very bad year, one in twenty (P95)', 'grcmanager'),
            'p99'  => __('Extreme year, one in a hundred (P99)', 'grcmanager'),
        ];
    }

    /**
     * Titres des risques visibles dans les entités de la session, parmi $ids.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    private static function visibleTitles(array $ids): array
    {
        global $DB;

        if ($ids === []) {
            return [];
        }
        $table = Risk::getTable();
        $titles = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'title'],
                'FROM'   => $table,
                'WHERE'  => array_merge(['id' => $ids], EntityPerimeter::criteria($table)),
            ]) as $row
        ) {
            $titles[(int) $row['id']] = (string) $row['title'];
        }

        return $titles;
    }
}
