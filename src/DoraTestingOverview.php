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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Services\Dora\RegisterRules;
use GlpiPlugin\Grcmanager\Services\Dora\ResilienceTestRules as Rules;
use Html;
use Session;

/**
 * Issue #1893 : programme annuel de tests DORA : taux de réalisation, tests en retard, fonctions critiques
 * ou importantes sans test dans l'année (article 24, paragraphe 6), faiblesses à corriger en retard, reprise
 * du programme de l'année précédente ; mêmes chiffres pour les cartes du tableau de bord et les preuves des
 * articles 24 à 27.
 *
 * Seuls les tests, processus et non-conformités que la personne peut lire sont comptés. Sans le droit de la
 * continuité, les fonctions ne sont pas évaluées (null), au lieu d'afficher « aucune ».
 */
final class DoraTestingOverview
{
    /** Mesures de l'annexe A que les tests de résilience documentent. */
    public const EVIDENCE_CONTROLS = ['A.5.35', 'A.8.8', 'A.8.29'];

    /** Mesure que le renseignement sur la menace d'un TLPT documente. */
    public const TLPT_EVIDENCE_CONTROLS = ['A.5.7'];

    /**
     * Tests lisibles du programme de l'année, ou réalisés dans l'année.
     *
     * @return list<array{id: int, year: int, planned_date: ?string, performed_date: ?string, result: string,
     *     functions: list<int>, findings: list<int>}>
     */
    private static function tests(int $year): array
    {
        global $DB;

        if (!DoraTest::canView()) {
            return [];
        }
        $table = DoraTest::getTable();
        $rows = iterator_to_array($DB->request([
            'SELECT' => ['id', 'year', 'planned_date', 'performed_date', 'result'],
            'FROM'   => $table,
            'WHERE'  => array_merge([[
                'OR' => [
                    ['year' => $year],
                    [
                        ['performed_date' => ['>=', $year . '-01-01']],
                        ['performed_date' => ['<=', $year . '-12-31']],
                    ],
                ],
            ]], EntityPerimeter::criteria($table)),
            'ORDER'  => 'id',
        ]), false);
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $functions = DoraTestLinks::byItem(DoraTest::class, $ids, BusinessProcess::class);
        $findings = DoraTestLinks::byItem(DoraTest::class, $ids, Nonconformity::class);

        return array_map(static fn (array $row): array => [
            'id'             => (int) $row['id'],
            'year'           => (int) $row['year'],
            'planned_date'   => RegisterRules::date($row['planned_date']),
            'performed_date' => RegisterRules::date($row['performed_date']),
            'result'         => (string) $row['result'],
            'functions'      => $functions[(int) $row['id']] ?? [],
            'findings'       => $findings[(int) $row['id']] ?? [],
        ], $rows);
    }

    /**
     * Chiffres du programme de l'année.
     *
     * @return array{total: int, done: int, overdue: int, rate: ?int, last: string, critical: ?int, untested: ?int,
     *     findings: array{open: int, overdue: int}, functions: list<array<string, mixed>>}
     */
    public static function figures(int $year): array
    {
        $today = CalibrationPlan::today();
        $tests = self::tests($year);
        $programme = array_filter($tests, static fn (array $test): bool => $test['year'] === $year);
        $done = count(array_filter($programme, static fn (array $test): bool => $test['performed_date'] !== null));
        $overdue = count(array_filter(
            $programme,
            static fn (array $test): bool => Rules::state($test['planned_date'], $test['performed_date'], $today)
                === Rules::STATE_OVERDUE
        ));
        $dates = array_filter(array_column($tests, 'performed_date'));
        $functions = self::criticalFunctions($tests, $year);

        return [
            'total'     => count($programme),
            'done'      => $done,
            'overdue'   => $overdue,
            'rate'      => Rules::completion($done, count($programme)),
            'last'      => $dates === [] ? '' : (string) Html::convDate(max($dates)),
            'critical'  => $functions === null ? null : count($functions),
            'untested'  => $functions === null
                ? null : count(array_filter($functions, static fn (array $row): bool => $row['done'] === 0)),
            'findings'  => DoraTestFindings::counts(array_merge([], ...array_column($tests, 'findings'))),
            'functions' => $functions ?? [],
        ];
    }

