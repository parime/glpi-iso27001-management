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
use GlpiPlugin\Grcmanager\Compat\Base\EsetProtectAlertBase;
use GlpiPlugin\Grcmanager\Install\EsetProtectTables;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidence;
use GlpiPlugin\Grcmanager\Services\Control\WazuhEvidenceProvider;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrProposalWorkflow;
use GlpiPlugin\Grcmanager\Services\Incident\EdrCsvImport;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectClient;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectConfig;
use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectParser;
use Session;

/**
 * Issue #850 : connecteur ESET PROTECT (ESET Connect) en lecture seule, sur le modèle de
 * SentinelOne (#707) et de Sophos Central.
 *
 * La tâche automatique (désactivée par défaut) lit les postes gérés (rapprochés des ordinateurs
 * GLPI, avec leur état de fonctionnement) et les nouvelles détections. Les détections ne deviennent
 * JAMAIS des incidents d'elles-mêmes : elles sont proposées dans l'écran de l'import EDR
 * (Assistance > Incidents de sécurité), où l'analyste les transforme en incidents ou les écarte
 * (circuit commun EdrProposalWorkflow). Rien n'est jamais écrit vers ESET PROTECT.
 *
 * Sources de la documentation officielle : voir EsetProtectClient et EsetProtectParser.
 */
class EsetProtectAlert extends EsetProtectAlertBase
{
    use EdrProposalWorkflow;

    public const RIGHTNAME = 'plugin_grcmanager_securityincident';

    public const STATUS_PENDING = 'pending';
    public const STATUS_IMPORTED = 'imported';
    public const STATUS_IGNORED = 'ignored';

    public const AGENTS_TABLE = EsetProtectTables::DEVICES;

    public const CRON_NAME = 'esetprotect';

    /** Liste non lue pendant ce passage (une liste précédente l'a arrêté). */
    public const SKIPPED = 'skipped';

    /** Codes d'erreur affichables (bilan du dernier passage). */
    public const ERROR_CODES = [
        EsetProtectClient::ERROR_UNAUTHORIZED, EsetProtectClient::ERROR_FORBIDDEN,
        EsetProtectClient::ERROR_NOT_FOUND, EsetProtectClient::ERROR_RATE_LIMITED,
        EsetProtectClient::ERROR_UNREACHABLE, EsetProtectClient::ERROR_INTERNAL,
        EsetProtectClient::ERROR_INVALID, EsetProtectClient::ERROR_STATUS,
        EsetProtectClient::ERROR_UNAVAILABLE, EsetProtectClient::ERROR_PENDING,
        EsetProtectClient::ERROR_REGION, self::SKIPPED,
    ];

    /** Propositions affichées au plus dans l'écran de vérification. */
    public const MAX_SHOWN = 200;

    /** Erreurs qui arrêtent le passage (l'autre liste ne répondrait pas mieux). */
    private const BLOCKING_ERRORS = [
        EsetProtectClient::ERROR_UNAUTHORIZED, EsetProtectClient::ERROR_RATE_LIMITED,
        EsetProtectClient::ERROR_UNREACHABLE, EsetProtectClient::ERROR_INTERNAL,
        EsetProtectClient::ERROR_REGION, EsetProtectClient::ERROR_UNAVAILABLE,
    ];

    public static function getTable($classname = null)
    {
        return EsetProtectTables::ALERTS;
    }

