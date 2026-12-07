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
 * Faits vérifiés sur une instance OpManager de production par un contributeur (lecture seule ; issue
 * #1254, commentaire du 05/12 : https://github.com/parime/glpi-iso27001-management/issues/1254 ;
 * repris dans l'issue #1281) :
 * - une ligne de listAlarms n'a ni heure de début ni heure de fin, seulement modTime / modTimeLong
 *   (epoch en millisecondes) ; une alarme effacée reste dans la liste sans filtre avec
 *   numericSeverity 5 ;
 * - alertType=ActiveAlarms ne renvoie que les alarmes non effacées ;
 * - sans filtre, listAlarms renvoie tout l'historique en une seule liste JSON, sans pagination ;
 * - le deviceName d'une alarme n'est pas toujours dans listDevices (VM sur un hôte VMware :
 *   deviceName = « <IP de l'hôte>.<nombre> », displayName = nom de la VM, ipAddress = adresse de la
 *   VM) : repli de rattachement par displayName puis ipAddress (attachHost()) ;
 * - le champ severity est du HTML : seuls numericSeverity / severityString sont lus ;
 * - les erreurs arrivent en HTTP 200 avec un objet « error », sous deux formes ({code, message} et
 *   {message, errorcode}) : toutes deux refusées par get() ;
 * - entity est unique par alarme : « la même alarme qui revient » = appareil + alarmcode (code()).
 *
 * D'où :
 * - heure de DÉBUT d'une alarme : première lecture où elle est vue ouverte, gardée dans une mémoire
 *   locale (OpManagerAlarmMemory, précision = intervalle entre deux lectures) ; fin = première
 *   lecture où elle n'est plus ouverte. Sans mémoire (alarme jamais vue ouverte), modTimeLong sert
 *   d'heure du problème (« au moins depuis ») et la durée reste inconnue ;
 * - volume : les alarmes en cours passent en premier ; au-delà de MAX_ALARMS la lecture est
 *   tronquée et l'écran le dit (alarms_total).
 *
 * Points ENCORE OUVERTS (en attente du test du contributeur ; rien n'est tranché ici) :
 * - modTimeLong d'une alarme effacée est-il l'heure de l'effacement ? Il n'est pas utilisé comme fin ;
 * - fromTime et toTime : sur quelle date filtrent-ils, et dans quel fuseau horaire ? L'heure du
 *   serveur GLPI est envoyée, au format « yyyy-MM-dd HH:mm:ss » de la spécification.
 *
 * Autres points non documentés, laissés de côté :
 * - la gravité d'origine d'une alarme revenue à « Clear » (5) sans avoir été vue ouverte : « non
 *   classée » (vue ouverte : celle de la mémoire) ;
 * - l'acquittement : le champ « who » ne montre que « Unacknowledged » dans les exemples, il n'est
 *   pas lu (capacité désactivée) ;
 * - le numéro de série et les SLA des services : absents de ces deux appels (capacités désactivées).
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-type Memory Closure(list<array{eventid: string, hostid: string, code: string, name: string,
 *     severity: int, capacity: string, clock: int}>, int, int): array<string, array{eventid: string,
 *     hostid: string, code: string, name: string, severity: int, capacity: string, first_seen: int,
 *     last_seen: int, cleared: ?int}>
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

    /** @var Memory */
    private Closure $memory;

    /**
     * @param string $baseUrl adresse du serveur, déjà normalisée (normalizeBaseUrl())
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param Memory|null $memory mémoire des alarmes vues ouvertes (OpManagerAlarmMemory::observe() en
     *     production) ; sans elle, chaque lecture ne connaît que ce qu'elle lit
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $apiKey,
        ?Closure $transport = null,
        ?Closure $memory = null
    ) {
        $this->memory = $memory ?? static fn (array $active, int $now, int $keepFrom): array
            => OpManagerAlarmMemory::merge([], $active, $now, $keepFrom);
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
            // Issue #945 : la disponibilité reste déduite des alarmes de gravité haute.
            self::CAPABILITY_HOST_AVAILABILITY => false,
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
        // Erreur au format ErrorResponse de la spécification ({"error": {"code", "message"}}) ; vu
        // aussi en production en HTTP 200, sous la forme {"error": {"message", "errorcode"}}.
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
            'truncated' => false, 'complete' => false, 'error' => '', 'alarms_total' => 0,
        ];
        $devices = $this->devices();
        if ($devices['error'] !== '') {
            return ['error' => $devices['error']] + $out;
        }
        // Alarmes en cours (alertType=ActiveAlarms : seulement les non effacées, un petit
        // sous-ensemble), lues en premier et gardées en priorité.
        $active = $this->get(self::PATH_ALARMS, ['alertType' => 'ActiveAlarms']);
        if ($active['error'] !== '' || !array_is_list((array) $active['result'])) {
            return ['error' => $active['error'] !== '' ? $active['error'] : ZabbixClient::ERROR_INVALID] + $out;
        }
        // Alarmes de la période (fromTime, toTime : « yyyy-MM-dd HH:mm:ss »), pour celles effacées
        // entre deux lectures. POINT OUVERT (issue #1281, en attente d'un test sur un vrai
        // OpManager) : la date sur laquelle fromTime / toTime filtrent et leur fuseau horaire ne sont
        // pas connus ; l'heure du serveur GLPI est envoyée. Sans filtre, listAlarms renverrait tout
        // l'historique sans pagination (vérifié) : ce filtre n'est donc jamais retiré.
        $period = $this->get(self::PATH_ALARMS, [
            'fromTime' => date('Y-m-d H:i:s', $now - $periodDays * 86400),
            'toTime'   => date('Y-m-d H:i:s', $now),
        ]);
        if ($period['error'] !== '' || !array_is_list((array) $period['result'])) {
            return ['error' => $period['error'] !== '' ? $period['error'] : ZabbixClient::ERROR_INVALID] + $out;
        }
        $activeAlarms = self::byId((array) $active['result']);
        $periodAlarms = self::byId((array) $period['result']);
        // Les plus récentes d'abord (modTimeLong), pour ne perdre que les plus anciennes.
        uasort($periodAlarms, static fn (array $a, array $b): int
            => self::modified($b) <=> self::modified($a));
        $alarms = $activeAlarms + $periodAlarms;
        $total = count($alarms);
        if ($total > self::MAX_ALARMS) {
            $alarms = array_slice($alarms, 0, self::MAX_ALARMS, true);
            $out['truncated'] = true;
            $out['alarms_total'] = $total;
        }

        $out['hosts'] = self::deviceRows($devices['devices']);
        $resolve = self::hostResolver($devices['devices']);
        $activeRows = self::alarmRows(array_values($activeAlarms), $resolve);
        $memory = ($this->memory)(
            array_map(static fn (array $row): array => [
                'eventid'  => $row['eventid'],
                'hostid'   => $row['hostid'],
                'code'     => $row['code'],
                'name'     => $row['name'],
                'severity' => $row['severity'],
                'capacity' => $row['capacity'],
                'clock'    => $row['clock'],
            ], $activeRows),
            $now,
            $now - $periodDays * 86400
        );
        $out['problems'] = self::withMemory(self::alarmRows(array_values($alarms), $resolve), $memory);
        $out['truncated'] = $out['truncated'] || $devices['truncated'];
        $out['complete'] = true;

        return $out;
    }

    /**
     * Alarmes d'une réponse, par alarmId (la première l'emporte).
     *
     * @param array<mixed> $list
     * @return array<string, array<string, mixed>>
     */
    private static function byId(array $list): array
    {
        $alarms = [];
        foreach ($list as $alarm) {
            if (is_array($alarm)) {
                $id = self::identifier($alarm['alarmId'] ?? '');
                if ($id !== '') {
                    $alarms[$id] ??= $alarm;
                }
            }
        }

        return $alarms;
    }

    /**
     * Dernière modification d'une alarme (modTimeLong, millisecondes), en secondes.
     *
     * @param array<string, mixed> $alarm
     */
    private static function modified(array $alarm): int
    {
        return is_numeric($alarm['modTimeLong'] ?? null) ? max(0, intdiv((int) $alarm['modTimeLong'], 1000)) : 0;
    }

    /**
     * Applique la mémoire des alarmes vues ouvertes : début observé, fin observée et gravité vue
     * ouverte pour les alarmes effacées ; ajoute les alarmes effacées de la période que la mémoire
     * connaît mais que la lecture de la période n'a pas renvoyées (lecture tronquée, filtre
     * fromTime / toTime).
     *
     * @param list<array{eventid: string, hostid: string, name: string, severity: int, clock: int,
     *     r_clock: ?int, is_open: bool, acknowledged: bool, capacity: string, code: string}> $rows
     * @param array<string, array{eventid: string, hostid: string, code: string, name: string,
     *     severity: int, capacity: string, first_seen: int, last_seen: int, cleared: ?int}> $memory
     * @return list<array{eventid: string, hostid: string, name: string, severity: int, clock: int,
     *     r_clock: ?int, is_open: bool, acknowledged: bool, capacity: string, code: string}>
     */
    public static function withMemory(array $rows, array $memory): array
    {
        $listed = [];
        foreach ($rows as $index => $row) {
            $listed[$row['eventid']] = true;
            $entry = $memory[$row['eventid']] ?? null;
            if ($entry === null) {
                continue;
            }
            $rows[$index]['clock'] = $entry['first_seen'];
            if (!$row['is_open'] && $entry['cleared'] !== null) {
                $rows[$index]['r_clock'] = max($entry['first_seen'], $entry['cleared']);
            }
            if ($row['severity'] === ZabbixRules::SEVERITY_NOT_CLASSIFIED) {
                $rows[$index]['severity'] = $entry['severity'];
            }
        }
        foreach ($memory as $id => $entry) {
            if (isset($listed[$id]) || $entry['cleared'] === null || count($rows) >= self::MAX_ALARMS) {
                continue;
            }
            $rows[] = [
                'eventid'      => (string) $id,
                'hostid'       => $entry['hostid'],
                'name'         => $entry['name'],
                'severity'     => $entry['severity'],
                'clock'        => $entry['first_seen'],
                'r_clock'      => max($entry['first_seen'], $entry['cleared']),
                'is_open'      => false,
                'acknowledged' => false,
                'capacity'     => $entry['capacity'],
                'code'         => $entry['code'],
            ];
        }

        return $rows;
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
     * Rattachement d'une alarme à un équipement de listDevices : deviceName, puis (repli, cas vérifié
     * des VM sur un hôte VMware dont le deviceName « <IP de l'hôte>.<nombre> » n'est pas un
     * équipement) displayName puis ipAddress de l'alarme. Un nom ou une adresse portés par plusieurs
     * équipements ne rattachent rien (pas de choix au hasard). Sans rattachement, l'alarme garde son
     * deviceName (hôte inconnu : elle n'apparaît pas sur un actif).
     *
     * @param list<array<string, mixed>> $devices
     * @return Closure(array<string, mixed>): string
     */
    public static function hostResolver(array $devices): Closure
    {
        $ids = [];
        $names = [];
        $ips = [];
        foreach ($devices as $device) {
            $id = self::identifier($device['deviceName'] ?? '');
            if ($id === '') {
                continue;
            }
            $ids[$id] = true;
            $name = mb_strtolower(trim((string) ($device['displayName'] ?? '')));
            if ($name !== '') {
                $names[$name][$id] = true;
            }
            $ip = trim((string) ($device['ipaddress'] ?? ''));
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                $ips[$ip][$id] = true;
            }
        }

        return static function (array $alarm) use ($ids, $names, $ips): string {
            $deviceName = self::identifier($alarm['deviceName'] ?? '');
            if ($deviceName !== '' && isset($ids[$deviceName])) {
                return $deviceName;
            }
            $name = mb_strtolower(trim(is_scalar($alarm['displayName'] ?? null) ? (string) $alarm['displayName'] : ''));
            if ($name !== '' && count($names[$name] ?? []) === 1) {
                return (string) array_key_first($names[$name]);
            }
            $ip = trim(is_scalar($alarm['ipAddress'] ?? null) ? (string) $alarm['ipAddress'] : '');
            if ($ip !== '' && count($ips[$ip] ?? []) === 1) {
                return (string) array_key_first($ips[$ip]);
            }

            return $deviceName;
        };
    }

    /**
     * Code de récurrence d'une alarme : alarmcode (vérifié : entity est unique par alarme, la même
     * alarme qui revient garde son alarmcode sur le même appareil). Vide si absent.
     *
     * @param array<string, mixed> $alarm
     */
    public static function code(array $alarm): string
    {
        return self::identifier($alarm['alarmcode'] ?? '');
    }

    /**
     * Alarmes au format des lignes stockées : une ligne par alarme, rattachée à un équipement
     * (hostResolver(), deviceName par défaut).
     *
     * @param list<array<string, mixed>> $alarms
     * @param (Closure(array<string, mixed>): string)|null $resolve
     * @return list<array{eventid: string, hostid: string, name: string, severity: int, clock: int,
     *     r_clock: ?int, is_open: bool, acknowledged: bool, capacity: string, code: string}>
     */
    public static function alarmRows(array $alarms, ?Closure $resolve = null): array
    {
        $rows = [];
        foreach ($alarms as $alarm) {
            $id = self::identifier($alarm['alarmId'] ?? '');
            $hostId = $resolve !== null ? $resolve($alarm) : self::identifier($alarm['deviceName'] ?? '');
            if ($id === '' || $hostId === '') {
                continue;
            }
            $name = mb_substr(trim((string) ($alarm['message'] ?? '')), 0, 255);
            $rows[] = [
                'eventid'      => $id,
                'hostid'       => $hostId,
                'name'         => $name,
                'severity'     => self::severity($alarm['numericSeverity'] ?? 0),
                // Dernière modification : remplacée par le début observé quand la mémoire le connaît
                // (withMemory()).
                'clock'        => self::modified($alarm),
                // Fin observée par la mémoire seulement (withMemory()) : modTimeLong d'une alarme
                // effacée n'est pas utilisé (point ouvert, voir l'en-tête de la classe).
                'r_clock'      => null,
                'is_open'      => (int) ($alarm['numericSeverity'] ?? 0) !== self::ALARM_CLEAR,
                // Acquittement non documenté : non lu.
                'acknowledged' => false,
                'capacity'     => (string) ZabbixRules::capacityKind($name),
                'code'         => self::code($alarm),
            ];
        }

        return $rows;
    }
}