    /**
     * Fonctions critiques ou importantes et leur couverture dans l'année ; null sans le droit de la
     * continuité, ou si DORA est désactivé.
     *
     * @param list<array{id: int, year: int, performed_date: ?string, functions: list<int>}> $tests
     * @return list<array{id: int, name: string, url: string, pending: int, done: int, last_date: string,
     *     last_url: string, recovery: int}>|null
     */
    private static function criticalFunctions(array $tests, int $year): ?array
    {
        if (!BusinessProcess::canView() || !DoraTest::canView()) {
            return null;
        }
        $functions = array_filter(DoraTestLinks::functions(), static fn (array $row): bool => $row['critical']);
        $coverage = Rules::coverage(array_keys($functions), $tests, $year);
        $recovery = self::recoveryTests(array_keys($functions), $year);
        $rows = [];
        foreach ($functions as $id => $function) {
            $row = $coverage[$id];
            $rows[] = [
                'id'        => $id,
                'name'      => $function['name'],
                'url'       => $function['url'],
                'pending'   => $row['pending'],
                'done'      => $row['done'],
                'last_date' => $row['last_date'] === '' ? '' : (string) Html::convDate($row['last_date']),
                'last_url'  => $row['last_id'] > 0 ? DoraTest::getFormURLWithID($row['last_id']) : '',
                'recovery'  => $recovery[$id] ?? 0,
            ];
        }
        // Les fonctions jamais testées dans l'année d'abord.
        usort($rows, static fn (array $a, array $b): int => [$a['done'] > 0, $a['pending'] > 0, $a['name']]
            <=> [$b['done'] > 0, $b['pending'] > 0, $b['name']]);

        return $rows;
    }

    /**
     * Tests de reprise de la continuité (BusinessProcessRecovery) de l'année, par processus : montrés à titre
     * d'information, ils ne remplacent pas un test du programme.
     *
     * @param list<int> $processes processus lisibles
     * @return array<int, int>
     */
    private static function recoveryTests(array $processes, int $year): array
    {
        global $DB;

        $counts = [];
        if ($processes === []) {
            return $counts;
        }
        foreach (
            $DB->request([
                'SELECT'  => ['plugin_grcmanager_businessprocesses_id'],
                'COUNT'   => 'cpt',
                'FROM'    => BusinessProcessRecovery::getTable(),
                'WHERE'   => [
                    'plugin_grcmanager_businessprocesses_id' => $processes,
                    ['test_date' => ['>=', $year . '-01-01']],
                    ['test_date' => ['<=', $year . '-12-31']],
                ],
                'GROUPBY' => ['plugin_grcmanager_businessprocesses_id'],
            ]) as $row
        ) {
            $counts[(int) $row['plugin_grcmanager_businessprocesses_id']] = (int) $row['cpt'];
        }

        return $counts;
    }

    // ------------------------------------------------------------------ Page du programme

    public static function show(mixed $requestedYear): void
    {
        $today = CalibrationPlan::today();
        $current = Rules::year($today);
        $year = Rules::requestedYear($requestedYear, $today);
        $years = array_unique([...range($current - 3, $current + 1), $year]);
        rsort($years);
        $figures = self::figures($year);
        $canCreate = DoraTest::canCreate();

        TemplateRenderer::getInstance()->display('@grcmanager/dora/testing_overview.html.twig', [
            'year'          => $year,
            'years'         => $years,
            'figures'       => $figures,
            'programme_url' => self::searchUrl([
                ['field' => DoraTest::SEARCH_YEAR, 'searchtype' => 'equals', 'value' => $year],
            ], $year),
            'overdue_url'   => self::searchUrl([
                ['field' => DoraTest::SEARCH_YEAR, 'searchtype' => 'equals', 'value' => $year],
                [
                    'link'  => 'AND', 'field' => DoraTest::SEARCH_PLANNED, 'searchtype' => 'lessthan',
                    'value' => $today,
                ],
                ['link' => 'AND', 'field' => DoraTest::SEARCH_PERFORMED, 'searchtype' => 'empty', 'value' => 'null'],
            ], $year),
            'add_url'       => $canCreate ? DoraTest::getFormURL() : '',
            'can_copy'      => $canCreate && self::previousProgramme($year) !== [],
            'register_url'  => DoraRegister::canView() ? DoraRegister::getSearchURL() : '',
            'csrf_token'    => Session::getNewCSRFToken(),
        ]);
    }

    /** @param list<array<string, mixed>> $criteria */
    private static function searchUrl(array $criteria, int $year): string
    {
        return DoraTest::getSearchURL() . '?' . http_build_query([
            'reset' => 'reset', 'programme_year' => $year, 'criteria' => $criteria,
        ]);
    }

