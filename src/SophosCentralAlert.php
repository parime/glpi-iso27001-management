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

namespace GlpiPlugin\Grcmanager;

use CronTask;
use GlpiPlugin\Grcmanager\Compat\Base\SophosCentralAlertBase;
use GlpiPlugin\Grcmanager\Install\SophosCentralTables;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrProposalWorkflow;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralClient;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralConfig;
use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralParser;
use Session;

/**
 * Issue #850 : connecteur Sophos Central en lecture seule, sur le modèle de SentinelOne (#707).
 *
 * La tâche automatique (désactivée par défaut) lit les postes protégés (rapprochés des ordinateurs
 * GLPI, avec leur état de protection) et les nouvelles alertes de détection. Les alertes ne
 * deviennent JAMAIS des incidents d'elles-mêmes : elles sont proposées dans l'écran de l'import
 * EDR (Assistance > Incidents de sécurité), où l'analyste les transforme en incidents ou les
 * écarte (circuit commun EdrProposalWorkflow). Rien n'est jamais écrit vers Sophos Central.
 *
 * Sources de la documentation officielle : voir SophosCentralClient et SophosCentralParser.
 */
class SophosCentralAlert extends SophosCentralAlertBase
{
    use EdrProposalWorkflow;

    public const RIGHTNAME = 'plugin_grcmanager_securityincident';

    public const STATUS_PENDING = 'pending';
    public const STATUS_IMPORTED = 'imported';
    public const STATUS_IGNORED = 'ignored';

    public const AGENTS_TABLE = SophosCentralTables::ENDPOINTS;

    public const CRON_NAME = 'sophoscentral';

    /** Liste non lue pendant ce passage (une liste précédente l'a arrêté). */
    public const SKIPPED = 'skipped';

    /** Codes d'erreur affichables (bilan du dernier passage). */
    public const ERROR_CODES = [
        SophosCentralClient::ERROR_UNAUTHORIZED, SophosCentralClient::ERROR_FORBIDDEN,
        SophosCentralClient::ERROR_NOT_FOUND, SophosCentralClient::ERROR_RATE_LIMITED,
        SophosCentralClient::ERROR_UNREACHABLE, SophosCentralClient::ERROR_INTERNAL,
        SophosCentralClient::ERROR_INVALID, SophosCentralClient::ERROR_STATUS,
        SophosCentralClient::ERROR_NOT_TENANT, SophosCentralClient::ERROR_REGION, self::SKIPPED,
    ];

    /** Propositions affichées au plus dans l'écran de vérification. */
    public const MAX_SHOWN = 200;

    /** Erreurs qui arrêtent le passage (l'autre liste ne répondrait pas mieux). */
    private const BLOCKING_ERRORS = [
        SophosCentralClient::ERROR_UNAUTHORIZED, SophosCentralClient::ERROR_RATE_LIMITED,
        SophosCentralClient::ERROR_UNREACHABLE, SophosCentralClient::ERROR_INTERNAL,
        SophosCentralClient::ERROR_NOT_TENANT, SophosCentralClient::ERROR_REGION,
    ];

    public static function getTable($classname = null)
    {
        return SophosCentralTables::ALERTS;
    }

