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
use CronTask;
use GlpiPlugin\Grcmanager\Config\Block\TenableScBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\TenableScTables as Tables;
use GlpiPlugin\Grcmanager\Services\Scanner\ScannerReports as Reports;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScClient as Client;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScConfig as Config;
use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScParser as Parser;
use Html;
use Session;

/**
 * Issue #1480 : connecteur Tenable Security Center en LECTURE SEULE.
 *
 * - Lecture (tâche automatique quotidienne, désactivée par défaut, ou bouton « Lire maintenant » de
 *   la page des rapports de scanners) : dépôts, hôtes et vulnérabilités (gravités faible à
 *   critique) des dépôts choisis. Rien n'est jamais écrit dans Security Center (TenableScClient).
 * - Les vulnérabilités ne sont pas recopiées dans un modèle à part : elles deviennent des constats
 *   de l'outil « Tenable Security Center » dans les tables des rapports de scanners (ScannerImport,
 *   #543, #841), rattachés à l'ordinateur GLPI de même nom ou de même adresse IP, avec le suivi
 *   apparu, persistant, corrigé, le délai de correction, le ticket sur clic, l'onglet Sécurité 360°
 *   des ordinateurs et la preuve de la mesure A.8.8.
 * - Les hôtes vus par Security Center sont gardés avec l'ordinateur rapproché : ceux qui n'ont aucun
 *   ordinateur dans GLPI sont listés (machines analysées hors de l'inventaire, mesure A.5.9).
 *
 * Droits : voir = droits de la page des rapports de scanners (lecture du plugin et des ordinateurs),
 * hôtes des entités de la session ; lire maintenant = modification du plugin ; réglages = onglet
 * Connecteurs de la configuration du plugin.
 */
class TenableSc extends CommonGLPI
{
    public const CRON_NAME = 'tenablesc';

    public const SCANNER = Parser::SCANNER;

    /** Hôtes gardés au plus par lecture. */
    public const MAX_HOSTS = 20000;

    /** Hôtes sans ordinateur listés au plus sur la page. */
    public const MAX_ROWS = 100;

    /** Erreurs qui arrêtent une lecture (les suivantes ne répondraient pas mieux). */
    private const BLOCKING_ERRORS = [
        Client::ERROR_CONFIG, Client::ERROR_UNAUTHORIZED, Client::ERROR_UNREACHABLE, Client::ERROR_INTERNAL,
        Client::ERROR_RATE_LIMITED, Client::ERROR_UNAVAILABLE,
    ];

    public static function getTypeName($nb = 0)
    {
        return 'Tenable Security Center';
    }

    public static function getIcon()
    {
        return 'ti ti-radar-2';
    }

    public static function getFormURL($full = true)
    {
        global $CFG_GLPI;

        return ($full ? $CFG_GLPI['root_doc'] : '') . '/plugins/grcmanager/front/tenablesc.form.php';
    }

    public static function canView(): bool
    {
        return ScannerImport::canView();
    }

    /** Lire maintenant. */
    public static function canManage(): bool
    {
        return ScannerImport::canManage();
    }

