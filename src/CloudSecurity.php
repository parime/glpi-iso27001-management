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
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\CloudSecurityTables as Tables;
use GlpiPlugin\Grcmanager\Services\Audit\AuditEntity;
use GlpiPlugin\Grcmanager\Services\Cloud\CloudReports as Reports;
use GlpiPlugin\Grcmanager\Services\Security360\Security360Rules;
use Html;
use Session;
use Supplier;

/**
 * Issue #857 : sécurité du cloud public (mesures A.5.23 et A.8.9) d'après les rapports de Prowler
 * (JSON-OCSF) et de ScoutSuite importés par l'équipe. Page de Parc > Sécurité du parc, groupe
 * Durcissement, à côté de la conformité de configuration des machines.
 *
 * - Lecture seule : le plugin ne se connecte à aucun compte cloud, ne lance aucune analyse et ne
 *   modifie rien ; il lit le fichier produit par l'outil, sans le garder.
 * - Constats en échec par compte (fournisseur et identifiant) et par service, avec leur gravité et
 *   leurs référentiels (CIS, ISO/IEC 27001). Un constat est unique par outil, compte, contrôle,
 *   région et ressource dans l'entité : rejouer un rapport ne crée aucun doublon ; un constat absent
 *   d'une analyse plus récente du même compte (et d'un service couvert par cette analyse) passe
 *   « corrigé » ; sinon il est « nouveau » ou « toujours présent ».
 * - Chaque compte se lie à son fournisseur du registre GLPI (proposé d'après le nom du fournisseur,
 *   lié sur un clic) ; ses constats apparaissent dans l'onglet Sécurité de la fiche Fournisseur.
 * - Non-conformité ou action de traitement d'un risque proposée depuis un constat, créée seulement
 *   sur un clic. Preuve des mesures A.5.23 et A.8.9, KRI, source de l'onglet Sécurité 360° d'un
 *   ordinateur dont le nom est celui d'une ressource cloud signalée.
 *
 * Contenu des rapports non fiable : affiché seulement par Twig (échappement automatique). Droits :
 * droit du plugin en lecture, comptes et constats des entités de la session ; modification du plugin
 * pour importer, lier, supprimer et proposer.
 */
