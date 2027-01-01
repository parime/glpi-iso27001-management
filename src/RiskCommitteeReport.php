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
use CronTask;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\RiskCommitteeTables;
use GlpiPlugin\Grcmanager\Pdf\PdfRenderer;
use GlpiPlugin\Grcmanager\Services\Risk\ErmRiskProvider;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskCommitteeRules as Rules;
use GlpiPlugin\Grcmanager\Services\Risk\RiskHeatmapGrid;
use GlpiPlugin\Grcmanager\Services\Risk\RiskMatrixConfig;
use GlpiPlugin\Grcmanager\Services\Risk\RiskSearchCriteria;
use Html;
use Session;

/**
 * Issue #1184 : rapport trimestriel des risques au comité de direction (ISO 27001, 9.1 et 9.3).
 *
 * Pour l'entité active et ses sous-entités : risques SI ouverts par niveau et leur carte
 * (probabilité x impact), risques fournisseurs et leur carte, actions de traitement en retard, et
 * chaque KRI avec son statut, comparés au trimestre précédent. Page de consultation et export PDF
 * (moteur PDF existant, PdfRenderer).
 *
 * Instantanés : la tâche « riskcommitteesnapshot » enregistre chaque jour l'état du trimestre en
 * cours, par entité (RiskCommitteeTables) ; celui d'un trimestre passé est donc l'état de son
 * dernier jour relevé. Le trimestre en cours est recalculé à l'ouverture.
 *
 * Droits : droit des registres sensibles (celui du registre des risques) et accès à toute l'entité
 * active et ses sous-entités. Chaque partie suit le droit de son registre (risques fournisseurs) ;
 * un KRI n'est montré, même dans un ancien instantané, qu'à qui peut voir ce KRI aujourd'hui
 * (RiskIndicator::canViewItem()), un KRI supprimé depuis n'est plus montré.
 */
class RiskCommitteeReport extends CommonGLPI
{
    public const RIGHTNAME = Risk::RIGHTNAME;

    public const CRON_NAME = 'riskcommitteesnapshot';

    /** Statuts d'un risque encore ouvert (même définition que le tableau de bord). */
    public const OPEN_STATUSES = ['identified', 'in_treatment'];

    /**
     * Issue #1198 : options de recherche de chaque registre (statut, niveau, probabilité, impact,
     * création), pour que chaque chiffre du rapport ouvre la liste exacte qu'il compte.
     */
    private const REGISTER_FIELDS = [
        Risk::class         => ['status' => 8, 'level' => 5, 'probability' => 3, 'impact' => 4,
            'creation' => Risk::CREATION_SEARCH_OPTION],
        SupplierRisk::class => ['status' => 9, 'level' => 6, 'probability' => 4, 'impact' => 5,
            'creation' => SupplierRisk::CREATION_SEARCH_OPTION],
    ];

    /** Option de recherche de l'entité (EntityPerimeter::searchOptions()). */
    private const ENTITY_FIELD = 80;

