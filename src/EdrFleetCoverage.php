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
use Computer;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\EndpointComplianceTables;
use GlpiPlugin\Grcmanager\Services\Control\SentinelOneEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceConfig;
use GlpiPlugin\Grcmanager\Services\Endpoint\EndpointComplianceRules;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrFleetRules as Rules;
use Session;
use Throwable;

/**
 * Issue #850 : couverture EDR du parc, quel que soit l'éditeur, en LECTURE SEULE.
 *
 * Réunit les agents lus par les connecteurs EDR du plugin (SentinelOne, Sophos Central, ESET
 * PROTECT, CrowdStrike Falcon) et les capteurs Microsoft Defender for Endpoint (#839) : un ordinateur
 * est couvert si au moins un agent actif lui est rapproché (EdrFleetRules). La page « Couverture EDR »
 * (Parc > Sécurité du parc) donne le taux et la liste des ordinateurs sans agent ou à l'agent inactif ;
 * le même taux sert à une carte du tableau de bord et à une source de KRI. Une source qui n'a encore
 * rien lu n'est pas comptée. Rien n'est jamais envoyé aux éditeurs.
 *
 * Droits : droit de la rubrique « Sécurité du parc » et lecture des ordinateurs ; ordinateurs des
 * entités de la session (ou du périmètre du KRI, sans session).
 */
