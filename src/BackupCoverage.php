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
use CommonDBTM;
use Computer;
use Config;
use CronTask;
use Entity;
use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Config\BackupWatchSettings;
use GlpiPlugin\Grcmanager\Install\BackupCoverageTables;
use GlpiPlugin\Grcmanager\Services\Backup\BackupCoverageRules as Rules;
use GlpiPlugin\Grcmanager\Services\Backup\BackupRunRules;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamClient;
use GlpiPlugin\Grcmanager\Services\Backup\VeeamConfig;
use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryExerciseRules;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryStrategyRules;
use GlpiPlugin\Grcmanager\Services\Logging\LogCoverageRules;
use GlpiPlugin\Grcmanager\Services\Reconciliation\HostReconciliation;
use Html;
use NetworkEquipment;
use Session;

/**
 * Issue #838 : couverture des sauvegardes, pour les mesures A.8.13 (sauvegarde des informations)
 * et A.5.30 (préparation des TIC à la continuité).
 *
 * - Machines sauvegardées lues en lecture seule dans Veeam Backup & Replication (API REST, sur
 *   clic : points de restauration récents et état des travaux), ou importées par CSV depuis
 *   Acronis, Commvault, Synology Active Backup, Proxmox Backup Server ou un autre outil.
 * - Rapprochement avec les ordinateurs et matériels réseau de GLPI (nom, nom court, adresse IP),
 *   comme la couverture de la journalisation (#853) : dernière sauvegarde réussie, dernière
 *   tentative en échec, ancienneté comparée au RPO de l'actif ou de ses processus métier.
 * - Dernier test de restauration de chaque actif, repris des exercices de reprise (#733).
 *
 * - Issue #1452 : import planifié des exports déposés dans un dossier surveillé (entité et outil
 *   fixés par l'administrateur, provenance conservée : origine et nom du fichier), colonne
 *   facultative computers_id prioritaire sur le nom et l'adresse IP.
 * - Issue #1637 : historique des exécutions (une ligne par exécution importée, dédoublonnée,
 *   conservée selon le réglage), affiché par actif et lisible par assetBackupRuns() ; il ne change ni
 *   l'état des actifs ni l'indicateur de risque, calculés sur la dernière photographie.
 * - Issue #1618 : copies hors ligne (bande, colonne facultative kind) suivies à part : dernière
 *   copie réussie par actif, comparée à une ancienneté en jours. Elles ne changent jamais l'état,
 *   la date de la sauvegarde principale, le KRI, l'alerte ni l'historique des exécutions.
 *
 * Droits : droit du plugin et lecture native des ordinateurs, dans les entités de la session ;
 * modification du plugin pour l'import, le connecteur et les réglages. Aucune sauvegarde n'est
 * lancée et rien n'est modifié dans l'outil de sauvegarde ni dans GLPI.
 */
class BackupCoverage extends CommonGLPI
{
    public const RIGHTNAME = SectionRights::ASSET;

    public const SETTINGS_KEY = 'backup_coverage_settings';

    /** Issue #1452 : action automatique d'import du dossier surveillé. */
    public const CRON_NAME = 'backupcoverageimport';

    /** Issue #958 : action automatique de lecture de Veeam (désactivée par défaut). */
    public const CRON_VEEAM = 'backupveeamread';

    /** Actifs, hôtes et travaux listés au plus sur la page (écarts d'abord). */
    public const MAX_ROWS = 300;

    /** Mesures dont la fiche affiche la preuve. */
    public const CONTROLS = ['A.8.13', 'A.5.30'];

    /** @var array<string, mixed>|null calcul de la requête (session) */
    private static ?array $memo = null;

    public static function getTypeName($nb = 0)
    {
        return __('Backup coverage', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-database-export';
    }

    public static function getSearchURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/backupcoverage.php';
    }

    public static function canView(): bool
    {
        return (bool) Session::haveRight(self::RIGHTNAME, READ) && (bool) Computer::canView();
    }

