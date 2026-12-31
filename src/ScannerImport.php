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

use CommonDBTM;
use CommonGLPI;
use Computer;
use Glpi\Application\View\TemplateRenderer;
use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\ScannerImportTables as Tables;
use GlpiPlugin\Grcmanager\Services\Audit\AuditEntity;
use GlpiPlugin\Grcmanager\Services\Concurrency\SourceLock;
use GlpiPlugin\Grcmanager\Services\Cve\ParkVulnerabilitySync;
use GlpiPlugin\Grcmanager\Services\Cve\RemediationRules;
use GlpiPlugin\Grcmanager\Services\Scanner\FindingDecisionRules;
use GlpiPlugin\Grcmanager\Services\Scanner\NmapReport;
use GlpiPlugin\Grcmanager\Services\Scanner\NmapScripts;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as Reports;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerTracking as Tracking;
use Html;
use Item_Ticket;
use Session;
use Ticket;

/**
 * Issue #543 : import des rapports de scanners de vulnérabilités réseau (mesure A.8.8), page de
 * Parc > Sécurité du parc, groupe Vulnérabilités. Formats : Greenbone / OpenVAS (XML, #543) ;
 * Tenable Nessus (.nessus), Qualys VM (XML) et Rapid7 InsightVM (CSV) (#841). Sources officielles
 * en tête de chaque lecteur de Services\Scanner.
 *
 * - Chaque constat est rattaché à un ordinateur GLPI visible : rattachement déjà choisi pour cet
 *   hôte, sinon nom d'hôte exact ou nom court, sinon adresse IP portée par un seul ordinateur. Les
 *   hôtes non rapprochés sont listés et se rattachent à la main.
 * - Un constat est unique par outil, hôte, port et test dans l'entité : rejouer un rapport ne crée
 *   aucun doublon, et un constat absent d'une analyse plus récente du même hôte passe « corrigé ».
 * - Historique par import (nombre de constats par gravité, apparus, persistants, corrigés), KRI,
 *   preuve de la mesure A.8.8, source de l'onglet Sécurité 360° de l'ordinateur. Ticket proposé,
 *   créé seulement sur un clic.
 * - Issue #841 : délai de correction de chaque constat comparé à la politique de délais du plugin
 *   (Configuration > Parc) ; constats dont les CVE sont déjà connues du parc pour le même ordinateur
 *   (veille des logiciels, EDR) ou vues par un autre scanner signalés, et non recomptés dans la
 *   Sécurité 360°.
 *
 * - Issue #1439 : tests d'intrusion et analyses applicatives (ZAP, Nuclei, Nmap, Burp, CSV générique,
 *   saisie manuelle) dans la même page, avec adresse, confiance et contre-test daté de chaque constat
 *   (voir PentestFindings) ; ticket proposé aussi pour un constat applicatif sans ordinateur.
 *
 * Contenu des rapports non fiable : il n'est affiché que par Twig (échappement automatique) et le
 * fichier lui-même n'est pas conservé. Droits : droit du plugin et lecture native des ordinateurs,
 * imports des entités de la session ; modification du plugin pour importer, rattacher et supprimer.
 */
