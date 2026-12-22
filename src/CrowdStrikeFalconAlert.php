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

use CronTask;
use GlpiPlugin\Grcmanager\Compat\Base\CrowdStrikeFalconAlertBase;
use GlpiPlugin\Grcmanager\Install\CrowdStrikeFalconTables;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconClient;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconConfig;
use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconParser;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrProposalWorkflow;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use Session;

/**
 * Issue #850 : connecteur CrowdStrike Falcon en lecture seule, sur le modèle de SentinelOne (#707),
 * de Sophos Central et d'ESET PROTECT.
 *
 * La tâche automatique (désactivée par défaut) lit les postes (rapprochés des ordinateurs GLPI,
 * avec la version du capteur) et les nouvelles alertes. Les alertes ne deviennent JAMAIS des
 * incidents d'elles-mêmes : elles sont proposées dans l'écran de l'import EDR (Assistance >
 * Incidents de sécurité), où l'analyste les transforme en incidents ou les écarte (circuit commun
 * EdrProposalWorkflow). Rien n'est jamais écrit vers CrowdStrike.
 *
 * Sources de la documentation officielle : voir CrowdStrikeFalconClient et CrowdStrikeFalconParser.
 */
class CrowdStrikeFalconAlert extends CrowdStrikeFalconAlertBase
{
    use EdrProposalWorkflow;

    public const RIGHTNAME = 'plugin_grcmanager_securityincident';

    public const STATUS_PENDING = 'pending';
    public const STATUS_IMPORTED = 'imported';
    public const STATUS_IGNORED = 'ignored';

    public const AGENTS_TABLE = CrowdStrikeFalconTables::DEVICES;

    public const CRON_NAME = 'crowdstrikefalcon';

    /** Liste non lue pendant ce passage (une liste précédente l'a arrêté). */
    public const SKIPPED = 'skipped';

    /** Codes d'erreur affichables (bilan du dernier passage). */
    public const ERROR_CODES = [
        CrowdStrikeFalconClient::ERROR_UNAUTHORIZED, CrowdStrikeFalconClient::ERROR_FORBIDDEN,
        CrowdStrikeFalconClient::ERROR_NOT_FOUND, CrowdStrikeFalconClient::ERROR_RATE_LIMITED,
        CrowdStrikeFalconClient::ERROR_UNREACHABLE, CrowdStrikeFalconClient::ERROR_INTERNAL,
        CrowdStrikeFalconClient::ERROR_INVALID, CrowdStrikeFalconClient::ERROR_STATUS,
        CrowdStrikeFalconClient::ERROR_UNAVAILABLE, CrowdStrikeFalconClient::ERROR_CLOUD, self::SKIPPED,
    ];

    /** Propositions affichées au plus dans l'écran de vérification. */
    public const MAX_SHOWN = 200;

    /** Erreurs qui arrêtent le passage (l'autre liste ne répondrait pas mieux). */
    private const BLOCKING_ERRORS = [
        CrowdStrikeFalconClient::ERROR_UNAUTHORIZED, CrowdStrikeFalconClient::ERROR_RATE_LIMITED,
        CrowdStrikeFalconClient::ERROR_UNREACHABLE, CrowdStrikeFalconClient::ERROR_INTERNAL,
        CrowdStrikeFalconClient::ERROR_CLOUD, CrowdStrikeFalconClient::ERROR_UNAVAILABLE,
    ];

    public static function getTable($classname = null)
    {
        return CrowdStrikeFalconTables::ALERTS;
    }

