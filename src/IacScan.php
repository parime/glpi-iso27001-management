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

use Appliance;
use GlpiPlugin\Grcmanager\Install\IacScanTables;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\IacScanParser;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\IacScanRules;
use Html;
use Session;

/**
 * Issue #1447 : analyses d'infrastructure as code (Terraform, CloudFormation, Kubernetes...) importées
 * pour une application du registre, et suivies d'un rapport à l'autre : apparu, toujours présent,
 * corrigé. Elles font partie de la sécurité du code (#858) : mêmes droits, même page, même onglet
 * de l'application, mêmes délais de correction ; preuve des mesures A.8.9, A.8.27 et A.8.32.
 *
 * GLPI ne lance aucune analyse : le rapport produit par l'outil (Checkov, KICS, Trivy, ou tout outil
 * SARIF 2.1.0) est envoyé par un formulaire authentifié. Il est lu comme du JSON, borné en taille,
 * jamais exécuté ni conservé ; seul son bilan et ses constats (sans extrait de code) sont gardés.
 *
 * Droits : voir, ceux de la sécurité du code (droit du plugin et lecture des applications, dans les
 * entités de la session) ; importer et effacer, en plus la modification du plugin, pour une
 * application lisible.
 */
final class IacScan
{
    public const CATEGORY = 'iac';

    /** Imports listés au plus dans l'historique. */
    public const MAX_HISTORY = 50;

    /** Constats corrigés listés au plus. */
    public const MAX_FIXED = 30;

    /** Applications proposées au plus dans la liste d'import. */
    public const MAX_APPLICATIONS = 1000;

    public static function canView(): bool
    {
        return CodeSecurity::canView();
    }

    public static function canManage(): bool
    {
        return CodeSecurity::canManage();
    }

    /** Application non supprimée, lisible dans les entités de la session. */
    public static function canUseApplication(int $appliancesId): bool
    {
        if ($appliancesId <= 0) {
            return false;
        }
        $appliance = new Appliance();

        return $appliance->can($appliancesId, READ) && !$appliance->isDeleted();
    }

    /** Taille maximale d'un envoi : celle du lecteur, bornée par la configuration de PHP. */
    public static function maxUploadBytes(): int
    {
        $limit = IacScanParser::MAX_BYTES;
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $value = trim((string) ini_get($key));
            $bytes = $value === '' ? 0 : (int) @ini_parse_quantity($value);
            if ($bytes > 0) {
                $limit = min($limit, $bytes);
            }
        }

        return $limit;
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function toolInfos(): array
    {
        return [
            IacScanParser::TOOL_CHECKOV => ['label' => 'Checkov', 'color' => 'purple', 'icon' => 'ti ti-checklist'],
            IacScanParser::TOOL_KICS    => ['label' => 'KICS', 'color' => 'teal', 'icon' => 'ti ti-search'],
            IacScanParser::TOOL_TRIVY   => ['label' => 'Trivy', 'color' => 'cyan', 'icon' => 'ti ti-shield-search'],
        ];
    }

    /**
     * @return array{label: string, color: string, icon: string}
     */
    public static function toolInfo(string $tool, string $label = ''): array
    {
        return self::toolInfos()[$tool]
            ?? ['label' => $label !== '' ? $label : 'SARIF', 'color' => 'secondary', 'icon' => 'ti ti-file-code'];
    }