class EdrFleetCoverage extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    /** Page de la couverture, depuis la racine de GLPI. */
    public const PAGE = '/plugins/grcmanager/front/edrcoverage.php';

    /** Écarts listés au plus sur la page. */
    public const MAX_ROWS = 300;

    /** @var array<string, mixed>|null calcul de la requête (entités de la session) */
    private static ?array $memo = null;

    /** Droit de la rubrique et lecture native des ordinateurs. */
    public static function canView(): bool
    {
        return Computer::canView() && Session::haveRight(self::RIGHTNAME, READ);
    }

    public static function getMenuContent()
    {
        return self::canView()
            ? ['title' => self::getTypeName(), 'page' => self::PAGE, 'icon' => self::getIcon()]
            : false;
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return $full ? $CFG_GLPI['root_doc'] . self::PAGE : self::PAGE;
    }

    public static function getTypeName($nb = 0)
    {
        return __('EDR coverage', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-check';
    }

    public static function reset(): void
    {
        self::$memo = null;
    }

    /**
     * Sources possibles et leur libellé (nom des produits, non traduit).
     *
     * @return array<string, string>
     */
    public static function sourceLabels(): array
    {
        return [
            'sentinelone' => 'SentinelOne',
            'sophos'      => 'Sophos Central',
            'eset'        => 'ESET PROTECT',
            'falcon'      => 'CrowdStrike Falcon',
            'trendv1'     => TrendVisionOneAlert::VENDOR,
            'defender'    => EndpointComplianceConfig::SOURCE_NAMES[EndpointComplianceConfig::SOURCE_DEFENDER],
        ];
    }

    /**
     * Agents des sources qui ont déjà lu quelque chose. Source en erreur : ignorée.
     *
     * @return array{ready: list<string>, agents: list<array{source: string, computers_id: int, active: bool,
     *     last_seen: string|null}>}
     */
    public static function agents(): array
    {
        global $DB;

        $ready = [];
        $agents = [];
        foreach (self::readers() as $source => $reader) {
            try {
                if (!($reader['ready'])() || !$DB->tableExists($reader['table'])) {
                    continue;
                }
                $rows = $DB->request([
                    'SELECT' => array_merge(['computers_id', $reader['seen']], $reader['state']),
                    'FROM'   => $reader['table'],
                    'WHERE'  => $reader['where'],
                ]);
                foreach ($rows as $row) {
                    $agents[] = [
                        'source'       => $source,
                        'computers_id' => (int) $row['computers_id'],
                        'active'       => ($reader['active'])($row),
                        'last_seen'    => $row[$reader['seen']] !== null ? (string) $row[$reader['seen']] : null,
                    ];
                }
                $ready[] = $source;
            } catch (Throwable $e) {
                continue;
            }
        }

        return ['ready' => $ready, 'agents' => $agents];
    }

    /**
     * Couverture des ordinateurs des entités données (null : celles de la session). Null si aucune
     * source n'a encore rien lu.
     *
     * @param list<int>|null $entities
     * @return array<string, mixed>|null
     */
    public static function compute(?array $entities): ?array
    {
        $read = self::agents();
        if ($read['ready'] === []) {
            return null;
        }

        return Rules::evaluate(self::computerIds($entities), $read['agents']) + ['ready' => $read['ready']];
    }

    /**
     * Couverture dans les entités de la session (calculée une fois par requête).
     *
     * @return array<string, mixed>|null
     */
    public static function summary(): ?array
    {
        if (self::$memo === null) {
            self::$memo = ['value' => self::compute(null)];
        }

        return self::$memo['value'];
    }

    /**
     * KRI « couverture EDR du parc (%) » sur un périmètre d'entités, sans session. Null si aucune
     * source n'a rien lu ou s'il n'y a aucun ordinateur.
     *
     * @param list<int> $perimeter
     */
    public static function rate(array $perimeter): ?float
    {
        if ($perimeter === []) {
            return null;
        }
        $coverage = self::compute($perimeter);

        return $coverage === null ? null : $coverage['rate'];
    }

    /**
     * Carte du tableau de bord : couverture EDR du parc (%). Rien sans les droits.
     *
     * @param array<string, mixed> $params
     * @return array{number: float|int, url: string, label: string, icon: string}
     */
    public static function dashboardCard(array $params = []): array
    {
        $summary = self::canView() ? self::summary() : null;

        return [
            'number' => $summary['rate'] ?? 0,
            'url'    => self::canView() ? self::getSearchURL() : '',
            'label'  => (string) ($params['label'] ?? __('EDR coverage of the fleet (%)', 'grcmanager')),
            'icon'   => self::getIcon(),
        ];
    }

    /**
     * Données de la page.
     *
     * @return array<string, mixed>
     */
    public static function pageData(): array
    {
        $summary = self::summary();
        $labels = self::sourceLabels();
        $sources = [];
        foreach ($labels as $source => $label) {
            $counts = $summary['sources'][$source] ?? ['agents' => 0, 'active' => 0, 'covered' => 0];
            $ready = in_array($source, $summary['ready'] ?? [], true);
            $sources[] = ['key' => $source, 'label' => $label, 'ready' => $ready] + $counts;
        }
        $gaps = $summary === null ? [] : Rules::ordered($summary['gaps'], self::MAX_ROWS);

        return [
            'summary'     => $summary,
            'sources'     => $sources,
            'rows'        => self::gapRows($gaps, $labels),
            'gap_total'   => $summary === null ? 0 : count($summary['gaps']),
            'max_rows'    => self::MAX_ROWS,
            'config_url'  => Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE)
                ? ConfigTabs::url('connectors') : '',
            'import_url'  => SecurityIncidentEdrImport::canImport() ? SecurityIncidentEdrImport::getImportURL() : '',
            'state_infos' => self::stateInfos(),
        ];
    }

    public static function showPage(): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/edr_coverage.html.twig', self::pageData());
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function stateInfos(): array
    {
        return [
            Rules::STATE_INACTIVE => [
                'label' => __('Inactive agent', 'grcmanager'),
                'color' => 'warning',
                'icon'  => 'ti ti-shield-off',
            ],
            Rules::STATE_NONE => [
                'label' => __('No EDR agent', 'grcmanager'),
                'color' => 'danger',
                'icon'  => 'ti ti-shield-x',
            ],
        ];
    }

    /**
     * Lecteurs des sources : table, colonnes d'état, date de dernier contact, source prête.
     *
     * @return array<string, array{table: string, seen: string, state: list<string>, where: array<string, mixed>,
     *     active: callable(array<string, mixed>): bool, ready: callable(): bool}>
     */
    private static function readers(): array
    {
        $byFlag = static fn (array $row): bool => (int) $row['is_active'] === 1;

        return [
            'sentinelone' => [
                'table'  => SentinelOneAlert::AGENTS_TABLE,
                'seen'   => 'last_active',
                'state'  => ['is_active'],
                'where'  => [],
                'active' => $byFlag,
                'ready'  => [SentinelOneEvidenceProvider::class, 'hasData'],
            ],
            'sophos' => [
                'table'  => SophosCentralAlert::AGENTS_TABLE,
                'seen'   => 'last_seen',
                'state'  => ['is_active'],
                'where'  => [],
                'active' => $byFlag,
                'ready'  => [SophosCentralAlert::class, 'hasData'],
            ],
            'eset' => [
                'table'  => EsetProtectAlert::AGENTS_TABLE,
                'seen'   => 'last_seen',
                'state'  => ['is_active'],
                'where'  => [],
                'active' => $byFlag,
                'ready'  => [EsetProtectAlert::class, 'hasData'],
            ],
            'falcon' => [
                'table'  => CrowdStrikeFalconAlert::AGENTS_TABLE,
                'seen'   => 'last_seen',
                'state'  => ['is_active'],
                'where'  => [],
                'active' => $byFlag,
                'ready'  => [CrowdStrikeFalconAlert::class, 'hasData'],
            ],
            // Issue #1918 : protection vue récemment par Trend Vision One.
            'trendv1' => [
                'table'  => TrendVisionOneAlert::AGENTS_TABLE,
                'seen'   => 'last_seen',
                'state'  => ['is_active'],
                'where'  => [],
                'active' => $byFlag,
                'ready'  => [TrendVisionOneAlert::class, 'hasData'],
            ],
            // Capteurs Defender for Endpoint (#839) : actifs si healthStatus vaut « Active ».
            'defender' => [
                'table'  => EndpointComplianceTables::TABLE,
                'seen'   => 'date_last_sync',
                'state'  => ['health_status'],
                'where'  => ['source' => EndpointComplianceConfig::SOURCE_DEFENDER],
                'active' => static fn (array $row): bool
                    => (string) $row['health_status'] === EndpointComplianceRules::HEALTH_ACTIVE,
                'ready'  => static fn (): bool => countElementsInTable(
                    EndpointComplianceTables::TABLE,
                    ['source' => EndpointComplianceConfig::SOURCE_DEFENDER]
                ) > 0,
            ],
        ];
    }

    /**
     * Ordinateurs du parc (ni supprimés ni gabarits) des entités données, ou de la session.
     *
     * @param list<int>|null $entities
     * @return array<int, true>
     */
    private static function computerIds(?array $entities): array
    {
        global $DB;

        $where = ['is_deleted' => 0, 'is_template' => 0] + ($entities === null
            ? getEntitiesRestrictCriteria(Computer::getTable(), '', '', true)
            : ['entities_id' => $entities]);
        // Issue #1818 : parc actif.
        $where = ActiveFleet::restrict($where, Computer::getTable());
        $ids = [];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => Computer::getTable(), 'WHERE' => $where]) as $row) {
            $ids[(int) $row['id']] = true;
        }

        return $ids;
    }

    /**
     * Lignes affichées : nom, lien et entité de l'ordinateur, état et sources.
     *
     * @param array<int, array{state: string, sources: list<string>, last_seen: string|null}> $gaps
     * @param array<string, string> $labels
     * @return list<array<string, mixed>>
     */
    private static function gapRows(array $gaps, array $labels): array
    {
        global $DB;

        if ($gaps === []) {
            return [];
        }
        $computers = [];
        $request = [
            'SELECT' => ['id', 'name', 'entities_id'],
            'FROM'   => Computer::getTable(),
            'WHERE'  => ['id' => array_keys($gaps)],
        ];
        foreach ($DB->request($request) as $row) {
            $computers[(int) $row['id']] = $row;
        }
        $rows = [];
        foreach ($gaps as $id => $gap) {
            $computer = $computers[$id] ?? ['name' => '', 'entities_id' => 0];
            $rows[] = [
                'id'        => $id,
                'name'      => (string) $computer['name'] !== '' ? (string) $computer['name'] : '(' . $id . ')',
                'url'       => Computer::getFormURLWithID($id),
                'entity'    => (string) Dropdown::getDropdownName('glpi_entities', (int) $computer['entities_id']),
                'state'     => $gap['state'],
                'sources'   => array_map(
                    static fn (string $source): string => $labels[$source] ?? $source,
                    $gap['sources']
                ),
                'last_seen' => $gap['last_seen'],
            ];
        }

        return $rows;
    }
}