    public static function getTypeName($nb = 0)
    {
        return __('CrowdStrike Falcon alerts', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-search';
    }

    public static function defaultEntityId(): int
    {
        return CrowdStrikeFalconConfig::entityId();
    }

    public static function importSource(): string
    {
        return 'CrowdStrike Falcon API';
    }

    public static function cronName(): string
    {
        return self::CRON_NAME;
    }

    /** Les propositions ne se modifient pas à la main. */
    public function canUpdateItem(): bool
    {
        return false;
    }

    /**
     * @param string $name
     * @return array<string, string>
     */
    public static function cronInfo($name): array
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'CrowdStrike Falcon: reads the hosts and new alerts (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronCrowdstrikefalcon(CronTask $task): int
    {
        if (!CrowdStrikeFalconConfig::isEnabled() || !CrowdStrikeFalconConfig::isConfigured()) {
            return 0;
        }
        $steps = self::synchronize(CrowdStrikeFalconConfig::client());
        $volume = 0;
        foreach ($steps as $name => $step) {
            $volume += $step['items'];
            if ($step['error'] !== '') {
                // Code d'erreur et libellé seulement : ni secret, ni jeton.
                $task->log(sprintf('CrowdStrike Falcon %s: %s', $name, self::errorLabel($step['error'])));
            }
        }
        $task->addVolume($volume);

        return $volume > 0 ? 1 : 0;
    }

    /**
     * Un passage complet : postes, puis alertes. Bilan par liste, gardé dans la configuration.
     *
     * @return array<string, array{items: int, new: int, complete: bool, error: string}>
     */
    public static function synchronize(CrowdStrikeFalconClient $client): array
    {
        $steps = [];
        $stop = false;
        foreach (['devices', 'alerts'] as $list) {
            if ($stop) {
                $steps[$list] = ['items' => 0, 'new' => 0, 'complete' => false, 'error' => self::SKIPPED];
                continue;
            }
            $steps[$list] = $list === 'devices' ? self::syncDevices($client) : self::syncAlerts($client);
            $stop = in_array($steps[$list]['error'], self::BLOCKING_ERRORS, true);
        }
        CrowdStrikeFalconConfig::setLastRun($steps);

        return $steps;
    }

    /**
     * Postes, rapprochés des ordinateurs GLPI. Liste complète : les postes disparus de la console
     * sont oubliés ; interrompue : rien n'est retiré. Un poste est actif s'il a été vu par la
     * console dans les ACTIVE_DAYS derniers jours (last_seen).
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncDevices(CrowdStrikeFalconClient $client): array
    {
        global $DB;

        $seen = [];
        $new = 0;
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $activeSince = date('Y-m-d H:i:s', strtotime($now) - CrowdStrikeFalconConfig::ACTIVE_DAYS * 86400);
        $onItems = static function (array $items) use (&$seen, &$new, $DB, $now, $activeSince): void {
            foreach ($items as $item) {
                $device = CrowdStrikeFalconParser::device($item);
                if ($device === null) {
                    continue;
                }
                $computerId = self::matchComputer($device['computer_name'], $device['serial']);
                $lastSeen = EdrCsvImport::parseDate($device['last_seen']);
                $row = [
                    'device_id'     => $device['device_id'],
                    'computer_name' => $device['computer_name'],
                    'serial'        => $device['serial'],
                    'os'            => $device['os'],
                    'agent_version' => $device['agent_version'],
                    'status'        => $device['status'],
                    'is_active'     => $lastSeen !== null && strcmp($lastSeen, $activeSince) >= 0 ? 1 : 0,
                    'last_seen'     => $lastSeen,
                    'computers_id'  => $computerId,
                    'entities_id'   => self::entityFor($computerId),
                    'date_mod'      => $now,
                ];
                $existing = $DB->request([
                    'SELECT' => ['id'],
                    'FROM'   => self::AGENTS_TABLE,
                    'WHERE'  => ['device_id' => $device['device_id']],
                ])->current();
                if ($existing !== null) {
                    $DB->update(self::AGENTS_TABLE, $row, ['id' => (int) $existing['id']]);
                    $seen[] = (int) $existing['id'];
                } else {
                    $DB->insert(self::AGENTS_TABLE, $row);
                    $seen[] = (int) $DB->insertId();
                    $new++;
                }
            }
        };
        $fetch = $client->fetchDevices($onItems);
        if ($fetch['complete']) {
            $DB->delete(self::AGENTS_TABLE, $seen === [] ? ['id' => ['>', 0]] : ['NOT' => ['id' => $seen]]);
        }

        return [
            'items'    => $fetch['items'],
            'new'      => $new,
            'complete' => $fetch['complete'],
            'error'    => $fetch['error'],
        ];
    }

    /**
     * Nouvelles alertes depuis la dernière lecture (created_timestamp, inclus), gardées comme
     * propositions. La date de reprise n'avance que si la liste a été lue en entier ; une alerte
     * déjà connue n'est pas reprise.
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncAlerts(CrowdStrikeFalconClient $client): array
    {
        $since = CrowdStrikeFalconConfig::alertsSince();
        $latest = $since;
        $new = 0;
        $fetch = $client->fetchAlerts(
            $since,
            static function (array $items) use (&$latest, &$new): void {
                foreach ($items as $item) {
                    $created = is_string($item['created_timestamp'] ?? null)
                        ? CrowdStrikeFalconParser::apiDate($item['created_timestamp']) : '';
                    if ($created !== '' && strcmp($created, $latest) > 0) {
                        $latest = $created;
                    }
                    $proposal = CrowdStrikeFalconParser::alert($item);
                    if ($proposal !== null) {
                        $new += self::propose($proposal) ? 1 : 0;
                    }
                }
            }
        );
        if ($fetch['complete'] && $latest !== $since) {
            CrowdStrikeFalconConfig::setAlertsSince($latest);
        }

        return [
            'items'    => $fetch['items'],
            'new'      => $new,
            'complete' => $fetch['complete'],
            'error'    => $fetch['error'],
        ];
    }

    /**
     * Enregistre une proposition si son identifiant est inconnu (ici ou dans l'import EDR). Le nom
     * du poste vient de la liste des postes (l'alerte ne donne que agent_id).
     *
     * @param array<string, string> $proposal
     */
    public static function propose(array $proposal): bool
    {
        global $DB;

        $alertId = mb_substr($proposal['alert_id'], 0, 255);
        if (
            countElementsInTable(self::getTable(), ['external_id' => $alertId]) > 0
            || countElementsInTable(SecurityIncidentEdrImport::getAlertsTable(), ['alert_id' => $alertId]) > 0
        ) {
            return false;
        }
        $device = self::deviceOf($proposal['agent_id']);
        $proposal['hostname'] = $device['computer_name'];
        $computerId = $device['computers_id'];
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        return $DB->insert(self::getTable(), [
            'external_id'   => $alertId,
            'kind'          => 'alert',
            'name'          => mb_substr(
                $proposal['title'] !== '' ? $proposal['title'] : 'CrowdStrike Falcon: ' . $proposal['hostname'],
                0,
                255
            ),
            'detected_at'   => EdrCsvImport::parseDate($proposal['detected_at']),
            'severity'      => EdrCsvImport::severity($proposal['severity']),
            'hostname'      => mb_substr($proposal['hostname'], 0, 255),
            'username'      => mb_substr($proposal['username'], 0, 255),
            'agent_id'      => mb_substr($proposal['agent_id'], 0, 64),
            'computers_id'  => $computerId,
            'entities_id'   => self::entityFor($computerId),
            'data'          => (string) json_encode($proposal, JSON_UNESCAPED_UNICODE),
            'status'        => self::STATUS_PENDING,
            'date_creation' => $now,
            'date_mod'      => $now,
        ]) !== false;
    }

    /**
     * Nom et ordinateur GLPI d'un poste (agent_id d'une alerte = device_id du poste).
     *
     * @return array{computer_name: string, computers_id: int}
     */
    private static function deviceOf(string $deviceId): array
    {
        global $DB;

        $row = $deviceId === '' ? null : $DB->request([
            'SELECT' => ['computer_name', 'computers_id'],
            'FROM'   => self::AGENTS_TABLE,
            'WHERE'  => ['device_id' => $deviceId],
        ])->current();

        return [
            'computer_name' => (string) ($row['computer_name'] ?? ''),
            'computers_id'  => (int) ($row['computers_id'] ?? 0),
        ];
    }

    /** Le connecteur a déjà lu quelque chose : ses données peuvent servir de preuve. */
    public static function hasData(): bool
    {
        global $DB;

        return CrowdStrikeFalconConfig::isConfigured()
            && $DB->tableExists(self::AGENTS_TABLE)
            && CrowdStrikeFalconConfig::lastRun() !== null;
    }

    /**
     * Couverture du parc visible (ordinateurs des entités actives), d'après la dernière lecture :
     * null si le connecteur n'a encore rien lu. « inactive » : postes que la console n'a pas vus
     * depuis ACTIVE_DAYS jours.
     *
     * @return array{agents: int, active: int, covered: int, computers: int, rate: float|null,
     *     inactive: int, updated: string}|null
     */
    public static function coverage(): ?array
    {
        global $DB;

        if (!self::hasData()) {
            return null;
        }
        $total = 0;
        $active = 0;
        $covered = [];
        $updated = '';
        $request = [
            'SELECT' => ['is_active', 'computers_id', 'date_mod'],
            'FROM'   => self::AGENTS_TABLE,
        ];
        foreach ($DB->request($request) as $row) {
            $total++;
            $updated = max($updated, (string) $row['date_mod']);
            if ((int) $row['is_active'] !== 1) {
                continue;
            }
            $active++;
            if ((int) $row['computers_id'] > 0) {
                $covered[(int) $row['computers_id']] = true;
            }
        }
        $computerIds = WazuhEvidenceProvider::visibleComputerIds();

        return WazuhEvidence::coverage(
            $total,
            $active,
            count(array_intersect_key($covered, $computerIds)),
            count($computerIds)
        ) + [
            'inactive' => $total - $active,
            'updated'  => $updated,
        ];
    }

    /**
     * Données de l'écran de vérification (import EDR) : null si le connecteur n'est pas configuré
     * et que rien n'attend.
     *
     * @return array<string, mixed>|null
     */
    public static function reviewData(): ?array
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return null;
        }
        $pending = self::pendingForCurrentUser();
        if (!CrowdStrikeFalconConfig::isConfigured() && $pending['total'] === 0) {
            return null;
        }
        $run = CrowdStrikeFalconConfig::lastRun();
        $canEditConfig = (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE);