    public static function getTypeName($nb = 0)
    {
        return __('ESET PROTECT detections', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-shield-search';
    }

    public static function defaultEntityId(): int
    {
        return EsetProtectConfig::entityId();
    }

    public static function importSource(): string
    {
        return 'ESET Connect API';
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
                'ESET PROTECT: reads the managed computers and new detections (read only)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronEsetprotect(CronTask $task): int
    {
        if (!EsetProtectConfig::isEnabled() || !EsetProtectConfig::isConfigured()) {
            return 0;
        }
        $steps = self::synchronize(EsetProtectConfig::client());
        $volume = 0;
        foreach ($steps as $name => $step) {
            $volume += $step['items'];
            if ($step['error'] !== '') {
                // Code d'erreur et libellé seulement : ni mot de passe, ni jeton.
                $task->log(sprintf('ESET PROTECT %s: %s', $name, self::errorLabel($step['error'])));
            }
        }
        $task->addVolume($volume);

        return $volume > 0 ? 1 : 0;
    }

    /**
     * Un passage complet : postes, puis détections. Bilan par liste, gardé dans la configuration.
     *
     * @return array<string, array{items: int, new: int, complete: bool, error: string}>
     */
    public static function synchronize(EsetProtectClient $client): array
    {
        $steps = [];
        $stop = false;
        foreach (['devices', 'detections'] as $list) {
            if ($stop) {
                $steps[$list] = ['items' => 0, 'new' => 0, 'complete' => false, 'error' => self::SKIPPED];
                continue;
            }
            $steps[$list] = $list === 'devices' ? self::syncDevices($client) : self::syncDetections($client);
            $stop = in_array($steps[$list]['error'], self::BLOCKING_ERRORS, true);
        }
        EsetProtectConfig::setLastRun($steps);

        return $steps;
    }

    /**
     * Postes gérés, rapprochés des ordinateurs GLPI. Liste complète : les postes disparus de la
     * console sont oubliés ; interrompue : rien n'est retiré. Un poste est actif s'il est inscrit
     * (enrollmentStatus ni « pending » ni « failed ») et synchronisé dans les ACTIVE_DAYS derniers
     * jours.
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncDevices(EsetProtectClient $client): array
    {
        global $DB;

        $seen = [];
        $new = 0;
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $activeSince = date('Y-m-d H:i:s', strtotime($now) - EsetProtectConfig::ACTIVE_DAYS * 86400);
        $onItems = static function (array $items) use (&$seen, &$new, $DB, $now, $activeSince): void {
            foreach ($items as $item) {
                $device = EsetProtectParser::device($item);
                if ($device === null) {
                    continue;
                }
                $computerId = self::matchComputer($device['computer_name'], $device['serial']);
                if ($computerId === 0 && $device['display_name'] !== $device['computer_name']) {
                    $computerId = self::matchComputer($device['display_name'], '');
                }
                $lastSeen = EdrCsvImport::parseDate($device['last_sync']);
                $enrolled = !in_array($device['enrollment'], ['pending', 'failed'], true);
                $row = [
                    'device_uuid'   => $device['device_uuid'],
                    'computer_name' => $device['computer_name'],
                    'display_name'  => $device['display_name'],
                    'serial'        => $device['serial'],
                    'os'            => $device['os'],
                    'functionality' => $device['functionality'],
                    'problems'      => $device['problems'],
                    'enrollment'    => $device['enrollment'],
                    'is_muted'      => $device['muted'] ? 1 : 0,
                    'components'    => $device['components'],
                    'is_active'     => $enrolled && $lastSeen !== null && strcmp($lastSeen, $activeSince) >= 0 ? 1 : 0,
                    'last_seen'     => $lastSeen,
                    'computers_id'  => $computerId,
                    'entities_id'   => self::entityFor($computerId),
                    'date_mod'      => $now,
                ];
                $existing = $DB->request([
                    'SELECT' => ['id'],
                    'FROM'   => self::AGENTS_TABLE,
                    'WHERE'  => ['device_uuid' => $device['device_uuid']],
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
        $fetch = $client->fetchAll('devices', [], $onItems);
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
     * Nouvelles détections depuis la dernière lecture (startTime, inclusif), gardées comme
     * propositions. La documentation ne garantit pas d'ordre : la date de reprise n'avance que si
     * la liste a été lue en entier ; une détection déjà connue n'est pas reprise.
     *
     * @return array{items: int, new: int, complete: bool, error: string}
     */
    public static function syncDetections(EsetProtectClient $client): array
    {
        $since = EsetProtectConfig::detectionsSince();
        $latest = $since;
        $new = 0;
        $fetch = $client->fetchAll(
            'detections',
            ['startTime' => $since],
            static function (array $items) use (&$latest, &$new): void {
                foreach ($items as $item) {
                    $occurred = is_string($item['occurTime'] ?? null)
                        ? EsetProtectParser::apiDate($item['occurTime']) : '';
                    if ($occurred !== '' && strcmp($occurred, $latest) > 0) {
                        $latest = $occurred;
                    }
                    $proposal = EsetProtectParser::detection($item);
                    if ($proposal !== null) {
                        $new += self::propose($proposal) ? 1 : 0;
                    }
                }
            }
        );
        if ($fetch['complete'] && $latest !== $since) {
            EsetProtectConfig::setDetectionsSince($latest);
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
     * du poste vient de la liste des postes (la détection ne donne que context.deviceUuid).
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
        $device = self::deviceOf($proposal['agent_id']);
        $proposal['hostname'] = $device['computer_name'];
        $computerId = $device['computers_id'];
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        return $DB->insert(self::getTable(), [
            'external_id'   => $alertId,
            'kind'          => 'alert',
            'name'          => mb_substr(
                $proposal['title'] !== '' ? $proposal['title'] : 'ESET PROTECT: ' . $proposal['hostname'],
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
     * Nom et ordinateur GLPI d'un poste ESET (context.deviceUuid d'une détection = uuid du poste).
     *
     * @return array{computer_name: string, computers_id: int}
     */
    private static function deviceOf(string $deviceUuid): array
    {
        global $DB;

        $row = $deviceUuid === '' ? null : $DB->request([
            'SELECT' => ['computer_name', 'computers_id'],
            'FROM'   => self::AGENTS_TABLE,
            'WHERE'  => ['device_uuid' => $deviceUuid],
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

        return EsetProtectConfig::isConfigured()
            && $DB->tableExists(self::AGENTS_TABLE)
            && EsetProtectConfig::lastRun() !== null;
    }

    /**
     * Couverture et état des postes du parc visible (ordinateurs des entités actives), d'après la
     * dernière lecture : null si le connecteur n'a encore rien lu. « required » et « recommended » :
     * postes dont ESET PROTECT signale un problème critique ou à traiter ; « not_enrolled » :
     * postes connus de la console mais pas (encore) gérés.
     *
     * @return array{agents: int, active: int, covered: int, computers: int, rate: float|null,
     *     required: int, recommended: int, not_enrolled: int, updated: string}|null
     */
    public static function coverage(): ?array
    {
        global $DB;

        if (!self::hasData()) {
            return null;
        }
        $total = 0;
        $active = 0;
        $required = 0;
        $recommended = 0;
        $notEnrolled = 0;
        $covered = [];
        $updated = '';
        $request = [
            'SELECT' => ['is_active', 'computers_id', 'functionality', 'enrollment', 'date_mod'],
            'FROM'   => self::AGENTS_TABLE,
        ];
        foreach ($DB->request($request) as $row) {
            $total++;
            $updated = max($updated, (string) $row['date_mod']);
            $required += (string) $row['functionality'] === 'required' ? 1 : 0;
            $recommended += (string) $row['functionality'] === 'recommended' ? 1 : 0;
            $notEnrolled += in_array((string) $row['enrollment'], ['pending', 'failed'], true) ? 1 : 0;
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
            'required'     => $required,
            'recommended'  => $recommended,
            'not_enrolled' => $notEnrolled,
            'updated'      => $updated,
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
        if (!EsetProtectConfig::isConfigured() && $pending['total'] === 0) {
            return null;
        }
        $run = EsetProtectConfig::lastRun();
        $canEditConfig = (bool) Session::haveRight(Install\Installer::RIGHT_NAME, UPDATE);

        return [
            'prefix'       => 'eset',
            'anchor'       => 'grc-eset-review',
            'vendor'       => 'ESET PROTECT',
            'labels'       => [
                'title'       => __('ESET PROTECT detections to review', 'grcmanager'),
                'empty'       => __('No ESET PROTECT detection waiting for review.', 'grcmanager'),
                'intro'       => __(
                    'Tick the detections that deserve a security incident: each one becomes an incident with its '
                        . 'computer and its category. ESET does not give any MITRE ATT&CK technique in this list: '
                        . 'add it on the incident if needed. The others can be set aside. Nothing is changed in '
                        . 'ESET PROTECT.',
                    'grcmanager'
                ),
                'agent_name'  => __('Computer name in ESET PROTECT', 'grcmanager'),
            ],
            'rows'         => self::reviewRows($pending['rows']),
            'total'        => $pending['total'],
            'enabled'      => EsetProtectConfig::isEnabled(),
            'last_run'     => $run['date'] ?? '',
            'kinds'        => ['alert' => __('Detection', 'grcmanager')],
            'severities'   => \PluginGrcmanagerSecurityIncident::getSeverities(),
            'can_import'   => SecurityIncidentEdrImport::canImport(),
            'config_url'   => $canEditConfig ? Config\ConfigTabs::anchorUrl('grc-eset-protect') : '',
            'can_fetch'    => $canEditConfig && EsetProtectConfig::isConfigured(),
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
        if (!EsetProtectConfig::isConfigured()) {
            Session::addMessageAfterRedirect(htmlescape(__(
                'Enter the email and the password of the ESET API user first.',
                'grcmanager'
            )), false, ERROR);

            return;
        }
        $steps = self::synchronize(EsetProtectConfig::client());
        $errors = array_filter(
            array_column($steps, 'error'),
            static fn (string $error): bool => $error !== '' && $error !== self::SKIPPED
        );
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('ESET PROTECT read: %1$d new detection(s) to review, %2$d managed computer(s).', 'grcmanager'),
            $steps['detections']['new'],
            $steps['devices']['items']
        )), false, $errors === [] ? INFO : WARNING);
        foreach (array_unique($errors) as $error) {
            Session::addMessageAfterRedirect(htmlescape(self::errorLabel($error)), false, WARNING);
        }
    }

    /**
     * Message lisible d'un code d'erreur (jamais le mot de passe ni le jeton).
     */
    public static function errorLabel(string $error): string
    {
        return match ($error) {
            EsetProtectClient::ERROR_UNAUTHORIZED => __(
                'ESET refused the API user (401): check the email, the password, the region and that '
                    . 'Integrations is turned on for this user.',
                'grcmanager'
            ),
            EsetProtectClient::ERROR_FORBIDDEN    => __(
                'The ESET API user is not allowed to read this information (403): give it read access to the '
                    . 'computers (Groups & Computers: Read).',
                'grcmanager'
            ),
            EsetProtectClient::ERROR_NOT_FOUND    => __(
                'This information is not available for this ESET account (404).',
                'grcmanager'
            ),
            EsetProtectClient::ERROR_RATE_LIMITED => __(
                'ESET Connect limits the number of requests (429): the next run resumes where this one stopped.',
                'grcmanager'
            ),
            EsetProtectClient::ERROR_UNREACHABLE  => __(
                'ESET Connect could not be reached: check the outgoing connections of the GLPI server '
                    . '(HTTPS, port 443) and its proxy.',
                'grcmanager'
            ),
            EsetProtectClient::ERROR_INTERNAL     => __(
                'The address of ESET Connect was refused as an internal address: check the DNS of the GLPI server.',
                'grcmanager'
            ),
            EsetProtectClient::ERROR_INVALID      => __('ESET Connect sent an unexpected answer.', 'grcmanager'),
            EsetProtectClient::ERROR_UNAVAILABLE  => __(
                'ESET Connect is unavailable or under maintenance: the next run tries again.',
                'grcmanager'
            ),
            EsetProtectClient::ERROR_PENDING      => __(
                'ESET Connect is still preparing the answer: the next run tries again.',
                'grcmanager'
            ),
            EsetProtectClient::ERROR_REGION       => __(
                'Choose the region of your ESET PROTECT account.',
                'grcmanager'
            ),
            self::SKIPPED                         => __(
                'Not read during this run: an earlier step stopped it.',
                'grcmanager'
            ),
            ''                                    => '',
            default                               => __('ESET Connect returned an error.', 'grcmanager'),
        };
    }

    /**
     * Régions proposées (codes de la documentation) et leur libellé.
     *
     * @return array<string, string>
     */
    public static function regionLabels(): array
    {
        return [
            'eu'  => __('Europe (EU)', 'grcmanager'),
            'de'  => __('Germany (DE)', 'grcmanager'),
            'us'  => __('United States (US)', 'grcmanager'),
            'ca'  => __('Canada (CA)', 'grcmanager'),
            'jpn' => __('Japan (JPN)', 'grcmanager'),
        ];
    }

    /**
     * Données du bloc de réglage. Le mot de passe n'y figure jamais : seulement sa présence.
     *
     * @return array<string, mixed>
     */
    public static function configData(): array
    {
        $task = new CronTask();
        $hasTask = $task->getFromDBbyName(self::class, self::CRON_NAME);

        return [
            'enabled'         => EsetProtectConfig::isEnabled(),
            'configured'      => EsetProtectConfig::isConfigured(),
            'region'          => EsetProtectConfig::region(),
            'regions'         => self::regionLabels(),
            'username'        => EsetProtectConfig::username(),
            'has_password'    => EsetProtectConfig::hasPassword(),
            'entities_id'     => EsetProtectConfig::entityId(),
            'timeout'         => EsetProtectConfig::timeout(),
            'timeout_min'     => EsetProtectClient::MIN_TIMEOUT,
            'timeout_max'     => EsetProtectClient::MAX_TIMEOUT,
            'timeout_default' => EsetProtectClient::TIMEOUT,
            'active_days'     => EsetProtectConfig::ACTIVE_DAYS,
            'last_run'        => EsetProtectConfig::lastRun(),
            'checks'          => EsetProtectConfig::checks(),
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
            'devices'    => __('Managed computers', 'grcmanager'),
            'detections' => __('Detections', 'grcmanager'),
        ];
    }
}