class CloudSecurity extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    /** Constats listés au plus sur la page. */
    public const MAX_ROWS = 500;

    /** Imports listés au plus dans le journal. */
    public const MAX_HISTORY = 100;

    /** Mesures dont la page est une preuve. */
    public const EVIDENCE_CONTROLS = ['A.5.23', 'A.8.9'];

    public const PROPOSE_NONCONFORMITY = 'nonconformity';
    public const PROPOSE_TREATMENT = 'treatment';

    public const STATUSES = ['open', 'new', 'fixed', 'all'];

    /**
     * Noms de fournisseurs du registre GLPI proposés pour chaque fournisseur de cloud (début du nom,
     * sans tenir compte de la casse) : un seul fournisseur correspondant est proposé.
     */
    private const SUPPLIER_NAMES = [
        'aws'   => ['Amazon Web Services', 'AWS', 'Amazon'],
        'azure' => ['Microsoft Azure', 'Microsoft'],
        'm365'  => ['Microsoft 365', 'Microsoft'],
        'gcp'   => ['Google Cloud', 'Google'],
    ];

    public static function getTypeName($nb = 0)
    {
        return __('Public cloud security', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-cloud-lock';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/cloudsecurity.php';
    }

    public static function getFindingURL(int $findingId): string
    {
        return self::getSearchURL() . '?finding=' . $findingId;
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ);
    }

    /**
     * Import, lien avec un fournisseur, suppression d'un import et propositions.
     */
    public static function canManage(): bool
    {
        return self::canView() && (bool) Session::haveRight(self::RIGHTNAME, UPDATE);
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
     * Taille maximale acceptée : la plus petite de la limite du lecteur et de celles de PHP.
     */
    public static function maxUploadBytes(): int
    {
        $limit = Reports::MAX_BYTES;
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $value = trim((string) ini_get($key));
            if (!preg_match('/^(\d+)\s*([kmg]?)/i', $value, $match)) {
                continue;
            }
            $bytes = (int) $match[1] * match (strtolower($match[2])) {
                'g'     => 1073741824,
                'm'     => 1048576,
                'k'     => 1024,
                default => 1,
            };
            if ($bytes > 0) {
                $limit = min($limit, $bytes);
            }
        }

        return $limit;
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * Fournisseurs de cloud : noms de marque, non traduits.
     *
     * @return array<string, array{label: string, icon: string}>
     */
    public static function providerLabels(): array
    {
        return [
            'aws'        => ['label' => 'Amazon Web Services', 'icon' => 'ti ti-brand-aws'],
            'azure'      => ['label' => 'Microsoft Azure', 'icon' => 'ti ti-brand-azure'],
            'gcp'        => ['label' => 'Google Cloud', 'icon' => 'ti ti-brand-google'],
            'm365'       => ['label' => 'Microsoft 365', 'icon' => 'ti ti-brand-office'],
            'kubernetes' => ['label' => 'Kubernetes', 'icon' => 'ti ti-box-multiple'],
        ];
    }

    /**
     * @return array{label: string, icon: string}
     */
    public static function provider(string $code): array
    {
        return self::providerLabels()[$code] ?? ['label' => $code, 'icon' => 'ti ti-cloud'];
    }

    /**
     * @return array<string, string>
     */
    public static function toolLabels(): array
    {
        return [Reports::TOOL_PROWLER => 'Prowler', Reports::TOOL_SCOUTSUITE => 'ScoutSuite'];
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function severityLabels(): array
    {
        return [
            Reports::SEVERITY_CRITICAL => [
                'label' => __('Critical', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti ti-alert-octagon',
            ],
            Reports::SEVERITY_HIGH     => [
                'label' => __('High', 'grcmanager'), 'color' => 'warning', 'icon' => 'ti ti-alert-triangle',
            ],
            Reports::SEVERITY_MEDIUM   => [
                'label' => __('Medium', 'grcmanager'), 'color' => 'info', 'icon' => 'ti ti-alert-circle',
            ],
            Reports::SEVERITY_LOW      => [
                'label' => __('Low', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti ti-info-circle',
            ],
            Reports::SEVERITY_INFO     => [
                'label' => __('Information', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti ti-info-circle',
            ],
        ];
    }

    /**
     * Statut de suivi d'un constat d'un import à l'autre.
     *
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function trackingLabels(): array
    {
        return [
            'new'   => ['label' => __('New', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti ti-sparkles'],
            'still' => [
                'label' => __('Still present', 'grcmanager'), 'color' => 'warning', 'icon' => 'ti ti-clock-exclamation',
            ],
            'fixed' => ['label' => __('Fixed', 'grcmanager'), 'color' => 'success', 'icon' => 'ti ti-circle-check'],
        ];
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            Reports::ERROR_TOO_LARGE      => __('The file is too large.', 'grcmanager'),
            Reports::ERROR_EMPTY          => __('The report holds no finding of a cloud account.', 'grcmanager'),
            Reports::ERROR_INVALID        => __(
                'The file is not valid JSON, or it is truncated. It is read as data only: nothing in it is run.',
                'grcmanager'
            ),
            Reports::ERROR_UNKNOWN_FORMAT => __(
                'Format not recognised: import the JSON-OCSF report of Prowler (file ending in .ocsf.json) or the '
                    . 'scoutsuite_results_*.js file of ScoutSuite.',
                'grcmanager'
            ),
            'rights'                      => __('You do not have the right to import.', 'grcmanager'),
            default                       => __('The file could not be received.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Import.

    /**
     * Importe un rapport déjà reçu par le serveur, dans l'entité active.
     *
     * @return array{error: string, tool: string, accounts: int, findings: int, new: int, resolved: int,
     *     replayed: bool, truncated: bool, skipped: int}
     */
    public static function importFile(string $path, string $fileName): array
    {
        $stats = [
            'error' => '', 'tool' => '', 'accounts' => 0, 'findings' => 0, 'new' => 0, 'resolved' => 0,
            'replayed' => false, 'truncated' => false, 'skipped' => 0,
        ];
        if (!self::canManage()) {
            return ['error' => 'rights'] + $stats;
        }
        $parsed = Reports::parseFile($path);
        if ($parsed['error'] !== Reports::ERROR_NONE) {
            return ['error' => $parsed['error']] + $stats;
        }
        if ($parsed['accounts'] === []) {
            return ['error' => Reports::ERROR_EMPTY] + $stats;
        }
        $sha = (string) hash_file('sha256', $path);
        $fileName = mb_substr(basename(str_replace('\\', '/', $fileName)), 0, 255);
        $entity = (int) Session::getActiveEntity();
        $stats['tool'] = $parsed['tool'];
        $stats['truncated'] = $parsed['truncated'];
        $stats['skipped'] = $parsed['skipped'];
        foreach ($parsed['accounts'] as $account) {
            $result = self::storeAccount($parsed['tool'], $account, $entity, $sha, $fileName, $parsed['truncated']);
            $stats['accounts']++;
            $stats['findings'] += $result['findings'];
            $stats['new'] += $result['new'];
            $stats['resolved'] += $result['resolved'];
            $stats['replayed'] = $stats['replayed'] || $result['replayed'];
        }

        return $stats;
    }

    /**
     * Enregistre le compte, l'import et les constats d'un compte du rapport.
     *
     * @param array<string, mixed> $account
     * @return array{findings: int, new: int, resolved: int, replayed: bool}
     */
    private static function storeAccount(
        string $tool,
        array $account,
        int $entity,
        string $sha,
        string $fileName,
        bool $truncated
    ): array {
        global $DB;

        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $scanDate = (string) ($account['scan_date'] !== '' ? $account['scan_date'] : $now);
        $accountId = self::accountId(
            $entity,
            (string) $account['provider'],
            (string) $account['uid'],
            (string) $account['name'],
            $scanDate,
            $now
        );

        $existing = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => Tables::IMPORTS,
            'WHERE'  => [
                'entities_id' => $entity, Tables::ACCOUNT_FK => $accountId, 'tool' => $tool, 'file_sha256' => $sha,
            ],
        ])->current();
        $importId = (int) ($existing['id'] ?? 0);
        $replayed = $importId > 0;
        $row = [
            'scan_date'    => $scanDate,
            'file_name'    => $fileName,
            'users_id'     => (int) Session::getLoginUserID(),
            'date_import'  => $now,
            'is_truncated' => $truncated ? 1 : 0,
        ];
        if ($replayed) {
            $DB->update(Tables::IMPORTS, $row, ['id' => $importId]);
        } else {
            $DB->insert(Tables::IMPORTS, $row + [
                'entities_id' => $entity, Tables::ACCOUNT_FK => $accountId, 'tool' => $tool, 'file_sha256' => $sha,
            ]);
            $importId = (int) $DB->insertId();
        }

        // Constats déjà connus du compte pour cet outil, lus une seule fois.
        $known = [];
        foreach (
            $DB->request([
                'SELECT' => [
                    'id', 'finding_key', 'first_seen', 'opened_at', 'last_seen', 'is_resolved', 'date_resolved',
                ],
                'FROM'   => Tables::FINDINGS,
                'WHERE'  => ['entities_id' => $entity, Tables::ACCOUNT_FK => $accountId, 'tool' => $tool],
            ]) as $known_row
        ) {
            $known[(string) $known_row['finding_key']] = $known_row;
        }

        $seen = [];
        $new = 0;
        $still = 0;
        foreach ($account['findings'] as $finding) {
            $resource = (string) ($finding['resource_uid'] !== ''
                ? $finding['resource_uid'] : $finding['resource_name']);
            $key = Reports::findingKey(
                $tool,
                (string) $account['provider'],
                (string) $account['uid'],
                (string) $finding['check_id'],
                (string) $finding['region'],
                $resource
            );
            if (isset($seen[$key])) {
                // Même contrôle sur la même ressource deux fois dans le fichier : un seul constat.
                continue;
            }
            $seen[$key] = true;
            $openedAt = self::storeFinding(
                $finding,
                $key,
                $known[$key] ?? null,
                $tool,
                $entity,
                $accountId,
                $importId,
                $scanDate
            );
            if ($openedAt === $scanDate) {
                $new++;
            } else {
                $still++;
            }
        }

        // Constat ouvert absent d'une analyse plus récente du même compte, sur un service couvert par
        // cette analyse : corrigé.
        $resolved = 0;
        $services = array_values(array_filter(array_map('strval', (array) $account['services'])));
        if ($services !== []) {
            $where = [
                'entities_id'      => $entity,
                Tables::ACCOUNT_FK => $accountId,
                'tool'             => $tool,
                'is_resolved'      => 0,
                'service'          => $services,
                'last_seen'        => ['<', $scanDate],
            ];
            if ($seen !== []) {
                $where[] = ['NOT' => ['finding_key' => array_keys($seen)]];
            }
            $ids = array_column(iterator_to_array($DB->request([
                'SELECT' => ['id'], 'FROM' => Tables::FINDINGS, 'WHERE' => $where,
            ]), false), 'id');
            if ($ids !== []) {
                $DB->update(Tables::FINDINGS, ['is_resolved' => 1, 'date_resolved' => $scanDate], ['id' => $ids]);
                $resolved = count($ids);
            }
        }

        $counts = Reports::countBySeverity($account['findings']);
        $DB->update(Tables::IMPORTS, [
            'pass_count'     => (int) $account['pass'],
            'fail_count'     => (int) $account['fail'],
            'manual_count'   => (int) $account['manual'],
            'muted_count'    => (int) $account['muted'],
            'critical_count' => $counts[Reports::SEVERITY_CRITICAL],
            'high_count'     => $counts[Reports::SEVERITY_HIGH],
            'medium_count'   => $counts[Reports::SEVERITY_MEDIUM],
            'low_count'      => $counts[Reports::SEVERITY_LOW],
            'info_count'     => $counts[Reports::SEVERITY_INFO],
            'new_count'      => $new,
            'still_count'    => $still,
            'resolved_count' => $resolved,
        ], ['id' => $importId]);
        AuditLog::record('import', self::class, $importId, 0, 'success', [
            'tool'     => $tool,
            'provider' => (string) $account['provider'],
            'account'  => (string) $account['uid'],
            'file'     => $fileName,
            'findings' => $new + $still,
            'replayed' => $replayed,
        ]);

        return ['findings' => $new + $still, 'new' => $new, 'resolved' => $resolved, 'replayed' => $replayed];
    }

    /**
     * Compte cloud de l'entité, créé à son premier import.
     */
    private static function accountId(
        int $entity,
        string $provider,
        string $uid,
        string $name,
        string $scanDate,
        string $now
    ): int {
        global $DB;

        $current = $DB->request([
            'FROM'  => Tables::ACCOUNTS,
            'WHERE' => ['entities_id' => $entity, 'provider' => $provider, 'account_uid' => $uid],
        ])->current();
        if ($current === null) {
            $DB->insert(Tables::ACCOUNTS, [
                'entities_id'   => $entity,
                'provider'      => $provider,
                'account_uid'   => $uid,
                'name'          => $name,
                'last_scan'     => $scanDate,
                'date_creation' => $now,
                'date_mod'      => $now,
            ]);

            return (int) $DB->insertId();
        }
        $update = [];
        if ($name !== '' && $name !== (string) $current['name']) {
            $update['name'] = $name;
        }
        if ((string) $current['last_scan'] === '' || $scanDate > (string) $current['last_scan']) {
            $update['last_scan'] = $scanDate;
        }
        if ($update !== []) {
            $DB->update(Tables::ACCOUNTS, $update + ['date_mod' => $now], ['id' => (int) $current['id']]);
        }

        return (int) $current['id'];
    }

    /**
     * Crée ou met à jour un constat ; renvoie sa date d'ouverture (apparition ou réapparition).
     *
     * @param array<string, mixed>      $finding
     * @param array<string, mixed>|null $current
     */
    private static function storeFinding(
        array $finding,
        string $key,
        ?array $current,
        string $tool,
        int $entity,
        int $accountId,
        int $importId,
        string $scanDate
    ): string {
        global $DB;

        $fields = [
            'check_id'        => (string) $finding['check_id'],
            'title'           => (string) $finding['title'],
            'service'         => (string) $finding['service'],
            'region'          => (string) $finding['region'],
            'resource_uid'    => (string) $finding['resource_uid'],
            'resource_name'   => (string) $finding['resource_name'],
            'resource_type'   => (string) $finding['resource_type'],
            'resource_count'  => (int) $finding['resource_count'],
            'resource_sample' => (string) $finding['resource_sample'],
            'severity'        => (string) $finding['severity'],
            'frameworks'      => Reports::frameworksText($finding['frameworks']),
            'iso_controls'    => mb_substr(implode(',', Reports::isoControls($finding['frameworks'])), 0, 255),
            'detail'          => (string) $finding['detail'],
            'risk'            => (string) $finding['risk'],
            'remediation'     => (string) $finding['remediation'],
        ];
        if ($current === null) {
            $DB->insert(Tables::FINDINGS, $fields + [
                'entities_id'      => $entity,
                Tables::ACCOUNT_FK => $accountId,
                Tables::IMPORT_FK  => $importId,
                'tool'             => $tool,
                'finding_key'      => $key,
                'first_seen'       => $scanDate,
                'opened_at'        => $scanDate,
                'last_seen'        => $scanDate,
            ]);

            return $scanDate;
        }
        $openedAt = (string) $current['opened_at'];
        $update = [];
        if ((string) $current['first_seen'] === '' || $scanDate < (string) $current['first_seen']) {
            $update['first_seen'] = $scanDate;
        }
        // Rapport plus ancien rejoué (y compris antérieur à la correction constatée) : le constat garde
        // l'état de l'analyse la plus récente.
        $resolvedLater = (int) $current['is_resolved'] === 1
            && (string) ($current['date_resolved'] ?? '') !== '' && $scanDate < (string) $current['date_resolved'];
        if ($scanDate >= (string) $current['last_seen'] && !$resolvedLater) {
            if ((int) $current['is_resolved'] === 1) {
                // Corrigé puis revu : il réapparaît, nouveau à cette analyse.
                $openedAt = $scanDate;
            }
            $update = $fields + $update + [
                'last_seen'       => $scanDate,
                'opened_at'       => $openedAt,
                'is_resolved'     => 0,
                'date_resolved'   => null,
                Tables::IMPORT_FK => $importId,
            ];
        }
        if ($update !== []) {
            $DB->update(Tables::FINDINGS, $update, ['id' => (int) $current['id']]);
        }

        return $openedAt;
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * @param list<int>|null $entityIds périmètre d'un KRI, sinon entités de la session
     * @return array<string, mixed>
     */
    private static function restrict(string $table, ?array $entityIds): array
    {
        return $entityIds === null
            ? getEntitiesRestrictCriteria($table, '', '', false)
            : [$table . '.entities_id' => $entityIds === [] ? [-1] : $entityIds];
    }

    /**
     * Comptes cloud visibles.
     *
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    public static function accounts(array $where = []): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::ACCOUNTS,
                'WHERE' => $where + self::restrict(Tables::ACCOUNTS, null),
                'ORDER' => ['provider ASC', 'account_uid ASC'],
                'LIMIT' => Reports::MAX_ACCOUNTS * 5,
            ]) as $row
        ) {
            $row['id'] = (int) $row['id'];
            $row['suppliers_id'] = (int) $row['suppliers_id'];
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getAccount(int $accountId): ?array
    {
        return $accountId > 0 ? (self::accounts(['id' => $accountId])[0] ?? null) : null;
    }

    /**
     * Imports visibles, les plus récents d'abord.
     *
     * @param array<string, mixed> $where
     * @return list<array<string, mixed>>
     */
    public static function imports(array $where = []): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::IMPORTS,
                'WHERE' => $where + self::restrict(Tables::IMPORTS, null),
                'ORDER' => ['scan_date DESC', 'id DESC'],
                'LIMIT' => self::MAX_HISTORY,
            ]) as $row
        ) {
            $row['id'] = (int) $row['id'];
            $row[Tables::ACCOUNT_FK] = (int) $row[Tables::ACCOUNT_FK];
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Constats visibles (entités de la session ou périmètre donné), les plus graves d'abord.
     *
     * @param array<string, mixed> $where
     * @param list<int>|null       $entityIds
     * @return list<array<string, mixed>>
     */
    public static function findings(array $where = [], ?array $entityIds = null, int $limit = self::MAX_ROWS): array
    {
        global $DB;

        if ($entityIds === null && !self::canView()) {
            return [];
        }
        $order = [];
        foreach (Reports::SEVERITIES as $rank => $severity) {
            $order[$severity] = $rank;
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::FINDINGS,
                'WHERE' => $where + self::restrict(Tables::FINDINGS, $entityIds),
                'ORDER' => ['is_resolved ASC', 'last_seen DESC', 'id ASC'],
                'LIMIT' => Reports::MAX_FINDINGS,
            ]) as $row
        ) {
            $row['id'] = (int) $row['id'];
            $row[Tables::ACCOUNT_FK] = (int) $row[Tables::ACCOUNT_FK];
            $row['items_id'] = (int) $row['items_id'];
            $row['status'] = Reports::trackingStatus($row);
            $row['rank'] = $order[(string) $row['severity']] ?? 9;
            $rows[] = $row;
        }
        usort($rows, static fn (array $a, array $b): int => [
            (int) $a['is_resolved'], $a['rank'], (string) $a['service'], (string) $a['title'], $a['id'],
        ] <=> [
            (int) $b['is_resolved'], $b['rank'], (string) $b['service'], (string) $b['title'], $b['id'],
        ]);

        return array_slice($rows, 0, $limit);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getFinding(int $findingId): ?array
    {
        return $findingId > 0 ? (self::findings(['id' => $findingId], null, 1)[0] ?? null) : null;
    }

    /**
     * Constats ouverts par gravité, plus le total, les nouveaux et le nombre de comptes concernés.
     *
     * @param array<string, mixed> $where
     * @param list<int>|null       $entityIds
     * @return array<string, int>
     */
    public static function openCounts(array $where = [], ?array $entityIds = null): array
    {
        global $DB;

        $counts = array_fill_keys(Reports::SEVERITIES, 0) + ['total' => 0, 'new' => 0, 'accounts' => 0];
        if ($entityIds === null && !self::canView()) {
            return $counts;
        }
        $accounts = [];
        foreach (
            $DB->request([
                'SELECT' => ['severity', 'opened_at', 'last_seen', Tables::ACCOUNT_FK],
                'FROM'   => Tables::FINDINGS,
                'WHERE'  => ['is_resolved' => 0] + $where + self::restrict(Tables::FINDINGS, $entityIds),
            ]) as $row
        ) {
            $severity = (string) $row['severity'];
            if (!isset($counts[$severity])) {
                continue;
            }
            $counts[$severity]++;
            $counts['total']++;
            if ((string) $row['opened_at'] === (string) $row['last_seen']) {
                $counts['new']++;
            }
            $accounts[(int) $row[Tables::ACCOUNT_FK]] = true;
        }
        $counts['accounts'] = count($accounts);

        return $counts;
    }

    /**
     * Constats ouverts par compte et par service.
     *
     * @param list<int> $accountIds
     * @return array<int, array<string, array<string, int>>> compte => service => gravité => nombre
     */
    public static function countsByService(array $accountIds): array
    {
        global $DB;

        if ($accountIds === [] || !self::canView()) {
            return [];
        }
        $result = [];
        foreach (
            $DB->request([
                'SELECT' => [Tables::ACCOUNT_FK, 'service', 'severity'],
                'FROM'   => Tables::FINDINGS,
                'WHERE'  => ['is_resolved' => 0, Tables::ACCOUNT_FK => $accountIds]
                    + self::restrict(Tables::FINDINGS, null),
            ]) as $row
        ) {
            $account = (int) $row[Tables::ACCOUNT_FK];
            $service = (string) $row['service'];
            $result[$account][$service] ??= array_fill_keys(Reports::SEVERITIES, 0) + ['total' => 0];
            if (isset($result[$account][$service][(string) $row['severity']])) {
                $result[$account][$service][(string) $row['severity']]++;
            }
            $result[$account][$service]['total']++;
        }
        foreach ($result as &$services) {
            uasort($services, static fn (array $a, array $b): int => [
                -$a[Reports::SEVERITY_CRITICAL], -$a[Reports::SEVERITY_HIGH], -$a['total'],
            ] <=> [
                -$b[Reports::SEVERITY_CRITICAL], -$b[Reports::SEVERITY_HIGH], -$b['total'],
            ]);
        }
        unset($services);

        return $result;
    }

    /**
     * KRI : constats critiques ou élevés encore ouverts sur le périmètre, null sans compte importé.
     *
     * @param list<int> $entityIds
     */
    public static function openHighFindings(array $entityIds): ?float
    {
        if ($entityIds === [] || countElementsInTable(Tables::ACCOUNTS, ['entities_id' => $entityIds]) === 0) {
            return null;
        }
        $counts = self::openCounts([], $entityIds);

        return (float) ($counts[Reports::SEVERITY_CRITICAL] + $counts[Reports::SEVERITY_HIGH]);
    }

    // ------------------------------------------------------------------ Fournisseurs.

    /**
     * Fournisseur du registre GLPI proposé pour un compte : un seul fournisseur visible dont le nom
     * commence par le nom du fournisseur de cloud ; 0 sinon (aucun ou plusieurs).
     */
    public static function supplierSuggestion(string $provider, int $entity): int
    {
        global $DB;

        if (!Supplier::canView()) {
            return 0;
        }
        foreach (self::SUPPLIER_NAMES[$provider] ?? [] as $name) {
            $ids = [];
            foreach (
                $DB->request([
                    'SELECT' => ['id'],
                    'FROM'   => Supplier::getTable(),
                    'WHERE'  => [
                        'name'       => ['LIKE', $name . '%'],
                        'is_deleted' => 0,
                    ] + getEntitiesRestrictCriteria(Supplier::getTable(), '', $entity, true),
                    'LIMIT'  => 2,
                ]) as $row
            ) {
                $ids[] = (int) $row['id'];
            }
            if (count($ids) === 1) {
                return $ids[0];
            }
            if (count($ids) > 1) {
                return 0;
            }
        }

        return 0;
    }

    /**
     * Lie (ou délie, fournisseur 0) un compte cloud visible à un fournisseur visible, sur un clic.
     */
    public static function linkSupplier(int $accountId, int $suppliersId): bool
    {
        global $DB;

        $account = self::getAccount($accountId);
        if (!self::canManage() || $account === null || $suppliersId < 0) {
            return false;
        }
        if ($suppliersId > 0) {
            $supplier = new Supplier();
            if (!$supplier->can($suppliersId, READ)) {
                return false;
            }
        }
        // Un fournisseur déjà lié que la personne ne peut pas lire n'est ni remplacé ni retiré.
        if (FormPreset::isHidden(Supplier::class, (int) $account['suppliers_id'])) {
            return false;
        }
        $DB->update(Tables::ACCOUNTS, [
            'suppliers_id' => $suppliersId,
            'date_mod'     => Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
        ], ['id' => $accountId]);
        AuditLog::record('update', self::class, $accountId, 0, 'success', [
            'cloud_account' => (string) $account['account_uid'],
            'suppliers_id'  => $suppliersId,
        ], (int) $account['entities_id']);

        return true;
    }

    /**
     * Comptes cloud liés à un fournisseur (onglet Sécurité de la fiche Fournisseur), null sans droit
     * ou sans compte lié.
     *
     * @return array<string, mixed>|null
     */
    public static function supplierTabData(int $suppliersId): ?array
    {
        if (!self::canView() || $suppliersId <= 0) {
            return null;
        }
        $accounts = self::accounts(['suppliers_id' => $suppliersId]);
        if ($accounts === []) {
            return null;
        }
        $rows = [];
        foreach ($accounts as $account) {
            $rows[] = self::decorateAccount($account) + [
                'counts' => self::openCounts([Tables::ACCOUNT_FK => $account['id']]),
            ];
        }

        return [
            'accounts' => $rows,
            'levels'   => self::severityLabels(),
            'url'      => self::getSearchURL(),
        ];
    }

    // ------------------------------------------------------------------ Actions.

    /**
     * Supprime un import et les constats que seul cet import a vus en dernier.
     */
    public static function deleteImport(int $importId): bool
    {
        global $DB;

        if (!self::canManage() || $importId <= 0 || self::imports(['id' => $importId]) === []) {
            return false;
        }
        $entityId = AuditEntity::of(self::class, $importId);
        $DB->delete(Tables::FINDINGS, [Tables::IMPORT_FK => $importId]);
        $DB->delete(Tables::IMPORTS, ['id' => $importId]);
        AuditLog::record('purge', self::class, $importId, entitiesId: $entityId);

        return true;
    }

    /**
     * Types de proposition que la personne peut créer.
     *
     * @return array<string, string>
     */
    public static function proposalTypes(): array
    {
        $types = [];
        if ((bool) Nonconformity::canCreate()) {
            $types[self::PROPOSE_NONCONFORMITY] = Nonconformity::getTypeName(1);
        }
        if ((bool) RiskTreatmentAction::canCreate() && (bool) Risk::canUpdate()) {
            $types[self::PROPOSE_TREATMENT] = RiskTreatmentAction::getTypeName(1);
        }

        return $types;
    }

    /**
     * Depuis un constat ouvert, crée à la demande de la personne une non-conformité ou une action de
     * traitement d'un risque modifiable, liée au constat (une seule par constat). Les droits et
     * contrôles d'entité de ces objets s'appliquent.
     *
     * @return int identifiant de l'objet créé, 0 si refusé
     */
    public static function propose(int $findingId, string $type, int $riskId = 0): int
    {
        global $DB;

        $finding = self::getFinding($findingId);
        if (
            $finding === null || !self::canManage() || (int) $finding['is_resolved'] === 1
            || (string) $finding['itemtype'] !== '' || !isset(self::proposalTypes()[$type])
        ) {
            return 0;
        }
        $account = self::getAccount($finding[Tables::ACCOUNT_FK]);
        $title = mb_substr(sprintf(
            __('Cloud: %1$s (%2$s)', 'grcmanager'),
            (string) ($finding['title'] !== '' ? $finding['title'] : $finding['check_id']),
            $account === null ? '' : self::provider((string) $account['provider'])['label'] . ' '
                . (string) $account['account_uid']
        ), 0, 255);
        $text = self::proposalText($finding, $account);
        if ($type === self::PROPOSE_NONCONFORMITY) {
            $item = new Nonconformity();
            $itemId = (int) $item->add([
                'title'       => $title,
                'description' => $text,
                'severity'    => match ((string) $finding['severity']) {
                    Reports::SEVERITY_CRITICAL => 'critical',
                    Reports::SEVERITY_HIGH     => 'major',
                    default                    => 'minor',
                },
                'entities_id' => (int) $finding['entities_id'],
                'users_id'    => (int) Session::getLoginUserID(),
            ]);
        } else {
            $risk = new Risk();
            if ($riskId <= 0 || !$risk->getFromDB($riskId) || !$risk->can($risk->getID(), UPDATE)) {
                return 0;
            }
            $item = new RiskTreatmentAction();
            $itemId = (int) $item->add([
                'plugin_grcmanager_risks_id' => $riskId,
                'description'                => $title . "\n\n" . $text,
                'users_id'                   => (int) Session::getLoginUserID(),
            ]);
        }
        if ($itemId <= 0) {
            return 0;
        }
        $DB->update(Tables::FINDINGS, ['itemtype' => $item::class, 'items_id' => $itemId], ['id' => $findingId]);
        AuditLog::record('update', self::class, $findingId, 0, 'success', [
            'proposal' => $item::class,
            'items_id' => $itemId,
        ], (int) $finding['entities_id']);

        return $itemId;
    }

    /**
     * Texte simple d'une proposition (non-conformité ou action de traitement) : le constat, son
     * compte, sa ressource, ses référentiels, la correction proposée par l'outil et le lien.
     *
     * @param array<string, mixed>      $finding
     * @param array<string, mixed>|null $account
     */
    private static function proposalText(array $finding, ?array $account): string
    {
        $lines = [
            sprintf(
                __('Finding of the %1$s report of %2$s.', 'grcmanager'),
                self::toolLabels()[(string) $finding['tool']] ?? (string) $finding['tool'],
                (string) Html::convDateTime((string) $finding['last_seen'])
            ),
        ];
        if ($account !== null) {
            $lines[] = sprintf(
                __('Cloud account: %s', 'grcmanager'),
                trim(self::provider((string) $account['provider'])['label'] . ' ' . (string) $account['account_uid']
                    . ' ' . (string) $account['name'])
            );
        }
        $lines[] = sprintf(
            __('Severity: %s', 'grcmanager'),
            self::severityLabels()[(string) $finding['severity']]['label'] ?? (string) $finding['severity']
        );
        $lines[] = sprintf(__('Check: %s', 'grcmanager'), (string) $finding['check_id']);
        if ((string) $finding['service'] !== '') {
            $lines[] = sprintf(__('Service: %s', 'grcmanager'), (string) $finding['service']);
        }
        $resource = (string) ($finding['resource_uid'] !== '' ? $finding['resource_uid'] : $finding['resource_name']);
        if ($resource !== '') {
            $lines[] = sprintf(__('Resource: %s', 'grcmanager'), $resource);
        }
        if ((string) $finding['frameworks'] !== '') {
            $lines[] = sprintf(__('Frameworks: %s', 'grcmanager'), (string) $finding['frameworks']);
        }
        foreach (['detail', 'risk', 'remediation'] as $field) {
            if (trim((string) $finding[$field]) !== '') {
                $lines[] = '';
                $lines[] = (string) $finding[$field];
            }
        }
        $lines[] = '';
        $lines[] = self::getFindingURL((int) $finding['id']);

        return implode("\n", $lines);
    }

    // ------------------------------------------------------------------ Page.

    /**
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    private static function decorateAccount(array $account): array
    {
        $provider = self::provider((string) $account['provider']);
        $account['provider_label'] = $provider['label'];
        $account['provider_icon'] = $provider['icon'];
        $account['supplier_name'] = '';
        $account['supplier_url'] = '';
        $account['supplier_hidden'] = false;
        if ((int) $account['suppliers_id'] > 0) {
            $supplier = new Supplier();
            $account['supplier_hidden'] = FormPreset::isHidden(Supplier::class, (int) $account['suppliers_id']);
            if ($supplier->can((int) $account['suppliers_id'], READ)) {
                $account['supplier_name'] = (string) $supplier->fields['name'];
                $account['supplier_url'] = Supplier::getFormURLWithID((int) $account['suppliers_id']);
            }
        }
        $account['last_scan_label'] = (string) Html::convDateTime((string) $account['last_scan']);
        $account['url'] = self::getSearchURL() . '?account=' . (int) $account['id'];

        return $account;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $accounts
     * @return array<string, mixed>
     */
    private static function decorateFinding(array $row, array $accounts): array
    {
        $account = $accounts[$row[Tables::ACCOUNT_FK]] ?? null;
        $row['account_label'] = $account === null ? '' : (string) $account['provider_label'];
        $row['account_icon'] = $account === null ? 'ti ti-cloud' : (string) $account['provider_icon'];
        $row['account_uid'] = $account === null ? '' : (string) $account['account_uid'];
        $row['account_name'] = $account === null ? '' : (string) $account['name'];
        $row['tool_label'] = self::toolLabels()[(string) $row['tool']] ?? (string) $row['tool'];
        $row['framework_list'] = Reports::parseFrameworksText((string) $row['frameworks']);
        $row['iso_list'] = array_values(array_filter(explode(',', (string) $row['iso_controls'])));
        $row['last_seen_label'] = (string) Html::convDateTime((string) $row['last_seen']);
        $row['first_seen_label'] = (string) Html::convDateTime((string) $row['first_seen']);
        $row['resolved_label'] = (string) Html::convDateTime((string) ($row['date_resolved'] ?? ''));
        $row['url'] = self::getFindingURL($row['id']);
        $row['item_url'] = '';
        $row['item_label'] = '';
        $itemtype = (string) $row['itemtype'];
        if ($itemtype !== '' && $row['items_id'] > 0 && is_a($itemtype, \CommonDBTM::class, true)) {
            $row['item_url'] = $itemtype::getFormURLWithID($row['items_id']);
            $row['item_label'] = $itemtype::getTypeName(1) . ' ' . $row['items_id'];
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $filters account, service, severity, status
     * @return array<string, mixed>
     */
    public static function pageData(array $filters = []): array
    {
        $accounts = [];
        foreach (self::accounts() as $account) {
            $accounts[$account['id']] = self::decorateAccount($account);
        }
        $accountId = (int) ($filters['account'] ?? 0);
        if (!isset($accounts[$accountId])) {
            $accountId = 0;
        }
        $status = in_array($filters['status'] ?? '', self::STATUSES, true) ? (string) $filters['status'] : 'open';
        $severity = in_array($filters['severity'] ?? '', Reports::SEVERITIES, true)
            ? (string) $filters['severity'] : '';
        $service = Reports::text($filters['service'] ?? '', 64);

        $where = [];
        if ($accountId > 0) {
            $where[Tables::ACCOUNT_FK] = $accountId;
        }
        if ($service !== '') {
            $where['service'] = $service;
        }
        if ($severity !== '') {
            $where['severity'] = $severity;
        }
        if ($status === 'open' || $status === 'new') {
            $where['is_resolved'] = 0;
        } elseif ($status === 'fixed') {
            $where['is_resolved'] = 1;
        }
        $rows = self::findings($where, null, $status === 'new' ? Reports::MAX_FINDINGS : self::MAX_ROWS);
        if ($status === 'new') {
            $rows = array_slice(
                array_values(array_filter($rows, static fn (array $row): bool => $row['status'] === 'new')),
                0,
                self::MAX_ROWS
            );
        }

        $byService = self::countsByService(array_keys($accounts));
        $latest = [];
        $imports = self::imports();
        foreach ($imports as &$import) {
            $latest[$import[Tables::ACCOUNT_FK]][(string) $import['tool']] ??= $import;
            $account = $accounts[$import[Tables::ACCOUNT_FK]] ?? null;
            $import['account_label'] = $account === null
                ? '' : $account['provider_label'] . ' ' . $account['account_uid'];
            $import['tool_label'] = self::toolLabels()[(string) $import['tool']] ?? (string) $import['tool'];
            $import['scan_label'] = (string) Html::convDateTime((string) $import['scan_date']);
        }
        unset($import);
        foreach ($accounts as $id => &$account) {
            $account['counts'] = self::openCounts([Tables::ACCOUNT_FK => $id]);
            $account['services'] = $byService[$id] ?? [];
            $account['latest'] = array_values($latest[$id] ?? []);
            $account['suggestion'] = 0;
            if ($account['suppliers_id'] === 0 && self::canManage()) {
                $account['suggestion'] = self::supplierSuggestion(
                    (string) $account['provider'],
                    (int) $account['entities_id']
                );
            }
        }
        unset($account);

        return [
            'summary'     => self::openCounts(),
            'levels'      => self::severityLabels(),
            'tracking'    => self::trackingLabels(),
            'accounts'    => array_values($accounts),
            'rows'        => array_map(static fn (array $row): array => self::decorateFinding($row, $accounts), $rows),
            'imports'     => $imports,
            'filters'     => [
                'account' => $accountId, 'service' => $service, 'severity' => $severity, 'status' => $status,
            ],
            'account'     => $accountId > 0 ? $accounts[$accountId] : null,
            'can_manage'  => self::canManage(),
            'can_link'    => self::canManage() && (bool) Supplier::canView(),
            'action'      => self::getSearchURL(),
            'example_prowler'    => self::getSearchURL() . '?example=prowler',
            'example_scoutsuite' => self::getSearchURL() . '?example=scoutsuite',
            'max_mb'      => max(1, (int) floor(self::maxUploadBytes() / 1048576)),
            'max_rows'    => self::MAX_ROWS,
        ];
    }

    /**
     * Détail d'un constat : description, risque, correction, référentiels, propositions.
     *
     * @return array<string, mixed>|null
     */
    public static function findingData(int $findingId): ?array
    {
        $finding = self::getFinding($findingId);
        if ($finding === null) {
            return null;
        }
        $account = self::getAccount($finding[Tables::ACCOUNT_FK]);
        $accounts = $account === null ? [] : [$account['id'] => self::decorateAccount($account)];
        $types = self::canManage() ? self::proposalTypes() : [];

        return [
            'finding'    => self::decorateFinding($finding, $accounts),
            'account'    => $account === null ? null : $accounts[$account['id']],
            'levels'     => self::severityLabels(),
            'tracking'   => self::trackingLabels(),
            'samples'    => array_values(array_filter(explode("\n", (string) $finding['resource_sample']))),
            'types'      => $types,
            'risks'      => isset($types[self::PROPOSE_TREATMENT]) ? CrisisExerciseReview::riskChoices() : [],
            'can_manage' => self::canManage(),
            'action'     => self::getSearchURL(),
            'back'       => self::getSearchURL() . ($account === null ? '' : '?account=' . (int) $account['id']),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function showPage(array $filters = []): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/cloud_security.html.twig', self::pageData($filters));
    }

    public static function showFinding(int $findingId): bool
    {
        $data = self::findingData($findingId);
        if ($data === null) {
            return false;
        }
        TemplateRenderer::getInstance()->display('@grcmanager/cloud_security_finding.html.twig', $data);

        return true;
    }

    // ------------------------------------------------------------------ Preuve et Sécurité 360°.

    /**
     * Preuve des mesures A.5.23 et A.8.9 : comptes analysés, constats ouverts par gravité, comptes
     * liés à leur fournisseur, dernier import ; null pour une autre mesure ou sans compte visible.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::EVIDENCE_CONTROLS, true) || !self::canView()) {
            return null;
        }
        $accounts = self::accounts();
        if ($accounts === []) {
            return null;
        }
        $imports = self::imports();
        $linked = count(array_filter($accounts, static fn (array $row): bool => $row['suppliers_id'] > 0));

        return [
            'counts'    => self::openCounts(),
            'levels'    => self::severityLabels(),
            'accounts'  => count($accounts),
            'linked'    => $linked,
            'last_scan' => $imports === [] ? '' : (string) Html::convDateTime((string) $imports[0]['scan_date']),
            'url'       => self::getSearchURL(),
        ];
    }

    /**
     * Onglet Sécurité 360° d'un ordinateur : constats cloud ouverts dont la ressource porte exactement
     * le nom de l'ordinateur ; null sans droit ou si aucun constat ne l'a jamais visé.
     *
     * @return array{status: string, summary: string, url: string}|null
     */
    public static function computerSource(Computer $computer): ?array
    {
        $name = trim((string) ($computer->fields['name'] ?? ''));
        if (!self::canView() || $name === '') {
            return null;
        }
        $rows = self::findings(['resource_name' => $name], null, Reports::MAX_FINDINGS);
        if ($rows === []) {
            return null;
        }
        $open = array_values(array_filter($rows, static fn (array $row): bool => (int) $row['is_resolved'] === 0));
        $url = self::getSearchURL();
        if ($open === []) {
            return [
                'status'  => Security360Rules::STATUS_OK,
                'summary' => __('No open finding in the last cloud reports for this resource.', 'grcmanager'),
                'url'     => $url,
            ];
        }
        $counts = Reports::countBySeverity($open);
        $serious = $counts[Reports::SEVERITY_CRITICAL] + $counts[Reports::SEVERITY_HIGH];

        return [
            'status'  => $serious > 0 ? Security360Rules::STATUS_CRITICAL : Security360Rules::STATUS_WARNING,
            'summary' => sprintf(
                __('%1$d open cloud findings, %2$d of them critical or high.', 'grcmanager'),
                $counts['total'],
                $serious
            ),
            'url'     => self::getFindingURL($open[0]['id']),
        ];
    }
}
