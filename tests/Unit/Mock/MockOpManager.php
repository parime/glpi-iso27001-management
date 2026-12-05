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

namespace GlpiPlugin\Grcmanager\Tests\Mock;

/**
 * Issue #1254 : faux serveur ManageEngine OpManager, données entièrement fictives.
 *
 * OpManager est payant et absent du laboratoire : ce faux serveur reprend UNIQUEMENT la documentation
 * officielle, sans champ inventé.
 * - Spécification OpenAPI « OpManager External APIs » 2.0, opérations listDevicesV2 et listAlarms,
 *   schémas ListDevicesV2Response, DeviceRow, ErrorResponse et réponses d'exemple :
 *   https://www.manageengine.com/sites/meweb/json/itom/oas.json
 * - En-tête « apikey », codes 401, 403 et 429, pagination page/rows :
 *   https://www.manageengine.com/network-monitoring/help/restapi/rest-api-opmanager-v2.html
 *
 * Utilisé en mémoire par les tests PHPUnit (transport injecté dans OpManagerDriver) et derrière le
 * serveur intégré de PHP pour les essais dans le navigateur (tests/mock-opmanager/router.php).
 *
 * Formes vérifiées sur une instance OpManager de production par un contributeur (issue #1254,
 * commentaire du 05/12, repris dans l'issue #1281), reprises ici avec des données fictives :
 * - champs d'une alarme : alarmId, alarmcode, entity, deviceName, displayName, ipAddress, category,
 *   numericSeverity / severityString, statusStr / statusNum, eventType, message, modTime /
 *   modTimeLong (epoch en ms), who ; aucune heure de début ni de fin ;
 * - alertType=ActiveAlarms : seulement les alarmes non effacées (numericSeverity différent de 5) ;
 * - une alarme effacée garde son alarmId, avec numericSeverity 5 (gravité d'origine perdue) ;
 * - listAlarms n'a pas de pagination : sans filtre, tout l'historique en une liste ;
 * - VM sur un hôte VMware : deviceName « <IP de l'hôte>.<nombre> », absent de listDevices,
 *   displayName = nom de la VM, ipAddress = adresse de la VM.
 *
 * Choix du faux serveur là où rien n'est encore vérifié (points ouverts de l'issue #1281) :
 * - fromTime/toTime filtrent ici sur modTimeLong, dans le fuseau du serveur PHP ;
 * - l'effacement d'une alarme (clearAlarm() du faux serveur) met ici modTimeLong à l'heure de
 *   l'effacement ; le pilote ne s'en sert pas.
 *
 * Clés reconnues (en-tête « apikey » ; fictives, la spécification attend 32 caractères hexadécimaux) :
 * - VIEWER_KEY     : trois équipements et leurs alarmes ;
 * - EMPTY_KEY      : clé acceptée qui ne voit aucun équipement ;
 * - MANY_KEY       : 2 500 équipements, pour la pagination de listDevices v2 ;
 * - HISTORY_KEY    : les équipements et alarmes de VIEWER_KEY, plus HISTORY_ALARMS alarmes effacées
 *   de la période (au-delà de la limite de lecture du pilote) ;
 * - RATE_LIMIT_KEY : 429 (plus de 500 requêtes par minute) ;
 * - FORBIDDEN_KEY  : 403 ;
 * - toute autre clé : 401.
 * Toute méthode autre que GET reçoit 405, tout autre chemin 404 : le serveur ne doit jamais recevoir
 * d'action (acquittement, note, effacement, suppression d'alarme).
 */
final class MockOpManager
{
    public const VIEWER_KEY = 'mockviewerkey';
    public const EMPTY_KEY = 'mockemptykey';
    public const MANY_KEY = 'mockmanykey';
    public const HISTORY_KEY = 'mockhistorykey';
    public const RATE_LIMIT_KEY = 'mockratelimitkey';
    public const FORBIDDEN_KEY = 'mockforbiddenkey';

    public const MANY_DEVICES = 2500;
    public const HISTORY_ALARMS = 5100;

