<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * Portions Copyright (C) 2026 Teguh DHAMAR (NMS Integration)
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

namespace GlpiPlugin\Grcmanager\Tests\Mock;

/**
 * Issue #1284 : faux serveur LibreNMS, données entièrement fictives.
 *
 * Écrit d'après la documentation officielle de l'API, une page par appel :
 * - jeton dans l'en-tête X-Auth-Token (API v0) : https://docs.librenms.org/API/#tokens ;
 * - GET /api/v0/system : https://docs.librenms.org/API/System/#system ;
 * - GET /api/v0/devices (paramètre type) : https://docs.librenms.org/API/Devices/#list_devices ;
 * - GET /api/v0/rules : https://docs.librenms.org/API/Alerts/#list_alert_rules ;
 * - GET /api/v0/alerts (paramètre state : 0 = ok, 1 = alert, 2 = ack) :
 *   https://docs.librenms.org/API/Alerts/#list_alerts.
 *
 * Choix du faux serveur là où la documentation ne dit rien (à vérifier en laboratoire) :
 * - les exemples de list_devices sont abrégés (« ... ») : les champs sysName, display, ip,
 *   overwrite_ip, status, disabled et ignore reprennent les colonnes de l'équipement dans LibreNMS ;
 * - les états 3 et 4 (aggravée, améliorée) sont acceptés comme les états documentés ;
 * - les timestamps sont écrits dans le fuseau du serveur PHP (LibreNmsDriver::TIMESTAMP_ZONE = '') ;
 * - les erreurs : code HTTP et {"status": "error", "message": ...}.
 *
 * Utilisé en mémoire par les tests PHPUnit (transport injecté dans LibreNmsDriver) et derrière le
 * serveur intégré de PHP pour les essais dans le navigateur (tests/mock-librenms/router.php).
 *
 * Jetons reconnus (fictifs) :
 * - VIEWER_TOKEN    : quatre équipements, quatre règles et leurs alertes ;
 * - USER_TOKEN      : mêmes données, mais /system refusé (403), comme pour un jeton sans droit
 *   d'administration ;
 * - EMPTY_TOKEN     : jeton accepté qui ne voit rien ;
 * - API_ERROR_TOKEN : HTTP 200 avec « status » = « error » ;
 * - FORBIDDEN_TOKEN : 403 partout ;
 * - tout autre jeton : 401.
 * Toute méthode autre que GET reçoit 405, tout autre chemin 404 : le serveur ne doit jamais recevoir
 * d'écriture (PUT /alerts/{id} pour acquitter, ajout ou suppression d'équipement).
 */
final class MockLibreNms
{
    public const VIEWER_TOKEN = 'mockviewertoken';
    public const USER_TOKEN = '7|mockusertoken';
    public const EMPTY_TOKEN = 'mockemptytoken';
    public const API_ERROR_TOKEN = 'mockapierrortoken';
    public const FORBIDDEN_TOKEN = 'mockforbiddentoken';

    public const VERSION = '24.11.0';

    private const STATES = ['0', '1', '2', '3', '4'];
    private const TYPES = ['all', 'active', 'ignored', 'up', 'down', 'disabled'];

    /** @var int Date de référence (les dates des données sont relatives : toujours récentes). */
    private int $now;

