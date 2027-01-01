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
use Dropdown;
use Entity;
use GlpiPlugin\Grcmanager\Install\IsmsResourceTables as Tables;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceRules as Rules;
use GlpiPlugin\Grcmanager\Services\Governance\IsmsResourceSettings as Settings;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialEstimateSettings;
use GlpiPlugin\Grcmanager\Services\Risk\FinancialExposureRules;
use GlpiPlugin\Grcmanager\Services\Risk\ResidualSuggestionSettings;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use Html;
use Session;

/**
 * Issue #1865 : ressources du SMSI (exigence 7.1), page de la rubrique « Organisation du SMSI » :
 * enveloppe annuelle de l'entité (budget accordé, effectifs internes, prestataires), consommé, engagé
 * et restant, ventilation par risque, par mesure et par domaine de l'Annexe A, actions non chiffrées
 * ou non financées, coût du point de risque gagné.
 *
 * Droits : lecture de la rubrique et accès au SMSI pour ouvrir la page ; les MONTANTS exigent en plus
 * le droit distinct « Budget du SMSI » (BUDGET_RIGHT). Sans lui, aucun montant, pourcentage ou alerte
 * tiré d'un montant ne quitte cette classe : effectifs, charges et états seulement. Les noms des
 * risques et des mesures exigent la lecture de leur registre.
 *
 * Entités : seulement les lignes des entités de la session, sans les entités parentes.
 *
 * Classe sans table au sens de GLPI (CommonGLPI) : ni recherche, ni historique, ni API ne peuvent
 * montrer ces montants à qui n'a pas le droit.
 */