    public static function errorMessage(string $code): string
    {
        return match ($code) {
            IacScanParser::ERROR_TOO_LARGE  => __('The file is too large.', 'grcmanager'),
            IacScanParser::ERROR_JSON       => __('The file is not valid JSON.', 'grcmanager'),
            IacScanParser::ERROR_FORMAT     => __(
                'Format not recognised: send a SARIF 2.1.0 report (Checkov: -o sarif; KICS: --report-formats '
                    . 'sarif; Trivy: --format sarif), the JSON report of KICS or the JSON report of Trivy '
                    . '(--format json).',
                'grcmanager'
            ),
            'duplicate'                     => __(
                'This report has already been imported for this application: nothing changed.',
                'grcmanager'
            ),
            'older'                         => __(
                'This report is older than the last one imported for this application and this tool: it was not '
                    . 'imported, so that corrected findings are not reopened.',
                'grcmanager'
            ),
            'application'                   => __('Choose an application you can see.', 'grcmanager'),
            'rights'                        => __('You are not allowed to do this.', 'grcmanager'),
            default                         => __('The file could not be read.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Import.

    /**
     * Importe un rapport pour une application : constats apparus, toujours présents, réapparus ou
     * corrigés par rapport au rapport précédent du même outil.
     *
     * @return array{error: string, tool: string, findings: int, new: int, still: int, reopened: int,
     *     fixed: int, truncated: bool}
     */
    public static function importFile(int $appliancesId, string $path, string $fileName): array
    {
        $result = [
            'error' => '', 'tool' => '', 'findings' => 0, 'new' => 0, 'still' => 0, 'reopened' => 0, 'fixed' => 0,
            'truncated' => false,
        ];
        if (!self::canManage()) {
            return ['error' => 'rights'] + $result;
        }
        if (!self::canUseApplication($appliancesId)) {
            return ['error' => 'application'] + $result;
        }
        $parsed = IacScanParser::parseFile($path);
        if ($parsed['error'] !== IacScanParser::ERROR_NONE) {
            return ['error' => $parsed['error']] + $result;
        }
        $hash = (string) hash_file('sha256', $path);

        return self::store($appliancesId, $parsed, $hash, mb_substr(basename($fileName), 0, 255)) + $result;
    }

    /**
     * @param array{error: string, format: string, tool: string, tool_label: string, scan_date: string,
     *     findings: list<array{key: string, rule_id: string, title: string, severity: string, file: string,
     *     resource: string, line: int, message: string, url: string}>, truncated: bool} $parsed
     * @return array{error: string, tool: string, findings: int, new: int, still: int, reopened: int,
     *     fixed: int, truncated: bool}
     */
    private static function store(int $appliancesId, array $parsed, string $hash, string $fileName): array
    {
        global $DB;

        $tool = $parsed['tool'];
        $out = [
            'error' => '', 'tool' => $tool, 'findings' => count($parsed['findings']), 'new' => 0, 'still' => 0,
            'reopened' => 0, 'fixed' => 0, 'truncated' => $parsed['truncated'],
        ];
        $now = (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
        $scanDate = $parsed['scan_date'] !== '' && $parsed['scan_date'] < $now ? $parsed['scan_date'] : $now;
        $pair = ['appliances_id' => $appliancesId, 'tool' => $tool];

        if (countElementsInTable(IacScanTables::IMPORTS, $pair + ['file_hash' => $hash]) > 0) {
            return ['error' => 'duplicate'] + $out;
        }
        $last = $DB->request([
            'SELECT' => ['scan_date'], 'FROM' => IacScanTables::IMPORTS, 'WHERE' => $pair,
            'ORDER'  => 'scan_date DESC', 'LIMIT' => 1,
        ])->current();
        if ($last !== null && (string) $last['scan_date'] > $scanDate) {
            return ['error' => 'older'] + $out;
        }

        $DB->insert(IacScanTables::IMPORTS, $pair + [
            'tool_label'    => $parsed['tool_label'],
            'file_name'     => $fileName,
            'file_hash'     => $hash,
            'scan_date'     => $scanDate,
            'finding_count' => $out['findings'],
            'truncated'     => $parsed['truncated'] ? 1 : 0,
            'users_id'      => (int) Session::getLoginUserID(),
            'date_import'   => $now,
        ]);
        $importId = (int) $DB->insertId();

        /** @var array<string, array{id: int, status: string}> $known */
        $known = [];
        $rows = $DB->request([
            'SELECT' => ['id', 'finding_key', 'status'], 'FROM' => IacScanTables::FINDINGS, 'WHERE' => $pair,
        ]);
        foreach ($rows as $row) {
            $known[(string) $row['finding_key']] = ['id' => (int) $row['id'], 'status' => (string) $row['status']];
        }
        $byKey = [];
        foreach ($parsed['findings'] as $finding) {
            $byKey[$finding['key']] = $finding;
        }
        $changes = IacScanRules::reconcile(
            array_map(static fn (array $k): string => $k['status'], $known),
            array_keys($byKey)
        );
        $fields = static fn (array $f): array => [
            'rule_id'   => $f['rule_id'],
            'title'     => $f['title'],
            'severity'  => $f['severity'],
            'file_path' => $f['file'],
            'resource'  => $f['resource'],
            'line'      => $f['line'],
            'message'   => $f['message'],
            'url'       => $f['url'],
        ];
        foreach ($changes['new'] as $key) {
            $DB->insert(IacScanTables::FINDINGS, $pair + $fields($byKey[$key]) + [
                'finding_key'     => $key,
                'status'          => IacScanRules::STATUS_OPEN,
                'first_seen'      => $scanDate,
                'last_seen'       => $scanDate,
                'first_import_id' => $importId,
                'last_import_id'  => $importId,
            ]);
        }
        foreach ($changes['still'] as $key) {
            $DB->update(IacScanTables::FINDINGS, $fields($byKey[$key]) + [
                'last_seen' => $scanDate, 'last_import_id' => $importId,
            ], ['id' => $known[$key]['id']]);
        }
        foreach ($changes['reopened'] as $key) {
            // Réapparu après correction : nouvelle occurrence, son délai repart de ce rapport.
            $DB->update(IacScanTables::FINDINGS, $fields($byKey[$key]) + [
                'status'          => IacScanRules::STATUS_OPEN,
                'first_seen'      => $scanDate,
                'last_seen'       => $scanDate,
                'date_fixed'      => null,
                'first_import_id' => $importId,
                'last_import_id'  => $importId,
            ], ['id' => $known[$key]['id']]);
        }
        foreach ($changes['fixed'] as $key) {
            $DB->update(IacScanTables::FINDINGS, [
                'status' => IacScanRules::STATUS_FIXED, 'date_fixed' => $scanDate, 'last_import_id' => $importId,
            ], ['id' => $known[$key]['id']]);
        }
        $out['new'] = count($changes['new']);
        $out['still'] = count($changes['still']);
        $out['reopened'] = count($changes['reopened']);
        $out['fixed'] = count($changes['fixed']);
        $DB->update(IacScanTables::IMPORTS, [
            'new_count'   => $out['new'] + $out['reopened'],
            'still_count' => $out['still'],
            'fixed_count' => $out['fixed'],
        ], ['id' => $importId]);

        AuditLog::record('import', CodeSecurity::class, $appliancesId, 0, 'success', [
            'kind'     => 'iac',
            'tool'     => $tool,
            'file'     => $fileName,
            'findings' => $out['findings'],
            'new'      => $out['new'] + $out['reopened'],
            'fixed'    => $out['fixed'],
        ]);
        CodeSecurity::reset();

        return $out;
    }

    /**
     * Efface les analyses importées d'un outil pour une application (rapports et constats) ; rien
     * d'autre n'est touché.
     */
    public static function deleteResults(int $appliancesId, string $tool): bool
    {
        global $DB;

        if (!self::canManage() || !self::canUseApplication($appliancesId) || $tool === '') {
            return false;
        }
        $pair = ['appliances_id' => $appliancesId, 'tool' => mb_substr($tool, 0, 32)];
        if (countElementsInTable(IacScanTables::IMPORTS, $pair) === 0) {
            return false;
        }
        $DB->delete(IacScanTables::FINDINGS, $pair);
        $DB->delete(IacScanTables::IMPORTS, $pair);
        AuditLog::record('purge', CodeSecurity::class, $appliancesId, 0, 'success', [
            'kind' => 'iac', 'tool' => $pair['tool'],
        ]);
        CodeSecurity::reset();

        return true;
    }

    // ------------------------------------------------------------------ Lecture.

    private static function ready(): bool
    {
        global $DB;

        return $DB->tableExists(IacScanTables::FINDINGS) && $DB->tableExists(IacScanTables::IMPORTS);
    }

    /**
     * Constats ouverts des applications données, au format des alertes de la sécurité du code
     * (catégorie « iac », fournisseur : l'outil).
     *
     * @param list<int> $applianceIds
     * @return list<array<string, mixed>>
     */
    public static function openAlerts(array $applianceIds): array
    {
        global $DB;

        if ($applianceIds === [] || !self::ready()) {
            return [];
        }
        $out = [];
        foreach (
            $DB->request([
                'FROM'  => IacScanTables::FINDINGS,
                'WHERE' => ['appliances_id' => $applianceIds, 'status' => IacScanRules::STATUS_OPEN],
            ]) as $row
        ) {
            $where = (string) $row['file_path'] . ((int) $row['line'] > 0 ? ':' . (int) $row['line'] : '');
            $detail = implode(' · ', array_filter([$where, (string) $row['resource'], (string) $row['message']]));
            $out[] = [
                'appliances_id' => (int) $row['appliances_id'],
                'provider'      => (string) $row['tool'],
                'category'      => self::CATEGORY,
                'alert_key'     => '',
                'severity'      => (string) $row['severity'],
                'title'         => (string) $row['title'],
                'detail'        => mb_substr($detail, 0, 500),
                'reference'     => (string) $row['rule_id'],
                'validity'      => '',
                'url'           => (string) $row['url'],
                'date_detected' => $row['first_seen'],
                'date_import'   => $row['last_seen'],
                'iac_new'       => (int) $row['first_import_id'] === (int) $row['last_import_id'],
            ];
        }

        return $out;
    }

    /**
     * Au moins un rapport importé pour ces applications.
     *
     * @param list<int> $applianceIds
     */
    public static function hasImports(array $applianceIds): bool
    {
        return $applianceIds !== [] && self::ready()
            && countElementsInTable(IacScanTables::IMPORTS, ['appliances_id' => $applianceIds]) > 0;
    }

    /**
     * Derniers rapports importés (les plus récents d'abord), avec le nom de l'application.
     *
     * @param array<int, string> $applications id => nom
     * @return list<array<string, mixed>>
     */
    public static function history(array $applications, int $limit = self::MAX_HISTORY): array
    {
        global $DB;

        if ($applications === [] || !self::ready()) {
            return [];
        }
        $out = [];
        foreach (
            $DB->request([
                'FROM'  => IacScanTables::IMPORTS,
                'WHERE' => ['appliances_id' => array_keys($applications)],
                'ORDER' => ['date_import DESC', 'id DESC'],
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $id = (int) $row['appliances_id'];
            $out[] = $row + [
                'application'     => $applications[$id] ?? '',
                'application_url' => Appliance::getFormURLWithID($id),
                'tool_info'       => self::toolInfo((string) $row['tool'], (string) $row['tool_label']),
                'scan_label'      => self::dateLabel($row['scan_date'], true),
                'import_label'    => self::dateLabel($row['date_import'], true),
            ];
        }

        return $out;
    }

    /**
     * Constats corrigés les plus récents.
     *
     * @param array<int, string> $applications id => nom
     * @return list<array<string, mixed>>
     */
    public static function recentlyFixed(array $applications, int $limit = self::MAX_FIXED): array
    {
        global $DB;

        if ($applications === [] || !self::ready()) {
            return [];
        }
        $out = [];
        foreach (
            $DB->request([
                'FROM'  => IacScanTables::FINDINGS,
                'WHERE' => ['appliances_id' => array_keys($applications), 'status' => IacScanRules::STATUS_FIXED],
                'ORDER' => ['date_fixed DESC', 'id DESC'],
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $id = (int) $row['appliances_id'];
            $out[] = [
                'application'     => $applications[$id] ?? '',
                'application_url' => Appliance::getFormURLWithID($id),
                'tool_info'       => self::toolInfo((string) $row['tool']),
                'title'           => (string) $row['title'],
                'rule_id'         => (string) $row['rule_id'],
                'severity'        => (string) $row['severity'],
                'file_path'       => (string) $row['file_path'],
                'resource'        => (string) $row['resource'],
                'first_label'     => self::dateLabel($row['first_seen'], false),
                'fixed_label'     => self::dateLabel($row['date_fixed'], false),
            ];
        }

        return $out;
    }

    private static function dateLabel(mixed $date, bool $withTime): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        return $withTime ? (string) Html::convDateTime((string) $date) : (string) Html::convDate((string) $date);
    }

    /**
     * Constats corrigés depuis $since (preuve), pour ces applications.
     *
     * @param list<int> $applianceIds
     */
    public static function fixedSince(array $applianceIds, string $since): int
    {
        if ($applianceIds === [] || !self::ready()) {
            return 0;
        }

        return countElementsInTable(IacScanTables::FINDINGS, [
            'appliances_id' => $applianceIds,
            'status'        => IacScanRules::STATUS_FIXED,
            'date_fixed'    => ['>=', $since],
        ]);
    }

    /**
     * Applications analysées (au moins un rapport) et date du dernier import, pour ces applications.
     *
     * @param list<int> $applianceIds
     * @return array{applications: int, last: string}
     */
    public static function coverage(array $applianceIds): array
    {
        global $DB;

        if ($applianceIds === [] || !self::ready()) {
            return ['applications' => 0, 'last' => ''];
        }
        $apps = [];
        $last = '';
        foreach (
            $DB->request([
                'SELECT' => ['appliances_id', 'date_import'], 'FROM' => IacScanTables::IMPORTS,
                'WHERE'  => ['appliances_id' => $applianceIds],
            ]) as $row
        ) {
            $apps[(int) $row['appliances_id']] = true;
            $last = max($last, (string) $row['date_import']);
        }

        return ['applications' => count($apps), 'last' => $last];
    }

    /**
     * Applications proposées à l'import : non supprimées, des entités de la session, par nom.
     *
     * @return array<int, string>
     */
    public static function selectableApplications(): array
    {
        global $DB;

        $out = [];
        if (!Appliance::canView()) {
            return $out;
        }
        foreach (
            $DB->request([
                'SELECT' => ['id', 'name'],
                'FROM'   => 'glpi_appliances',
                'WHERE'  => ['is_deleted' => 0]
                    + getEntitiesRestrictCriteria('glpi_appliances', '', '', true),
                'ORDER'  => 'name',
                'LIMIT'  => self::MAX_APPLICATIONS,
            ]) as $row
        ) {
            $out[(int) $row['id']] = (string) $row['name'] !== '' ? (string) $row['name'] : '#' . (int) $row['id'];
        }

        return $out;
    }
}