    public function __construct(?int $now = null)
    {
        $this->now = $now ?? time();
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    public function handle(string $method, string $path, array $query, array $headers): array
    {
        if (strtoupper($method) !== 'GET') {
            return $this->error(405, 'Method not allowed');
        }
        $token = (string) (array_change_key_case($headers)['x-auth-token'] ?? '');
        $known = [
            self::VIEWER_TOKEN, self::USER_TOKEN, self::EMPTY_TOKEN, self::API_ERROR_TOKEN, self::FORBIDDEN_TOKEN,
        ];
        if (!in_array($token, $known, true)) {
            return $this->error(401, 'Unauthenticated.');
        }
        if ($token === self::FORBIDDEN_TOKEN) {
            return $this->error(403, 'Insufficient privileges');
        }
        if ($token === self::API_ERROR_TOKEN) {
            return $this->json(200, ['status' => 'error', 'message' => 'Something went wrong']);
        }

        return match ($path) {
            '/api/v0/system'  => $token === self::USER_TOKEN
                ? $this->error(403, 'Insufficient privileges')
                : $this->json(200, ['status' => 'ok', 'system' => [$this->system()], 'count' => 1]),
            '/api/v0/devices' => $this->devices($token, $query),
            '/api/v0/rules'   => $this->list('rules', $token === self::EMPTY_TOKEN ? [] : $this->rules()),
            '/api/v0/alerts'  => $this->alerts($token, $query),
            default           => $this->error(404, 'Not found'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function system(): array
    {
        return [
            'local_ver'    => self::VERSION,
            'local_sha'    => '0000000000000000000000000000000000000000',
            'local_date'   => '1700000000',
            'local_branch' => 'master',
            'db_schema'    => 300,
            'php_ver'      => '8.3.0',
            'database_ver' => 'MariaDB 10.11',
            'rrdtool_ver'  => '1.8.0',
            'netsnmp_ver'  => 'NET-SNMP 5.9.4',
        ];
    }

    /**
     * @param array<string, string> $query
     * @return array{status: int, body: string, retry_after: int}
     */
    private function devices(string $token, array $query): array
    {
        $type = $query['type'] ?? 'all';
        if (!in_array($type, self::TYPES, true)) {
            return $this->error(400, 'Invalid type');
        }

        return $this->list('devices', $token === self::EMPTY_TOKEN ? [] : $this->deviceList());
    }

    /**
     * Équipements fictifs : un serveur, un commutateur injoignable, une imprimante désactivée, une
     * borne ignorée.
     *
     * @return list<array<string, mixed>>
     */
    public function deviceList(): array
    {
        return [
            self::device(1, 'srv-web01.example.test', 'srv-web01', '', '192.0.2.10', 1, 0, 0, 'SN-DEMO-0001'),
            self::device(2, 'core-sw01.example.test', 'core-sw01', 'Core switch', '192.0.2.1', 0, 0, 0, null),
            self::device(3, '192.0.2.50', 'PRN-FLOOR2', '', '192.0.2.50', 1, 1, 0, null),
            self::device(4, 'ap-floor2.example.test', 'ap-floor2', '', '192.0.2.60', 0, 0, 1, ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function device(
        int $id,
        string $hostname,
        string $sysName,
        string $display,
        string $ip,
        int $status,
        int $disabled,
        int $ignore,
        ?string $serial
    ): array {
        return [
            'device_id'    => (string) $id,
            'hostname'     => $hostname,
            'sysName'      => $sysName,
            'display'      => $display !== '' ? $display : null,
            'ip'           => $ip,
            'overwrite_ip' => null,
            'status'       => $status,
            'disabled'     => $disabled,
            'ignore'       => $ignore,
            'os'           => 'linux',
            'type'         => 'server',
            'serial'       => $serial,
            'icon'         => null,
        ];
    }

    /**
     * Règles d'alerte fictives (champs de l'exemple de list_alert_rules).
     *
     * @return list<array<string, mixed>>
     */
    private function rules(): array
    {
        return [
            self::rule(1, 'Devices up/down', 'critical'),
            self::rule(2, 'Disk space above 90%', 'warning'),
            self::rule(3, 'Port utilisation over threshold', 'warning'),
            self::rule(4, 'Memory usage above 90%', 'warning'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function rule(int $id, string $name, string $severity): array
    {
        return [
            'id'         => (string) $id,
            'device_id'  => '-1',
            'rule'       => '%devices.status = "0"',
            'severity'   => $severity,
            'extra'      => '{"mute":false,"count":"1","delay":"300","invert":false,"interval":"300"}',
            'disabled'   => '0',
            'name'       => $name,
            'operations' => [],
        ];
    }

    /**
     * @param array<string, string> $query
     * @return array{status: int, body: string, retry_after: int}
     */
    private function alerts(string $token, array $query): array
    {
        $state = $query['state'] ?? null;
        if ($state !== null && !in_array($state, self::STATES, true)) {
            return $this->error(400, 'Invalid state');
        }
        $alerts = $token === self::EMPTY_TOKEN ? [] : $this->alertList();
        if ($state !== null) {
            $alerts = array_values(array_filter($alerts, static fn (array $a): bool => $a['state'] === $state));
        }

        return $this->list('alerts', $alerts);
    }

    /**
     * Alertes fictives (champs de l'exemple de list_alerts : pas de champ severity).
     *
     * @return list<array<string, mixed>>
     */
    public function alertList(): array
    {
        return [
            $this->alert(11, 2, 1, '1', 3600),
            // Acquittée dans LibreNMS.
            $this->alert(12, 1, 2, '2', 7200),
            // Revenue à la normale : jamais renvoyée pour les états ouverts.
            $this->alert(13, 1, 3, '0', 600),
            // Équipement que le jeton ne voit pas.
            $this->alert(14, 99, 1, '1', 1800),
            // État interne « aggravée ».
            $this->alert(15, 1, 4, '3', 900),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function alert(int $id, int $device, int $rule, string $state, int $age): array
    {
        return [
            'hostname'  => 'host' . $device . '.example.test',
            'id'        => (string) $id,
            'device_id' => (string) $device,
            'rule_id'   => (string) $rule,
            'state'     => $state,
            'alerted'   => '1',
            'open'      => $state === '0' ? '0' : '1',
            'timestamp' => date('Y-m-d H:i:s', $this->now - $age),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{status: int, body: string, retry_after: int}
     */
    private function list(string $key, array $rows): array
    {
        return $this->json(200, ['status' => 'ok', 'message' => '', 'count' => count($rows), $key => $rows]);
    }

    /**
     * @return array{status: int, body: string, retry_after: int}
     */
    private function error(int $status, string $message): array
    {
        return $this->json($status, ['status' => 'error', 'message' => $message]);
    }

    /**
     * @param array<mixed> $data
     * @return array{status: int, body: string, retry_after: int}
     */
    private function json(int $status, array $data): array
    {
        return [
            'status'      => $status,
            'body'        => (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'retry_after' => 0,
        ];
    }
}