    // ------------------------------------------------------------------ Lecture de Security Center.

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Tenable Security Center: reads the vulnerabilities and the hosts (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronTenablesc(CronTask $task): int
    {
        if (!Config::isEnabled() || !Config::isConfigured()) {
            return 0;
        }
        $steps = self::synchronize(Config::client());
        if ($steps['error'] !== '') {
            // Code et libellé seulement : jamais les clés.
            $task->log('Tenable Security Center: ' . self::errorLabel((string) $steps['error']));
        }
        $task->addVolume((int) $steps['findings']);

        return (int) $steps['findings'] + (int) $steps['hosts'] > 0 ? 1 : 0;
    }

    /** La tâche automatique suit l'interrupteur du réglage. */
    public static function syncCronState(bool $enabled): void
    {
        $task = new CronTask();
        if ($task->getFromDBbyName(self::class, self::CRON_NAME)) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    /**
     * Une lecture : dépôts, hôtes, puis vulnérabilités des dépôts choisis (tous sans choix). Une
     * lecture des vulnérabilités en échec ne remplace pas la précédente ; incomplète, elle ne marque
     * rien « corrigé » ; complète, tout constat ouvert de Security Center absent passe « corrigé ».
     *
     * @return array{repositories: int, hosts: int, matched: int, findings: int, new: int, resolved: int,
     *     unmatched: int, truncated: bool, error: string}
     */
    public static function synchronize(Client $client): array
    {
        $now = self::now();
        $entity = Config::entity();
        $scope = self::scope($entity);
        $steps = [
            'repositories' => 0, 'hosts' => 0, 'matched' => 0, 'findings' => 0, 'new' => 0, 'resolved' => 0,
            'unmatched' => 0, 'truncated' => false, 'error' => '',
        ];

        $repositories = $client->repositories();
        if ($repositories['error'] !== '' && in_array($repositories['error'], self::BLOCKING_ERRORS, true)) {
            $steps['error'] = $repositories['error'];
            Config::setLastRun($steps);

            return $steps;
        }
        if ($repositories['error'] === '') {
            $steps['repositories'] = count($repositories['items']);
            Config::saveRepositories($repositories['items']);
        }

        $hosts = $client->hosts();
        if ($hosts['error'] === '') {
            [$steps['hosts'], $steps['matched']] = self::storeHosts($hosts['items'], $entity, $scope, $now);
        } elseif (in_array($hosts['error'], self::BLOCKING_ERRORS, true)) {
            $steps['error'] = $hosts['error'];
            Config::setLastRun($steps);

            return $steps;
        } else {
            // GET /hosts absent d'une version ancienne ou refusé au compte : les vulnérabilités restent lues.
            $steps['error'] = $hosts['error'];
        }

        $items = [];
        $complete = true;
        foreach (Config::repositories() ?: [0] as $repositoryId) {
            $read = $client->vulnerabilities($repositoryId, Reports::MAX_FINDINGS - count($items));
            array_push($items, ...$read['items']);
            if ($read['error'] !== '') {
                $steps['error'] = $read['error'];
                $complete = false;
                if (in_array($read['error'], self::BLOCKING_ERRORS, true)) {
                    break;
                }
            } elseif (!$read['complete']) {
                $complete = false;
                $steps['truncated'] = true;
            }
            if (count($items) >= Reports::MAX_FINDINGS) {
                break;
            }
        }
        if ($items === [] && !$complete) {
            Config::setLastRun($steps);

            return $steps;
        }
        $parsed = self::parsed($items, $now);
        $result = ScannerImport::importParsed($parsed, [
            'entity'    => $entity,
            'file_name' => 'Tenable Security Center API',
            'sha256'    => hash('sha256', implode("\n", array_column($parsed['findings'], 'test_id'))),
            'uuid'      => 'tenablesc-' . substr($now, 0, 10),
            'scan_date' => $now,
            'scope'     => $scope,
            'resolve'   => $complete ? 'all' : 'none',
        ]);
        $steps['findings'] = $result['findings'];
        $steps['new'] = $result['new'];
        $steps['resolved'] = $result['resolved'];
        $steps['unmatched'] = $result['unmatched'];
        Config::setLastRun($steps);

        return $steps;
    }

    /**
     * Rapport au format des lecteurs de fichiers (ScannerReports), un constat par hôte, port et
     * plugin (un même constat vu dans deux dépôts n'est compté qu'une fois).
     *
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    public static function parsed(array $items, string $now): array
    {
        $parsed = Reports::failure(Reports::ERROR_NONE);
        $parsed['scanner'] = self::SCANNER;
        $parsed['report'] = ['uuid' => '', 'task' => 'Tenable Security Center', 'scan_start' => $now, 'scan_end' => ''];
        $seen = [];
        foreach ($items as $item) {
            $finding = Parser::finding($item);
            if ($finding === null) {
                $parsed['skipped']++;
                continue;
            }
            $key = Reports::findingKey(self::SCANNER, $finding['host'], $finding['port'], $finding['test_id']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            if (($parsed['hosts'][$finding['host']] ?? '') === '') {
                $parsed['hosts'][$finding['host']] = $finding['hostname'];
            }
            $parsed['findings'][] = $finding;
        }

        return $parsed;
    }

    /**
     * Enregistre les hôtes lus (liste complète : un hôte absent est retiré). Rend le nombre d'hôtes
     * et celui des hôtes rapprochés d'un ordinateur.
     *
     * @param list<array<string, mixed>> $hosts
     * @param list<int>                  $scope
     * @return array{0: int, 1: int}
     */
    public static function storeHosts(array $hosts, int $entity, array $scope, string $now): array
    {
        global $DB;

        $seen = [];
        $matched = 0;
        foreach (array_slice($hosts, 0, self::MAX_HOSTS) as $host) {
            $name = Reports::normalizeHost((string) $host['name']);
            $address = (string) $host['ip'] !== '' ? (string) $host['ip'] : $name;
            $computerId = $address === ''
                ? 0
                : ScannerImport::matchHost($address, $name, $entity, $scope);
            $matched += $computerId > 0 ? 1 : 0;
            $DB->updateOrInsert(Tables::HOSTS, [
                'entities_id'  => $entity,
                'name'         => (string) $host['name'],
                'ip'           => (string) $host['ip'],
                'os'           => (string) $host['os'],
                'mac'          => (string) $host['mac'],
                'netbios'      => (string) $host['netbios'],
                'system_type'  => (string) $host['system_type'],
                'first_seen'   => (string) $host['first_seen'] !== '' ? $host['first_seen'] : null,
                'last_seen'    => (string) $host['last_seen'] !== '' ? $host['last_seen'] : null,
                'computers_id' => $computerId,
                'date_mod'     => $now,
            ], ['uuid' => (string) $host['uuid']]);
            $seen[] = (string) $host['uuid'];
        }
        $where = $seen === [] ? [] : ['NOT' => ['uuid' => $seen]];
        $DB->delete(Tables::HOSTS, $where === [] ? ['id' => ['>', 0]] : $where);

        return [count($seen), $matched];
    }

    /**
     * Entités où chercher l'ordinateur d'un hôte : l'entité réglée et ses sous-entités.
     *
     * @return list<int>
     */
    private static function scope(int $entity): array
    {
        return array_values(array_map('intval', getSonsOf('glpi_entities', $entity)));
    }

    /**
     * Lecture sur clic (bouton « Lire maintenant »), avec le message de bilan.
     */
    public static function readNow(): void
    {
        if (!Config::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(self::errorLabel(Client::ERROR_CONFIG)), false, ERROR);

            return;
        }
        $steps = self::synchronize(Config::client());
        $message = sprintf(
            __(
                'Tenable Security Center read: %1$d vulnerability finding(s), %2$d host(s) of which %3$d matched '
                    . 'to a computer.',
                'grcmanager'
            ),
            $steps['findings'],
            $steps['hosts'],
            $steps['matched']
        );
        if ($steps['error'] !== '') {
            $message .= ' ' . self::errorLabel($steps['error']);
        }
        Session::addMessageAfterRedirect(htmlescape($message), false, $steps['error'] === '' ? INFO : WARNING);
    }

    // ------------------------------------------------------------------ Page des rapports de scanners.

    /**
     * Carte de la page des rapports de scanners : état de la lecture, hôtes et hôtes sans ordinateur
     * des entités de la session. null si le connecteur n'est pas réglé et n'a jamais rien lu.
     *
     * @return array<string, mixed>|null
     */
    public static function scannerCard(): ?array
    {
        global $DB;

        if (!self::canView()) {
            return null;
        }
        $restrict = getEntitiesRestrictCriteria(Tables::HOSTS, '', '', false);
        $total = countElementsInTable(Tables::HOSTS, $restrict);
        if ($total === 0 && !Config::isConfigured()) {
            return null;
        }
        $unmatched = [];
        foreach (
            $DB->request([
                'FROM'  => Tables::HOSTS,
                'WHERE' => ['computers_id' => 0] + $restrict,
                'ORDER' => ['last_seen DESC', 'name ASC'],
                'LIMIT' => self::MAX_ROWS,
            ]) as $row
        ) {
            $unmatched[] = [
                'name'      => (string) $row['name'],
                'ip'        => (string) $row['ip'],
                'os'        => (string) $row['os'],
                'netbios'   => (string) $row['netbios'],
                'last_seen' => (string) $row['last_seen'] !== ''
                    ? (string) Html::convDateTime((string) $row['last_seen']) : '',
            ];
        }
        $run = Config::lastRun();

        return [
            'configured'      => Config::isConfigured(),
            'enabled'         => Config::isEnabled(),
            'hosts'           => $total,
            'unmatched_count' => countElementsInTable(Tables::HOSTS, ['computers_id' => 0] + $restrict),
            'unmatched'       => $unmatched,
            'max_rows'        => self::MAX_ROWS,
            'last_run'        => $run === null ? null : [
                'date'  => (string) Html::convDateTime((string) $run['date']),
                'error' => (string) ($run['steps']['error'] ?? ''),
            ],
            'error_labels'    => self::errorLabels(),
            'can_manage'      => self::canManage() && Config::isConfigured(),
            'action'          => self::getFormURL(),
            'config_url'      => ConfigTabs::anchorUrl(TenableScBlock::ANCHOR),
            'can_config'      => (bool) Session::haveRight('config', UPDATE),
            'computer_search' => Computer::getSearchURL(),
        ];
    }

    // ------------------------------------------------------------------ Réglages et libellés.

    /**
     * Données du bloc de réglage (onglet Connecteurs).
     *
     * @return array<string, mixed>
     */
    public static function configData(): array
    {
        $task = new CronTask();
        $hasTask = $task->getFromDBbyName(self::class, self::CRON_NAME);
        $run = Config::lastRun();

        return [
            'enabled'         => Config::isEnabled(),
            'configured'      => Config::isConfigured(),
            'url'             => Config::url(),
            'verify_tls'      => Config::verifyTls(),
            'allow_private'   => \GlpiPlugin\Grcmanager\Compat\Http::allowsPrivateNetworks(),
            'has_keys'        => Config::hasKeys(),
            'timeout'         => Config::timeout(),
            'timeout_min'     => Client::MIN_TIMEOUT,
            'timeout_max'     => Client::MAX_TIMEOUT,
            'timeout_default' => Client::TIMEOUT,
            'entity'          => Config::entity(),
            'repositories'    => Config::repositories(),
            'checks'          => Config::checks(),
            'server'          => Config::server(),
            'last_run'        => $run === null ? null : [
                'date'  => (string) Html::convDateTime((string) $run['date']),
                'steps' => $run['steps'],
            ],
            'cron_url'        => $hasTask ? CronTask::getFormURLWithID($task->getID()) : '',
            'cron_active'     => $hasTask && (int) $task->fields['state'] !== CronTask::STATE_DISABLE,
            'error_labels'    => self::errorLabels(),
            // Charte, section 9 : la configuration n'est pas un point d'entrée vers l'exploitation,
            // elle indique le chemin du menu.
            'page_path'       => AssetSecurity::menuPath(ScannerImport::getTypeName(2)),
        ];
    }

    public static function errorLabel(string $error): string
    {
        return self::errorLabels()[$error]
            ?? __('Tenable Security Center answered with an unexpected error.', 'grcmanager');
    }

    /** @return array<string, string> */
    public static function errorLabels(): array
    {
        return [
            Client::ERROR_CONFIG       => __(
                'Enter the address of Tenable Security Center, the access key and the secret key first.',
                'grcmanager'
            ),
            Client::ERROR_UNAUTHORIZED => __(
                'Tenable Security Center refused the API keys: check them, check that API keys are allowed '
                    . '(System > Configuration > Security) and that the account can read the data.',
                'grcmanager'
            ),
            Client::ERROR_FORBIDDEN    => __(
                'The account of the API keys may not read these data: give it access to the repositories.',
                'grcmanager'
            ),
            Client::ERROR_NOT_FOUND    => __(
                'Address not found, or this reading does not exist in this version of Tenable Security Center.',
                'grcmanager'
            ),
            Client::ERROR_RATE_LIMITED => __(
                'Tenable Security Center asked to slow down: the reading will resume later.',
                'grcmanager'
            ),
            Client::ERROR_UNREACHABLE  => __(
                'Tenable Security Center could not be reached: check the address, the proxy of GLPI and the '
                    . 'certificate.',
                'grcmanager'
            ),
            Client::ERROR_INTERNAL     => __(
                'The address is on an internal network: allow internal addresses in the General tab of the '
                    . 'plugin settings.',
                'grcmanager'
            ),
            Client::ERROR_INVALID      => __('The answer of Tenable Security Center could not be read.', 'grcmanager'),
            Client::ERROR_API          => __(
                'Tenable Security Center refused the request (error in its answer).',
                'grcmanager'
            ),
            Client::ERROR_STATUS       => __(
                'Tenable Security Center answered with an unexpected error.',
                'grcmanager'
            ),
            Client::ERROR_UNAVAILABLE  => __(
                'Tenable Security Center is temporarily unavailable: try again later.',
                'grcmanager'
            ),
        ];
    }

    private static function now(): string
    {
        return (string) ($_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'));
    }
}
