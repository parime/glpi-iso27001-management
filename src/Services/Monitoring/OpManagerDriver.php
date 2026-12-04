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

namespace GlpiPlugin\Grcmanager\Services\Monitoring;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #1254 : pilote ManageEngine OpManager du module « Supervision (NMS) », en LECTURE SEULE.
 *
 * OpManager est un produit payant, absent du laboratoire : ce pilote est écrit uniquement d'après la
 * documentation officielle de l'API REST, sans rien deviner.
 * - Authentification, activation de l'API, codes 401, 403 et 429, pagination de listDevices v2 :
 *   https://www.manageengine.com/network-monitoring/help/restapi/rest-api-opmanager-v2.html
 * - Spécification OpenAPI officielle « OpManager External APIs » 2.0 (opérations listDevicesV2 et
 *   listAlarms, paramètres, schémas DeviceRow et ErrorResponse, réponses d'exemple) :
 *   https://www.manageengine.com/sites/meweb/json/itom/oas.json
 *   (index : https://www.manageengine.com/network-monitoring/open-api-docs/api-doc-index.html)
 * - Référence de listDevices : https://www.manageengine.com/network-monitoring/help/restapi/devices.html
 *
 * Règles :
 * - deux appels seulement, tous deux en GET (liste fermée READ_PATHS) : GET /api/json/v2/device/listDevices
 *   et GET /api/json/alarm/listAlarms. Aucun acquittement, note, effacement ni suppression d'alarme
 *   (acknowledgeAlarm, addNotes, clearAlarm, deleteAlarm... ne sont jamais appelés) ;
 * - clé d'API envoyée dans l'en-tête « apikey » (documenté), jamais dans l'adresse, un message
 *   d'erreur ni un journal ; chiffrée avec la clé de GLPI dans la configuration ;
 * - appels par Http::send() : proxy de GLPI, redirections refusées, adresses internes seulement si
 *   l'administrateur les a autorisées, certificat TLS vérifié.
 *
 * Points NON documentés, laissés de côté (aucune supposition) :
 * - l'heure de DÉBUT d'une alarme : listAlarms ne donne que modTimeLong (dernière modification, en
 *   millisecondes d'après les réponses d'exemple). Elle sert d'heure du problème (« au moins depuis ») ;
 *   la durée d'une alarme revenue à la normale reste inconnue (pas d'heure de retour à la normale) ;
 * - l'historique des alarmes de la période : fromTime et toTime filtrent les alarmes, sans dire sur
 *   quelle date ni dans quel fuseau horaire (heure du serveur GLPI envoyée) ;
 * - la pagination de listAlarms (aucun paramètre documenté) : un seul appel, tronqué à MAX_ALARMS ;
 * - la gravité d'origine d'une alarme revenue à « Clear » (5) : gravité « non classée » ;
 * - l'acquittement : le champ « who » ne montre que « Unacknowledged » dans les exemples, il n'est
 *   pas lu (capacité désactivée) ;
 * - le numéro de série et les SLA des services : absents de ces deux appels (capacités désactivées).
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-import-type FetchResult from MonitoringDriver
 */
final class OpManagerDriver implements MonitoringDriver
{
    public const SOURCE = 'opmanager';

    public const PATH_DEVICES = '/api/json/v2/device/listDevices';
    public const PATH_ALARMS = '/api/json/alarm/listAlarms';

    /** Seuls appels envoyés : des lectures. */
    public const READ_PATHS = [self::PATH_DEVICES, self::PATH_ALARMS];

    /** Lignes par page de listDevices v2 (valeurs admises par la spécification : 1 à 999, 1000, 2000). */
    public const ROWS_PER_PAGE = 1000;

    /** Équipements et alarmes lus au plus (sur clic : la page web doit répondre). */
    public const MAX_HOSTS = 10000;
    public const MAX_ALARMS = 5000;

    public const TIMEOUT = 30;

    /** statusNum d'un équipement (schéma DeviceRow) : 4 = Service Down, 7 = Unmanaged. */
    private const DEVICE_SERVICE_DOWN = '4';
    private const DEVICE_UNMANAGED = '7';

    /** numericSeverity d'une alarme (paramètre severity de listAlarms) : 5 = Clear. */
    private const ALARM_CLEAR = 5;

    /** État d'interface « indisponible » attendu par ZabbixRules::status(). */
    private const UNAVAILABLE = 2;

    /** @var Transport */
    private Closure $transport;

    /**
     * @param string $baseUrl adresse du serveur, déjà normalisée (normalizeBaseUrl())
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $apiKey,
        ?Closure $transport = null
    ) {
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            ?string $body
        ): array {
            $error = null;
            $response = Http::send($method, $url, $headers, $error, self::TIMEOUT, $body);

            return $response + ['error' => (string) $error];
        };
    }

    /**
     * Adresse du serveur OpManager (https://hôte:port, éventuel chemin d'un mandataire), sans
     * identifiants, paramètres ni fragment ; http:// seulement si les adresses internes sont
     * autorisées. Mêmes contrôles que l'adresse de Zabbix (ZabbixRules::normalizeApiUrl()).
     */
    public static function normalizeBaseUrl(string $url, bool $allowHttp = false): ?string
    {
        $api = ZabbixRules::normalizeApiUrl($url, $allowHttp);
        if ($api === null) {
            return null;
        }

        return substr($api, 0, -strlen('/api_jsonrpc.php'));
    }

    public static function isReadPath(string $path): bool
    {
        return in_array($path, self::READ_PATHS, true);
    }

    public function source(): string
    {
        return self::SOURCE;
    }

    public function capabilities(): array
    {
        return [
            self::CAPABILITY_SLA             => false,
            self::CAPABILITY_ACKNOWLEDGEMENT => false,
            self::CAPABILITY_SERIAL          => false,
            self::CAPABILITY_RECOVERY        => false,
        ];
    }

    /**
     * Un appel GET. Refuse tout chemin hors de READ_PATHS.
     *
     * @param array<string, string|int> $query
     * @return array{result: mixed, error: string}
     */
    public function get(string $path, array $query = []): array
    {
        if (!self::isReadPath($path)) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_METHOD];
        }
        // Clé d'API de la spécification : 32 caractères hexadécimaux ; tout caractère hors de
        // [A-Za-z0-9] est refusé avant l'envoi (en-tête HTTP).
        if ($this->baseUrl === '' || preg_match('/^[A-Za-z0-9]{1,128}$/', $this->apiKey) !== 1) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_CONFIG];
        }
        $url = $this->baseUrl . $path
            . ($query !== [] ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $result = ($this->transport)('GET', $url, ['apikey' => $this->apiKey, 'Accept' => 'application/json'], null);
        $status = (int) $result['status'];
        if ($status === 0) {
            $transportError = (string) ($result['error'] ?? '');

            return ['result' => null, 'error' => str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
                ? ZabbixClient::ERROR_INTERNAL : ZabbixClient::ERROR_UNREACHABLE];
        }
        if ($status === 401) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_UNAUTHORIZED];
        }
        if ($status === 403) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_FORBIDDEN];
        }
        if ($status < 200 || $status >= 300) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_STATUS];
        }
        $data = json_decode($result['body'], true);
        if (!is_array($data)) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_INVALID];
        }
        // Erreur au format ErrorResponse de la spécification ({"error": {"code", "message"}}).
        if (isset($data['error']) && is_array($data['error'])) {
            return ['result' => null, 'error' => ZabbixClient::ERROR_API];
        }

        return ['result' => $data, 'error' => ''];
    }

    /**
     * Essai de la connexion : une page d'un équipement. Rien n'est enregistré. OpManager ne donne
     * pas sa version par ces appels : version vide.
     */
    public function test(): array
    {
        $answer = $this->get(self::PATH_DEVICES, ['page' => 1, 'rows' => 1]);
        if ($answer['error'] === '' && !is_array($answer['result']['rows'] ?? null)) {
            return ['version' => '', 'error' => ZabbixClient::ERROR_INVALID];
        }

        return ['version' => '', 'error' => $answer['error']];
    }

    /**
     * @return FetchResult
     */
    public function fetch(int $periodDays, int $now): array
    {
        $out = [
            'version' => '', 'hosts' => [], 'problems' => [], 'services' => [], 'sla_supported' => false,
            'truncated' => false, 'complete' => false, 'error' => '',
        ];
        $devices = $this->devices();
        if ($devices['error'] !== '') {
            return ['error' => $devices['error']] + $out;
        }
        // Alarmes de la période (fromTime, toTime : « yyyy-MM-dd HH:mm:ss ») puis alarmes en cours
        // (alertType=ActiveAlarms), pour garder celles ouvertes avant la période.
        $period = $this->get(self::PATH_ALARMS, [
            'fromTime' => date('Y-m-d H:i:s', $now - $periodDays * 86400),
            'toTime'   => date('Y-m-d H:i:s', $now),
        ]);
        if ($period['error'] !== '' || !array_is_list((array) $period['result'])) {
            return ['error' => $period['error'] !== '' ? $period['error'] : ZabbixClient::ERROR_INVALID] + $out;
        }
        $active = $this->get(self::PATH_ALARMS, ['alertType' => 'ActiveAlarms']);
        if ($active['error'] !== '' || !array_is_list((array) $active['result'])) {
            return ['error' => $active['error'] !== '' ? $active['error'] : ZabbixClient::ERROR_INVALID] + $out;
        }
        $alarms = [];
        foreach ([(array) $period['result'], (array) $active['result']] as $list) {
            foreach ($list as $alarm) {
                if (is_array($alarm)) {
                    $alarms[(string) ($alarm['alarmId'] ?? '')] ??= $alarm;
                }
            }
        }
        unset($alarms['']);
        if (count($alarms) > self::MAX_ALARMS) {
            $alarms = array_slice($alarms, 0, self::MAX_ALARMS, true);
            $out['truncated'] = true;
        }
        $out['hosts'] = self::deviceRows($devices['devices']);
        $out['problems'] = self::alarmRows(array_values($alarms));
        $out['truncated'] = $out['truncated'] || $devices['truncated'];
        $out['complete'] = true;

        return $out;
    }

    /**
     * Équipements, page par page (total = nombre de pages, 0 si tout tient dans une page).
     *
     * @return array{devices: list<array<string, mixed>>, truncated: bool, error: string}
     */
    private function devices(): array
    {
        $devices = [];
        $page = 1;
        do {
            $answer = $this->get(self::PATH_DEVICES, ['page' => $page, 'rows' => self::ROWS_PER_PAGE]);
            if ($answer['error'] !== '') {
                return ['devices' => [], 'truncated' => false, 'error' => $answer['error']];
            }
            $rows = $answer['result']['rows'] ?? null;
            if (!is_array($rows)) {
                return ['devices' => [], 'truncated' => false, 'error' => ZabbixClient::ERROR_INVALID];
            }
            foreach ($rows as $row) {
                if (is_array($row)) {
                    $devices[] = $row;
                }
            }
            if (count($devices) > self::MAX_HOSTS) {
                return ['devices' => array_slice($devices, 0, self::MAX_HOSTS), 'truncated' => true, 'error' => ''];
            }
            $pages = (int) ($answer['result']['total'] ?? 0);
            $page++;
        } while ($rows !== [] && $page <= $pages);

        return ['devices' => $devices, 'truncated' => false, 'error' => ''];
    }

    /**
     * Identifiant d'un équipement ou d'une alarme : texte d'une ligne, 255 caractères au plus.
     */
    private static function identifier(mixed $value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value !== '' && mb_strlen($value) <= 255 && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1
            ? $value : '';
    }

    // ------------------------------------------------------------------ Mise en forme des réponses.

    /**
     * Équipements au format des lignes stockées. Identifiant : deviceName (nom interne de
     * l'équipement, utilisé par les autres appels d'OpManager), souvent un nom DNS ou une adresse IP.
     *
     * @param list<array<string, mixed>> $devices
     * @return list<array{hostid: string, host: string, name: string, monitored: bool, ips: list<string>,
     *     dns: list<string>, availability: list<int>, serial: string}>
     */
    public static function deviceRows(array $devices): array
    {
        $rows = [];
        $seen = [];
        foreach ($devices as $device) {
            $id = self::identifier($device['deviceName'] ?? '');
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $ip = trim((string) ($device['ipaddress'] ?? ''));
            $status = trim((string) ($device['statusNum'] ?? ''));
            $dns = filter_var($id, FILTER_VALIDATE_IP) === false
                && preg_match('/^[A-Za-z0-9.\-_]{1,253}$/', $id) === 1 && str_contains($id, '.')
                ? [$id] : [];
            $display = trim((string) ($device['displayName'] ?? ''));
            $rows[] = [
                'hostid'       => $id,
                'host'         => $id,
                'name'         => mb_substr($display !== '' ? $display : $id, 0, 255),
                'monitored'    => $status !== self::DEVICE_UNMANAGED,
                'ips'          => $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false ? [$ip] : [],
                'dns'          => $dns,
                'availability' => $status === self::DEVICE_SERVICE_DOWN ? [self::UNAVAILABLE] : [],
                'serial'       => '',
            ];
        }

        return $rows;
    }

    /**
     * Gravité GRC (0 à 5, échelle de Zabbix) d'une alarme : 1 Critical et 4 Service Down → 5 ;
     * 2 Trouble → 4 ; 3 Attention → 3 ; 5 Clear → non classée (gravité d'origine non fournie).
     */
    public static function severity(mixed $numericSeverity): int
    {
        return match (is_numeric($numericSeverity) ? (int) $numericSeverity : 0) {
            1, 4    => ZabbixRules::SEVERITY_DISASTER,
            2       => ZabbixRules::SEVERITY_HIGH,
            3       => ZabbixRules::SEVERITY_AVERAGE,
            default => ZabbixRules::SEVERITY_NOT_CLASSIFIED,
        };
    }

    /**
     * Alarmes au format des lignes stockées : une ligne par alarme, rattachée à deviceName.
     *
     * @param list<array<string, mixed>> $alarms
     * @return list<array{eventid: string, hostid: string, name: string, severity: int, clock: int,
     *     r_clock: ?int, is_open: bool, acknowledged: bool, capacity: string}>
     */
    public static function alarmRows(array $alarms): array
    {
        $rows = [];
        foreach ($alarms as $alarm) {
            $id = self::identifier($alarm['alarmId'] ?? '');
            $hostId = self::identifier($alarm['deviceName'] ?? '');
            if ($id === '' || $hostId === '') {
                continue;
            }
            $name = mb_substr(trim((string) ($alarm['message'] ?? '')), 0, 255);
            $modified = is_numeric($alarm['modTimeLong'] ?? null) ? intdiv((int) $alarm['modTimeLong'], 1000) : 0;
            $rows[] = [
                'eventid'      => $id,
                'hostid'       => $hostId,
                'name'         => $name,
                'severity'     => self::severity($alarm['numericSeverity'] ?? 0),
                'clock'        => max(0, $modified),
                // Heure de retour à la normale non documentée : inconnue.
                'r_clock'      => null,
                'is_open'      => (int) ($alarm['numericSeverity'] ?? 0) !== self::ALARM_CLEAR,
                // Acquittement non documenté : non lu.
                'acknowledged' => false,
                'capacity'     => (string) ZabbixRules::capacityKind($name),
            ];
        }

        return $rows;
    }
}