    public static function getTypeName($nb = 0)
    {
        return __('Sophos Central alerts', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-search';
    }

    public static function defaultEntityId(): int
    {
        return SophosCentralConfig::entityId();
    }

    public static function importSource(): string
    {
        return 'Sophos Central API';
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
                'Sophos Central: reads the protected computers and new alerts (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronSophoscentral(CronTask $task): int
    {
        if (!SophosCentralConfig::isEnabled() || !SophosCentralConfig::isConfigured()) {
            return 0;
        }
        $steps = self::synchronize(SophosCentralConfig::client());
        $volume = 0;
        foreach ($steps as $name => $step) {
            $volume += $step['items'];
            if ($step['error'] !== '') {
                // Code d'erreur et libellé seulement : ni secret, ni jeton.
                $task->log(sprintf('Sophos Central %s: %s', $name, self::errorLabel($step['error'])));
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
    public static function synchronize(SophosCentralClient $client): array
    {
        $steps = [];
        $stop = false;
        foreach (['endpoints', 'alerts'] as $list) {
            if ($stop) {
                $steps[$list] = ['items' => 0, 'new' => 0, 'complete' => false, 'error' => self::SKIPPED];
                continue;
            }
            $steps[$list] = $list === 'endpoints' ? self::syncEndpoints($client) : self::syncAlerts($client);
            $stop = in_array($steps[$list]['error'], self::BLOCKING_ERRORS, true);
        }
        SophosCentralConfig::setLastRun($steps);

        return $steps;
    }

    /**
     * Postes protégés, rapprochés des ordinateurs GLPI. Liste complète : les postes disparus de la
     * console sont oubliés ; interrompue : rien n'est retiré.
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncEndpoints(SophosCentralClient $client): array
    {
        global $DB;

        $seen = [];
        $new = 0;
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $activeSince = date('Y-m-d H:i:s', strtotime($now) - SophosCentralConfig::ACTIVE_DAYS * 86400);
        $onItems = static function (array $items) use (&$seen, &$new, $DB, $now, $activeSince): void {
            foreach ($items as $item) {
                $endpoint = SophosCentralParser::endpoint($item);
                if ($endpoint === null) {
                    continue;
                }
                $computerId = self::matchComputer($endpoint['computer_name'], $endpoint['serial']);
                $lastSeen = EdrCsvImport::parseDate($endpoint['last_seen']);
                $row = [
                    'endpoint_id'       => $endpoint['endpoint_id'],
                    'computer_name'     => $endpoint['computer_name'],
                    'serial'            => $endpoint['serial'],
                    'os'                => $endpoint['os'],
                    'type'              => $endpoint['type'],
                    'health'            => $endpoint['health'],
                    'threats_health'    => $endpoint['threats_health'],
                    'services_health'   => $endpoint['services_health'],
                    'tamper_protection' => $endpoint['tamper_protection'] === null
                        ? null : ($endpoint['tamper_protection'] ? 1 : 0),
                    'agent_version'     => $endpoint['agent_version'],
                    'products'          => $endpoint['products'],
                    'is_active'         => $lastSeen !== null && strcmp($lastSeen, $activeSince) >= 0 ? 1 : 0,
                    'last_seen'         => $lastSeen,
                    'computers_id'      => $computerId,
                    'entities_id'       => self::entityFor($computerId),
                    'date_mod'          => $now,
                ];
                $existing = $DB->request([
                    'SELECT' => ['id'],
                    'FROM'   => self::AGENTS_TABLE,
                    'WHERE'  => ['endpoint_id' => $endpoint['endpoint_id']],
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
        $fetch = $client->fetchAll('endpoints', [], $onItems);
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
     * Nouvelles alertes de détection depuis la dernière lecture (paramètre « from », inclusif),
     * gardées comme propositions. La documentation ne garantit pas d'ordre : la date de reprise
     * n'avance que si la liste a été lue en entier ; une alerte déjà connue n'est pas reprise.
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncAlerts(SophosCentralClient $client): array
    {
        $since = SophosCentralConfig::alertsSince();
        $latest = $since;
        $new = 0;
        $fetch = $client->fetchAll(
            'alerts',
            ['from' => $since],
            static function (array $items) use (&$latest, &$new): void {
                foreach ($items as $item) {
                    $raised = is_array($item) && is_string($item['raisedAt'] ?? null)
                        ? SophosCentralParser::apiDate($item['raisedAt']) : '';
                    if ($raised !== '' && strcmp($raised, $latest) > 0) {
                        $latest = $raised;
                    }
                    $proposal = SophosCentralParser::alert($item);
                    if ($proposal !== null) {
                        $new += self::propose($proposal) ? 1 : 0;
                    }
                }
            }
        );
        if ($fetch['complete'] && $latest !== $since) {
            SophosCentralConfig::setAlertsSince($latest);
        }

        return [
            'items'    => $fetch['items'],
            'new'      => $new,
            'complete' => $fetch['complete'],
            'error'    => $fetch['error'],
        ];
    }

    /**
     * Enregistre une proposition si son identifiant est inconnu (ici ou dans l'import EDR).
     *
     * @param array<string, string> $proposal
     */
    public static function propose(array $proposal): bool
    {
        global $DB;

        $alertId = mb_substr($proposal['alert_id'], 0, 64);
        if (
            countElementsInTable(self::getTable(), ['external_id' => $alertId]) > 0
            || countElementsInTable(SecurityIncidentEdrImport::getAlertsTable(), ['alert_id' => $alertId]) > 0
        ) {
            return false;
        }
        $computerId = self::computerOfEndpoint($proposal['agent_id']);
        if ($computerId === 0) {
            $computerId = self::matchComputer($proposal['hostname'], '');
        }
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        return $DB->insert(self::getTable(), [
            'external_id'   => $alertId,
            'kind'          => 'alert',
            'name'          => mb_substr(
                $proposal['title'] !== '' ? $proposal['title'] : 'Sophos Central: ' . $proposal['hostname'],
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

    /** Ordinateur d'un poste Sophos (managedAgent.id d'une alerte = id du poste). */
    private static function computerOfEndpoint(string $endpointId): int
    {
        global $DB;

        if ($endpointId === '') {
            return 0;
        }
        $row = $DB->request([
            'SELECT' => ['computers_id'],
            'FROM'   => self::AGENTS_TABLE,
            'WHERE'  => ['endpoint_id' => $endpointId],
        ])->current();

        return (int) ($row['computers_id'] ?? 0);
    }

    /** Le connecteur a déjà lu quelque chose : ses données peuvent servir de preuve. */
    public static function hasData(): bool
    {
        global $DB;

        return SophosCentralConfig::isConfigured()
            && $DB->tableExists(self::AGENTS_TABLE)
            && SophosCentralConfig::lastRun() !== null;
    }

    /**
     * Couverture et état de protection du parc visible (ordinateurs des entités actives), d'après
     * la dernière lecture : null si le connecteur n'a encore rien lu.
     *
     * @return array{agents: int, active: int, covered: int, computers: int, rate: float|null,
     *     unhealthy: int, tamper_off: int, updated: string}|null
     */
    public static function coverage(): ?array
    {
        global $DB;

        if (!self::hasData()) {
            return null;
        }
        $total = 0;
        $active = 0;
        $unhealthy = 0;
        $tamperOff = 0;
        $covered = [];
        $updated = '';
        $request = [
            'SELECT' => ['is_active', 'computers_id', 'health', 'tamper_protection', 'date_mod'],
            'FROM'   => self::AGENTS_TABLE,
        ];
        foreach ($DB->request($request) as $row) {
            $total++;
            $updated = max($updated, (string) $row['date_mod']);
            if (in_array((string) $row['health'], ['bad', 'suspicious'], true)) {
                $unhealthy++;
            }
            if ($row['tamper_protection'] !== null && (int) $row['tamper_protection'] === 0) {
                $tamperOff++;
            }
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
        ) + ['unhealthy' => $unhealthy, 'tamper_off' => $tamperOff, 'updated' => $updated];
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
        if (!SophosCentralConfig::isConfigured() && $pending['total'] === 0) {
            return null;
        }
        $run = SophosCentralConfig::lastRun();
        $canEditConfig = (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE);

        return [
            'prefix'       => 'sophos',
            'anchor'       => 'grc-sophos-review',
            'vendor'       => 'Sophos Central',
            'labels'       => [
                'title'       => __('Sophos Central alerts to review', 'grcmanager'),
                'empty'       => __('No Sophos Central alert waiting for review.', 'grcmanager'),
                'intro'       => __(
                    'Tick the alerts that deserve a security incident: each one becomes an incident with its '
                        . 'computer and its category. Sophos does not give any MITRE ATT&CK technique in this list: '
                        . 'add it on the incident if needed. The others can be set aside. Nothing is changed in '
                        . 'Sophos Central.',
                    'grcmanager'
                ),
                'agent_name'  => __('Computer name in Sophos Central', 'grcmanager'),
            ],
            'rows'         => self::reviewRows($pending['rows']),
            'total'        => $pending['total'],
            'enabled'      => SophosCentralConfig::isEnabled(),
            'last_run'     => $run['date'] ?? '',
            'kinds'        => ['alert' => __('Alert', 'grcmanager')],
            'severities'   => \PluginGrcmanagerSecurityIncident::getSeverities(),
            'can_import'   => SecurityIncidentEdrImport::canImport(),
            'config_url'   => $canEditConfig ? Config\ConfigTabs::anchorUrl('grc-sophos-central') : '',
            'can_fetch'    => $canEditConfig && SophosCentralConfig::isConfigured(),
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
        if (!SophosCentralConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Enter the client ID and the client secret of the Sophos Central API first.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $steps = self::synchronize(SophosCentralConfig::client());
        $errors = array_filter(
            array_column($steps, 'error'),
            static fn (string $error): bool => $error !== '' && $error !== self::SKIPPED
        );
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Sophos Central read: %1$d new alert(s) to review, %2$d protected computer(s).', 'grcmanager'),
            $steps['alerts']['new'],
            $steps['endpoints']['items']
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
            SophosCentralClient::ERROR_UNAUTHORIZED => __(
                'Sophos Central refused the API credentials (401): check the client ID and secret, and that '
                    . 'the credentials have not expired.',
                'grcmanager'
            ),
            SophosCentralClient::ERROR_FORBIDDEN    => __(
                'The API credentials are not allowed to read this information (403): give them the '
                    . 'Service Principal Read-Only role.',
                'grcmanager'
            ),
            SophosCentralClient::ERROR_NOT_FOUND    => __(
                'This information is not available for this Sophos Central account (404).',
                'grcmanager'
            ),
            SophosCentralClient::ERROR_RATE_LIMITED => __(
                'Sophos Central limits the number of requests (429): the next run resumes where this one stopped.',
                'grcmanager'
            ),
            SophosCentralClient::ERROR_UNREACHABLE  => __(
                'Sophos Central could not be reached: check the outgoing connections of the GLPI server and '
                    . 'its proxy.',
                'grcmanager'
            ),
            SophosCentralClient::ERROR_INTERNAL     => __(
                'The address of Sophos Central was refused as an internal address: check the DNS of the GLPI '
                    . 'server.',
                'grcmanager'
            ),
            SophosCentralClient::ERROR_INVALID      => __('Sophos Central sent an unexpected answer.', 'grcmanager'),
            SophosCentralClient::ERROR_NOT_TENANT   => __(
                'These API credentials belong to a partner or an organization: create them in the Sophos '
                    . 'Central account of the company itself (tenant).',
                'grcmanager'
            ),
            SophosCentralClient::ERROR_REGION       => __(
                'Sophos Central did not give a known data region address: nothing was read.',
                'grcmanager'
            ),
            self::SKIPPED                           => __(
                'Not read during this run: an earlier step stopped it.',
                'grcmanager'
            ),
            ''                                      => '',
            default                                 => __('Sophos Central returned an error.', 'grcmanager'),
        };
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
            'enabled'         => SophosCentralConfig::isEnabled(),
            'configured'      => SophosCentralConfig::isConfigured(),
            'client_id'       => SophosCentralConfig::clientId(),
            'has_secret'      => SophosCentralConfig::hasSecret(),
            'entities_id'     => SophosCentralConfig::entityId(),
            'timeout'         => SophosCentralConfig::timeout(),
            'timeout_min'     => SophosCentralClient::MIN_TIMEOUT,
            'timeout_max'     => SophosCentralClient::MAX_TIMEOUT,
            'timeout_default' => SophosCentralClient::TIMEOUT,
            'active_days'     => SophosCentralConfig::ACTIVE_DAYS,
            'role'            => SophosCentralClient::ROLE,
            'last_run'        => SophosCentralConfig::lastRun(),
            'checks'          => SophosCentralConfig::checks(),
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
            'endpoints' => __('Protected computers', 'grcmanager'),
            'alerts'    => __('Alerts', 'grcmanager'),
        ];
    }
}