class IsmsResources extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ORGANISATION;

    /** Droit « Budget du SMSI » : lire les montants (READ), saisir budget, coûts et charges (UPDATE). */
    public const BUDGET_RIGHT = 'plugin_grcmanager_ismsbudget';

    /** Lignes montrées dans chaque tableau de la page. */
    public const MAX_ROWS = 100;

    public static function getTypeName($nb = 0)
    {
        return __('ISMS resources', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-coins';
    }

    /** Table des enveloppes, comptée par le lien de l'exigence 7.1 (IsmsRequirement::getLinkedModule()). */
    public static function getTable(): string
    {
        return Tables::BUDGETS;
    }

    public static function canView(): bool
    {
        return StandardRights::has(StandardRules::ISO27001) && (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function canSeeAmounts(): bool
    {
        return (bool) Session::haveRight(self::BUDGET_RIGHT, READ);
    }

    /** Saisir des montants suppose de pouvoir les lire. */
    public static function canEditAmounts(): bool
    {
        return self::canSeeAmounts() && (bool) Session::haveRight(self::BUDGET_RIGHT, UPDATE);
    }

    public static function canEditEnvelope(): bool
    {
        return self::canView() && self::canEditAmounts() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/ismsresources.php';
    }

    /**
     * @return array<string, mixed>|false
     */
    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getTypeName(1),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    /** Montant affichable, vide sans montant ou sans le droit. */
    public static function money(?float $amount): string
    {
        return self::canSeeAmounts() ? FinancialEstimateSettings::format($amount) : '';
    }

    public static function number(?float $value): string
    {
        return $value === null ? '' : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    public static function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Nombre saisi (virgule ou point) ; null si vide. Faux, avec un message, s'il est invalide.
     */
    public static function parse(mixed $value, float $max): float|false|null
    {
        [$number, $error] = FinancialExposureRules::parseNumber($value, $max);
        if ($error !== null) {
            Session::addMessageAfterRedirect(
                htmlescape(__('Enter positive numbers only, for example 12500 or 1.5.', 'grcmanager')),
                false,
                ERROR
            );

            return false;
        }

        return $number === null ? null : round($number, 2);
    }

    /**
     * Exercices proposés : ceux déjà saisis dans les entités de la session, le précédent, l'exercice
     * en cours et le suivant.
     *
     * @return array<int, string>
     */
    public static function years(): array
    {
        global $DB;

        $current = Settings::currentYear();
        $years = [$current - 1, $current, $current + 1];
        foreach ([Tables::BUDGETS, Tables::RESOURCES] as $table) {
            foreach (
                $DB->request([
                    'SELECT'   => 'fiscal_year',
                    'DISTINCT' => true,
                    'FROM'     => $table,
                    'WHERE'    => array_merge(
                        [['NOT' => ['fiscal_year' => null]]],
                        EntityPerimeter::criteria($table, false)
                    ),
                ]) as $row
            ) {
                $years[] = (int) $row['fiscal_year'];
            }
        }
        $years = array_unique($years);
        rsort($years);
        $month = Settings::startMonth();
        $labels = [];
        foreach ($years as $year) {
            $labels[$year] = Rules::yearLabel($year, $month);
        }

        return $labels;
    }

    // ---------------------------------------------------------------------------------------------
    // Enveloppe annuelle
    // ---------------------------------------------------------------------------------------------

    /**
     * Enveloppes de l'exercice dans les entités de la session, par entité.
     *
     * @return array<int, array{budget: ?float, internal: ?float, contractor: ?float, comment: string,
     *     date_mod: ?string, users_id: int}>
     */
    public static function envelopes(int $year): array
    {
        global $DB;

        $envelopes = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::BUDGETS,
                'WHERE' => array_merge(
                    ['fiscal_year' => $year],
                    EntityPerimeter::criteria(Tables::BUDGETS, false)
                ),
                'ORDER' => 'entities_id',
            ]) as $row
        ) {
            $envelopes[(int) $row['entities_id']] = [
                'budget'     => self::nullableFloat($row['budget']),
                'internal'   => self::nullableFloat($row['internal_fte']),
                'contractor' => self::nullableFloat($row['contractor_fte']),
                'comment'    => (string) ($row['comment'] ?? ''),
                'date_mod'   => $row['date_mod'],
                'users_id'   => (int) $row['users_id_lastupdater'],
            ];
        }

        return $envelopes;
    }

    /**
     * Enregistre l'enveloppe de l'entité active pour un exercice.
     *
     * @param array<string, mixed> $input
     */
    public static function saveEnvelope(array $input): bool
    {
        global $DB;

        $year = Rules::normalizeYear($input['fiscal_year'] ?? null);
        if ($year === null || !self::canEditEnvelope()) {
            return false;
        }
        $limits = [
            'budget'         => Rules::AMOUNT_MAX,
            'internal_fte'   => Rules::FTE_MAX,
            'contractor_fte' => Rules::FTE_MAX,
        ];
        $values = [];
        foreach ($limits as $field => $max) {
            $number = self::parse($input[$field] ?? null, $max);
            if ($number === false) {
                return false;
            }
            $values[$field] = $number;
        }
        $entityId = EntityPerimeter::activeEntity();
        $now = date('Y-m-d H:i:s');
        $where = ['entities_id' => $entityId, 'fiscal_year' => $year];
        $values += [
            'comment'              => trim((string) ($input['comment'] ?? '')),
            'users_id_lastupdater' => (int) Session::getLoginUserID(),
            'date_mod'             => $now,
        ];
        if (countElementsInTable(Tables::BUDGETS, $where) === 0) {
            $values['date_creation'] = $now;
        }
        $saved = (bool) $DB->updateOrInsert(Tables::BUDGETS, $values, $where);
        if ($saved) {
            // Trace de la saisie, sans les montants : le journal a son propre droit de lecture.
            AuditLog::record('update', self::class, $entityId, 0, 'success', ['fiscal_year' => $year]);
        }

        return $saved;
    }

    // ---------------------------------------------------------------------------------------------
    // Lignes : actions de traitement et mesures
    // ---------------------------------------------------------------------------------------------

    /**
     * Ressources saisies pour des actions de traitement.
     *
     * @param list<int> $actionIds
     * @return array<int, array<string, mixed>> action => ligne
     */
    public static function actionResources(array $actionIds): array
    {
        global $DB;

        $rows = [];
        if ($actionIds === []) {
            return $rows;
        }
        foreach (
            $DB->request([
                'FROM'  => Tables::RESOURCES,
                'WHERE' => ['itemtype' => RiskTreatmentAction::class, 'items_id' => $actionIds],
            ]) as $row
        ) {
            $rows[(int) $row['items_id']] = $row;
        }

        return $rows;
    }

    /**
     * Actions de traitement des entités de la session, statut des éléments liés à jour.
     *
     * @param array<int|string, mixed> $where
     * @return array<int, array<string, mixed>>
     */
    public static function actionRows(array $where = []): array
    {
        global $DB;

        $table = RiskTreatmentAction::getTable();
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => array_merge($where, EntityPerimeter::criteria($table, false)),
                'ORDER' => ['due_date ASC', 'id ASC'],
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return RiskTreatmentItem::refresh($rows);
    }

    /**
     * Coûts des projets GLPI liés, lus dans le projet et répartis entre les actions données qui y sont
     * reliées, par exercice (date de début du coût, sinon sa date de fin, sinon le début ou la
     * création du projet). Un projet hors des entités de la session n'est pas lu.
     *
     * @param array<int, array<string, mixed>> $actions
     * @return array<int, array<int, float>> action => exercice => coût
     */
    public static function projectCosts(array $actions): array
    {
        global $DB;

        $byProject = [];
        foreach ($actions as $action) {
            if (self::isProject($action) && self::projectReadable((int) $action['items_id'])) {
                $byProject[(int) $action['items_id']][] = (int) $action['id'];
            }
        }
        if ($byProject === []) {
            return [];
        }
        $month = Settings::startMonth();
        $totals = [];
        foreach (
            $DB->request([
                'SELECT' => ['projects_id', 'begin_date', 'end_date', 'cost'],
                'FROM'   => 'glpi_projectcosts',
                'WHERE'  => ['projects_id' => array_keys($byProject)],
            ]) as $row
        ) {
            $project = (int) $row['projects_id'];
            $item = RiskTreatmentItem::loadItem(\Project::class, $project) ?? [];
            // glpi_projectcosts n'a pas de date de saisie sur GLPI 11.
            $year = Rules::yearOf($row['begin_date'], $month)
                ?? Rules::yearOf($row['end_date'], $month)
                ?? Rules::yearOf($item['plan_start_date'] ?? null, $month)
                ?? Rules::yearOf($item['date_creation'] ?? null, $month)
                ?? Settings::currentYear();
            $totals[$project][$year] = ($totals[$project][$year] ?? 0.0) + (float) $row['cost'];
        }
        $costs = [];
        foreach ($totals as $project => $byYear) {
            foreach ($byYear as $year => $amount) {
                foreach (Rules::split($amount, count($byProject[$project])) as $index => $share) {
                    $costs[$byProject[$project][$index]][$year] = $share;
                }
            }
        }

        return $costs;
    }

    /** @param array<string, mixed> $action */
    public static function isProject(array $action): bool
    {
        return (string) ($action['itemtype'] ?? '') === \Project::class && (int) ($action['items_id'] ?? 0) > 0;
    }

    public static function projectReadable(int $projectId): bool
    {
        $project = RiskTreatmentItem::loadItem(\Project::class, $projectId);

        return $project !== null && (!EntityPerimeter::hasSession()
            || (bool) Session::haveAccessToEntity((int) $project['entities_id'], (bool) $project['is_recursive']));
    }

    /**
     * Exercice d'une action : celui choisi, sinon celui de son échéance.
     *
     * @param array<string, mixed>      $action
     * @param array<string, mixed>|null $resource
     */
    public static function actionYear(array $action, ?array $resource): ?int
    {
        return Rules::normalizeYear($resource['fiscal_year'] ?? null)
            ?? Rules::yearOf($action['due_date'] ?? null, Settings::startMonth());
    }

    /**
     * Lignes des actions pour un exercice, et actions ouvertes sans exercice.
     *
     * @return array{lines: list<array<string, mixed>>, undated: list<array<string, mixed>>}
     */
    private static function actionLines(int $year): array
    {
        $actions = self::actionRows();
        $resources = self::actionResources(array_map('intval', array_column($actions, 'id')));
        $projects = self::projectCosts($actions);
        $lines = [];
        $undated = [];
        foreach ($actions as $action) {
            $id = (int) $action['id'];
            $resource = $resources[$id] ?? null;
            $own = self::actionYear($action, $resource);
            $closed = (string) $action['status'] === TreatmentPlanRules::STATUS_DONE;
            $isProject = self::isProject($action);
            $spentByYear = $projects[$id] ?? [];
            $line = [
                'type'        => Rules::TYPE_ACTION,
                'id'          => $id,
                'risk'        => (int) $action['plugin_grcmanager_risks_id'],
                'description' => (string) ($action['description'] ?? ''),
                'due_date'    => $action['due_date'],
                'funded'      => (bool) ($resource['is_funded'] ?? false),
                'closed'      => $closed,
                'planned'     => self::nullableFloat($action['cost'] ?? null),
                'effort'      => self::nullableFloat($resource['effort_days'] ?? null),
                'actual'      => $isProject ? null : self::nullableFloat($resource['actual_cost'] ?? null),
                'elsewhere'   => 0.0,
            ];
            if ($own === $year) {
                if ($isProject && $spentByYear !== []) {
                    $line['actual'] = $spentByYear[$year] ?? 0.0;
                    $line['elsewhere'] = round(array_sum($spentByYear) - $line['actual'], 2);
                }
                $lines[] = $line;
            } elseif (isset($spentByYear[$year])) {
                // Projet à cheval sur plusieurs exercices : seule la dépense de l'année compte ici.
                $lines[] = [
                    'planned' => null, 'effort' => null, 'closed' => true, 'actual' => $spentByYear[$year],
                ] + $line;
            }
            if ($own === null && !$closed) {
                $undated[] = $line;
            }
        }

        return ['lines' => $lines, 'undated' => $undated];
    }

    /**
     * Lignes des mesures pour un exercice.
     *
     * @return list<array<string, mixed>>
     */
    private static function controlLines(int $year): array
    {
        global $DB;

        $table = Tables::RESOURCES;
        $lines = [];
        foreach (
            $DB->request([
                'SELECT'     => [$table . '.*', 'controls.code', 'controls.theme'],
                'FROM'       => $table,
                'INNER JOIN' => [
                    Control::getTable() . ' AS controls' => ['ON' => [$table => 'items_id', 'controls' => 'id']],
                ],
                'WHERE'      => array_merge([
                    $table . '.itemtype'    => Control::class,
                    $table . '.fiscal_year' => $year,
                ], EntityPerimeter::criteria($table, false)),
                'ORDER'      => 'controls.id',
            ]) as $row
        ) {
            $lines[] = [
                'type'    => Rules::TYPE_CONTROL,
                'id'      => (int) $row['items_id'],
                'code'    => (string) $row['code'],
                'theme'   => (string) $row['theme'],
                'planned' => self::nullableFloat($row['planned_cost']),
                'actual'  => self::nullableFloat($row['actual_cost']),
                'effort'  => self::nullableFloat($row['effort_days']),
                'funded'  => (bool) $row['is_funded'],
                // Exercice passé : ce qui n'a pas été dépensé n'est plus engagé.
                'closed'  => $year < Settings::currentYear(),
            ];
        }

        return $lines;
    }

    // ---------------------------------------------------------------------------------------------
    // Synthèse
    // ---------------------------------------------------------------------------------------------

    /**
     * Synthèse d'un exercice, sans détail : enveloppe, totaux, position et charge. Valeurs brutes : à
     * passer par publicSummary() avant tout affichage.
     *
     * @param list<array<string, mixed>> $lines
     * @return array<string, mixed>
     */
    private static function summarize(int $year, array $lines): array
    {
        $envelopes = self::envelopes($year);
        $sum = static function (string $key) use ($envelopes): ?float {
            $values = array_filter(array_column($envelopes, $key), static fn (?float $v): bool => $v !== null);

            return $values === [] ? null : round(array_sum($values), 2);
        };
        $total = Rules::total($lines);
        $budget = $sum('budget');

        return [
            'year'       => $year,
            'year_label' => Rules::yearLabel($year, Settings::startMonth()),
            'budget'     => $budget,
            'internal'   => $sum('internal'),
            'contractor' => $sum('contractor'),
            'total'      => $total,
            'position'   => Rules::position($budget, $total['spent'], $total['committed'], $total['requested']),
            'capacity'   => Rules::capacity(
                $sum('internal'),
                $sum('contractor'),
                $total['effort'],
                Settings::workingDays()
            ),
        ];
    }

    /**
     * Synthèse affichable. Sans $amounts, aucun montant ni rien qui en soit tiré (pourcentage du
     * budget, dépassement) n'est renvoyé.
     *
     * @param array<string, mixed> $summary
     * @return array<string, mixed>
     */
    private static function publicSummary(array $summary, bool $amounts): array
    {
        $total = $summary['total'];

        return [
            'year'            => $summary['year'],
            'year_label'      => $summary['year_label'],
            'budget_defined'  => $summary['budget'] !== null,
            'internal'        => self::number($summary['internal']),
            'contractor'      => self::number($summary['contractor']),
            'staff_defined'   => $summary['internal'] !== null || $summary['contractor'] !== null,
            'effort'          => self::number($total['effort']),
            'capacity_days'   => self::number($summary['capacity']['days']),
            'capacity_percent' => $summary['capacity']['percent'],
            'overload'        => $summary['capacity']['overload'],
            'count'           => $total['count'],
            'uncosted'        => $total['uncosted'],
            'unfunded'        => $total['unfunded'],
            'actual_missing'  => $total['actual_missing'],
            'amounts'         => $amounts ? [
                'budget'       => self::money($summary['budget']),
                'spent'        => self::money($total['spent']),
                'committed'    => self::money($total['committed']),
                'requested'    => self::money($total['requested']),
                'remaining'    => self::money($summary['position']['remaining']),
                'percent'      => $summary['position']['percent'],
                'overrun'      => $summary['position']['overrun'],
                'requests_fit' => $summary['position']['requests_fit'],
                // Barre de consommation : parts bornées à 100 %.
                'spent_bar'     => self::bar($total['spent'], $summary['budget'], 0.0),
                'committed_bar' => self::bar($total['committed'], $summary['budget'], $total['spent']),
            ] : null,
        ];
    }

    private static function bar(float $part, ?float $budget, float $before): int
    {
        if ($budget === null || $budget <= 0) {
            return 0;
        }
        $start = min(100.0, max(0.0, 100 * $before / $budget));

        return (int) round(min(100.0 - $start, max(0.0, 100 * $part / $budget)));
    }

    /**
     * Données de la page pour un exercice.
     *
     * @return array<string, mixed>
     */
    public static function overview(int $year): array
    {
        $amounts = self::canSeeAmounts();
        $actions = self::actionLines($year);
        $controls = self::controlLines($year);
        $summary = self::summarize($year, array_merge($actions['lines'], $controls));
        $risks = Risk::canView() ? self::riskNames(array_merge($actions['lines'], $actions['undated'])) : null;

        return [
            'can_amounts' => $amounts,
            'currency'    => FinancialEstimateSettings::currency(),
            'summary'     => self::publicSummary($summary, $amounts),
            'entities'    => self::entityRows($year, $amounts),
            'by_risk'     => $risks === null ? null : self::riskRows($actions['lines'], $risks, $amounts),
            'by_control'  => Control::canView() ? self::controlRows($controls, $amounts) : null,
            'by_theme'    => Control::canView() ? self::themeRows($controls, $amounts) : null,
            'todo'        => $risks === null ? null : self::todoRows($actions, $risks),
        ];
    }

    /**
     * Risques cités par des lignes et lisibles par la personne.
     *
     * @param list<array<string, mixed>> $lines
     * @return array<int, array<string, mixed>>
     */
    private static function riskNames(array $lines): array
    {
        global $DB;

        $ids = array_values(array_unique(array_column($lines, 'risk')));
        if ($ids === []) {
            return [];
        }
        $table = Risk::getTable();
        $risks = [];
        foreach (
            $DB->request([
                'FROM'  => $table,
                'WHERE' => array_merge(['id' => $ids], EntityPerimeter::criteria($table)),
            ]) as $row
        ) {
            $risks[(int) $row['id']] = $row;
        }

        return $risks;
    }

    /**
     * Colonnes de montants d'une ligne de tableau ; vides sans le droit.
     *
     * @param array<string, mixed> $total
     * @return array<string, mixed>
     */
    private static function moneyColumns(array $total, bool $amounts): array
    {
        $columns = ['count' => $total['count'], 'effort' => self::number($total['effort'])];
        foreach (['planned', 'spent', 'committed', 'requested'] as $key) {
            $columns[$key] = $amounts ? self::money($total[$key]) : '';
        }

        return $columns;
    }

    /**
     * Ventilation par risque, avec le coût du point de score gagné. Résiduel saisi sur le risque,
     * sinon celui que proposent les mesures et les actions (#1444).
     *
     * @param list<array<string, mixed>>        $lines
     * @param array<int, array<string, mixed>> $risks
     * @return list<array<string, mixed>>
     */
    private static function riskRows(array $lines, array $risks, bool $amounts): array
    {
        $groups = [];
        foreach ($lines as $line) {
            if (isset($risks[$line['risk']])) {
                $groups[$line['risk']][] = $line;
            }
        }
        $rows = [];
        // Issue 2042 : mesures et actions des risques sans résiduel saisi, lues ensemble.
        $toSuggest = ResidualSuggestionSettings::isEnabled() ? array_filter(
            array_intersect_key($risks, $groups),
            static fn (array $risk): bool => self::nullableFloat(Risk::scoreComparison($risk)['residual']) === null
        ) : [];
        $controls = RiskResidualSuggestion::linkedControlsOf($toSuggest);
        $plans = RiskTreatmentAction::getActionsForRisks(array_keys($toSuggest));
        foreach ($groups as $riskId => $group) {
            $risk = $risks[$riskId];
            $total = Rules::total($group);
            $before = self::nullableFloat($risk['computed_score'] ?? null);
            $after = self::nullableFloat(Risk::scoreComparison($risk)['residual']);
            $suggested = false;
            if (isset($toSuggest[$riskId]) && $total['planned'] + $total['spent'] > 0) {
                $suggestion = RiskResidualSuggestion::compute(
                    $risk,
                    $controls[$riskId] ?? [],
                    $plans[$riskId] ?? []
                )['suggestion'];
                if ($suggestion !== null) {
                    $after = RiskMatrixConfig::scoring()->score($suggestion['probability'], $suggestion['impact']);
                    $suggested = true;
                }
            }
            $perPoint = Rules::costPerPoint($total['planned'], $total['spent'], $before, $after);
            $rows[] = [
                'name'      => (string) $risk['title'],
                'url'       => IsmsResourceTab::riskUrl((int) $riskId),
                'before'    => $before === null ? '' : Risk::formatScore($before),
                'after'     => $after === null ? '' : Risk::formatScore($after),
                'suggested' => $suggested,
                'per_point' => $amounts && $perPoint !== null ? self::money($perPoint) : '',
                'sort'      => $amounts ? [$perPoint === null ? 1 : 0, $perPoint ?? 0.0, -$total['planned']] : [],
            ] + self::moneyColumns($total, $amounts);
        }
        usort($rows, static fn (array $a, array $b): int => ($a['sort'] <=> $b['sort'])
            ?: strcasecmp($a['name'], $b['name']));

        return array_slice($rows, 0, self::MAX_ROWS);
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    private static function controlRows(array $lines, bool $amounts): array
    {
        $groups = [];
        foreach ($lines as $line) {
            $groups[$line['id']][] = $line;
        }
        $rows = [];
        foreach ($groups as $controlId => $group) {
            $rows[] = [
                'code'  => $group[0]['code'],
                'title' => Control::getControlTitle($group[0]['code']),
                'url'   => IsmsResourceTab::controlUrl((int) $controlId),
            ] + self::moneyColumns(Rules::total($group), $amounts);
        }
        usort($rows, static fn (array $a, array $b): int => strnatcmp($a['code'], $b['code']));

        return $rows;
    }

    /**
     * Ventilation par domaine de l'Annexe A (les quatre thèmes, même sans dépense).
     *
     * @param list<array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    private static function themeRows(array $lines, bool $amounts): array
    {
        $groups = array_fill_keys(array_keys(Control::getThemes()), []);
        foreach ($lines as $line) {
            $groups[$line['theme']][] = $line;
        }
        $rows = [];
        $number = 5;
        foreach (Control::getThemes() as $theme => $label) {
            $rows[] = ['code' => 'A.' . $number++, 'title' => $label]
                + self::moneyColumns(Rules::total($groups[$theme]), $amounts);
        }

        return $rows;
    }

    /**
     * Actions ouvertes à chiffrer, à financer ou à rattacher à un exercice.
     *
     * @param array{lines: list<array<string, mixed>>, undated: list<array<string, mixed>>} $actions
     * @param array<int, array<string, mixed>> $risks
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    private static function todoRows(array $actions, array $risks): array
    {
        $rows = [];
        foreach (['lines' => false, 'undated' => true] as $key => $undated) {
            foreach ($actions[$key] as $line) {
                if (!isset($risks[$line['risk']])) {
                    continue;
                }
                $amounts = Rules::amounts([
                    'planned' => $line['planned'], 'actual' => $line['actual'],
                    'funded' => $line['funded'], 'closed' => $line['closed'], 'elsewhere' => $line['elsewhere'],
                ]);
                if (!$undated && !$amounts['uncosted'] && $amounts['requested'] <= 0) {
                    continue;
                }
                $rows[] = [
                    'description' => $line['description'],
                    'risk'        => (string) $risks[$line['risk']]['title'],
                    'url'         => IsmsResourceTab::riskUrl($line['risk']),
                    'due'         => Html::convDate($line['due_date']),
                    'undated'     => $undated,
                    'uncosted'    => $amounts['uncosted'],
                    'unfunded'    => $amounts['requested'] > 0,
                ];
            }
        }

        return ['rows' => array_slice($rows, 0, self::MAX_ROWS), 'total' => count($rows)];
    }

    /**
     * Enveloppes par entité, quand la session en couvre plusieurs.
     *
     * @return list<array<string, mixed>>
     */
    private static function entityRows(int $year, bool $amounts): array
    {
        $envelopes = self::envelopes($year);
        if ($envelopes === [] || array_keys($envelopes) === [EntityPerimeter::activeEntity()]) {
            return [];
        }
        $rows = [];
        foreach ($envelopes as $entityId => $envelope) {
            $rows[] = [
                'name'       => EntityPerimeter::entityName($entityId),
                'budget'     => $amounts ? self::money($envelope['budget']) : '',
                'internal'   => self::number($envelope['internal']),
                'contractor' => self::number($envelope['contractor']),
            ];
        }

        return $rows;
    }

    /**
     * Enveloppe de l'entité active, pour le formulaire. Le montant et le commentaire (qui peut citer des
     * montants) exigent le droit du budget.
     *
     * @return array<string, mixed>
     */
    public static function envelopeForm(int $year): array
    {
        $envelope = self::envelopes($year)[EntityPerimeter::activeEntity()] ?? null;
        $amounts = self::canSeeAmounts();

        return [
            'entity'     => (string) Dropdown::getDropdownName(Entity::getTable(), EntityPerimeter::activeEntity()),
            'budget'     => $amounts ? self::number($envelope['budget'] ?? null) : '',
            'internal'   => self::number($envelope['internal'] ?? null),
            'contractor' => self::number($envelope['contractor'] ?? null),
            'comment'    => $amounts ? ($envelope['comment'] ?? '') : '',
            'updated'    => $envelope !== null && $envelope['date_mod'] !== null ? sprintf(
                __('Last change on %1$s by %2$s', 'grcmanager'),
                Html::convDateTime($envelope['date_mod']),
                getUserName($envelope['users_id'])
            ) : '',
        ];
    }

    // ---------------------------------------------------------------------------------------------
    // Preuve sur l'exigence 7.1 et revue de direction
    // ---------------------------------------------------------------------------------------------

    /**
     * Cadre de preuve de l'exigence 7.1, exercice en cours ; null pour les autres exigences ou sans
     * droit.
     *
     * @return array<string, mixed>|null
     */
    public static function clauseEvidence(string $code): ?array
    {
        if ($code !== '7.1' || !self::canView()) {
            return null;
        }

        return self::yearSummary(Settings::currentYear(), self::canSeeAmounts()) + ['url' => self::getSearchURL()];
    }

    /**
     * Section « Ressources » du dossier de revue de direction : exercice de la fin de période. Les
     * montants n'y sont que sur demande et avec le droit : le dossier archivé qui les contient ne se
     * lit ensuite qu'avec ce droit (ManagementReviewDossier::canReadPart()).
     *
     * @return array<string, mixed>|null
     */
    public static function managementReviewSummary(string $end, bool $withAmounts): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $year = Rules::yearOf($end, Settings::startMonth()) ?? Settings::currentYear();

        return self::yearSummary($year, $withAmounts && self::canSeeAmounts());
    }

    /**
     * @return array<string, mixed>
     */
    private static function yearSummary(int $year, bool $amounts): array
    {
        $lines = array_merge(self::actionLines($year)['lines'], self::controlLines($year));

        return self::publicSummary(self::summarize($year, $lines), $amounts);
    }
}