    /**
     * Import, connecteur et réglages.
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

        // Sous-page de la rubrique « Sécurité technique » (Menu::sections()).
        return [
            'title' => self::getTypeName(),
            'page'  => self::getSearchURL(false),
            'icon'  => self::getIcon(),
        ];
    }

    public static function reset(): void
    {
        self::$memo = null;
    }

    // ------------------------------------------------------------------ Libellés.

    /**
     * @return array<string, string>
     */
    public static function sourceLabels(): array
    {
        return [
            'veeam'     => 'Veeam Backup & Replication',
            'acronis'   => 'Acronis Cyber Protect',
            'commvault' => 'Commvault',
            'synology'  => 'Synology Active Backup',
            'proxmox'   => 'Proxmox Backup Server',
            'other'     => __('Other backup tool', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string, help: string}>
     */
    public static function statusInfos(): array
    {
        return [
            Rules::STATUS_NONE    => [
                'label' => __('No backup', 'grcmanager'),
                'color' => 'danger',
                'icon'  => 'ti ti-database-off',
                'help'  => __(
                    'No backup tool knows a successful backup of this asset (name or IP address).',
                    'grcmanager'
                ),
            ],
            Rules::STATUS_TOO_OLD => [
                'label' => __('Backup too old', 'grcmanager'),
                'color' => 'danger',
                'icon'  => 'ti ti-clock-x',
                'help'  => __('The last successful backup is older than the maximum age allowed (RPO).', 'grcmanager'),
            ],
            Rules::STATUS_FAILED  => [
                'label' => __('Last backup failed', 'grcmanager'),
                'color' => 'warning',
                'icon'  => 'ti ti-alert-triangle',
                'help'  => __(
                    'The last attempt failed; the previous successful backup is still within the maximum age.',
                    'grcmanager'
                ),
            ],
            Rules::STATUS_OK      => [
                'label' => __('Recent backup', 'grcmanager'),
                'color' => 'success',
                'icon'  => 'ti ti-database',
                'help'  => __('The last successful backup is within the maximum age allowed.', 'grcmanager'),
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function resultInfos(): array
    {
        return [
            Rules::RESULT_SUCCESS => [
                'label' => __('Success', 'grcmanager'), 'color' => 'success', 'icon' => 'ti ti-check',
            ],
            Rules::RESULT_WARNING => [
                'label' => __('Warning', 'grcmanager'), 'color' => 'warning', 'icon' => 'ti ti-alert-triangle',
            ],
            Rules::RESULT_FAILED  => ['label' => __('Failed', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti ti-x'],
            Rules::RESULT_UNKNOWN => [
                'label' => __('Unknown', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti ti-help-circle',
            ],
        ];
    }

    /**
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function restoreInfos(): array
    {
        return [
            Rules::RESTORE_RECENT => [
                'label' => __('Restore tested', 'grcmanager'), 'color' => 'success',
                'icon'  => 'ti ti-rotate-clockwise-2',
            ],
            Rules::RESTORE_FAILED => [
                'label' => __('Restore test failed', 'grcmanager'), 'color' => 'danger', 'icon' => 'ti ti-rotate-2',
            ],
            Rules::RESTORE_OLD    => [
                'label' => __('Restore test too old', 'grcmanager'), 'color' => 'warning', 'icon' => 'ti ti-history',
            ],
            Rules::RESTORE_NEVER  => [
                'label' => __('Restore never tested', 'grcmanager'), 'color' => 'secondary',
                'icon'  => 'ti ti-help-circle',
            ],
        ];
    }

    /**
     * Issue #1618 : dernière copie hors ligne d'un actif.
     *
     * @return array<string, array{label: string, color: string, icon: string}>
     */
    public static function offlineInfos(): array
    {
        return [
            Rules::OFFLINE_RECENT => [
                'label' => __('Recent offline copy', 'grcmanager'), 'color' => 'success', 'icon' => 'ti ti-lock',
            ],
            Rules::OFFLINE_OLD    => [
                'label' => __('Offline copy too old', 'grcmanager'), 'color' => 'warning', 'icon' => 'ti ti-history',
            ],
            Rules::OFFLINE_NONE   => [
                'label' => __('No offline copy', 'grcmanager'), 'color' => 'secondary', 'icon' => 'ti ti-lock-open',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function limitLabels(): array
    {
        return [
            Rules::LIMIT_ASSET   => __('RPO of the asset', 'grcmanager'),
            Rules::LIMIT_PROCESS => __('RPO of a business process', 'grcmanager'),
            Rules::LIMIT_DEFAULT => __('Default maximum age', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function scopeLabels(): array
    {
        return [
            Rules::SCOPE_CRITICAL_SERVERS => __('Critical assets and servers', 'grcmanager'),
            Rules::SCOPE_CRITICAL         => __('Critical assets only', 'grcmanager'),
            Rules::SCOPE_ALL              => __('All computers and network devices', 'grcmanager'),
        ];
    }

    public static function importErrorMessage(string $code): string
    {
        return match ($code) {
            'missing_host' => __(
                'The file has no column for the machine name or IP address (for example host, hostname, vm, '
                    . 'device, client or backup-id).',
                'grcmanager'
            ),
            'missing_date' => __(
                'The file has no column for the date of the backup (for example last_success, last backup, '
                    . 'backup-time, end time or date).',
                'grcmanager'
            ),
            'rights'       => __('You do not have the right to import.', 'grcmanager'),
            default        => __('The file could not be read.', 'grcmanager'),
        };
    }

    /**
     * Message d'une erreur de lecture de Veeam (jamais le mot de passe ni le jeton). Issue #1718 :
     * avec le diagnostic du client (VeeamClient::diagnostic()), le message donne la révision refusée
     * et celles que le serveur accepte, puis le code HTTP et un extrait de la réponse du serveur.
     *
     * @param array{status?: int, configured?: string, sent?: string, supported?: list<string>,
     *     deprecated?: list<string>, answer?: string, proxy?: bool} $diagnostic
     */
    public static function veeamErrorMessage(string $code, array $diagnostic = []): string
    {
        $message = self::veeamErrorText($code, $diagnostic);
        $status = (int) ($diagnostic['status'] ?? 0);
        if ($status === 0) {
            return $message;
        }
        $accepted = array_merge($diagnostic['supported'] ?? [], $diagnostic['deprecated'] ?? []);

        return $message . ' ' . sprintf(
            __(
                'Diagnosis: HTTP %1$d, REST API revision sent %2$s, revisions accepted by the server %3$s, answer '
                    . 'of the server: %4$s',
                'grcmanager'
            ),
            $status,
            (string) ($diagnostic['sent'] ?? ''),
            $accepted === [] ? '-' : implode(', ', $accepted),
            ($diagnostic['answer'] ?? '') === '' ? '-' : (string) $diagnostic['answer']
        );
    }

    /**
     * @param array{status?: int, configured?: string, sent?: string, supported?: list<string>,
     *     deprecated?: list<string>, answer?: string, proxy?: bool} $diagnostic
     */
    private static function veeamErrorText(string $code, array $diagnostic): string
    {
        return match ($code) {
            // Issue #1735 : la réponse vient du proxy de GLPI, la révision de l'API n'est pas en cause.
            VeeamClient::ERROR_PROXY        => __(
                'The GLPI proxy could not reach the Veeam server: tick "Do not use the GLPI proxy" in the Veeam '
                    . 'connector settings if the server has an internal address, or check the proxy.',
                'grcmanager'
            ),
            VeeamClient::ERROR_API_VERSION  => sprintf(
                __(
                    'Veeam refused the REST API revision %1$s. Revisions accepted by this server: %2$s. Choose one '
                        . 'of them in the Veeam connector settings.',
                    'grcmanager'
                ),
                (string) ($diagnostic['sent'] ?? ''),
                implode(', ', array_merge($diagnostic['supported'] ?? [], $diagnostic['deprecated'] ?? []))
            ),
            VeeamClient::ERROR_CONFIG       => __(
                'Veeam is not configured: enter the address of the server, the account and its password.',
                'grcmanager'
            ),
            VeeamClient::ERROR_UNAUTHORIZED => __(
                'Veeam refused the account: check the user name (DOMAIN\\user) and the password.',
                'grcmanager'
            ),
            VeeamClient::ERROR_FORBIDDEN    => __(
                'Access refused by Veeam: give the account at least the Veeam Backup Viewer role.',
                'grcmanager'
            ),
            VeeamClient::ERROR_RATE_LIMITED => __('Veeam asks to slow down: try again in a few minutes.', 'grcmanager'),
            VeeamClient::ERROR_PRIVATE      => __(
                'The Veeam server has an internal address: an administrator must allow internal addresses in the '
                    . 'configuration page of the plugin.',
                'grcmanager'
            ) . ' ' . Http::glpi12ContextHint(),
            VeeamClient::ERROR_UNREACHABLE  => __(
                'The Veeam server could not be reached: check the address, the port (9419 by default), the network '
                    . 'access and that its certificate is trusted by the GLPI server.',
                'grcmanager'
            ),
            VeeamClient::ERROR_TOO_LARGE    => __(
                'Veeam returned too many restore points to be read at once: nothing was replaced. Import a CSV '
                    . 'export instead.',
                'grcmanager'
            ),
            VeeamClient::ERROR_STATUS       => __(
                'Veeam returned an error: check the REST API revision chosen for your version.',
                'grcmanager'
            ),
            default                         => __('Veeam returned an unexpected answer.', 'grcmanager'),
        };
    }

    // ------------------------------------------------------------------ Réglages.

    /**
     * @return array{scope: string, max_age_hours: int, restore_months: int, history_days: int,
     *     offline_days: int}
     */
    public static function getSettings(): array
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::SETTINGS_KEY]);

        return Rules::normalizeSettings(json_decode((string) ($values[self::SETTINGS_KEY] ?? ''), true));
    }

    /**
     * Les réglages absents de $settings gardent leur valeur enregistrée.
     *
     * @param array<mixed> $settings
     * @return array{scope: string, max_age_hours: int, restore_months: int, history_days: int,
     *     offline_days: int} réglages enregistrés
     */
    public static function setSettings(array $settings): array
    {
        $before = self::getSettings();
        $settings = Rules::normalizeSettings($settings + $before);
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::SETTINGS_KEY => json_encode($settings)]);
        self::reset();
        if ($settings['history_days'] < $before['history_days']) {
            // Conservation raccourcie : la purge suit sans attendre le prochain import.
            self::purgeRuns();
        }

        return $settings;
    }

    // ------------------------------------------------------------------ Lecture.

    /**
     * RPO de chaque actif (classification) et des processus métier qui l'utilisent, avec les
     * tests de restauration de ces processus ou de l'actif (exercices de reprise, #733).
     *
     * @param array<string, array<string, mixed>> $assets
     * @param list<int>|null $entities
     * @return array{asset_rpo: array<string, int>, process_rpo: array<string, list<int>>,
     *     tests: array<string, array{id: int, date: string, failed: bool, process_id: int, process: string}>,
     *     process_categories: array<string, list<int>>, process_ids: array<string, list<int>>}
     */
    private static function objectives(array $assets, ?array $entities): array
    {
        global $DB;

        $byType = [];
        foreach ($assets as $asset) {
            $byType[(string) $asset['itemtype']][] = (int) $asset['id'];
        }
        $assetRpo = [];
        $links = [];
        foreach ($byType as $itemtype => $ids) {
            foreach (
                $DB->request([
                    'SELECT' => ['items_id', 'rpo_hours'],
                    'FROM'   => AssetClassification::getTable(),
                    'WHERE'  => ['itemtype' => $itemtype, 'items_id' => $ids],
                ]) as $row
            ) {
                $assetRpo[$itemtype . ':' . (int) $row['items_id']] = max(0, (int) $row['rpo_hours']);
            }
            foreach (
                $DB->request([
                    'SELECT' => ['plugin_grcmanager_businessprocesses_id', 'items_id'],
                    'FROM'   => BusinessProcessItem::getTable(),
                    'WHERE'  => ['itemtype' => $itemtype, 'items_id' => $ids],
                ]) as $row
            ) {
                $processId = (int) $row['plugin_grcmanager_businessprocesses_id'];
                $links[$processId][] = $itemtype . ':' . (int) $row['items_id'];
            }
        }

        // Processus visibles (entités de la session, ou périmètre) : RPO et RTO.
        $processes = [];
        if ($links !== []) {
            $where = ['id' => array_keys($links)] + ($entities === null
                ? getEntitiesRestrictCriteria(BusinessProcess::getTable(), '', '', true)
                : ['entities_id' => $entities]);
            foreach (
                $DB->request([
                    'SELECT' => ['id', 'name', 'rpo_hours', 'rto_hours', BusinessProcessCategory::PROCESS_FIELD],
                    'FROM'   => BusinessProcess::getTable(),
                    'WHERE'  => $where,
                ]) as $row
            ) {
                $processes[(int) $row['id']] = [
                    'name'     => (string) $row['name'],
                    'rpo'      => max(0, (int) $row['rpo_hours']),
                    'rto'      => max(0, (int) $row['rto_hours']),
                    'category' => (int) $row[BusinessProcessCategory::PROCESS_FIELD],
                ];
            }
        }
        $processRpo = [];
        $processCategories = [];
        $processIds = [];
        foreach ($processes as $id => $process) {
            foreach ($links[$id] as $key) {
                $processRpo[$key][] = $process['rpo'];
                // Issue #1645 : processus visibles qui utilisent l'actif (rapport de preuve par processus).
                $processIds[$key][] = $id;
                // Issue #1644 : catégories des processus qui utilisent l'actif (regroupement de la page).
                $processCategories[$key][] = $process['category'];
            }
        }

        // Tests de restauration : ceux qui désignent l'actif, sinon ceux de ses processus.
        $tests = [];
        if ($processes !== []) {
            foreach (
                $DB->request([
                    'SELECT' => [
                        'id', 'plugin_grcmanager_businessprocesses_id', 'test_date', 'measured_minutes',
                        'measured_rpo_minutes', 'itemtype', 'items_id',
                    ],
                    'FROM'   => BusinessProcessRecovery::getTable(),
                    'WHERE'  => [
                        'plugin_grcmanager_businessprocesses_id' => array_keys($processes),
                        'NOT'                                    => ['test_date' => null],
                    ],
                    'ORDER'  => ['test_date ASC', 'id ASC'],
                ]) as $row
            ) {
                $processId = (int) $row['plugin_grcmanager_businessprocesses_id'];
                $process = $processes[$processId];
                $rpo = RecoveryExerciseRules::sanitizeRpoMinutes($row['measured_rpo_minutes']);
                $test = [
                    // Issue #1645 : identifiant du test (preuve jointe, rapport de preuve).
                    'id'         => (int) $row['id'],
                    'date'       => (string) $row['test_date'],
                    'failed'     => RecoveryStrategyRules::exceedsRto($process['rto'], (int) $row['measured_minutes'])
                        || RecoveryExerciseRules::exceedsRpo($process['rpo'], $rpo),
                    'process_id' => $processId,
                    'process'    => $process['name'],
                    'direct'     => false,
                ];
                $itemKey = (string) $row['itemtype'] . ':' . (int) $row['items_id'];
                if ((int) $row['items_id'] > 0 && isset($assets[$itemKey])) {
                    $tests[$itemKey] = ['direct' => true] + $test;
                    continue;
                }
                foreach ($links[$processId] as $key) {
                    // Un test qui désigne l'actif prime sur un test général de son processus.
                    if (!($tests[$key]['direct'] ?? false)) {
                        $tests[$key] = $test;
                    }
                }
            }
        }
        foreach ($tests as &$test) {
            unset($test['direct']);
        }
        unset($test);

        return [
            'asset_rpo'          => $assetRpo,
            'process_rpo'        => $processRpo,
            'tests'              => $tests,
            'process_categories' => $processCategories,
            'process_ids'        => $processIds,
        ];
    }

    /**
     * Calcul complet : actifs concernés avec leur état, hôtes sauvegardés non rapprochés, outils.
     *
     * @param list<int>|null $entities périmètre (KRI) ; null = session
     * @return array{assets: list<array<string, mixed>>, unmatched: list<array<string, mixed>>,
     *     sources: array<string, array<string, mixed>>, offline_rows: int}
     */
    private static function compute(?array $entities): array
    {
        global $DB;

        $settings = self::getSettings();
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        // Issue #945 : inventaire et rapprochement communs (HostReconciliation).
        $inventory = HostReconciliation::inventory($entities);
        $assets = $inventory['assets'];
        $labels = self::sourceLabels();

        $where = $entities === null
            ? getEntitiesRestrictCriteria(BackupCoverageTables::HOSTS)
            : ['entities_id' => $entities];
        $known = [];
        $sources = [];
        $unmatched = [];
        // Issue #1618 : dernière copie hors ligne réussie par actif, à part des sauvegardes principales.
        $offline = [];
        $offlineRows = 0;
        foreach ($DB->request(['FROM' => BackupCoverageTables::HOSTS, 'WHERE' => $where]) as $row) {
            $source = Rules::normalizeSource($row['source']);
            $host = [
                'host'         => (string) $row['host'],
                'ip'           => (string) $row['ip'],
                'computers_id' => (int) ($row['computers_id'] ?? 0),
                'job'          => (string) $row['job'],
                'last_success' => $row['last_success'] !== null ? (string) $row['last_success'] : null,
                'last_attempt' => $row['last_attempt'] !== null ? (string) $row['last_attempt'] : null,
                'last_result'  => self::result($row['last_result']),
                'kind'         => ($row['kind'] ?? '') === Rules::KIND_OFFLINE
                    ? Rules::KIND_OFFLINE
                    : Rules::KIND_BACKUP,
            ];
            $isOffline = $host['kind'] === Rules::KIND_OFFLINE;
            $sources[$source] ??= [
                'source' => $source, 'label' => $labels[$source], 'hosts' => 0, 'matched' => 0, 'offline' => 0,
                'last_success' => null, 'date_import' => '', 'origin' => '', 'file_name' => '',
            ];
            $sources[$source]['hosts']++;
            if ($isOffline) {
                $sources[$source]['offline']++;
                $offlineRows++;
            } else {
                // Issue #1618 : la date d'une copie ne rajeunit pas la sauvegarde la plus récente de l'outil.
                $sources[$source]['last_success'] = Rules::latest(
                    $sources[$source]['last_success'],
                    $host['last_success']
                );
            }
            if ((string) $row['date_import'] >= $sources[$source]['date_import']) {
                // Provenance de l'import le plus récent (#1452 : origine et nom du fichier).
                $sources[$source]['date_import'] = (string) $row['date_import'];
                $sources[$source]['origin'] = (string) $row['origin'];
                $sources[$source]['file_name'] = (string) ($row['file_name'] ?? '');
            }
            // Issue #1452 : l'identifiant GLPI de l'ordinateur passe avant le nom et l'adresse IP.
            $byId = Computer::class . ':' . $host['computers_id'];
            $key = $host['computers_id'] > 0 && isset($assets[$byId])
                ? $byId
                : LogCoverageRules::match($host['host'], $host['ip'], $inventory['names'], $inventory['ips']);
            if ($key === null || !isset($assets[$key])) {
                $unmatched[] = $host + ['source' => $source];
                continue;
            }
            $sources[$source]['matched']++;
            if ($isOffline) {
                // Issue #1618 : jamais fusionnée avec la sauvegarde principale (état et date inchangés).
                $offline[$key] = Rules::latest($offline[$key] ?? null, $host['last_success']);
                continue;
            }
            $merged = Rules::merge($known[$key]['backup'] ?? null, $host);
            $known[$key] = [
                'backup'  => $merged,
                'sources' => ($known[$key]['sources'] ?? []) + [$source => $labels[$source]],
            ];
        }

        $objectives = self::objectives($assets, $entities);
        // Issue #1618 : indicateur actif si une ancienneté est réglée et qu'une copie hors ligne a été importée.
        $offlineOn = $settings['offline_days'] > 0 && $offlineRows > 0;
        $rows = [];
        foreach ($assets as $key => $asset) {
            if (!Rules::isConcerned($settings['scope'], $asset['critical'], $asset['is_server'])) {
                continue;
            }
            $backup = $known[$key]['backup'] ?? null;
            $limit = Rules::allowedAge(
                $objectives['asset_rpo'][$key] ?? 0,
                $objectives['process_rpo'][$key] ?? [],
                $settings['max_age_hours']
            );
            $lastSuccess = $backup['last_success'] ?? null;
            $result = $backup['last_result'] ?? Rules::RESULT_UNKNOWN;
            $test = $objectives['tests'][$key] ?? null;
            $rows[] = $asset + [
                'status'         => Rules::status($lastSuccess, $result, $now, $limit['hours']),
                'last_success'   => $lastSuccess,
                'last_attempt'   => $backup['last_attempt'] ?? null,
                'last_result'    => $result,
                'job'            => $backup['job'] ?? '',
                'age_hours'      => Rules::ageHours($lastSuccess, $now),
                'allowed_hours'  => $limit['hours'],
                'limit_origin'   => $limit['origin'],
                'sources'        => array_values($known[$key]['sources'] ?? []),
                'restore'        => Rules::restoreStatus(
                    $test['date'] ?? null,
                    (bool) ($test['failed'] ?? false),
                    $now,
                    $settings['restore_months']
                ),
                'restore_date'   => $test['date'] ?? '',
                'restore_failed' => (bool) ($test['failed'] ?? false),
                'restore_process_id' => $test['process_id'] ?? 0,
                'restore_process'    => $test['process'] ?? '',
                'restore_test_id'    => $test['id'] ?? 0,
                'process_categories' => $objectives['process_categories'][$key] ?? [],
                'process_ids'        => $objectives['process_ids'][$key] ?? [],
                // Issue #1618 : clé « last_offline_copy » réservée par BackupProfileRules (#1646).
                'last_offline_copy'  => $offline[$key] ?? null,
                'offline'            => $offlineOn
                    ? Rules::offlineStatus($offline[$key] ?? null, $now, $settings['offline_days'])
                    : '',
            ];
        }

        return ['assets' => $rows, 'unmatched' => $unmatched, 'sources' => $sources, 'offline_rows' => $offlineRows];
    }

    private static function result(mixed $value): string
    {
        $value = is_string($value) ? $value : '';

        return in_array(
            $value,
            [Rules::RESULT_SUCCESS, Rules::RESULT_WARNING, Rules::RESULT_FAILED, Rules::RESULT_UNKNOWN],
            true
        ) ? $value : Rules::RESULT_UNKNOWN;
    }

    /**
     * @return array{assets: list<array<string, mixed>>, unmatched: list<array<string, mixed>>,
     *     sources: array<string, array<string, mixed>>, offline_rows: int}
     */
    private static function data(): array
    {
        if (!self::canView()) {
            return ['assets' => [], 'unmatched' => [], 'sources' => [], 'offline_rows' => 0];
        }
        /** @var array{assets: list<array<string, mixed>>, unmatched: list<array<string, mixed>>,
         *     sources: array<string, array<string, mixed>>, offline_rows: int} $memo */
        $memo = self::$memo ??= self::compute(null);

        return $memo;
    }

    /**
     * Issue #1646 : actifs concernés avec leur état (entités de la session), vide sans les droits.
     *
     * @return list<array<string, mixed>>
     */
    public static function concernedRows(): array
    {
        return self::data()['assets'];
    }

    /**
     * Date de la dernière lecture de Veeam dans les entités de la session (vide si aucune), montrée
     * dans le bloc du connecteur de la configuration (issue #1042).
     */
    public static function lastVeeamRead(): string
    {
        return (string) (self::data()['sources']['veeam']['date_import'] ?? '');
    }

    /**
     * Travaux de sauvegarde lus dans Veeam (entités de la session), en échec d'abord.
     *
     * @return list<array<string, mixed>>
     */
    public static function jobs(): array
    {
        global $DB;

        if (!self::canView()) {
            return [];
        }
        $rank = [Rules::RESULT_FAILED => 0, Rules::RESULT_WARNING => 1, Rules::RESULT_UNKNOWN => 2];
        $jobs = [];
        foreach (
            $DB->request([
                'FROM'  => BackupCoverageTables::JOBS,
                'WHERE' => getEntitiesRestrictCriteria(BackupCoverageTables::JOBS),
                'ORDER' => ['name'],
                'LIMIT' => self::MAX_ROWS,
            ]) as $row
        ) {
            $result = self::result($row['last_result']);
            $jobs[] = [
                'name'           => (string) $row['name'],
                'type'           => (string) $row['type'],
                'last_run_label' => $row['last_run'] !== null
                    ? (string) Html::convDateTime((string) $row['last_run'])
                    : '',
                'last_result'    => $result,
                'objects'        => (int) $row['objects'],
                'rank'           => $rank[$result] ?? 3,
            ];
        }
        usort($jobs, static fn (array $a, array $b): int => [$a['rank'], $a['name']] <=> [$b['rank'], $b['name']]);

        return $jobs;
    }

    /**
     * Issue #837 : ligne d'un actif pour la vue Sécurité 360°, null si aucun outil de sauvegarde n'a encore été
     * importé ou si l'actif n'est pas concerné (calcul du module, gardé en mémoire pour la requête).
     *
     * @return array<string, mixed>|null
     */
    public static function assetRow(CommonDBTM $item): ?array
    {
        if (!self::canView()) {
            return null;
        }
        $data = self::data();
        if ($data['sources'] === []) {
            return null;
        }
        $key = $item::class . ':' . (int) $item->getID();
        foreach ($data['assets'] as $row) {
            if (($row['key'] ?? null) === $key) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Issue #1634 : état de couverture des sauvegardes d'un actif, en lecture seule, pour un plugin
     * tiers (surface d'intégration documentée dans docs/integration/). Forme stable : toute
     * modification des clés ou des valeurs est annoncée dans le CHANGELOG.
     *
     * Null quand la session ne peut pas voir la couverture des sauvegardes ou l'actif lui-même, quand
     * aucun outil de sauvegarde n'a encore été importé, ou quand l'actif est hors du périmètre réglé.
     *
     * @return array{status: string, rpo_met: bool, last_success: ?string, last_attempt: ?string,
     *     last_result: string, allowed_hours: int, limit_origin: string, restore: string,
     *     restore_date: ?string}|null
     */
    public static function assetBackupStatus(CommonDBTM $item): ?array
    {
        if ($item->isNewItem() || !$item::canView() || !$item->can($item->getID(), READ)) {
            return null;
        }
        $row = self::assetRow($item);
        if ($row === null) {
            return null;
        }
        $status = (string) $row['status'];
        $restoreDate = (string) ($row['restore_date'] ?? '');

        return [
            'status'        => $status,
            // Dernière sauvegarde réussie dans l'âge admis (un échec récent laisse le RPO respecté).
            'rpo_met'       => in_array($status, [Rules::STATUS_OK, Rules::STATUS_FAILED], true),
            'last_success'  => $row['last_success'] !== null ? (string) $row['last_success'] : null,
            'last_attempt'  => $row['last_attempt'] !== null ? (string) $row['last_attempt'] : null,
            'last_result'   => (string) $row['last_result'],
            'allowed_hours' => (int) $row['allowed_hours'],
            'limit_origin'  => (string) $row['limit_origin'],
            'restore'       => (string) $row['restore'],
            'restore_date'  => $restoreDate !== '' ? $restoreDate : null,
        ];
    }

    /** Types d'actifs qui ont un historique de sauvegarde. */
    public const HISTORY_ITEMTYPES = [Computer::class, NetworkEquipment::class];

    /**
     * Issue #1637 : historique des exécutions de sauvegarde d'un actif, en lecture seule, pour un
     * plugin tiers (surface d'intégration documentée dans docs/INTEGRATION.md). Forme stable : toute
     * modification des clés ou des valeurs est annoncée dans le CHANGELOG.
     *
     * Exécutions de la plus récente à la plus ancienne, au plus $limit (borné à 1..MAX_SHOWN), dans
     * les entités de la session. Null quand la session ne peut pas voir la couverture des sauvegardes
     * ou l'actif lui-même ; liste vide quand aucune exécution n'est connue.
     *
     * @return list<array{date: string, started_at: ?string, duration_seconds: ?int, result: string,
     *     size_bytes: ?int, source: string, origin: string, job: string}>|null
     */
    public static function assetBackupRuns(CommonDBTM $item, int $limit = BackupRunRules::MAX_SHOWN): ?array
    {
        if (
            !self::canView() || $item->isNewItem() || !$item::canView() || !$item->can($item->getID(), READ)
            || !in_array($item::class, self::HISTORY_ITEMTYPES, true)
        ) {
            return null;
        }
        $runs = [];
        foreach (self::runRows($item, max(1, min(BackupRunRules::MAX_SHOWN, $limit))) as $row) {
            $runs[] = [
                'date'             => (string) $row['run_date'],
                'started_at'       => $row['started_at'] !== null ? (string) $row['started_at'] : null,
                'duration_seconds' => $row['duration_seconds'] !== null ? (int) $row['duration_seconds'] : null,
                'result'           => self::result($row['result']),
                'size_bytes'       => $row['size_bytes'] !== null ? (int) $row['size_bytes'] : null,
                'source'           => Rules::normalizeSource($row['source']),
                'origin'           => (string) $row['origin'],
                'job'              => (string) $row['job'],
            ];
        }

        return $runs;
    }

    /**
     * Lignes de l'historique d'un actif (droits vérifiés par l'appelant) : exécutions rattachées à
     * l'actif à l'import, ou non rattachées dont l'ordinateur, le nom ou le nom complet (nom suivi d'un
     * domaine) désigne l'actif ; entités de la session.
     *
     * @return list<array<string, mixed>>
     */
    private static function runRows(CommonDBTM $item, int $limit): array
    {
        global $DB;

        $id = (int) $item->getID();
        $loose = [];
        if ($item instanceof Computer) {
            $loose[] = ['computers_id' => $id];
        }
        $name = trim((string) ($item->fields['name'] ?? ''));
        if ($name !== '') {
            $loose[] = ['host' => $name];
            $loose[] = ['host' => ['LIKE', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $name) . '.%']];
        }
        $match = [['itemtype' => $item::class, 'items_id' => $id]];
        if ($loose !== []) {
            $match[] = ['items_id' => 0, 'OR' => $loose];
        }
        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => BackupCoverageTables::RUNS,
                'WHERE' => [getEntitiesRestrictCriteria(BackupCoverageTables::RUNS), ['OR' => $match]],
                'ORDER' => ['run_date DESC', 'id DESC'],
                'LIMIT' => $limit,
            ]) as $row
        ) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Durée lisible d'une exécution.
     */
    public static function formatDuration(?int $seconds): string
    {
        if ($seconds === null) {
            return '';
        }

        return match (true) {
            $seconds < 60    => sprintf(__('%d s', 'grcmanager'), $seconds),
            $seconds < 3600  => sprintf(__('%d min', 'grcmanager'), intdiv($seconds, 60)),
            $seconds < 86400 => sprintf(
                __('%1$d h %2$02d min', 'grcmanager'),
                intdiv($seconds, 3600),
                intdiv($seconds % 3600, 60)
            ),
            default          => sprintf(
                __('%1$d d %2$d h', 'grcmanager'),
                intdiv($seconds, 86400),
                intdiv($seconds % 86400, 3600)
            ),
        };
    }

    /**
     * Taille lisible en unités décimales (comme la plupart des outils de sauvegarde : 2,4 GB et non
     * 2,24 GiB), vide si inconnue.
     */
    public static function formatSize(?int $bytes): string
    {
        if ($bytes === null) {
            return '';
        }
        $formats = [
            __('%s B', 'grcmanager'), __('%s kB', 'grcmanager'), __('%s MB', 'grcmanager'),
            __('%s GB', 'grcmanager'), __('%s TB', 'grcmanager'),
        ];
        $value = (float) $bytes;
        $unit = 0;
        while ($value >= 1000 && $unit < count($formats) - 1) {
            $value /= 1000;
            $unit++;
        }

        return sprintf($formats[$unit], Html::formatNumber($value, false, $unit === 0 ? 0 : 1));
    }

    /**
     * Issue #1637 : page de l'historique d'un actif. Null si l'actif est introuvable ou hors des droits.
     *
     * @return array<string, mixed>|null
     */
    public static function historyData(string $itemtype, int $id): ?array
    {
        if (!in_array($itemtype, self::HISTORY_ITEMTYPES, true)) {
            return null;
        }
        $item = new $itemtype();
        if (!$item->getFromDB($id)) {
            return null;
        }
        $runs = self::assetBackupRuns($item);
        if ($runs === null) {
            return null;
        }
        $labels = self::sourceLabels();
        $counts = array_fill_keys(array_keys(self::resultInfos()), 0);
        foreach ($runs as &$run) {
            $counts[$run['result']]++;
            $run['date_label'] = (string) Html::convDateTime($run['date']);
            $run['started_label'] = $run['started_at'] !== null ? (string) Html::convDateTime($run['started_at']) : '';
            $run['duration_label'] = self::formatDuration($run['duration_seconds']);
            $run['size_label'] = self::formatSize($run['size_bytes']);
            $run['source_label'] = $labels[$run['source']];
        }
        unset($run);
        $row = self::assetRow($item);
        $settings = self::getSettings();

        return [
            'asset'         => [
                'name' => (string) $item->getName(),
                'url'  => (string) $item::getFormURLWithID($id),
                'kind' => $item instanceof NetworkEquipment ? 'network' : 'computer',
            ],
            'status'        => $row['status'] ?? null,
            'infos'         => self::statusInfos(),
            'result_infos'  => self::resultInfos(),
            'runs'          => $runs,
            'counts'        => $counts,
            'max_shown'     => BackupRunRules::MAX_SHOWN,
            'history_days'  => $settings['history_days'],
            'back_url'      => self::getSearchURL() . '#grc-backup-list',
            'settings_url'  => \GlpiPlugin\Grcmanager\Config\ConfigTabs::anchorUrl(
                \GlpiPlugin\Grcmanager\Config\Block\BackupSettingsBlock::ANCHOR
            ),
        ];
    }

    public static function historyUrl(string $itemtype, int $id): string
    {
        return self::getSearchURL() . '?' . http_build_query(['history' => $itemtype, 'id' => $id]);
    }

    /**
     * Affiche l'historique d'un actif, ou un message quand il est introuvable ou hors des droits.
     */
    public static function showHistory(string $itemtype, int $id): void
    {
        TemplateRenderer::getInstance()->display(
            '@grcmanager/backup_history.html.twig',
            self::historyData($itemtype, $id) ?? ['denied' => true, 'back_url' => self::getSearchURL()]
        );
    }

    /**
     * Synthèse : actifs concernés, actifs critiques, tests de restauration.
     *
     * Issue #1618 : copies hors ligne (indicateur actif, actifs critiques avec une copie récente,
     * actifs concernés sans copie récente), sans effet sur le reste de la synthèse.
     *
     * @return array{concerned: array<string, mixed>, critical: array<string, mixed>, failed_jobs: int,
     *     critical_untested: int, sources: int, offline: array{enabled: bool, critical_recent: int,
     *     critical_total: int, missing: int}}
     */
    public static function summary(): array
    {
        $data = self::data();
        $critical = array_values(array_filter(
            $data['assets'],
            static fn (array $row): bool => (bool) $row['critical']
        ));
        $recent = static fn (array $row): bool => $row['offline'] === Rules::OFFLINE_RECENT;

        return [
            'concerned'         => Rules::summary($data['assets']),
            'critical'          => Rules::summary($critical),
            'failed_jobs'       => count(array_filter(
                self::jobs(),
                static fn (array $job): bool => $job['last_result'] === Rules::RESULT_FAILED
            )),
            'critical_untested' => count(array_filter(
                $critical,
                static fn (array $row): bool => $row['restore'] !== Rules::RESTORE_RECENT
            )),
            'sources'           => count($data['sources']),
            'offline'           => [
                'enabled'         => self::offlineEnabled(),
                'critical_recent' => count(array_filter($critical, $recent)),
                'critical_total'  => count($critical),
                'missing'         => count($data['assets']) - count(array_filter($data['assets'], $recent)),
            ],
        ];
    }

    /**
     * Issue #1618 : indicateur des copies hors ligne affiché (ancienneté réglée et au moins une copie
     * hors ligne importée dans les entités de la session).
     */
    public static function offlineEnabled(): bool
    {
        return self::getSettings()['offline_days'] > 0 && self::data()['offline_rows'] > 0;
    }

    /**
     * Issue #958 : carte du tableau de bord « actifs critiques avec une sauvegarde récente » (%) :
     * part des actifs critiques dont la dernière sauvegarde réussie respecte leur RPO (en échec
     * compris, comme le taux de la page). 0 sans actif critique concerné. Rien sans les droits.
     *
     * @param array<string, mixed> $params
     * @return array{number: int, url: string, label: string, icon: string}
     */
    public static function criticalRecentBackupCard(array $params = []): array
    {
        $number = self::canView() ? (int) (self::summary()['critical']['rate'] ?? 0) : 0;

        return [
            'number' => $number,
            'url'    => self::canView() ? self::getSearchURL() : '',
            'label'  => (string) ($params['label'] ?? __('Critical assets with a recent backup (%)', 'grcmanager')),
            'icon'   => 'ti ti-database-export',
        ];
    }

    /**
     * KRI « actifs critiques sans sauvegarde récente » (%) sur un périmètre d'entités, sans session.
     *
     * @param list<int> $perimeter
     */
    public static function criticalWithoutRecentBackup(array $perimeter): ?float
    {
        if ($perimeter === []) {
            return null;
        }
        $critical = array_values(array_filter(
            self::compute($perimeter)['assets'],
            static fn (array $row): bool => (bool) $row['critical']
        ));
        if ($critical === []) {
            return null;
        }
        $summary = Rules::summary($critical);

        return round($summary['uncovered'] * 100 / $summary['total'], 1);
    }

    /**
     * Issue #1637 : actifs concernés avec leur état sur un périmètre d'entités, sans session (tâche
     * automatique de l'alerte des sauvegardes en retard). Null quand aucun outil de sauvegarde n'a
     * encore été importé dans ce périmètre : rien à comparer.
     *
     * @param list<int> $perimeter
     * @return list<array<string, mixed>>|null
     */
    public static function rowsForPerimeter(array $perimeter): ?array
    {
        if ($perimeter === []) {
            return null;
        }
        $data = self::compute($perimeter);

        return $data['sources'] === [] ? null : $data['assets'];
    }

    // ------------------------------------------------------------------ Import et connecteur.

    /**
     * Importe un export CSV d'un outil de sauvegarde : remplace les lignes de cet outil dans
     * l'entité active. Rien n'est lancé dans l'outil ni modifié dans GLPI.
     *
     * @return array{imported: int, matched: int, unmatched: int, runs: int, errors: list<string>, truncated: bool}
     */
    public static function import(string $source, string $raw): array
    {
        if (!self::canManage()) {
            return [
                'imported' => 0, 'matched' => 0, 'unmatched' => 0, 'runs' => 0, 'errors' => ['rights'],
                'truncated' => false,
            ];
        }
        $parsed = Rules::parseCsv($raw, date_default_timezone_get());
        if ($parsed['errors'] !== []) {
            return [
                'imported' => 0, 'matched' => 0, 'unmatched' => 0, 'runs' => 0, 'errors' => $parsed['errors'],
                'truncated' => false,
            ];
        }

        return self::store(Rules::normalizeSource($source), $parsed['rows'], [], 'csv', null, '', $parsed['runs'])
            + ['errors' => [], 'truncated' => $parsed['truncated']];
    }

    /**
     * Lit Veeam Backup & Replication (sur clic) et range le résultat comme un import de Veeam de
     * l'entité active. Une lecture refusée ou incomplète ne remplace rien. Issue #958 : $entity donné
     * par l'action automatique (sans session ni droits : entité réglée par l'administrateur).
     *
     * @return array{imported: int, matched: int, unmatched: int, runs: int, jobs: int, error: string,
     *     diagnostic?: array{status: int, configured: string, sent: string, supported: list<string>,
     *     deprecated: list<string>, answer: string, proxy: bool}}
     */
    public static function importFromVeeam(?VeeamClient $client = null, ?int $entity = null): array
    {
        $empty = ['imported' => 0, 'matched' => 0, 'unmatched' => 0, 'runs' => 0, 'jobs' => 0];
        if ($entity === null && !self::canManage()) {
            return ['error' => 'rights'] + $empty;
        }
        $client ??= VeeamConfig::client();
        $fetch = $client->fetch(Session::getCurrentTime() ?? date('Y-m-d H:i:s'));
        if ($fetch['error'] !== '' || !$fetch['complete']) {
            return [
                'error'      => $fetch['error'] !== '' ? $fetch['error'] : VeeamClient::ERROR_TOO_LARGE,
                'diagnostic' => $client->diagnostic(),
            ] + $empty;
        }

        return self::store('veeam', $fetch['hosts'], $fetch['jobs'], 'api', $entity, '', $fetch['runs'])
            + ['jobs' => count($fetch['jobs']), 'error' => '', 'diagnostic' => $client->diagnostic()];
    }

    // ------------------------------------------------------------------ Dossier surveillé (#1452).

    /**
     * Issue #1452 : importe les exports en attente du dossier surveillé dans l'entité et pour l'outil
     * réglés par l'administrateur, puis les range dans « imported » ou « rejected ». Chaque fichier
     * remplace les lignes de cet outil dans cette entité ; les fichiers sont lus du plus ancien au plus
     * récent, le dernier l'emporte. Appelé par l'action automatique, ou par le bouton « Importer le
     * dossier maintenant » (droits vérifiés par l'appelant).
     *
     * @return array{error: string, files: int, hosts: int, rejected: int}
     */
    public static function importFolder(): array
    {
        $run = ['error' => '', 'files' => 0, 'hosts' => 0, 'rejected' => 0];
        $relative = BackupWatchSettings::relativeDir();
        $dir = $relative === '' ? null : ConfigScanFolder::ensure(BackupWatchSettings::base(), $relative);
        $entity = BackupWatchSettings::entityId();
        if ($dir === null) {
            $run['error'] = $relative === '' ? 'not_configured' : 'folder';
        } elseif ($entity < 0 || !(new Entity())->getFromDB($entity)) {
            $run['error'] = 'entity';
        }
        if ($dir === null || $run['error'] !== '') {
            self::saveRun($run);

            return $run;
        }
        $source = BackupWatchSettings::source();
        $date = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $pending = ConfigScanFolder::pending($dir, ConfigScanFolder::MAX_FILES, BackupWatchSettings::EXTENSIONS);
        foreach ($pending as $name) {
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            $run['files']++;
            $size = @filesize($path);
            $raw = $size === false || $size > Rules::MAX_BYTES ? false : @file_get_contents($path);
            $parsed = $raw === false
                ? ['rows' => [], 'errors' => ['read'], 'truncated' => false]
                : Rules::parseCsv($raw, date_default_timezone_get());
            $rejected = $parsed['errors'] !== [] || $parsed['rows'] === [];
            if ($rejected) {
                $run['rejected']++;
            } else {
                $run['hosts'] += self::store($source, $parsed['rows'], [], 'folder', $entity, $name, $parsed['runs'])
                    ['imported'];
            }
            $target = $dir . DIRECTORY_SEPARATOR
                . ($rejected ? ConfigScanFolder::REJECTED : ConfigScanFolder::IMPORTED);
            $archive = $target . DIRECTORY_SEPARATOR
                . ConfigScanFolder::archiveName($name, $date, BackupWatchSettings::EXTENSIONS);
            if (!is_dir($target) || is_link($target) || !@rename($path, $archive)) {
                // Fichier laissé en place : il sera relu au prochain passage.
                $run['error'] = 'move';
            }
        }
        self::saveRun($run);

        return $run;
    }

    /**
     * @param array{error: string, files: int, hosts: int, rejected: int} $run
     */
    private static function saveRun(array $run): void
    {
        BackupWatchSettings::saveLastRun(['date' => Session::getCurrentTime() ?? date('Y-m-d H:i:s')] + $run);
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return match ($name) {
            self::CRON_NAME  => ['description' => __(
                'Backup coverage: imports the backup exports dropped in the watched folder',
                'grcmanager'
            )],
            self::CRON_VEEAM => ['description' => __(
                'Backup coverage: reads Veeam Backup & Replication',
                'grcmanager'
            )],
            default          => [],
        };
    }

    /**
     * Issue #958 : lecture planifiée de Veeam, désactivée par défaut, dans l'entité réglée par
     * l'administrateur (connecteur Veeam, onglet Connecteurs). Mêmes réglages que la lecture sur clic,
     * option « sans proxy de GLPI » (#1735) comprise. Bilan gardé pour le bloc de réglages ; le
     * journal de la tâche ne reçoit qu'un code d'erreur, jamais une adresse ni un secret.
     */
    public static function cronBackupveeamread(CronTask $task): int
    {
        if (!VeeamConfig::scheduleEnabled()) {
            return 0;
        }
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $entity = VeeamConfig::scheduleEntity();
        if ($entity < 0 || !(new Entity())->getFromDB($entity)) {
            VeeamConfig::saveLastScheduledRun(['date' => $now, 'error' => 'entity', 'imported' => 0]);
            $task->log('Veeam: entity');

            return 0;
        }
        if (!VeeamConfig::isConfigured()) {
            VeeamConfig::saveLastScheduledRun(['date' => $now, 'error' => VeeamClient::ERROR_CONFIG, 'imported' => 0]);
            $task->log('Veeam: ' . VeeamClient::ERROR_CONFIG);

            return 0;
        }
        $result = self::importFromVeeam(VeeamConfig::client(), $entity);
        VeeamConfig::saveLastScheduledRun([
            'date'     => $now,
            'error'    => $result['error'],
            'imported' => $result['imported'],
        ]);
        if ($result['error'] !== '') {
            $task->log('Veeam: ' . $result['error']);

            return 0;
        }
        $task->addVolume($result['imported']);

        return 1;
    }

    public static function cronBackupcoverageimport(CronTask $task): int
    {
        // Issue #1637 : purge de l'historique au-delà de la conservation, même sans dossier surveillé.
        $purged = self::purgeRuns();
        if (!BackupWatchSettings::isEnabled()) {
            return $purged > 0 ? 1 : 0;
        }
        $run = self::importFolder();
        if ($run['error'] !== '') {
            // Code d'erreur seulement : jamais un chemin.
            $task->log('Backup coverage: ' . $run['error']);
        }
        $task->addVolume($run['hosts']);

        return $run['files'] > 0 ? 1 : 0;
    }

    /**
     * Remplace les machines (et les travaux, pour le connecteur) d'un outil dans une entité : l'entité
     * active, ou celle réglée pour le dossier surveillé (#1452, sans utilisateur ni session).
     * L'identifiant d'ordinateur d'une ligne n'est gardé que si l'ordinateur existe, n'est ni
     * supprimé ni un gabarit, et appartient à l'entité de l'import ou à ses sous-entités.
     *
     * Issue #1618 : un import ne remplace que les lignes des natures qu'il contient (un export des
     * copies sur bande n'efface pas les sauvegardes principales du même outil, et inversement).
     *
     * @param list<array{host: string, ip: string, job: string, last_success: ?string, last_attempt: ?string,
     *     last_result: string, computers_id: int, kind: string}> $rows
     * @param list<array{name: string, type: string, last_run: ?string, last_result: string, objects: int}> $jobs
     * @param list<array{host: string, ip: string, computers_id: int, job: string, run_date: string,
     *     started_at: ?string, duration_seconds: ?int, result: string, size_bytes: ?int}> $runs
     * @return array{imported: int, matched: int, unmatched: int, runs: int}
     */
    private static function store(
        string $source,
        array $rows,
        array $jobs,
        string $origin,
        ?int $entity = null,
        string $fileName = '',
        array $runs = []
    ): array {
        global $DB;

        $result = ['imported' => 0, 'matched' => 0, 'unmatched' => 0, 'runs' => 0];
        $folder = $entity !== null;
        $entity ??= (int) Session::getActiveEntity();
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $scope = array_map('intval', array_values(getSonsOf('glpi_entities', $entity)));
        $inventory = LogCoverage::inventory($folder ? $scope : null);
        $computers = self::validComputers(array_merge($rows, $runs), $scope);
        $replace = ['source' => $source, 'entities_id' => $entity];
        $kinds = Rules::kinds($rows);
        if ($kinds !== []) {
            $replace['kind'] = $kinds;
        }
        $DB->delete(BackupCoverageTables::HOSTS, $replace);
        foreach ($rows as $row) {
            $computerId = isset($computers[$row['computers_id']]) ? $row['computers_id'] : 0;
            $DB->insert(BackupCoverageTables::HOSTS, [
                'entities_id'     => $entity,
                'source'          => $source,
                'origin'          => $origin,
                'host'            => $row['host'],
                'ip'              => $row['ip'],
                'computers_id'    => $computerId,
                'kind'            => $row['kind'] === Rules::KIND_OFFLINE ? Rules::KIND_OFFLINE : Rules::KIND_BACKUP,
                'job'             => $row['job'],
                'last_success'    => $row['last_success'],
                'last_attempt'    => $row['last_attempt'],
                'last_result'     => $row['last_result'],
                'users_id_import' => $folder ? 0 : (int) Session::getLoginUserID(),
                'file_name'       => mb_substr($fileName, 0, 255),
                'date_import'     => $now,
            ]);
            $result['imported']++;
            $matched = $computerId > 0
                || LogCoverageRules::match($row['host'], $row['ip'], $inventory['names'], $inventory['ips']) !== null;
            $result[$matched ? 'matched' : 'unmatched']++;
        }
        if ($origin === 'api') {
            $DB->delete(BackupCoverageTables::JOBS, ['source' => $source, 'entities_id' => $entity]);
            foreach ($jobs as $job) {
                $DB->insert(BackupCoverageTables::JOBS, [
                    'entities_id' => $entity,
                    'source'      => $source,
                    'name'        => $job['name'],
                    'type'        => $job['type'],
                    'last_run'    => $job['last_run'],
                    'last_result' => $job['last_result'],
                    'objects'     => $job['objects'],
                    'date_import' => $now,
                ]);
            }
        }
        $result['runs'] = self::storeRuns($source, $origin, $entity, $fileName, $runs, $computers, $inventory, $now);
        AuditLog::record('import', self::class, 0, 0, 'success', [
            'source'   => $source,
            'origin'   => $origin,
            'imported' => $result['imported'],
            'matched'  => $result['matched'],
            'runs'     => $result['runs'],
        ] + ($fileName !== '' ? ['file' => $fileName, 'entities_id' => $entity] : []));
        self::purgeRuns();
        self::reset();

        return $result;
    }

    /**
     * Issue #1637 : ajoute à l'historique les exécutions d'un import qui n'y sont pas déjà (même
     * entité, outil, machine, travail et date), avec l'actif reconnu à l'import. Les exécutions plus
     * anciennes que la conservation ne sont pas gardées. Renvoie le nombre d'exécutions ajoutées.
     *
     * @param list<array{host: string, ip: string, computers_id: int, job: string, run_date: string,
     *     started_at: ?string, duration_seconds: ?int, result: string, size_bytes: ?int}> $runs
     * @param array<int, true> $computers ordinateurs vérifiés
     * @param array{names: array<string, string>, ips: array<string, string>} $inventory
     */
    private static function storeRuns(
        string $source,
        string $origin,
        int $entity,
        string $fileName,
        array $runs,
        array $computers,
        array $inventory,
        string $now
    ): int {
        global $DB;

        $cutoff = BackupRunRules::cutoff($now, self::getSettings()['history_days']);
        $pending = [];
        foreach ($runs as $run) {
            if (strcmp($run['run_date'], $cutoff) < 0) {
                continue;
            }
            if (!isset($computers[$run['computers_id']])) {
                $run['computers_id'] = 0;
            }
            $pending[BackupRunRules::key($entity, $source, $run)] = $run;
        }
        if ($pending === []) {
            return 0;
        }
        foreach (array_chunk(array_keys($pending), 500) as $keys) {
            $known = $DB->request([
                'SELECT' => ['run_key'],
                'FROM'   => BackupCoverageTables::RUNS,
                'WHERE'  => ['run_key' => $keys],
            ]);
            foreach ($known as $row) {
                unset($pending[(string) $row['run_key']]);
            }
        }
        $added = 0;
        foreach ($pending as $key => $run) {
            $asset = $run['computers_id'] > 0
                ? Computer::class . ':' . $run['computers_id']
                : LogCoverageRules::match($run['host'], $run['ip'], $inventory['names'], $inventory['ips']);
            [$itemtype, $itemsId] = $asset !== null && str_contains($asset, ':')
                ? explode(':', $asset, 2)
                : ['', '0'];
            $DB->insert(BackupCoverageTables::RUNS, [
                'entities_id'      => $entity,
                'source'           => $source,
                'origin'           => $origin,
                'host'             => $run['host'],
                'ip'               => $run['ip'],
                'computers_id'     => $run['computers_id'],
                'itemtype'         => $itemtype,
                'items_id'         => (int) $itemsId,
                'job'              => $run['job'],
                'run_date'         => $run['run_date'],
                'started_at'       => $run['started_at'],
                'duration_seconds' => $run['duration_seconds'],
                'result'           => self::result($run['result']),
                'size_bytes'       => $run['size_bytes'],
                'run_key'          => $key,
                'file_name'        => mb_substr($fileName, 0, 255),
                'date_import'      => $now,
            ]);
            $added++;
        }

        return $added;
    }

    /**
     * Issue #1637 : efface les exécutions plus anciennes que la conservation réglée (toutes entités :
     * le réglage est commun). Appelée après chaque import, par l'action automatique et quand la
     * conservation est raccourcie. Renvoie le nombre de lignes effacées.
     */
    public static function purgeRuns(): int
    {
        global $DB;

        $cutoff = BackupRunRules::cutoff(
            Session::getCurrentTime() ?? date('Y-m-d H:i:s'),
            self::getSettings()['history_days']
        );
        $DB->delete(BackupCoverageTables::RUNS, ['run_date' => ['<', $cutoff]]);

        return max(0, (int) $DB->affectedRows());
    }

    /**
     * Identifiants d'ordinateurs des lignes qui existent, ne sont ni supprimés ni des gabarits et
     * appartiennent aux entités données.
     *
     * @param list<array{computers_id: int}> $rows
     * @param list<int> $entities
     * @return array<int, true>
     */
    private static function validComputers(array $rows, array $entities): array
    {
        global $DB;

        $ids = array_values(array_unique(array_filter(
            array_map(static fn (array $row): int => $row['computers_id'], $rows),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === [] || $entities === []) {
            return [];
        }
        $valid = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => Computer::getTable(),
                'WHERE'  => ['id' => $ids, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => $entities],
            ]) as $computer
        ) {
            $valid[(int) $computer['id']] = true;
        }

        return $valid;
    }

    /**
     * Efface l'import (et les travaux) d'un outil dans l'entité active.
     */
    public static function clear(string $source): bool
    {
        global $DB;

        if (!self::canManage()) {
            return false;
        }
        $source = Rules::normalizeSource($source);
        $where = ['source' => $source, 'entities_id' => (int) Session::getActiveEntity()];
        $ok = $DB->delete(BackupCoverageTables::HOSTS, $where);
        $DB->delete(BackupCoverageTables::JOBS, $where);
        AuditLog::record('purge', self::class, 0, 0, 'success', ['source' => $source]);
        self::reset();

        return (bool) $ok;
    }

    // ------------------------------------------------------------------ Page.

    /**
     * Durée lisible (heures ou jours).
     */
    public static function formatHours(int $hours): string
    {
        return $hours >= 48 && $hours % 24 === 0
            ? sprintf(_n('%d day', '%d days', intdiv($hours, 24), 'grcmanager'), intdiv($hours, 24))
            : sprintf(_n('%d hour', '%d hours', $hours, 'grcmanager'), $hours);
    }

    /** Issue #1618 : filtre de la liste, actifs sans copie hors ligne récente. */
    public const FILTER_OFFLINE = 'missing';

    /**
     * @param string $offlineFilter FILTER_OFFLINE : actifs sans copie hors ligne récente (#1618)
     * @return array<string, mixed>
     */
    public static function pageData(string $offlineFilter = ''): array
    {
        $data = self::data();
        $rank = static fn (array $row): int => (int) array_search($row['status'], Rules::STATUSES, true);
        $all = $data['assets'];
        usort(
            $all,
            static fn (array $a, array $b): int => [$rank($a), !$a['critical'], $a['name']]
                <=> [$rank($b), !$b['critical'], $b['name']]
        );
        // Issue #1646 : profil attendu et écarts de chaque actif, sans changer son état.
        $all = BackupProfiles::annotate($all);
        // Issue #1618 : le filtre ne porte que sur la liste affichée (profils calculés sur tous les actifs).
        $offlineOn = self::offlineEnabled();
        $filtered = $offlineOn && $offlineFilter === self::FILTER_OFFLINE;
        $listed = $filtered
            ? array_values(array_filter(
                $all,
                static fn (array $row): bool => $row['offline'] !== Rules::OFFLINE_RECENT
            ))
            : $all;
        $shown = array_slice($listed, 0, self::MAX_ROWS);
        $canProcess = (bool) BusinessProcess::canView();
        foreach ($shown as &$row) {
            $row['last_success_label'] = $row['last_success'] !== null
                ? (string) Html::convDateTime((string) $row['last_success'])
                : '';
            $row['age_label'] = $row['age_hours'] !== null ? self::formatHours((int) $row['age_hours']) : '';
            $row['allowed_label'] = self::formatHours((int) $row['allowed_hours']);
            $row['restore_label'] = $row['restore_date'] !== ''
                ? (string) Html::convDate((string) $row['restore_date'])
                : '';
            $row['restore_url'] = $canProcess && $row['restore_process_id'] > 0
                ? BusinessProcess::getFormURLWithID((int) $row['restore_process_id'])
                : '';
            if (!$canProcess) {
                $row['restore_process'] = '';
            }
            $row['history_url'] = in_array($row['itemtype'], self::HISTORY_ITEMTYPES, true)
                ? self::historyUrl((string) $row['itemtype'], (int) $row['id'])
                : '';
            $row['last_offline_label'] = $row['last_offline_copy'] !== null
                ? (string) Html::convDateTime((string) $row['last_offline_copy'])
                : '';
        }
        unset($row);
        $sources = $data['sources'];
        foreach ($sources as &$source) {
            $source['last_success_label'] = $source['last_success'] !== null
                ? (string) Html::convDateTime((string) $source['last_success'])
                : '';
            $source['date_import_label'] = $source['date_import'] !== ''
                ? (string) Html::convDateTime((string) $source['date_import'])
                : '';
        }
        unset($source);
        $labels = self::sourceLabels();
        $unmatched = array_slice($data['unmatched'], 0, self::MAX_ROWS);
        foreach ($unmatched as &$host) {
            $host['source_label'] = $labels[$host['source']];
            $host['last_success_label'] = $host['last_success'] !== null
                ? (string) Html::convDateTime((string) $host['last_success'])
                : '';
        }
        unset($host);
        $settings = self::getSettings();

        return [
            // Issue #1644 : couverture par catégorie de processus métier.
            'category_groups' => $canProcess ? self::categoryGroups($data['assets']) : [],
            'summary'         => self::summary(),
            'infos'           => self::statusInfos(),
            'result_infos'    => self::resultInfos(),
            'restore_infos'   => self::restoreInfos(),
            // Issue #1618 : copies hors ligne (colonne, filtre, ancienneté admise).
            'offline_on'      => $offlineOn,
            'offline_infos'   => self::offlineInfos(),
            'offline_filter'  => $filtered,
            'offline_url'     => self::getSearchURL() . '?offline=' . self::FILTER_OFFLINE . '#grc-backup-list',
            'list_url'        => self::getSearchURL() . '#grc-backup-list',
            'limit_labels'    => self::limitLabels(),
            'rows'            => $shown,
            'total_rows'      => count($listed),
            'unmatched'       => $unmatched,
            'total_unmatched' => count($data['unmatched']),
            'sources'         => array_values($sources),
            'jobs'            => self::jobs(),
            'source_labels'   => $labels,
            'settings'        => $settings,
            'max_age_label'   => self::formatHours($settings['max_age_hours']),
            'scopes'          => self::scopeLabels(),
            'can_manage'      => self::canManage(),
            'action'          => self::getSearchURL(),
            'veeam'           => [
                'configured'   => VeeamConfig::isConfigured(),
                'lookback'     => VeeamClient::LOOKBACK_DAYS,
            ],
            // Issue #1042 : connexion (onglet Connecteurs) et réglages (onglet Parc) dans la configuration.
            'connector_url'   => \GlpiPlugin\Grcmanager\Config\ConfigTabs::anchorUrl(
                \GlpiPlugin\Grcmanager\Config\Block\VeeamConnectorBlock::ANCHOR
            ),
            'settings_url'    => \GlpiPlugin\Grcmanager\Config\ConfigTabs::anchorUrl(
                \GlpiPlugin\Grcmanager\Config\Block\BackupSettingsBlock::ANCHOR
            ),
            'processes_url'   => $canProcess ? BusinessProcess::getSearchURL() : '',
            'log_url'         => LogCoverage::getSearchURL(),
            // Issue #1452 : dossier surveillé (réglé dans l'onglet Connecteurs de la configuration).
            'watch_folder'    => BackupWatchSettings::relativeDir(),
            'watch_url'       => \GlpiPlugin\Grcmanager\Config\ConfigTabs::anchorUrl(
                \GlpiPlugin\Grcmanager\Config\Block\BackupWatchBlock::ANCHOR
            ),
            'can_watch'       => \GlpiPlugin\Grcmanager\Config\Block\BackupWatchBlock::canView(),
            // Issue #1646 : profils de sauvegarde attendus et écarts.
            'profiles'        => BackupProfiles::pageData($all),
            // Issue #1645 : rapport de preuve par groupe de processus (PDF interne et externe).
            'evidence_report' => BackupEvidenceReport::formData(),
        ];
    }

    /**
     * Issue #1644 : synthèse des actifs concernés par catégorie des processus métier qui les
     * utilisent (un actif compte dans chaque catégorie de ses processus), puis les actifs sans
     * catégorie ou sans processus. Vide tant qu'aucune catégorie n'existe.
     *
     * @param list<array<string, mixed>> $assets
     * @return list<array{id: int, name: string, summary: array<string, mixed>}>
     */
    public static function categoryGroups(array $assets): array
    {
        $names = BusinessProcessCategory::names();
        if ($names === []) {
            return [];
        }
        $groups = [];
        foreach (
            BusinessProcessCategory::group(
                $assets,
                static fn (array $row): array => array_map('intval', $row['process_categories'] ?? []),
                $names
            ) as $group
        ) {
            $groups[] = ['id' => $group['id'], 'name' => $group['name'], 'summary' => Rules::summary($group['rows'])];
        }

        return $groups;
    }

    public static function showPage(string $offlineFilter = ''): void
    {
        TemplateRenderer::getInstance()->display(
            '@grcmanager/backup_coverage.html.twig',
            self::pageData($offlineFilter)
        );
    }

    // ------------------------------------------------------------------ Preuves.

    /**
     * Preuve des mesures A.8.13 et A.5.30, sous la forme d'une liste de sources affichée par le
     * gabarit partagé de la conformité de configuration (#781, _configuration_evidence.html.twig) :
     * sauvegardes des actifs concernés, puis tests de restauration des actifs critiques. Null si la
     * mesure n'est pas concernée ou sans les droits.
     *
     * @return array{sources: list<array{key: string, icon: string, label: string, badges: list<array{color: string,
     *     icon: string, text: string}>, note: string, url: string, link: string}>}|null
     */
    public static function evidence(string $code): ?array
    {
        if (!in_array($code, self::CONTROLS, true) || !self::canView()) {
            return null;
        }

        return ['sources' => self::evidenceSources()];
    }

    /**
     * @return list<array{key: string, icon: string, label: string, badges: list<array{color: string,
     *     icon: string, text: string}>, note: string, url: string, link: string}>
     */
    public static function evidenceSources(): array
    {
        $summary = self::summary();
        $rate = $summary['concerned']['rate'];
        $date = sprintf(
            __('Computed on %s', 'grcmanager'),
            (string) Html::convDateTime(Session::getCurrentTime() ?? date('Y-m-d H:i:s'))
        );
        $ok = static fn (bool $gap, string $bad = 'danger'): string => $gap ? $bad : 'success';
        // Issue #1452 : provenance des exports lus dans le dossier surveillé (fichier et date).
        foreach (self::data()['sources'] as $source) {
            if ($source['origin'] === 'folder' && $source['file_name'] !== '') {
                $date .= ' · ' . sprintf(
                    __('%1$s: watched folder, file %2$s imported on %3$s', 'grcmanager'),
                    (string) $source['label'],
                    (string) $source['file_name'],
                    (string) Html::convDateTime((string) $source['date_import'])
                );
            }
        }
        $backups = [
            'key'    => 'backups',
            'icon'   => self::getIcon(),
            'label'  => __('Backups', 'grcmanager'),
            'badges' => [],
            'note'   => $date,
            'url'    => self::getSearchURL(),
            'link'   => __('View the details', 'grcmanager'),
        ];
        if ($summary['sources'] === 0) {
            $backups['badges'][] = [
                'color' => 'secondary', 'icon' => 'ti ti-database-off',
                'text'  => __('No backup tool read yet', 'grcmanager'),
            ];
            $backups['link'] = __('Import results', 'grcmanager');
        } else {
            $backups['badges'][] = [
                'color' => match (true) {
                    $rate === null => 'secondary',
                    $rate >= 95    => 'success',
                    $rate >= 80    => 'warning',
                    default        => 'danger',
                },
                'icon'  => 'ti ti-database-export',
                'text'  => $rate === null
                    ? __('Backup coverage: not measured', 'grcmanager')
                    : sprintf(__('Recent backups: %d%%', 'grcmanager'), $rate),
            ];
        }
        $backups['badges'][] = [
            'color' => $summary['critical']['total'] === 0
                ? 'secondary'
                : $ok($summary['critical']['uncovered'] > 0),
            'icon'  => 'ti ti-alert-octagon',
            'text'  => sprintf(
                __('%d critical asset(s) without a recent backup', 'grcmanager'),
                $summary['critical']['uncovered']
            ),
        ];
        if ($summary['offline']['enabled']) {
            // Issue #1618 : copies hors ligne (règle 3-2-1), montrées dès qu'une copie a été importée.
            $offline = $summary['offline'];
            $backups['badges'][] = [
                'color' => match (true) {
                    $offline['critical_total'] === 0                           => 'secondary',
                    $offline['critical_recent'] === $offline['critical_total'] => 'success',
                    default                                                    => 'warning',
                },
                'icon'  => 'ti ti-lock',
                'text'  => sprintf(
                    __('Critical assets with a recent offline copy: %1$d / %2$d', 'grcmanager'),
                    $offline['critical_recent'],
                    $offline['critical_total']
                ),
            ];
        }
        if ($summary['concerned']['failed'] + $summary['failed_jobs'] > 0) {
            $backups['badges'][] = [
                'color' => 'warning',
                'icon'  => 'ti ti-alert-triangle',
                'text'  => sprintf(
                    __('%1$d asset(s) whose last backup failed, %2$d job(s) failed', 'grcmanager'),
                    $summary['concerned']['failed'],
                    $summary['failed_jobs']
                ),
            ];
        }
        $restores = [
            'key'    => 'restore_tests',
            'icon'   => 'ti ti-rotate-clockwise-2',
            'label'  => __('Restore tests', 'grcmanager'),
            'badges' => [[
                'color' => $summary['critical']['total'] === 0
                    ? 'secondary'
                    : $ok($summary['critical_untested'] > 0, 'warning'),
                'icon'  => 'ti ti-history',
                'text'  => sprintf(
                    __('%d critical asset(s) without a recent restore test', 'grcmanager'),
                    $summary['critical_untested']
                ),
            ]],
            'note'   => '',
            'url'    => self::getSearchURL() . '#grc-backup-list',
            'link'   => __('View the details', 'grcmanager'),
        ];

        // Issue #1647 : tests de reprise de la période réglée qui ont une preuve jointe (capture,
        // journal de restauration), parmi les processus lisibles.
        $months = (int) self::getSettings()['restore_months'];
        $documented = BusinessProcessRecovery::evidenceCounts(
            date('Y-m-d', (int) strtotime(sprintf('-%d months', max(1, $months))))
        );
        if ($documented['total'] > 0) {
            $restores['badges'][] = [
                'color' => $documented['documented'] === $documented['total'] ? 'success' : 'warning',
                'icon'  => 'ti ti-file-certificate',
                'text'  => sprintf(
                    __('%1$d of %2$d recent restore test(s) with attached evidence', 'grcmanager'),
                    $documented['documented'],
                    $documented['total']
                ),
            ];
        }

        return [$backups, $restores];
    }
}