        return [
            'prefix'       => 'falcon',
            'anchor'       => 'grc-falcon-review',
            'vendor'       => 'CrowdStrike Falcon',
            'labels'       => [
                'title'       => __('CrowdStrike Falcon alerts to review', 'grcmanager'),
                'empty'       => __('No CrowdStrike Falcon alert waiting for review.', 'grcmanager'),
                'intro'       => __(
                    'Tick the alerts that deserve a security incident: each one becomes an incident with its '
                        . 'computer, its MITRE ATT&CK tactic and technique when CrowdStrike gives them. The others '
                        . 'can be set aside. Nothing is changed in CrowdStrike Falcon.',
                    'grcmanager'
                ),
                'agent_name'  => __('Host name in CrowdStrike Falcon', 'grcmanager'),
            ],
            'rows'         => self::reviewRows($pending['rows']),
            'total'        => $pending['total'],
            'enabled'      => CrowdStrikeFalconConfig::isEnabled(),
            'last_run'     => $run['date'] ?? '',
            'kinds'        => ['alert' => __('Alert', 'grcmanager')],
            'severities'   => \PluginGrcmanagerSecurityIncident::getSeverities(),
            'can_import'   => SecurityIncidentEdrImport::canImport(),
            'config_url'   => $canEditConfig ? Config\ConfigTabs::anchorUrl('grc-crowdstrike-falcon') : '',
            'can_fetch'    => $canEditConfig && CrowdStrikeFalconConfig::isConfigured(),
            'steps'        => is_array($run['steps'] ?? null) ? $run['steps'] : [],
            'step_labels'  => self::getStepLabels(),
            'error_labels' => self::errorLabels(),
            'agents'       => $DB->tableExists(self::AGENTS_TABLE)
                ? self::unmatchedAgents() : ['rows' => [], 'total' => 0, 'agents' => 0],
        ];
    }

    /**
     * Lecture demandée depuis « Assistance > Incidents de sécurité > Import des alertes EDR ».
     * Même passage que la tâche automatique ; résultat en messages. Droit vérifié par l'appelant.
     */
    public static function fetchNow(): void
    {
        if (!CrowdStrikeFalconConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Enter the client ID and the secret of the CrowdStrike API client first.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $steps = self::synchronize(CrowdStrikeFalconConfig::client());
        $errors = array_filter(
            array_column($steps, 'error'),
            static fn (string $error): bool => $error !== '' && $error !== self::SKIPPED
        );
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('CrowdStrike Falcon read: %1$d new alert(s) to review, %2$d host(s).', 'grcmanager'),
            $steps['alerts']['new'],
            $steps['devices']['items']
        )), false, $errors === [] ? INFO : WARNING);
        foreach (array_unique($errors) as $error) {
            Session::addMessageAfterRedirect(htmlescape(self::errorLabel($error)), false, WARNING);
        }
    }

    /**
     * Message lisible d'un code d'erreur (jamais le secret ni le jeton).
     */
    public static function errorLabel(string $error): string
    {
        return match ($error) {
            CrowdStrikeFalconClient::ERROR_UNAUTHORIZED => __(
                'CrowdStrike refused the API client: check the client ID, the secret and the cloud.',
                'grcmanager'
            ),
            CrowdStrikeFalconClient::ERROR_FORBIDDEN    => __(
                'The CrowdStrike API client is not allowed to read this information (403): give it the read '
                    . 'scopes Hosts and Alerts.',
                'grcmanager'
            ),
            CrowdStrikeFalconClient::ERROR_NOT_FOUND    => __(
                'This information is not available for this CrowdStrike account (404).',
                'grcmanager'
            ),
            CrowdStrikeFalconClient::ERROR_RATE_LIMITED => __(
                'CrowdStrike limits the number of requests (429): the next run resumes where this one stopped.',
                'grcmanager'
            ),
            CrowdStrikeFalconClient::ERROR_UNREACHABLE  => __(
                'The CrowdStrike API could not be reached: check the outgoing connections of the GLPI server '
                    . '(HTTPS, port 443) and its proxy.',
                'grcmanager'
            ),
            CrowdStrikeFalconClient::ERROR_INTERNAL     => __(
                'The address of the CrowdStrike API was refused as an internal address: check the DNS of the '
                    . 'GLPI server.',
                'grcmanager'
            ),
            CrowdStrikeFalconClient::ERROR_INVALID      => __(
                'The CrowdStrike API sent an unexpected answer.',
                'grcmanager'
            ),
            CrowdStrikeFalconClient::ERROR_UNAVAILABLE  => __(
                'The CrowdStrike API is unavailable: the next run tries again.',
                'grcmanager'
            ),
            CrowdStrikeFalconClient::ERROR_CLOUD        => __(
                'Choose the cloud of your CrowdStrike Falcon account.',
                'grcmanager'
            ),
            self::SKIPPED                               => __(
                'Not read during this run: an earlier step stopped it.',
                'grcmanager'
            ),
            ''                                          => '',
            default                                     => __('The CrowdStrike API returned an error.', 'grcmanager'),
        };
    }

    /**
     * Clouds proposés (codes de la documentation) et leur libellé.
     *
     * @return array<string, string>
     */
    public static function cloudLabels(): array
    {
        return [
            'us-1'     => __('US-1 (United States)', 'grcmanager'),
            'us-2'     => __('US-2 (United States)', 'grcmanager'),
            'eu-1'     => __('EU-1 (Europe)', 'grcmanager'),
            'us-gov-1' => __('US-GOV-1 (US government)', 'grcmanager'),
        ];
    }

    /**
     * Données du bloc de réglage. Le secret n'y figure jamais : seulement sa présence.
     *
     * @return array<string, mixed>
     */
    public static function configData(): array
    {
        $task = new CronTask();
        $hasTask = $task->getFromDBbyName(self::class, self::CRON_NAME);

        return [
            'enabled'         => CrowdStrikeFalconConfig::isEnabled(),
            'configured'      => CrowdStrikeFalconConfig::isConfigured(),
            'cloud'           => CrowdStrikeFalconConfig::cloud(),
            'clouds'          => self::cloudLabels(),
            'client_id'       => CrowdStrikeFalconConfig::clientId(),
            'has_secret'      => CrowdStrikeFalconConfig::hasSecret(),
            'entities_id'     => CrowdStrikeFalconConfig::entityId(),
            'timeout'         => CrowdStrikeFalconConfig::timeout(),
            'timeout_min'     => CrowdStrikeFalconClient::MIN_TIMEOUT,
            'timeout_max'     => CrowdStrikeFalconClient::MAX_TIMEOUT,
            'timeout_default' => CrowdStrikeFalconClient::TIMEOUT,
            'active_days'     => CrowdStrikeFalconConfig::ACTIVE_DAYS,
            'last_run'        => CrowdStrikeFalconConfig::lastRun(),
            'checks'          => CrowdStrikeFalconConfig::checks(),
            'cron_url'        => $hasTask ? CronTask::getFormURLWithID($task->getID()) : '',
            'cron_active'     => $hasTask && (int) $task->fields['state'] !== CronTask::STATE_DISABLE,
            'step_labels'     => self::getStepLabels(),
            'error_labels'    => self::errorLabels(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getStepLabels(): array
    {
        return [
            'devices' => __('Hosts', 'grcmanager'),
            'alerts'  => __('Alerts', 'grcmanager'),
        ];
    }
}