    private const DATE = '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])( ([01]\d|2[0-3]):[0-5]\d:[0-5]\d)?$/';
    private const ALERT_TYPES = '/^(ActiveAlarms|EventLogAlarms|SyslogAlarms|TrapAlarms|NCMAlarms|NFAAlarms|WebAlarms|'
        . 'FWAAlarms|StorageAlarms|APMAlarms|Server|Network|Virtualization|CorrelatedAlarms)$/';

    /** @var int Date de référence (les dates des données sont relatives : toujours récentes). */
    private int $now;

    /** @var array<string, int> Alarmes effacées depuis la création du faux serveur : alarmId => heure. */
    private array $cleared = [];

    public function __construct(?int $now = null)
    {
        $this->now = $now ?? time();
    }

    /** Avance l'horloge du faux serveur (lectures successives). */
    public function setNow(int $now): void
    {
        $this->now = $now;
    }

    /** Efface une alarme (comme le ferait OpManager, jamais le pilote) : numericSeverity 5. */
    public function clearAlarm(string $alarmId, int $at): void
    {
        $this->cleared[$alarmId] = $at;
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    public function handle(string $method, string $path, array $query, array $headers): array
    {
        if (strtoupper($method) !== 'GET') {
            return $this->json(405, ['error' => ['code' => 5000, 'message' => 'Method not allowed']]);
        }
        $key = (string) (array_change_key_case($headers)['apikey'] ?? '');
        $known = [
            self::VIEWER_KEY, self::EMPTY_KEY, self::MANY_KEY, self::HISTORY_KEY, self::RATE_LIMIT_KEY,
            self::FORBIDDEN_KEY,
        ];
        if (!in_array($key, $known, true)) {
            return $this->json(401, ['error' => ['code' => 5000, 'message' => 'Unauthorized']]);
        }
        if ($key === self::RATE_LIMIT_KEY) {
            return $this->json(429, ['error' => ['code' => 5000, 'message' => 'Too many requests']]);
        }
        if ($key === self::FORBIDDEN_KEY) {
            return $this->json(403, ['error' => ['code' => 5000, 'message' => 'Forbidden']]);
        }

        return match ($path) {
            '/api/json/v2/device/listDevices' => $this->listDevices($key, $query),
            '/api/json/alarm/listAlarms'      => $this->listAlarms($key, $query),
            default                           => $this->notFound(),
        };
    }

    /**
     * Réponse ListDevicesV2Response : total = nombre de pages (0 si tout tient dans une page),
     * page, rows, records = nombre total d'équipements.
     *
     * @param array<string, string> $query
     * @return array{status: int, body: string, retry_after: int}
     */
    private function listDevices(string $key, array $query): array
    {
        $devices = match ($key) {
            self::VIEWER_KEY, self::HISTORY_KEY => $this->devices(),
            self::MANY_KEY   => $this->manyDevices(),
            default          => [],
        };
        $page = (int) ($query['page'] ?? 1);
        $rows = (int) ($query['rows'] ?? 0);
        if (($query['page'] ?? null) !== null || ($query['rows'] ?? null) !== null) {
            // Valeurs admises par la spécification (dt_page_regex).
            foreach (['page', 'rows'] as $name) {
                if (preg_match('/^([1-9][0-9]{0,2}|1000|2000)$/', (string) ($query[$name] ?? '')) !== 1) {
                    return $this->json(400, ['error' => ['code' => 5009, 'message' => 'Invalid value: ' . $name]]);
                }
            }
        }
        $pages = $rows > 0 ? (int) ceil(count($devices) / $rows) : 1;
        $slice = $rows > 0 ? array_slice($devices, ($page - 1) * $rows, $rows) : $devices;

        return $this->json(200, [
            'total'   => $pages > 1 ? $pages : 0,
            'page'    => $page,
            'rows'    => $slice,
            'records' => count($devices),
        ]);
    }

    /**
     * Réponse de listAlarms : tableau d'alarmes (champs de l'exemple de la spécification).
     *
     * @param array<string, string> $query
     * @return array{status: int, body: string, retry_after: int}
     */
    private function listAlarms(string $key, array $query): array
    {
        $from = $query['fromTime'] ?? null;
        $to = $query['toTime'] ?? null;
        // fromTime et toTime vont ensemble (spécification), au format yyyy-MM-dd[ HH:mm:ss].
        if (($from === null) !== ($to === null)) {
            return $this->json(400, ['error' => ['code' => 5003, 'message' => 'Parameter missing']]);
        }
        if ($from !== null && (preg_match(self::DATE, $from) !== 1 || preg_match(self::DATE, (string) $to) !== 1)) {
            return $this->json(400, ['error' => ['code' => 5009, 'message' => 'Invalid value']]);
        }
        $type = $query['alertType'] ?? null;
        if ($type !== null && preg_match(self::ALERT_TYPES, $type) !== 1) {
            return $this->json(400, ['error' => ['code' => 5009, 'message' => 'Invalid value: alertType']]);
        }
        $alarms = match ($key) {
            self::VIEWER_KEY  => $this->alarms(),
            self::HISTORY_KEY => array_merge($this->alarms(), $this->history()),
            default           => [],
        };
        if ($from !== null) {
            $start = (int) strtotime($from) * 1000;
            $end = (int) strtotime((string) $to) * 1000;
            $alarms = array_filter($alarms, static fn (array $a): bool => $a['modTimeLong'] >= $start
                && $a['modTimeLong'] <= $end);
        }
        if ($type === 'ActiveAlarms') {
            $alarms = array_filter($alarms, static fn (array $a): bool => $a['numericSeverity'] !== 5);
        }

        return $this->json(200, array_values($alarms));
    }

    /**
     * Équipements fictifs (champs du schéma DeviceRow ; statusNum : 4 = Service Down, 7 = Unmanaged).
     *
     * @return list<array<string, mixed>>
     */
    public function devices(): array
    {
        return [
            self::device(101, 'srv-web01.example.test', 'Web server', '192.0.2.10', '5', 'Clear', 'Server'),
            self::device(102, 'core-sw01.example.test', 'core-sw01', '192.0.2.1', '4', 'Service Down', 'Switch'),
            self::device(103, '192.0.2.50', 'Printer floor 2', '192.0.2.50', '7', 'Unmanaged', 'Printer'),
            // VM supervisées sous leur propre nom (rattachement des alarmes de l'hôte VMware).
            self::device(104, 'vm-app01.example.test', 'vm-app01', '192.0.2.21', '5', 'Clear', 'Server'),
            self::device(105, 'vm-db01.example.test', 'Database VM', '192.0.2.22', '5', 'Clear', 'Server'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function manyDevices(): array
    {
        $devices = [];
        for ($i = 1; $i <= self::MANY_DEVICES; $i++) {
            $name = sprintf('host%04d', $i);
            $devices[] = self::device(1000 + $i, $name . '.example.test', $name, '', '5', 'Clear', 'Server');
        }

        return $devices;
    }

    /**
     * @return array<string, mixed>
     */
    private static function device(
        int $moid,
        string $name,
        string $display,
        string $ip,
        string $statusNum,
        string $statusStr,
        string $category
    ): array {
        return [
            'isSNMP'            => true,
            'ipaddress'         => $ip,
            'isSuppressed'      => false,
            'statusStr'         => $statusStr,
            'prettyTime'        => '5 hours ago',
            'displayName'       => $display,
            'isNew'             => false,
            'type'              => $category === 'Switch' ? 'Cisco2081' : 'Windows 2019',
            'vendorName'        => $category === 'Switch' ? 'Cisco' : 'Microsoft',
            'deviceName'        => $name,
            'moid'              => $moid,
            'statusNum'         => $statusNum,
            'suppressedMessage' => '',
            'addedTime'         => '7 Oct 2025 11:08:30 AM UTC',
            'interfaceCount'    => 0,
            'id'                => (string) $moid,
            'category'          => $category,
        ];
    }

    /**
     * Alarmes fictives (champs de l'exemple de listAlarms ; numericSeverity : 1 Critical, 2 Trouble,
     * 3 Attention, 4 Service Down, 5 Clear). « severity » contient du HTML, comme dans l'exemple
     * officiel : il ne doit jamais être affiché.
     *
     * @return list<array<string, mixed>>
     */
    public function alarms(): array
    {
        return [
            $this->alarm('1001', 1, 'srv-web01.example.test', 'Disk space utilization is critical', 7200, 'DISK_UTIL'),
            $this->alarm('1002', 5, 'core-sw01.example.test', 'Device is back up', 3600, 'DEVICE_DOWN'),
            // Ouverte avant la période : seulement dans les alarmes en cours.
            $this->alarm('1003', 4, 'core-sw01.example.test', 'Device is not responding', 120 * 86400, 'DEVICE_DOWN'),
            $this->alarm('1004', 3, 'unknown-host.example.test', '<b>Memory</b> utilization is high', 600, 'MEM_UTIL'),
            // VM sur un hôte VMware : deviceName absent de listDevices ; rattachée par displayName.
            $this->alarm(
                '1005', 2, '192.0.2.200.3', 'CPU utilization is high', 1800, 'CPU_UTIL', 'vm-app01', '192.0.2.99'
            ),
            // Idem, displayName inconnu : rattachée par ipAddress.
            $this->alarm(
                '1006', 2, '192.0.2.200.7', 'Disk space utilization is high', 900, 'DISK_UTIL', 'vm-db-renamed',
                '192.0.2.22'
            ),
            // La même alarme (appareil + alarmcode) qui revient : déjà effacée une fois sur la période.
            $this->alarm(
                '1007', 5, 'srv-web01.example.test', 'Disk space utilization is critical', 5 * 86400, 'DISK_UTIL'
            ),
        ];
    }

    /**
     * Historique : alarmes effacées réparties sur les 20 derniers jours (sans filtre, OpManager
     * renvoie tout l'historique en une liste).
     *
     * @return list<array<string, mixed>>
     */
    private function history(): array
    {
        $alarms = [];
        for ($i = 1; $i <= self::HISTORY_ALARMS; $i++) {
            $alarms[] = $this->alarm(
                (string) (500000 + $i),
                5,
                'srv-web01.example.test',
                'Response time is high',
                86400 + $i * 300,
                'RESPONSE_TIME'
            );
        }

        return $alarms;
    }

    /**
     * @return array<string, mixed>
     */
    private function alarm(
        string $id,
        int $severity,
        string $device,
        string $message,
        int $age,
        string $code,
        ?string $display = null,
        string $ip = ''
    ): array {
        $time = ($this->now - $age) * 1000;
        if (isset($this->cleared[$id])) {
            $severity = 5;
            $time = $this->cleared[$id] * 1000;
        }
        $label = match ($severity) {
            1       => 'Critical',
            2       => 'Trouble',
            3       => 'Attention',
            4       => 'Service Down',
            default => 'Clear',
        };

        return [
            'severity'        => "<img src='/images/devices/status" . $severity . ".gif'>" . $label,
            'numericSeverity' => $severity,
            'deviceType'      => '-',
            'severityString'  => $label,
            'statusStr'       => $label,
            'displayName'     => $display ?? $device,
            'ipAddress'       => $ip,
            'eventType'       => 'Threshold Alarm',
            'message'         => $message,
            'deviceName'      => $device,
            'statusNum'       => $severity,
            'modTimeLong'     => $time,
            'modTime'         => gmdate('j M Y h:i:s A', intdiv($time, 1000)) . ' UTC',
            'alarmId'         => $id,
            'category'        => 'Server',
            'entity'          => $device . '_' . $code . '_' . $id,
            'alarmcode'       => $code,
            'status'          => $severity,
            'who'             => 'Unacknowledged',
        ];
    }

    /**
     * @return array{status: int, body: string, retry_after: int}
     */
    private function notFound(): array
    {
        return $this->json(404, ['error' => ['code' => 5011, 'message' => 'Not found']]);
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
            'retry_after' => $status === 429 ? 60 : 0,
        ];
    }
}