    public static function getTypeName($nb = 0)
    {
        return __('Risk committee report', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-presentation-analytics';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/riskcommitteereport.php';
    }

    public static function canView(): bool
    {
        return Risk::canView();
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

    /** Libellé d'un trimestre (2026-Q3 devient « T3 2026 » en français). */
    public static function quarterLabel(string $quarter): string
    {
        if (!Rules::isQuarter($quarter)) {
            return $quarter;
        }

        return sprintf(
            __('Q%1$d %2$d', 'grcmanager'),
            (int) substr($quarter, -1),
            (int) substr($quarter, 0, 4)
        );
    }

    /**
     * La personne connectée voit-elle tout le périmètre de cette entité ?
     */
    public static function canViewEntity(int $entitiesId): bool
    {
        return self::canView() && Session::haveAccessToAllOfEntities(RiskIndicator::perimeter($entitiesId));
    }

    // ------------------------------------------------------------------ Données d'un périmètre.

    /**
     * Indicateurs actuels du périmètre (entité et sous-entités), sans dépendre de la session : la
     * tâche planifiée les enregistre telle quelle. Les droits s'appliquent à l'affichage.
     *
     * @return array<string, mixed>
     */
    public static function collect(int $entitiesId, string $today): array
    {
        return self::collectAll([$entitiesId], $today)[$entitiesId];
    }

    /**
     * collect() pour plusieurs entités (issue #2042) : chaque registre est compté une fois par entité, puis
     * additionné sur le périmètre de chacune, au lieu d'être relu pour chaque périmètre.
     *
     * @param list<int> $entities
     * @return array<int, array<string, mixed>> par entité
     */
    private static function collectAll(array $entities, string $today): array
    {
        $perimeters = [];
        foreach ($entities as $entity) {
            $perimeters[$entity] = array_fill_keys(RiskIndicator::perimeter($entity), true);
        }
        // Les périmètres se recouvrent : chaque entité n'est lue qu'une fois.
        $scope = array_keys(array_replace([], ...$perimeters));
        $bounds = Rules::bounds(Rules::quarterOf($today));
        $risks = self::registerCounts(Risk::getTable(), $scope, $bounds);
        $supplierRisks = self::registerCounts(SupplierRisk::getTable(), $scope, $bounds);
        $overdue = self::countByEntity(RiskTreatmentAction::getTable(), $scope, [
            ['NOT' => ['status' => 'done']],
            ['NOT' => ['due_date' => null]],
            ['due_date' => ['<', $today]],
        ]);
        $kris = self::kris($scope);

        return array_map(static fn (array $perimeter): array => [
            'risks'          => self::registerData($risks, $perimeter),
            'supplier_risks' => self::registerData($supplierRisks, $perimeter),
            'overdue_actions' => array_sum(array_intersect_key($overdue, $perimeter)),
            'kris'           => array_values(array_map(
                static fn (array $kri): array => array_diff_key($kri, ['entities_id' => 0]),
                array_filter($kris, static fn (array $kri): bool => isset($perimeter[$kri['entities_id']]))
            )),
        ], $perimeters);
    }

    /**
     * Registre de risques (SI ou fournisseurs) compté par entité : risques ouverts par probabilité, impact et
     * niveau, et nouveaux du trimestre.
     *
     * @param list<int> $scope
     * @param array{start: string, end: string}|null $bounds
     * @return array{open: list<array<string, mixed>>, identified: array<int, int>}
     */
    private static function registerCounts(string $table, array $scope, ?array $bounds): array
    {
        global $DB;

        $fields = ['entities_id', 'probability', 'impact', 'risk_level'];

        return [
            'open' => iterator_to_array($DB->request([
                'SELECT'  => $fields,
                'COUNT'   => 'cpt',
                'FROM'    => $table,
                'WHERE'   => ['entities_id' => $scope, 'status' => self::OPEN_STATUSES],
                'GROUPBY' => $fields,
            ]), false),
            'identified' => $bounds === null ? [] : self::countByEntity($table, $scope, [
                ['date_creation' => ['>=', $bounds['start'] . ' 00:00:00']],
                ['date_creation' => ['<=', $bounds['end'] . ' 23:59:59']],
            ]),
        ];
    }

    /**
     * @param list<int> $scope
     * @param list<array<string, mixed>> $where
     * @return array<int, int> entité => nombre de lignes
     */
    private static function countByEntity(string $table, array $scope, array $where): array
    {
        global $DB;

        $counts = [];
        foreach (
            $DB->request([
                'SELECT'  => ['entities_id'],
                'COUNT'   => 'cpt',
                'FROM'    => $table,
                'WHERE'   => ['entities_id' => $scope, ...$where],
                'GROUPBY' => ['entities_id'],
            ]) as $row
        ) {
            $counts[(int) $row['entities_id']] = (int) $row['cpt'];
        }

        return $counts;
    }

    /**
     * Registre sur un périmètre : risques ouverts, par niveau, carte et nouveaux du trimestre.
     *
     * @param array{open: list<array<string, mixed>>, identified: array<int, int>} $counts
     * @param array<int, true> $perimeter
     * @return array{open: int, by_level: array<string, int>, heatmap: array<string, array<string, int>>,
     *     identified: int}
     */
    private static function registerData(array $counts, array $perimeter): array
    {
        $byLevel = array_fill_keys(array_keys(Risk::getRiskLevels()), 0);
        $heatmap = [];
        $open = 0;
        foreach ($counts['open'] as $row) {
            if (!isset($perimeter[(int) $row['entities_id']])) {
                continue;
            }
            $number = (int) $row['cpt'];
            $open += $number;
            $level = (string) $row['risk_level'];
            if (isset($byLevel[$level])) {
                $byLevel[$level] += $number;
            }
            $probability = (string) $row['probability'];
            $impact = (string) $row['impact'];
            $heatmap[$probability][$impact] = ($heatmap[$probability][$impact] ?? 0) + $number;
        }

        return [
            'open'       => $open,
            'by_level'   => $byLevel,
            'heatmap'    => $heatmap,
            'identified' => array_sum(array_intersect_key($counts['identified'], $perimeter)),
        ];
    }

    /**
     * KRI actifs : valeur et statut du jour.
     *
     * @param list<int> $scope
     * @return list<array{entities_id: int, id: int, name: string, unit: string, direction: string,
     *     value: float|null, status: string}>
     */
    private static function kris(array $scope): array
    {
        global $DB;

        $kris = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'entities_id', 'name', 'unit', 'direction', 'last_value', 'status'],
                'FROM'   => RiskIndicator::getTable(),
                'WHERE'  => ['is_active' => 1, 'entities_id' => $scope],
                'ORDER'  => 'name',
            ]) as $row
        ) {
            $kris[] = [
                'entities_id' => (int) $row['entities_id'],
                'id'        => (int) $row['id'],
                'name'      => (string) $row['name'],
                'unit'      => (string) $row['unit'],
                'direction' => (string) $row['direction'],
                'value'     => $row['last_value'] === null ? null : (float) $row['last_value'],
                'status'    => (string) $row['status'],
            ];
        }

        return $kris;
    }

    // ------------------------------------------------------------------ Instantanés.

    /**
     * Enregistre (ou remplace) l'instantané du trimestre de $today pour cette entité.
     */
    public static function snapshot(int $entitiesId, string $today): void
    {
        self::storeSnapshots([$entitiesId], $today);
    }

    /** @param list<int> $entities */
    private static function storeSnapshots(array $entities, string $today): void
    {
        global $DB;

        $quarter = Rules::quarterOf($today);
        $stored = [];
        foreach (
            $DB->request([
                'SELECT' => ['entities_id'],
                'FROM'   => RiskCommitteeTables::SNAPSHOTS,
                'WHERE'  => ['quarter' => $quarter],
            ]) as $row
        ) {
            $stored[(int) $row['entities_id']] = true;
        }
        foreach (self::collectAll($entities, $today) as $entitiesId => $data) {
            $row = [
                'snapshot_date' => $today,
                'data'          => json_encode($data, JSON_THROW_ON_ERROR),
                'date_mod'      => date('Y-m-d H:i:s'),
            ];
            $where = ['entities_id' => $entitiesId, 'quarter' => $quarter];
            if (isset($stored[$entitiesId])) {
                $DB->update(RiskCommitteeTables::SNAPSHOTS, $row, $where);
            } else {
                $DB->insert(RiskCommitteeTables::SNAPSHOTS, $row + $where + ['date_creation' => date('Y-m-d H:i:s')]);
            }
        }
    }

    /**
     * Instantané enregistré d'un trimestre, null s'il n'y en a pas.
     *
     * @return array{date: string, data: array<string, mixed>}|null
     */
    public static function storedSnapshot(int $entitiesId, string $quarter): ?array
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['snapshot_date', 'data'],
            'FROM'   => RiskCommitteeTables::SNAPSHOTS,
            'WHERE'  => ['entities_id' => $entitiesId, 'quarter' => $quarter],
            'LIMIT'  => 1,
        ])->current();
        if ($row === null) {
            return null;
        }
        $data = json_decode((string) $row['data'], true);

        return is_array($data) ? ['date' => (string) $row['snapshot_date'], 'data' => $data] : null;
    }

    /**
     * Trimestres consultables pour cette entité : celui en cours et ceux enregistrés, du plus
     * récent au plus ancien.
     *
     * @return array<string, string> trimestre => libellé
     */
    public static function quarters(int $entitiesId, string $today): array
    {
        global $DB;

        $quarters = [Rules::quarterOf($today)];
        foreach (
            $DB->request([
                'SELECT' => ['quarter'],
                'FROM'   => RiskCommitteeTables::SNAPSHOTS,
                'WHERE'  => ['entities_id' => $entitiesId],
            ]) as $row
        ) {
            $quarters[] = (string) $row['quarter'];
        }
        $quarters = array_values(array_unique(array_filter($quarters, [Rules::class, 'isQuarter'])));
        rsort($quarters);
        $labels = [];
        foreach ($quarters as $quarter) {
            $labels[$quarter] = self::quarterLabel($quarter);
        }

        return $labels;
    }

    /** @param string $name */
    public static function cronInfo($name): array
    {
        return ['description' => __('Keep the quarterly snapshot of risks and KRI up to date', 'grcmanager')];
    }

    /**
     * Tâche planifiée quotidienne : met à jour l'instantané du trimestre en cours de chaque entité
     * qui a des risques, des risques fournisseurs ou des KRI (et de ses entités parentes).
     */
    public static function cronRiskcommitteesnapshot(CronTask $task): int
    {
        $done = self::snapshotAll(date('Y-m-d'));
        $task->addVolume($done);

        return $done > 0 ? 1 : 0;
    }

    /**
     * Met à jour l'instantané du trimestre de $today de chaque entité concernée ; rend leur nombre.
     */
    public static function snapshotAll(string $today): int
    {
        $entities = self::entitiesWithData();
        if ($entities !== []) {
            self::storeSnapshots($entities, $today);
        }

        return count($entities);
    }

    /**
     * @return list<int>
     */
    private static function entitiesWithData(): array
    {
        global $DB;

        $entities = [];
        foreach ([Risk::getTable(), SupplierRisk::getTable(), RiskIndicator::getTable()] as $table) {
            foreach ($DB->request(['SELECT' => ['entities_id'], 'DISTINCT' => true, 'FROM' => $table]) as $row) {
                $entities[] = (int) $row['entities_id'];
            }
        }
        $entities = array_values(array_unique($entities));
        $ancestors = [];
        foreach ($entities as $entity) {
            $ancestors[$entity] = array_values(array_map('intval', getAncestorsOf(Entity::getTable(), $entity)));
        }

        return Rules::snapshotEntities($entities, $ancestors);
    }

    // ------------------------------------------------------------------ Rapport affiché.

    /**
     * Rapport d'un trimestre pour l'entité, comparé au trimestre précédent, réduit à ce que la
     * personne connectée peut voir. Le trimestre en cours est recalculé.
     *
     * @return array<string, mixed>
     */
    public static function report(int $entitiesId, string $quarter, string $today): array
    {
        $currentQuarter = Rules::quarterOf($today);
        if ($quarter === $currentQuarter) {
            $current = ['date' => $today, 'data' => self::collect($entitiesId, $today)];
        } else {
            $current = self::storedSnapshot($entitiesId, $quarter);
        }
        $previousQuarter = Rules::previousQuarter($quarter);
        $previous = self::storedSnapshot($entitiesId, $previousQuarter);
        $now = (array) ($current['data'] ?? []);
        $before = (array) ($previous['data'] ?? []);

        $report = [
            'quarter'          => $quarter,
            'quarter_label'    => self::quarterLabel($quarter),
            'previous_label'   => self::quarterLabel($previousQuarter),
            'has_current'      => $current !== null,
            'has_previous'     => $previous !== null,
            'current_date'     => $current === null ? '' : (string) Html::convDate($current['date']),
            'previous_date'    => $previous === null ? '' : (string) Html::convDate($previous['date']),
            'is_live'          => $quarter === $currentQuarter,
            'entity'           => (string) \Dropdown::getDropdownName(Entity::getTable(), $entitiesId),
            'levels'           => Risk::getRiskLevels(),
            'probabilities'    => Risk::getProbabilities(),
            'impacts'          => Risk::getImpacts(),
            'risks'            => null,
            'supplier_risks'   => null,
            'kris'             => null,
        ];
        // Issue #1198 : chaque chiffre ouvre la liste qu'il compte, seulement pour le trimestre en
        // cours (un trimestre passé est un instantané, les listes montrent aujourd'hui) et quand les
        // listes voient tout le périmètre du rapport (entité active avec ses sous-entités).
        $report['links'] = $report['is_live'] && self::listsCoverPerimeter($entitiesId);
        if (Risk::canView()) {
            $report['risks'] = self::registerReport(
                (array) ($now['risks'] ?? []),
                (array) ($before['risks'] ?? []),
                $previous !== null
            );
            $report['risks']['overdue_actions'] = Rules::compare(
                isset($now['overdue_actions']) ? (float) $now['overdue_actions'] : null,
                $previous !== null && isset($before['overdue_actions']) ? (float) $before['overdue_actions'] : null
            ) + ['value' => (int) ($now['overdue_actions'] ?? 0)];
            if ($report['links']) {
                $report['risks']['urls'] = self::registerUrls(Risk::class, $entitiesId, $quarter);
                $report['risks']['overdue_actions']['url'] = self::listUrl(
                    RiskTreatmentAction::class,
                    RiskSearchCriteria::allOf(
                        RiskSearchCriteria::overdueActions(
                            RiskTreatmentAction::SEARCH_STATUS,
                            RiskTreatmentAction::SEARCH_DUE_DATE,
                            $today
                        ),
                        self::entityCriteria($entitiesId)
                    )
                );
            }
        }
        if (SupplierRisk::canView()) {
            $report['supplier_risks'] = self::registerReport(
                (array) ($now['supplier_risks'] ?? []),
                (array) ($before['supplier_risks'] ?? []),
                $previous !== null
            );
            if ($report['links']) {
                $report['supplier_risks']['urls'] = self::registerUrls(SupplierRisk::class, $entitiesId, $quarter);
            }
        }
        if (RiskIndicator::canView()) {
            $report['kris'] = self::kriReport((array) ($now['kris'] ?? []), (array) ($before['kris'] ?? []));
        }
        // Issue #1198 : risques d'entreprise du plugin ERM, lus par sa classe avec les droits de la
        // session. Trimestre en cours seulement : la tâche planifiée n'a pas de session, aucun
        // instantané n'en est donc enregistré.
        $report['erm_risks'] = $report['is_live']
            ? ErmRiskProvider::report(RiskIndicator::perimeter($entitiesId), $today, Rules::bounds($quarter))
            : null;
        $report['erm_past_quarter'] = !$report['is_live'] && ErmRiskProvider::riskClass() !== null;

        return $report;
    }

    /**
     * Issue #1198 : les listes de GLPI voient-elles toutes les entités du rapport ? Oui quand
     * l'entité active est affichée avec ses sous-entités.
     */
    public static function listsCoverPerimeter(int $entitiesId): bool
    {
        $active = array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));

        return array_diff(RiskIndicator::perimeter($entitiesId), $active) === [];
    }

    /**
     * Issue #1198 : adresse de la liste $itemtype filtrée sur ces critères.
     *
     * @param class-string $itemtype
     * @param list<array<string, mixed>> $criteria
     */
    private static function listUrl(string $itemtype, array $criteria): string
    {
        return $itemtype::getSearchURL() . '?' . RiskSearchCriteria::query($criteria);
    }

    /**
     * Issue #1198 : entités du rapport (l'entité et ses sous-entités), sans les éléments d'une entité
     * parente visibles des sous-entités, que le rapport ne compte pas.
     *
     * @return list<array<string, mixed>>
     */
    private static function entityCriteria(int $entitiesId): array
    {
        return [['field' => self::ENTITY_FIELD, 'searchtype' => 'under', 'value' => $entitiesId]];
    }

    /**
     * Issue #1198 : adresses des listes d'un registre (ouverts, par niveau, par case de la carte,
     * identifiés pendant le trimestre), mêmes définitions que collect().
     *
     * @param class-string $itemtype Risk ou SupplierRisk
     * @return array{open: string, levels: array<string, string>, identified: string,
     *     cells: array<string, array<string, string>>}
     */
    public static function registerUrls(string $itemtype, int $entitiesId, string $quarter): array
    {
        $fields = self::REGISTER_FIELDS[$itemtype];
        $entity = self::entityCriteria($entitiesId);
        $open = RiskSearchCriteria::anyOf($fields['status'], self::OPEN_STATUSES);
        $url = static fn (array ...$groups): string
            => self::listUrl($itemtype, RiskSearchCriteria::allOf($open, $entity, ...$groups));

        $levels = [];
        foreach (array_keys(Risk::getRiskLevels()) as $level) {
            $levels[(string) $level] = $url(RiskSearchCriteria::anyOf($fields['level'], [(string) $level]));
        }
        $cells = [];
        foreach (array_keys(Risk::getProbabilities()) as $probability) {
            foreach (array_keys(Risk::getImpacts()) as $impact) {
                $cells[(string) $probability][(string) $impact] = $url(
                    RiskSearchCriteria::anyOf($fields['probability'], [(string) $probability]),
                    RiskSearchCriteria::anyOf($fields['impact'], [(string) $impact])
                );
            }
        }
        $bounds = Rules::bounds($quarter) ?? ['start' => '', 'end' => ''];

        return [
            'open'       => $url(),
            'levels'     => $levels,
            // Tous les risques créés pendant le trimestre, ouverts ou non, comme le chiffre.
            'identified' => self::listUrl($itemtype, RiskSearchCriteria::allOf(
                RiskSearchCriteria::createdBetween($fields['creation'], $bounds['start'], $bounds['end']),
                $entity
            )),
            'cells'      => $cells,
        ];
    }

    /**
     * @param array<string, mixed> $now
     * @param array<string, mixed> $before
     * @return array<string, mixed>
     */
    private static function registerReport(array $now, array $before, bool $hasPrevious): array
    {
        $number = static fn (array $data, string $key): ?float => isset($data[$key]) ? (float) $data[$key] : null;
        $levels = [];
        foreach (Risk::getRiskLevels() as $level => $label) {
            $value = (int) ($now['by_level'][$level] ?? 0);
            $levels[] = [
                'key'   => $level,
                'label' => $label,
                'value' => $value,
            ] + Rules::compare(
                (float) $value,
                $hasPrevious ? (float) ($before['by_level'][$level] ?? 0) : null
            );
        }

        return [
            'open'       => ['value' => (int) ($now['open'] ?? 0)]
                + Rules::compare($number($now, 'open'), $hasPrevious ? $number($before, 'open') : null),
            'identified' => (int) ($now['identified'] ?? 0),
            'by_level'   => $levels,
            'heatmap'    => RiskHeatmapGrid::build(
                RiskMatrixConfig::load(),
                self::intGrid((array) ($now['heatmap'] ?? []))
            ),
        ];
    }

    /**
     * @param array<mixed> $grid
     * @return array<string, array<string, int>>
     */
    private static function intGrid(array $grid): array
    {
        $result = [];
        foreach ($grid as $probability => $impacts) {
            foreach ((array) $impacts as $impact => $count) {
                $result[(string) $probability][(string) $impact] = (int) $count;
            }
        }

        return $result;
    }

    /**
     * KRI du trimestre que la personne connectée peut voir aujourd'hui, avec la valeur et le
     * statut du trimestre précédent.
     *
     * @param array<mixed> $now
     * @param array<mixed> $before
     * @return list<array<string, mixed>>
     */
    private static function kriReport(array $now, array $before): array
    {
        $previousById = [];
        foreach ($before as $row) {
            if (is_array($row) && isset($row['id'])) {
                $previousById[(int) $row['id']] = $row;
            }
        }
        $rows = [];
        foreach ($now as $row) {
            if (!is_array($row) || !isset($row['id'])) {
                continue;
            }
            $kri = new RiskIndicator();
            if (!$kri->getFromDB((int) $row['id']) || !$kri->can($kri->getID(), READ)) {
                continue;
            }
            $value = isset($row['value']) && is_numeric($row['value']) ? (float) $row['value'] : null;
            $old = $previousById[(int) $row['id']] ?? null;
            $oldValue = $old !== null && isset($old['value']) && is_numeric($old['value'])
                ? (float) $old['value'] : null;
            $comparison = Rules::compare($value, $oldValue);
            $rows[] = [
                'name'            => (string) ($row['name'] ?? ''),
                // Issue #1198 : la fiche du KRI (valeurs et historique).
                'url'             => RiskIndicator::getFormURLWithID((int) $row['id']),
                'unit'            => (string) ($row['unit'] ?? ''),
                'value'           => $value,
                'status'          => RiskIndicator::statusBadgeData((string) ($row['status'] ?? '')),
                'previous_value'  => $oldValue,
                'previous_status' => $old === null
                    ? null : RiskIndicator::statusBadgeData((string) ($old['status'] ?? '')),
                'worse'           => Rules::isWorse(
                    $comparison['trend'],
                    (string) ($row['direction'] ?? '') !== KriRules::LOWER_IS_WORSE
                ),
            ] + $comparison;
        }

        return $rows;
    }

    /**
     * Rapport en PDF (moteur PDF du plugin), pour le comité.
     *
     * @param array<string, mixed> $report résultat de report()
     */
    public static function renderPdf(array $report): string
    {
        $html = TemplateRenderer::getInstance()->render('@grcmanager/pdf/risk_committee_report.html.twig', [
            'report_title'       => self::getTypeName(),
            'generated_at_label' => sprintf(
                __('Generated on %s', 'grcmanager'),
                Html::convDateTime(date('Y-m-d H:i:s'))
            ),
            'perimeter'          => (string) ($report['entity'] ?? ''),
        ] + $report);

        return PdfRenderer::renderHtmlToPdf($html);
    }
}