class ScannerImport extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    /** Imports listés au plus dans l'historique. */
    public const MAX_HISTORY = 100;

    /** Constats ouverts : ni corrigés, ni faux positifs (issue #2012). */
    public const OPEN = ['is_resolved' => 0, 'is_false_positive' => 0];

    /** Constats lus au plus pour la page. */
    public const MAX_ROWS = 500;

    /** Fichiers d'exemple fictifs, par format (resources/). */
    private const EXAMPLES = [
        'openvas'   => [
            'file' => 'openvas-example.xml', 'mime' => 'application/xml', 'name' => 'report-openvas-exemple.test.xml',
        ],
        'nessus'    => [
            'file' => 'nessus-example.nessus', 'mime' => 'application/xml',
            'name' => 'report-nessus-example.test.nessus',
        ],
        'qualys'    => [
            'file' => 'qualys-example.xml', 'mime' => 'application/xml', 'name' => 'report-qualys-example.test.xml',
        ],
        'insightvm' => [
            'file' => 'insightvm-example.csv', 'mime' => 'text/csv', 'name' => 'report-insightvm-example.test.csv',
        ],
        // Issue #1439 : tests d'intrusion et analyses applicatives.
        'zap'       => [
            'file' => 'zap-example.json', 'mime' => 'application/json', 'name' => 'report-zap-example.test.json',
        ],
        'nuclei'    => [
            'file' => 'nuclei-example.jsonl', 'mime' => 'application/jsonl', 'name' => 'nuclei-example.test.jsonl',
        ],
        'nmap'      => [
            'file' => 'nmap-example.xml', 'mime' => 'application/xml', 'name' => 'nmap-example.test.xml',
        ],
        'burp'      => [
            'file' => 'burp-example.xml', 'mime' => 'application/xml', 'name' => 'burp-issues-example.test.xml',
        ],
        'csv'       => [
            'file' => 'pentest-example.csv', 'mime' => 'text/csv', 'name' => 'pentest-findings-example.test.csv',
        ],
    ];

    /** Mesures dont la page est une preuve. */
    public const EVIDENCE_CONTROLS = ['A.8.8'];

    public static function getTypeName($nb = 0)
    {
        return __('Vulnerability scanner reports', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-radar-2';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/scannerimport.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ) && (bool) Computer::canView();
    }

    /**
     * Import, rattachement, suppression d'un import et ticket proposé.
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

    public static function maxUploadBytes(): int
    {
        return min(Reports::MAX_BYTES, ConfigurationCompliance::maxUploadBytes());
    }

    /**
     * @return array<string, array{label: string, color: string}>
     */
    public static function severityLabels(): array
    {
        return [
            Reports::SEVERITY_CRITICAL => ['label' => __('Critical', 'grcmanager'), 'color' => 'danger'],
            Reports::SEVERITY_HIGH     => ['label' => __('High', 'grcmanager'), 'color' => 'warning'],
            Reports::SEVERITY_MEDIUM   => ['label' => __('Medium', 'grcmanager'), 'color' => 'info'],
            Reports::SEVERITY_LOW      => ['label' => __('Low', 'grcmanager'), 'color' => 'secondary'],
        ];
    }

    public static function errorMessage(string $error): string
    {
        return match ($error) {
            Reports::ERROR_TOO_LARGE      => __('The file is too large.', 'grcmanager'),
            Reports::ERROR_DOCTYPE        => __(
                'The file declares a DTD or entities: it is refused for security reasons.',
                'grcmanager'
            ),
            Reports::ERROR_UNKNOWN_FORMAT => __(
                'Format not recognised: import a Greenbone (OpenVAS) XML report, a Nessus .nessus file, '
                    . 'a Qualys XML scan report, a Rapid7 InsightVM CSV export, a ZAP JSON or XML report, '
                    . 'a Nuclei JSONL file, an Nmap XML output, a Burp Suite XML issues export or the generic '
                    . 'CSV file of the plugin.',
                'grcmanager'
            ),
            'rights'                      => __('You do not have the right to import.', 'grcmanager'),
            default                       => __('The file could not be read as a scanner report.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Import.

    /**
     * Importe un rapport déjà reçu par le serveur, dans l'entité active.
     *
     * @return array{error: string, scanner: string, findings: int, hosts: int, unmatched: int,
     *     resolved: int, new: int, persistent: int, replayed: bool, truncated: bool, skipped: int, id: int}
     */
    public static function importFile(string $path, string $fileName): array
    {
        $stats = [
            'error' => '', 'scanner' => '', 'findings' => 0, 'hosts' => 0, 'unmatched' => 0, 'resolved' => 0,
            'new' => 0, 'persistent' => 0, 'replayed' => false, 'truncated' => false, 'skipped' => 0, 'id' => 0,
        ];
        if (!self::canManage()) {
            return ['error' => 'rights'] + $stats;
        }
        $parsed = Reports::parseFile($path);
        if ($parsed['error'] !== Reports::ERROR_NONE) {
            return ['error' => $parsed['error']] + $stats;
        }
        if ($parsed['findings'] === [] && $parsed['hosts'] === []) {
            return ['error' => Reports::ERROR_INVALID] + $stats;
        }
        $sha = (string) hash_file('sha256', $path);
        $uuid = (string) ($parsed['report']['uuid'] ?? '');

        return self::importParsed($parsed, [
            'entity'    => (int) Session::getActiveEntity(),
            'file_name' => mb_substr(basename($fileName), 0, 255),
            'sha256'    => $sha,
            'uuid'      => $uuid !== '' ? $uuid : $sha,
        ]) + $stats;
    }

    /**
     * Enregistre un rapport déjà lu (fichier importé, ou lecture d'un connecteur comme Tenable
     * Security Center, #1480), sans contrôle de droits : l'appelant les vérifie.
     *
     * $meta : entity (entité des constats), file_name, sha256, uuid (identifiant du rapport, unique
     * par entité et outil), scan_date (date de l'analyse, sinon celle du rapport), scope (entités où
     * chercher l'ordinateur d'un hôte, sans le droit de la session : tâche automatique ; null : les
     * ordinateurs que la personne voit), resolve : « hosts » (défaut : constat absent d'une analyse
     * plus récente du même hôte corrigé), « all » (lecture complète d'un connecteur : tout constat
     * ouvert de cet outil absent de la lecture passe « corrigé », même sur un hôte qui n'y figure
     * plus) ou « none » (lecture incomplète : rien n'est corrigé), event (test d'intrusion du calendrier
     * de conformité auquel le rapport est rattaché, issue #2017).
     *
     * Issue #2017 : un contre-test plus récent que l'analyse, un faux positif et un risque accepté ne sont
     * jamais changés par la lecture d'un rapport.
     *
     * @param array<string, mixed> $parsed
     * @param array{entity: int, file_name: string, sha256: string, uuid: string, scan_date?: string,
     *     scope?: list<int>|null, resolve?: string, event?: int} $meta
     * @return array{error: string, scanner: string, findings: int, hosts: int, unmatched: int,
     *     resolved: int, new: int, persistent: int, truncated: bool, skipped: int, id: int, replayed: bool}
     */
    public static function importParsed(array $parsed, array $meta): array
    {
        global $DB;

        $scanner = (string) $parsed['scanner'];
        $entity = (int) $meta['entity'];
        $scope = $meta['scope'] ?? null;
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $uuid = (string) $meta['uuid'];
        $scanDate = (string) (($meta['scan_date'] ?? '') ?: ($parsed['report']['scan_start'] ?: ''));
        $scanDate = $scanDate !== '' ? $scanDate : (string) (($parsed['report']['scan_end'] ?? '') ?: $now);

        $existing = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => Tables::IMPORTS,
            'WHERE'  => ['entities_id' => $entity, 'scanner' => $scanner, 'report_uuid' => $uuid],
        ])->current();
        $importId = (int) ($existing['id'] ?? 0);
        $replayed = $importId > 0;
        $row = [
            'task_name'   => (string) ($parsed['report']['task'] ?? ''),
            'scan_start'  => $scanDate,
            'scan_end'    => ($parsed['report']['scan_end'] ?? '') !== '' ? $parsed['report']['scan_end'] : null,
            'file_name'   => mb_substr((string) $meta['file_name'], 0, 255),
            'file_sha256' => (string) $meta['sha256'],
            'users_id'    => (int) ($meta['users_id'] ?? Session::getLoginUserID()),
            'date_import' => $now,
        ];
        if ((int) ($meta['event'] ?? 0) > 0) {
            $row[Tables::EVENT_FK] = (int) $meta['event'];
        }
        if ($importId > 0) {
            $DB->update(Tables::IMPORTS, $row, ['id' => $importId]);
        } else {
            $DB->insert(Tables::IMPORTS, $row + [
                'entities_id' => $entity, 'scanner' => $scanner, 'report_uuid' => $uuid,
            ]);
            $importId = (int) $DB->insertId();
        }

        // Ordinateur de chaque hôte analysé, cherché une seule fois.
        $computers = [];
        foreach ($parsed['hosts'] as $host => $hostname) {
            $computers[(string) $host] = self::matchHost((string) $host, (string) $hostname, $entity, $scope);
        }
        $seenKeys = [];
        $stored = [Tracking::STORE_NEW => 0, Tracking::STORE_PERSISTENT => 0, Tracking::STORE_OLDER => 0];
        foreach ($parsed['findings'] as $finding) {
            $key = Reports::findingKey($scanner, $finding['host'], $finding['port'], $finding['test_id']);
            $seenKeys[$finding['host']][] = $key;
            $computerId = $computers[$finding['host']] ?? 0;
            $stored[self::storeFinding($finding, $key, $scanner, $entity, $importId, $scanDate, $computerId)]++;
        }

        // Constat absent d'une analyse plus récente du même hôte : corrigé. Issue #1439 : pour un test
        // d'intrusion, seulement si le réglage n'exige pas un contre-test daté.
        $resolved = 0;
        $resolve = (string) ($meta['resolve'] ?? 'hosts');
        $autoResolve = $resolve !== 'none' && !$parsed['truncated']
            && (!Reports::isApplication($scanner) || !PentestFindings::retestRequired());
        foreach ($autoResolve ? array_keys($parsed['hosts']) : [] as $host) {
            $where = [
                'entities_id' => $entity,
                'scanner'     => $scanner,
                'host'        => (string) $host,
                'is_resolved' => 0,
                'last_seen'   => ['<', $scanDate],
            ];
            if (($seenKeys[$host] ?? []) !== []) {
                $where[] = ['NOT' => ['finding_key' => $seenKeys[$host]]];
            }
            if ($scanner === NmapReport::SCANNER) {
                // Issue #2017 : Nmap ne dit pas si le script a été relancé, voir NmapScripts.
                $where[] = ['NOT' => ['test_id' => ['LIKE', NmapScripts::TEST_PREFIX . '%']]];
            }
            $resolved += self::resolveWhere($where, $scanDate);
        }
        foreach ($autoResolve ? ($parsed['cleared'] ?? []) : [] as $cleared) {
            $host = (string) $cleared['host'];
            $testId = (string) $cleared['test_id'];
            $where = [
                'entities_id' => $entity,
                'scanner'     => $scanner,
                'host'        => $host,
                'port'        => (string) $cleared['port'],
                'test_id'     => str_ends_with($testId, ':') ? ['LIKE', $testId . '%'] : $testId,
                'is_resolved' => 0,
                'last_seen'   => ['<', $scanDate],
            ];
            if (($seenKeys[$host] ?? []) !== []) {
                $where[] = ['NOT' => ['finding_key' => $seenKeys[$host]]];
            }
            $resolved += self::resolveWhere($where, $scanDate);
        }
        // Issue #1480 : lecture complète d'un connecteur, un hôte sans plus aucun constat compris.
        if ($resolve === 'all') {
            $resolved += self::resolveWhere([
                'entities_id' => $entity,
                'scanner'     => $scanner,
                'is_resolved' => 0,
                'last_seen'   => ['<', $scanDate],
            ], $scanDate);
        }

        $counts = Reports::countBySeverity($parsed['findings']);
        $unmatched = count(array_filter($computers, static fn (int $id): bool => $id === 0));
        $DB->update(Tables::IMPORTS, [
            'host_count'      => count($parsed['hosts']),
            'unmatched_count' => $unmatched,
            'finding_count'   => $counts['total'],
            'critical_count'  => $counts[Reports::SEVERITY_CRITICAL],
            'high_count'      => $counts[Reports::SEVERITY_HIGH],
            'medium_count'    => $counts[Reports::SEVERITY_MEDIUM],
            'low_count'       => $counts[Reports::SEVERITY_LOW],
            'resolved_count'  => $resolved,
            'new_count'       => $stored[Tracking::STORE_NEW],
            'persistent_count' => $stored[Tracking::STORE_PERSISTENT],
        ], ['id' => $importId]);
        AuditLog::record('import', self::class, $importId, 0, 'success', [
            'scanner'  => $scanner,
            'file'     => $row['file_name'],
            'findings' => $counts['total'],
            'replayed' => $replayed,
        ]);

        return [
            'error'     => '',
            'scanner'   => $scanner,
            'findings'  => $counts['total'],
            'hosts'     => count($parsed['hosts']),
            'unmatched' => $unmatched,
            'resolved'  => $resolved,
            'new'       => $stored[Tracking::STORE_NEW],
            'persistent' => $stored[Tracking::STORE_PERSISTENT],
            'truncated' => (bool) $parsed['truncated'],
            'skipped'   => (int) $parsed['skipped'],
            'id'        => $importId,
            'replayed'  => $replayed,
        ];
    }

    /**
     * Passe « corrigé » les constats ouverts qui répondent au critère, sauf si un contre-test du même jour
     * ou plus récent que l'analyse les a trouvés encore présents ; rend leur nombre.
     *
     * @param array<int|string, mixed> $where
     */
    private static function resolveWhere(array $where, string $scanDate): int
    {
        global $DB;

        $where[] = ['OR' => [
            ['retest_date' => null],
            ['retest_date' => ['<', substr($scanDate, 0, 10)]],
            ['retest_result' => ['<>', PentestFindings::RESULT_PRESENT]],
        ]];
        $ids = array_column(iterator_to_array($DB->request([
            'SELECT' => ['id'], 'FROM' => Tables::FINDINGS, 'WHERE' => $where,
        ]), false), 'id');
        if ($ids !== []) {
            $DB->update(Tables::FINDINGS, ['is_resolved' => 1, 'date_resolved' => $scanDate], ['id' => $ids]);
        }

        return count($ids);
    }

    /**
     * Écrit un constat ; rend Tracking::STORE_NEW (apparu, ou réapparu après correction),
     * STORE_PERSISTENT (déjà ouvert) ou STORE_OLDER (rapport plus ancien que le dernier vu).
     *
     * @param array<string, mixed> $finding
     */
    private static function storeFinding(
        array $finding,
        string $key,
        string $scanner,
        int $entity,
        int $importId,
        string $scanDate,
        int $computerId
    ): string {
        global $DB;

        $fields = [
            'hostname'      => (string) $finding['hostname'],
            'port'          => (string) $finding['port'],
            'test_id'       => (string) $finding['test_id'],
            'name'          => (string) $finding['name'],
            'family'        => (string) $finding['family'],
            'severity'      => (float) $finding['severity'],
            'score_source'  => (string) ($finding['score_source'] ?? ''),
            'qod'           => $finding['qod'],
            'cves'          => implode(',', $finding['cves']),
            'solution_type' => (string) $finding['solution_type'],
            'solution'      => (string) $finding['solution'],
            // Issue #1439 : adresse et confiance (outils applicatifs).
            'location'      => mb_substr((string) ($finding['location'] ?? ''), 0, 255),
            'confidence'    => (string) ($finding['confidence'] ?? ''),
        ];
        // Issue #1480 : première détection donnée par l'outil (Tenable Security Center), jamais
        // postérieure à l'analyse ; sinon la date de l'analyse.
        $firstSeen = (string) ($finding['first_seen'] ?? '');
        $firstSeen = $firstSeen !== '' && $firstSeen < $scanDate ? $firstSeen : $scanDate;
        $current = $DB->request([
            'FROM'  => Tables::FINDINGS,
            'WHERE' => ['entities_id' => $entity, 'finding_key' => $key],
        ])->current();
        if ($current === null) {
            $DB->insert(Tables::FINDINGS, $fields + [
                'entities_id'  => $entity,
                'scanner'      => $scanner,
                'finding_key'  => $key,
                'host'         => (string) $finding['host'],
                'computers_id' => $computerId,
                'first_seen'   => $firstSeen,
                'last_seen'    => $scanDate,
                Tables::FK     => $importId,
            ]);

            return Tracking::STORE_NEW;
        }
        $status = Tracking::STORE_OLDER;
        $update = [];
        if ((int) $current['computers_id'] === 0 && $computerId > 0) {
            $update['computers_id'] = $computerId;
        }
        if ((string) $current['first_seen'] === '' || $firstSeen < (string) $current['first_seen']) {
            $update['first_seen'] = $firstSeen;
        }
        // Rapport plus ancien rejoué : le constat garde l'état de l'analyse la plus récente.
        if ($scanDate >= (string) $current['last_seen']) {
            $status = match (true) {
                // Même analyse rejouée : le constat garde l'état qu'elle lui a donné.
                $scanDate === (string) $current['last_seen'] => (string) $current['first_seen'] === $scanDate
                    ? Tracking::STORE_NEW : Tracking::STORE_PERSISTENT,
                (int) $current['is_resolved'] === 1          => Tracking::STORE_NEW,
                default                                      => Tracking::STORE_PERSISTENT,
            };
            $update = $fields + $update + ['last_seen' => $scanDate, Tables::FK => $importId];
            // Issue #2017 : contre-test « corrigé » du même jour ou plus récent que l'analyse : il décide.
            if (
                (int) $current['is_resolved'] === 1
                && (string) $current['retest_result'] === PentestFindings::RESULT_FIXED
                && (string) $current['retest_date'] >= substr($scanDate, 0, 10)
            ) {
                $status = Tracking::STORE_OLDER;
            } else {
                $update += ['is_resolved' => 0, 'date_resolved' => null];
            }
        }
        if ($update !== []) {
            $DB->update(Tables::FINDINGS, $update, ['id' => (int) $current['id']]);
        }

        return $status;
    }

    /**
     * Ordinateur d'un hôte analysé, parmi ceux que la personne voit : rattachement déjà fait pour cet
     * hôte dans l'entité, sinon nom exact ou nom court (jamais par ressemblance, aucun si plusieurs
     * ordinateurs portent le nom), sinon adresse IP portée par un seul ordinateur. 0 sinon.
     *
     * Issue #1480 : $scope (lecture d'un connecteur, tâche automatique sans session) : ordinateur
     * retenu seulement s'il est dans l'une de ces entités, au lieu des droits de la session.
     *
     * @param list<int>|null $scope
     */
    public static function matchHost(string $host, string $hostname, int $entity, ?array $scope = null): int
    {
        global $DB;

        $previous = $DB->request([
            'SELECT' => ['computers_id'],
            'FROM'   => Tables::FINDINGS,
            'WHERE'  => ['entities_id' => $entity, 'host' => $host, 'computers_id' => ['>', 0]],
            'ORDER'  => 'last_seen DESC',
            'LIMIT'  => 1,
        ])->current();
        $candidates = [(int) ($previous['computers_id'] ?? 0)];
        foreach (array_unique(array_filter([$hostname, filter_var($host, FILTER_VALIDATE_IP) ? '' : $host])) as $name) {
            $candidates[] = SentinelOneAlert::matchComputer((string) $name, '');
        }
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $candidates[] = self::computerByIp($host);
        }
        foreach ($candidates as $id) {
            if ($id <= 0) {
                continue;
            }
            $computer = new Computer();
            $visible = $computer->getFromDB($id) && ($scope === null
                ? $computer->can($computer->getID(), READ)
                : (int) $computer->fields['is_deleted'] === 0
                    && in_array((int) $computer->fields['entities_id'], $scope, true));
            if ($visible) {
                return $id;
            }

            // Ordinateur d'une autre entité : jamais rattaché ni dévoilé.
            return 0;
        }

        return 0;
    }

    /**
     * Ordinateur qui porte cette adresse IP dans l'inventaire GLPI, s'il est seul à la porter.
     */
    private static function computerByIp(string $ip): int
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT'   => ['mainitems_id'],
                'DISTINCT' => true,
                'FROM'     => 'glpi_ipaddresses',
                'WHERE'    => ['name' => $ip, 'mainitemtype' => Computer::class, 'is_deleted' => 0],
                'LIMIT'    => 2,
            ]) as $row
        ) {
            $ids[] = (int) $row['mainitems_id'];
        }

        return count($ids) === 1 ? $ids[0] : 0;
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
     * Imports visibles, les plus récents d'abord.
     *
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
                'ORDER' => ['scan_start DESC', 'id DESC'],
                'LIMIT' => self::MAX_HISTORY,
            ]) as $row
        ) {
            $row['id'] = (int) $row['id'];
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Constats visibles (entités de la session ou périmètre donné), les plus graves d'abord.
     *
     * @param array<int|string, mixed> $where
     * @param list<int>|null           $entityIds
     * @return list<array<string, mixed>>
     */
    public static function findings(array $where = [], ?array $entityIds = null, int $limit = self::MAX_ROWS): array
    {
        global $DB;

        if ($entityIds === null && !self::canView()) {
            return [];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::FINDINGS,
                'WHERE' => $where + self::restrict(Tables::FINDINGS, $entityIds),
                'ORDER' => ['is_resolved ASC', 'severity DESC', 'host ASC', 'id ASC'],
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $row['id'] = (int) $row['id'];
            $row['computers_id'] = (int) $row['computers_id'];
            $row['severity'] = (float) $row['severity'];
            $row['level'] = Reports::severityLevel($row['severity']) ?? Reports::SEVERITY_LOW;
            $row['cve_list'] = array_values(array_filter(explode(',', (string) $row['cves'])));
            $rows[] = $row;
        }

        return $rows;
    }

    public static function getFinding(int $id): ?array
    {
        return $id > 0 ? (self::findings(['id' => $id], null, 1)[0] ?? null) : null;
    }

    /**
     * Constats ouverts par gravité (synthèse de la page, preuve, KRI).
     *
     * @param list<int>|null $entityIds
     * @return array<string, int>
     */
    public static function openCounts(?array $entityIds = null): array
    {
        global $DB;

        $counts = array_fill_keys(Reports::SEVERITIES, 0) + ['total' => 0, 'hosts' => 0, 'unmatched' => 0];
        if ($entityIds === null && !self::canView()) {
            return $counts;
        }
        $hosts = [];
        $unmatched = [];
        foreach (
            $DB->request([
                'SELECT' => ['severity', 'host', 'computers_id'],
                'FROM'   => Tables::FINDINGS,
                // Issue #2012 : sans les faux positifs ; un risque accepté reste compté.
                'WHERE'  => self::OPEN + self::restrict(Tables::FINDINGS, $entityIds),
            ]) as $row
        ) {
            $level = Reports::severityLevel((float) $row['severity']);
            if ($level === null) {
                continue;
            }
            $counts[$level]++;
            $counts['total']++;
            $hosts[(string) $row['host']] = true;
            if ((int) $row['computers_id'] === 0) {
                $unmatched[(string) $row['host']] = true;
            }
        }
        $counts['hosts'] = count($hosts);
        $counts['unmatched'] = count($unmatched);

        return $counts;
    }

    /**
     * KRI : constats critiques ou élevés encore ouverts sur le périmètre, null sans import.
     *
     * @param list<int> $entityIds
     */
    public static function openHighFindings(array $entityIds): ?float
    {
        if ($entityIds === [] || countElementsInTable(Tables::IMPORTS, ['entities_id' => $entityIds]) === 0) {
            return null;
        }
        $counts = self::openCounts($entityIds);

        return (float) ($counts[Reports::SEVERITY_CRITICAL] + $counts[Reports::SEVERITY_HIGH]);
    }

    /**
     * Hôtes dont les constats ouverts ne sont rattachés à aucun ordinateur.
     *
     * @return list<array{host: string, hostname: string, count: int, severity: float}>
     */
    public static function unmatchedHosts(): array
    {
        $hosts = [];
        foreach (self::findings(['computers_id' => 0] + self::OPEN, null, Reports::MAX_FINDINGS) as $row) {
            $host = (string) $row['host'];
            $hosts[$host] ??= [
                'host' => $host, 'hostname' => (string) $row['hostname'], 'count' => 0, 'severity' => 0.0,
            ];
            $hosts[$host]['count']++;
            $hosts[$host]['severity'] = max($hosts[$host]['severity'], $row['severity']);
        }
        usort(
            $hosts,
            static fn (array $a, array $b): int => [$b['severity'], $a['host']] <=> [$a['severity'], $b['host']]
        );

        return array_slice($hosts, 0, self::MAX_ROWS);
    }

    /**
     * Constats ouverts d'un ordinateur (onglet Sécurité 360°).
     *
     * @return list<array<string, mixed>>
     */
    public static function getForItem(CommonDBTM $item): array
    {
        if (!$item instanceof Computer || $item->isNewItem()) {
            return [];
        }

        return self::findings(['computers_id' => (int) $item->getID()] + self::OPEN);
    }

    /**
     * Issue #841 : constats ouverts d'un ordinateur à compter dans la Sécurité 360°, sans ceux dont
     * les CVE sont déjà connues du parc (comptées par la source « vulnérabilités ») ni les doublons
     * d'un autre scanner.
     *
     * @return array{findings: list<array<string, mixed>>, known: int, duplicates: int}
     */
    public static function uniqueForItem(CommonDBTM $item): array
    {
        $rows = self::getForItem($item);
        if ($rows === []) {
            return ['findings' => [], 'known' => 0, 'duplicates' => 0];
        }

        return Tracking::uniqueOpen($rows, self::knownCves([(int) $item->getID()]));
    }

    /**
     * Issue #841 : CVE déjà connues du parc, par ordinateur : veille des logiciels installés
     * (vulnérabilités du parc, #160) et vulnérabilités ouvertes remontées par l'EDR (#1206).
     *
     * @param list<int> $computerIds
     * @return array<int, array<string, true>>
     */
    public static function knownCves(array $computerIds): array
    {
        $known = [];
        $computerIds = array_values(array_unique(array_filter($computerIds, static fn (int $id): bool => $id > 0)));
        if ($computerIds === []) {
            return $known;
        }
        foreach (array_keys(EndpointVulnerability::openKeys($computerIds)) as $key) {
            [$computerId, $cve] = explode("\0", (string) $key, 2) + [1 => ''];
            if ($cve !== '') {
                $known[(int) $computerId][$cve] = true;
            }
        }
        foreach ($computerIds as $computerId) {
            $computer = new Computer();
            if (!$computer->getFromDB($computerId)) {
                continue;
            }
            foreach (ParkVulnerability::getForItem($computer) as $row) {
                $known[$computerId][strtoupper((string) $row['cve_id'])] = true;
            }
        }

        return $known;
    }

    /**
     * CVE du catalogue CISA KEV parmi celles données, d'après les signaux déjà collectés par la veille.
     *
     * @param list<string> $cves
     * @return array<string, true>
     */
    private static function kevCves(array $cves): array
    {
        global $DB;

        $kev = [];
        if ($cves === [] || !$DB->tableExists(ParkVulnerabilitySync::SIGNALS_TABLE)) {
            return $kev;
        }
        foreach (
            $DB->request([
                'SELECT' => ['cve_id'],
                'FROM'   => ParkVulnerabilitySync::SIGNALS_TABLE,
                'WHERE'  => ['cve_id' => $cves, 'is_kev' => 1],
            ]) as $row
        ) {
            $kev[(string) $row['cve_id']] = true;
        }

        return $kev;
    }

    /**
     * Issue #841 : suivi (apparu, persistant, corrigé), délai de correction de la politique du plugin
     * et doublons de chaque constat affiché.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function annotate(array $rows, ?string $today = null): array
    {
        if ($rows === []) {
            return $rows;
        }
        $today ??= date('Y-m-d');
        $settings = ParkRemediation::getSettings();
        $kev = $settings['enabled']
            ? self::kevCves(array_values(array_unique(array_merge(...array_column($rows, 'cve_list')))))
            : [];
        $open = array_values(array_filter($rows, static fn (array $row): bool => (int) $row['is_resolved'] === 0));
        $flags = Tracking::duplicates($open, self::knownCves(array_column($open, 'computers_id')));
        // Issue #2012 : décision prise ; un risque accepté suit la date de fin de sa dérogation.
        $rows = FindingDecision::withStates($rows, $today);
        foreach ($rows as &$row) {
            $row['tracking'] = Tracking::status($row, $today);
            $row['remediation'] = null;
            if ($settings['enabled']) {
                $isKev = array_intersect_key($kev, array_flip($row['cve_list'])) !== [];
                $state = RemediationRules::state(
                    Tracking::remediationRecord($row, $isKev),
                    $row['waiver_end'],
                    $today,
                    $settings
                );
                $row['remediation'] = $state + ['badge' => ParkRemediation::badge($state)];
            }
            $flag = $flags[$row['id']] ?? null;
            $row['park_cves'] = $flag['park'] ?? [];
            $row['other_scanners'] = array_map(
                static fn (string $scanner): string => self::scannerLabel($scanner),
                $flag['scanners'] ?? []
            );
        }
        unset($row);

        return $rows;
    }

    // ------------------------------------------------------------------ Actions.

    /**
     * Rattache à la main les constats d'un hôte non rapproché à un ordinateur visible.
     */
    public static function linkHost(string $host, int $computerId): bool
    {
        global $DB;

        $computer = new Computer();
        if (
            !self::canManage() || $host === '' || !$computer->getFromDB($computerId)
            || !$computer->can($computerId, READ)
        ) {
            return false;
        }
        $ids = array_column(self::findings(['host' => $host, 'computers_id' => 0], null, Reports::MAX_FINDINGS), 'id');
        if ($ids === []) {
            return false;
        }
        $DB->update(Tables::FINDINGS, ['computers_id' => $computerId], ['id' => $ids]);
        AuditLog::record('update', Computer::class, $computerId, 0, 'success', [
            'scanner_findings' => count($ids),
            'host'             => $host,
        ]);

        return true;
    }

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
        $DB->delete(Tables::RETESTS, [
            Tables::FINDING_FK => new QuerySubQuery([
                'SELECT' => 'id', 'FROM' => Tables::FINDINGS, 'WHERE' => [Tables::FK => $importId],
            ]),
        ]);
        $DB->delete(Tables::FINDINGS, [Tables::FK => $importId]);
        $DB->delete(Tables::IMPORTS, ['id' => $importId]);
        AuditLog::record('purge', self::class, $importId, entitiesId: $entityId);

        return true;
    }

    /**
     * Ticket de remédiation d'un constat ouvert et rattaché, créé seulement à la demande : un seul par
     * constat. Renvoie l'identifiant du ticket, 0 sans droits ou sans ordinateur.
     */
    public static function createTicket(int $findingId): int
    {
        return SourceLock::run(
            Tables::FINDINGS,
            $findingId,
            static fn (): int => self::createTicketLocked($findingId)
        ) ?? 0;
    }

    /** Corps de createTicket(), exécuté sous le verrou de l'élément source. */
    private static function createTicketLocked(int $findingId): int
    {
        global $DB;

        $finding = self::getFinding($findingId);
        // Issue #1439 : un constat applicatif (site web, application) peut ne viser aucun ordinateur.
        $application = $finding !== null && Reports::isApplication((string) $finding['scanner']);
        if (
            $finding === null || !self::canManage() || !(bool) Session::haveRight(Ticket::$rightname, CREATE)
            || ($finding['computers_id'] === 0 && !$application) || (int) $finding['is_resolved'] === 1
            || (int) $finding['is_false_positive'] === 1
        ) {
            return 0;
        }
        $existing = new Ticket();
        if ((int) $finding['tickets_id'] > 0 && $existing->getFromDB((int) $finding['tickets_id'])) {
            return (int) $finding['tickets_id'];
        }
        $computer = new Computer();
        if (
            $finding['computers_id'] > 0
            && (!$computer->getFromDB($finding['computers_id']) || !$computer->can($computer->getID(), READ))
        ) {
            return 0;
        }
        $target = $finding['computers_id'] > 0 ? (string) $computer->fields['name'] : (string) $finding['host'];
        $ticketId = (int) (new Ticket())->add([
            'name'        => mb_substr(sprintf(
                $application
                    ? __('Security test finding: %1$s on %2$s', 'grcmanager')
                    : __('Vulnerability found by the scanner: %1$s on %2$s', 'grcmanager'),
                (string) $finding['name'],
                $target
            ), 0, 255),
            'content'     => TemplateRenderer::getInstance()->render('@grcmanager/scanner_import_ticket.html.twig', [
                'finding'   => $finding,
                'scanner'   => self::scannerLabel((string) $finding['scanner']),
                'levels'    => self::severityLabels(),
                'last_seen' => (string) Html::convDateTime((string) $finding['last_seen']),
            ]),
            'type'        => Ticket::INCIDENT_TYPE,
            'entities_id' => $finding['computers_id'] > 0
                ? (int) $computer->fields['entities_id']
                : (int) $finding['entities_id'],
        ]);
        if ($ticketId <= 0) {
            return 0;
        }
        if ($finding['computers_id'] === 0) {
            $DB->update(Tables::FINDINGS, ['tickets_id' => $ticketId], ['id' => $findingId]);

            return $ticketId;
        }
        (new Item_Ticket())->add([
            'itemtype'      => Computer::class,
            'items_id'      => $finding['computers_id'],
            'tickets_id'    => $ticketId,
            '_disablenotif' => true,
        ]);
        $DB->update(Tables::FINDINGS, ['tickets_id' => $ticketId], ['id' => $findingId]);

        return $ticketId;
    }

    // ------------------------------------------------------------------ Page.

    /**
     * @param array<string, mixed> $filters severity, status (open, resolved, all, ou état d'une décision,
     *     FindingDecisionRules::COUNTED), computers_id, finding (un seul constat)
     * @return array<string, mixed>
     */
    public static function pageData(array $filters = []): array
    {
        $where = [];
        $decisions = FindingDecision::idsByState();
        $statuses = array_merge(['open', 'resolved', 'all'], FindingDecisionRules::COUNTED);
        $status = in_array($filters['status'] ?? '', $statuses, true) ? $filters['status'] : 'open';
        if (isset($decisions[$status])) {
            $where['id'] = $decisions[$status] === [] ? [0] : $decisions[$status];
        } elseif ($status === 'resolved') {
            $where['is_resolved'] = 1;
        } elseif ($status === 'open') {
            $where += self::OPEN;
        }
        $findingId = (int) ($filters['finding'] ?? 0);
        if ($findingId > 0) {
            // Lien retour d'une dérogation ou d'une non-conformité.
            $where = ['id' => $findingId];
        }
        $severity = in_array($filters['severity'] ?? '', Reports::SEVERITIES, true) ? $filters['severity'] : '';
        // Issue #1439 : scanners d'infrastructure, ou tests d'intrusion et analyses applicatives.
        $source = in_array($filters['source'] ?? '', ['network', 'pentest'], true) ? $filters['source'] : '';
        if ($source !== '') {
            if ($source === 'pentest') {
                $where['scanner'] = Reports::APPLICATION_SCANNERS;
            } else {
                $where['NOT'] = ['scanner' => Reports::APPLICATION_SCANNERS];
            }
        }
        $computerId = (int) ($filters['computers_id'] ?? 0);
        $computerName = '';
        if ($computerId > 0) {
            $computer = new Computer();
            if ($computer->getFromDB($computerId) && $computer->can($computer->getID(), READ)) {
                $where['computers_id'] = $computerId;
                $computerName = (string) $computer->fields['name'];
            } else {
                $computerId = 0;
            }
        }
        $rows = self::findings($where);
        if ($severity !== '') {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['level'] === $severity));
        }
        $names = [];
        foreach ($rows as &$row) {
            $id = $row['computers_id'];
            if ($id > 0 && !isset($names[$id])) {
                $computer = new Computer();
                $names[$id] = $computer->can($id, READ) ? (string) $computer->fields['name'] : '';
            }
            $readable = $id > 0 && $names[$id] !== '';
            $row['computer_name'] = $readable ? $names[$id] : '';
            $row['computer_url'] = $readable ? Computer::getFormURLWithID($id) : '';
            $row['ticket_url'] = (int) $row['tickets_id'] > 0 ? Ticket::getFormURLWithID((int) $row['tickets_id']) : '';
            $row['last_seen_label'] = (string) Html::convDateTime((string) $row['last_seen']);
            $row['scanner_label'] = self::scannerLabel((string) $row['scanner']);
            $row['is_application'] = Reports::isApplication((string) $row['scanner']);
            $row['retest_label'] = (string) ($row['retest_date'] ?? '') !== ''
                ? (string) Html::convDate((string) $row['retest_date'])
                : '';
        }
        unset($row);
        $rows = FindingDecision::present(self::annotate($rows));
        $imports = self::imports();
        foreach ($imports as $index => &$import) {
            // Issue #841 : évolution comparée à l'import précédent du même outil.
            $older = null;
            foreach (array_slice($imports, $index + 1) as $candidate) {
                if ($candidate['scanner'] === $import['scanner']) {
                    $older = $candidate;
                    break;
                }
            }
            $import['trend'] = $older === null ? null : (int) $import['finding_count'] - (int) $older['finding_count'];
            $import['scan_label'] = (string) Html::convDateTime((string) $import['scan_start']);
            $import['scanner_label'] = self::scannerLabel((string) $import['scanner']);
            // Issue #2017 : test d'intrusion de rattachement, nommé seulement à qui peut le lire.
            $import['event'] = ScanFolder::eventLink((int) $import[Tables::EVENT_FK]);
        }
        unset($import);

        return [
            'summary'       => self::openCounts(),
            'levels'        => self::severityLabels(),
            'rows'          => $rows,
            'imports'       => $imports,
            'unmatched'     => self::unmatchedHosts(),
            'filters'       => [
                'status' => $status, 'severity' => $severity, 'computers_id' => $computerId, 'source' => $source,
                'finding' => $findingId,
            ],
            // Issue #2012 : risques acceptés et faux positifs, toujours comptés.
            'decision_counters' => FindingDecision::counters($decisions),
            'decision_labels'   => array_intersect_key(
                FindingDecision::labels(),
                array_flip(FindingDecisionRules::COUNTED)
            ),
            // Issue #1439 : saisie manuelle, contre-test, libellés de confiance.
            'pentest'       => PentestFindings::pageData(),
            // Issue #1480 : connecteur Tenable Security Center.
            'tenablesc'     => TenableSc::scannerCard(),
            // Issue #2017 : dossiers surveillés et journal de leurs lectures.
            'scan_folders'  => ScanFolder::scannerCard(),
            'computer_name' => $computerName,
            'can_manage'    => self::canManage(),
            'can_ticket'    => self::canManage() && (bool) Session::haveRight(Ticket::$rightname, CREATE),
            'action'        => self::getSearchURL(),
            'max_mb'        => max(1, (int) floor(self::maxUploadBytes() / 1048576)),
            'max_rows'      => self::MAX_ROWS,
            'formats'       => self::formats(),
            'accept'        => '.' . implode(',.', self::extensions()),
            'policy'        => ParkRemediation::isEnabled(),
            'policy_url'    => ConfigTabs::anchorUrl('grc-remediation-settings'),
            'can_policy'    => (bool) Session::haveRight('config', UPDATE),
        ];
    }

    /**
     * Nom affiché d'un outil ; saisie manuelle traduite (issue #1439).
     */
    public static function scannerLabel(string $scanner): string
    {
        return $scanner === Reports::MANUAL ? __('Manual entry', 'grcmanager') : Reports::label($scanner);
    }

    /**
     * Formats lus, avec leur fichier d'exemple fictif (issue #841).
     *
     * @return list<array{scanner: string, label: string, extensions: list<string>, example_url: string}>
     */
    public static function formats(): array
    {
        $formats = [];
        foreach (Reports::parsers() as $parser) {
            $formats[] = [
                'scanner'     => $parser::scanner(),
                'label'       => $parser::label(),
                'application' => Reports::isApplication($parser::scanner()),
                'extensions'  => array_map(static fn (string $ext): string => '.' . $ext, $parser::extensions()),
                'example_url' => isset(self::EXAMPLES[$parser::scanner()])
                    ? self::getSearchURL() . '?example=' . $parser::scanner()
                    : '',
            ];
        }

        return $formats;
    }

    /**
     * Extensions de fichier acceptées à l'envoi, tous formats confondus.
     *
     * @return list<string>
     */
    public static function extensions(): array
    {
        $extensions = [];
        foreach (Reports::parsers() as $parser) {
            foreach ($parser::extensions() as $extension) {
                $extensions[$extension] = true;
            }
        }

        return array_keys($extensions);
    }

    /**
     * Fichier d'exemple d'un format (chemin dans resources/, type MIME, nom proposé), null si inconnu.
     *
     * @return array{file: string, mime: string, name: string}|null
     */
    public static function example(string $scanner): ?array
    {
        return self::EXAMPLES[$scanner] ?? null;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public static function showPage(array $filters = []): void
    {
        TemplateRenderer::getInstance()->display('@grcmanager/scanner_import.html.twig', self::pageData($filters));
    }

    // ------------------------------------------------------------------ Preuve.

    /**
     * Preuve de la mesure A.8.8 : constats ouverts par gravité et date de la dernière analyse, null
     * pour une autre mesure ou sans import visible.
     *
     * @return array<string, mixed>|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::EVIDENCE_CONTROLS, true) || !self::canView()) {
            return null;
        }
        $imports = self::imports();
        // Issue #1439 : constats de tests d'intrusion ouverts, dont ceux saisis à la main (sans import).
        $pentest = count(self::findings(
            ['scanner' => Reports::APPLICATION_SCANNERS] + self::OPEN,
            null,
            Reports::MAX_FINDINGS
        ));
        if ($imports === [] && $pentest === 0) {
            return null;
        }

        return [
            'counts'    => self::openCounts(),
            'levels'    => self::severityLabels(),
            'last_scan' => $imports === [] ? '' : (string) Html::convDateTime((string) $imports[0]['scan_start']),
            'imports'   => count($imports),
            'pentest'   => $pentest,
            'url'       => self::getSearchURL(),
        ];
    }
}