    /** @return list<int> tests lisibles du programme de l'année précédente */
    private static function previousProgramme(int $year): array
    {
        $previous = array_filter(
            self::tests($year - 1),
            static fn (array $test): bool => $test['year'] === $year - 1
        );

        return array_column($previous, 'id');
    }

    /**
     * Reprend le programme de l'année précédente : un test prévu à la même date un an plus tard, avec le
     * même type, les mêmes systèmes, fonctions et testeurs. Ni résultat ni constat, et l'indépendance est à
     * revérifier. Un test du même nom déjà au programme de l'année dans la même entité n'est pas repris.
     *
     * @return int nombre de tests ajoutés
     */
    public static function copyPreviousYear(int $year): int
    {
        $added = 0;
        foreach (DoraTest::canCreate() ? self::previousProgramme($year) : [] as $id) {
            $source = new DoraTest();
            if (!$source->getFromDB($id)) {
                continue;
            }
            $input = array_intersect_key($source->fields, array_flip([
                'entities_id', 'is_recursive', 'name', 'test_type', 'scope', 'tester', 'tester_name',
                'users_id_owner',
            ]));
            $input['planned_date'] = Rules::nextYear((string) $source->fields['planned_date']);
            $input['suppliers_id'] = FormPreset::readableId(
                \Supplier::class,
                (int) $source->fields['suppliers_id']
            );
            $exists = countElementsInTable(DoraTest::getTable(), [
                'entities_id' => (int) $input['entities_id'], 'name' => $input['name'], 'year' => $year,
            ]) > 0;
            $test = new DoraTest();
            if ($exists || !$test->can(-1, CREATE, $input) || (int) $test->add($input) <= 0) {
                continue;
            }
            foreach (DoraTestLinks::ids($source, BusinessProcess::class) as $function) {
                DoraTestLinks::add($test, BusinessProcess::class, $function);
            }
            $added++;
        }

        return $added;
    }

    // ------------------------------------------------------------------ Tableau de bord et preuves

    /**
     * Carte « Programme de tests DORA réalisé » de l'année en cours. Vide sans le droit ou sans DORA.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function completionCard(array $params = []): array
    {
        $rate = DoraTest::canView() ? self::figures(Rules::year(CalibrationPlan::today()))['rate'] : null;

        return [
            'number' => $rate ?? 0,
            'url'    => DoraTest::canView() ? DoraTest::getSearchURL() : '',
            'label'  => $params['label'] ?? __('DORA tests performed this year (%)', 'grcmanager'),
            'icon'   => DoraTest::getIcon(),
        ];
    }

    /**
     * Carte « Fonctions critiques sans test DORA cette année ».
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function untestedCard(array $params = []): array
    {
        $allowed = DoraTest::canView() && BusinessProcess::canView();

        return [
            'number' => $allowed ? (int) self::figures(Rules::year(CalibrationPlan::today()))['untested'] : 0,
            'url'    => $allowed ? DoraTest::getSearchURL() : '',
            'label'  => $params['label'] ?? __('Critical functions without a DORA test this year', 'grcmanager'),
            'icon'   => 'ti ti-shield-question',
        ];
    }

    /**
     * Preuve d'une mesure de l'annexe A, null si elle n'est pas concernée ou sans droit de lire les tests.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        $tests = in_array($code, self::EVIDENCE_CONTROLS, true) && DoraTest::canView();
        $tlpt = in_array($code, [...self::EVIDENCE_CONTROLS, ...self::TLPT_EVIDENCE_CONTROLS], true)
            && DoraTlpt::canView();
        $evidence = self::regulationEvidence($tests, $tlpt);

        return ($evidence['programme']['total'] ?? 0) === 0 && $evidence['tlpt'] === [] ? null : $evidence;
    }

    /**
     * Preuves calculées des articles 24 à 27, montrées sous le référentiel DORA et dans la SoA. La ligne du
     * TLPT n'existe que pour qui a le droit dédié.
     *
     * @return array{year: int, programme: ?array<string, mixed>, programme_url: string,
     *     tlpt: list<array<string, mixed>>, tlpt_url: string}
     */
    public static function regulationEvidence(bool $tests = true, bool $tlpt = true): array
    {
        $year = Rules::year(CalibrationPlan::today());

        return [
            'year'          => $year,
            'programme'     => $tests && DoraTest::canView() ? self::figures($year) : null,
            'programme_url' => DoraTest::getSearchURL(),
            'tlpt'          => $tlpt ? DoraTlpt::cycles() : [],
            'tlpt_url'      => DoraTlpt::getSearchURL(),
        ];
    }
}
