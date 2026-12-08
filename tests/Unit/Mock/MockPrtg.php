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
 * Issue #1284 : faux serveur Paessler PRTG (API HTTP classique), données entièrement fictives.
 *
 * Écrit d'après la documentation officielle :
 * - clé d'API dans l'en-tête « Authorization: Bearer », 401 pour des identifiants refusés, 400 pour un
 *   appel refusé : https://www.paessler.com/manuals/prtg/http_api ;
 * - /api/table.json : content, columns, count (500 par défaut, 1 à 50 000), start, filter_status
 *   (répété = OU), codes d'état 0 à 14, colonnes objid, device, host, group, probe, tags, sensor,
 *   parentid, status, message, lastcheck, valeurs « _RAW », dates brutes en jours depuis le
 *   30/12/1899 : https://www.paessler.com/manuals/prtg/multiple_object_property_or_status.
 *
 * Choix du faux serveur là où la documentation ne dit rien (à vérifier) :
 * - enveloppe JSON : {"prtg-version": ..., "treesize": n, "<content>": [...]} ;
 * - colonnes brutes en minuscules (« status_raw », « lastcheck_raw ») ;
 * - dates brutes en UTC (PrtgDriver::RAW_DATE_ZONE) ;
 * - erreur 400 : {"prtg-version": ..., "error": "..."}.
 *
 * L'édition gratuite de PRTG ne fonctionne que sous Windows : ce faux serveur est la seule
 * vérification de ce pilote, comme MockOpManager pour OpManager.
 *
 * Utilisé en mémoire par les tests PHPUnit (transport injecté dans PrtgDriver) et derrière le serveur
 * intégré de PHP pour les essais dans le navigateur (tests/mock-prtg/router.php).
 *
 * Clés reconnues (fictives) :
 * - VIEWER_KEY    : quatre équipements et leurs capteurs ;
 * - MANY_KEY      : 3 000 équipements, pour la pagination (start, count) ;
 * - EMPTY_KEY     : clé acceptée qui ne voit rien ;
 * - FORBIDDEN_KEY : 403 ;
 * - toute autre clé : 401.
 * Toute méthode autre que GET reçoit 405, tout autre chemin 404 : le serveur ne doit jamais recevoir
 * d'action (acknowledgealarm.htm, pause.htm, setobjectproperty.htm, deleteobject.htm...).
 */
final class MockPrtg
{
    public const VIEWER_KEY = 'mockprtgviewerkey';
    public const MANY_KEY = 'mockprtgmanykey';
    public const EMPTY_KEY = 'mockprtgemptykey';
    public const FORBIDDEN_KEY = 'mockprtgforbiddenkey';

    public const VERSION = '25.1.102.1373+';
    public const MANY_DEVICES = 3000;

    private const STATUS_TEXT = [
        1 => 'Unknown', 3 => 'Up', 4 => 'Warning', 5 => 'Down', 7 => 'Paused (paused by user)',
        10 => 'Unusual', 13 => 'Down (Acknowledged)', 14 => 'Down (Partial)',
    ];

    /** @var int Date de référence (les dates des données sont relatives : toujours récentes). */
    private int $now;

    public function __construct(?int $now = null)
    {
        $this->now = $now ?? time();
    }

    /**
     * @param string $query chaîne de requête brute (un même paramètre peut revenir)
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    public function handle(string $method, string $path, string $query, array $headers): array
    {
        if (strtoupper($method) !== 'GET') {
            return $this->json(405, ['error' => 'Method not allowed']);
        }
        $auth = (string) (array_change_key_case($headers)['authorization'] ?? '');
        $key = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
        if (!in_array($key, [self::VIEWER_KEY, self::MANY_KEY, self::EMPTY_KEY, self::FORBIDDEN_KEY], true)) {
            return $this->json(401, ['error' => 'Unauthorized']);
        }
        if ($key === self::FORBIDDEN_KEY) {
            return $this->json(403, ['error' => 'Forbidden']);
        }
        if ($path !== '/api/table.json') {
            return $this->json(404, ['error' => 'Not found']);
        }
        $params = self::params($query);
        $content = $params['content'][0] ?? '';
        $count = (int) ($params['count'][0] ?? 500);
        $start = (int) ($params['start'][0] ?? 0);
        if ($count < 1 || $count > 50000 || $start < 0) {
            return $this->json(400, ['error' => 'Invalid count or start']);
        }
        $rows = match ($content) {
            'devices' => match ($key) {
                self::VIEWER_KEY => $this->devices(),
                self::MANY_KEY   => $this->manyDevices(),
                default          => [],
            },
            'sensors' => $key === self::VIEWER_KEY ? $this->sensors() : [],
            default   => null,
        };
        if ($rows === null) {
            return $this->json(400, ['error' => 'Unknown content']);
        }
        $statuses = array_map('intval', $params['filter_status'] ?? []);
        if ($statuses !== []) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => in_array($row['status_raw'], $statuses, true)
            ));
        }
        $columns = explode(',', $params['columns'][0] ?? 'objid');
        $page = array_map(static function (array $row) use ($columns): array {
            $out = [];
            foreach ($columns as $column) {
                foreach ([$column, $column . '_raw'] as $name) {
                    if (array_key_exists($name, $row)) {
                        $out[$name] = $row[$name];
                    }
                }
            }

            return $out;
        }, array_slice($rows, $start, $count));

        return $this->json(200, ['prtg-version' => self::VERSION, 'treesize' => count($rows), $content => $page]);
    }

    /**
     * Paramètres d'une chaîne de requête, valeurs gardées dans l'ordre (un nom peut revenir).
     *
     * @return array<string, list<string>>
     */
    private static function params(string $query): array
    {
        $params = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $params[rawurldecode($name)][] = rawurldecode($value);
        }

        return $params;
    }

    /**
     * Équipements fictifs : un serveur, un commutateur, une imprimante en pause, un serveur sans capteur
     * en alarme.
     *
     * @return list<array<string, mixed>>
     */
    public function devices(): array
    {
        return [
            self::device(2001, 'srv-web01', 'srv-web01.example.test', 5, 'Servers'),
            self::device(2002, 'Core switch', '192.0.2.1', 4, 'Network'),
            self::device(2003, 'Printer floor 2', '192.0.2.50', 7, 'Printers'),
            self::device(2004, 'srv-db01', '192.0.2.22', 3, 'Servers'),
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
            $devices[] = self::device(10000 + $i, $name, $name . '.example.test', 3, 'Servers');
        }

        return $devices;
    }

    /**
     * @return array<string, mixed>
     */
    private static function device(int $id, string $name, string $host, int $status, string $group): array
    {
        return [
            'objid'      => $id,
            'objid_raw'  => $id,
            'device'     => $name,
            'device_raw' => $name,
            'host'       => $host,
            'host_raw'   => $host,
            'group'      => $group,
            'group_raw'  => $group,
            'probe'      => 'Local Probe',
            'probe_raw'  => 'Local Probe',
            'status'     => self::STATUS_TEXT[$status] ?? 'Unknown',
            'status_raw' => $status,
            'tags'       => 'demo',
            'tags_raw'   => 'demo',
        ];
    }

    /**
     * Capteurs fictifs, dans tous les états (le filtre filter_status du pilote ne garde que les alarmes).
     *
     * @return list<array<string, mixed>>
     */
    public function sensors(): array
    {
        return [
            $this->sensor(3001, 'Ping', 2001, 5, '<div class="status">Destination host unreachable</div>', 3600),
            $this->sensor(3002, 'Disk Free', 2001, 13, 'Free space below 5 % (acknowledged)', 7200),
            $this->sensor(3003, 'Memory', 2002, 4, 'Available memory &lt; 10 %', 900),
            $this->sensor(3004, 'Traffic Gi0/1', 2002, 10, 'Unusual traffic', 600),
            $this->sensor(3005, 'HTTP', 2004, 3, 'OK', 60),
            $this->sensor(3006, 'Toner', 2003, 7, 'Paused by user', 60),
            // Capteur d'un équipement que la clé ne voit pas.
            $this->sensor(3007, 'CPU Load', 2999, 14, 'Partial: 1 of 4 cores above 95 %', 1800),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sensor(int $id, string $name, int $device, int $status, string $message, int $age): array
    {
        // Date brute : jours depuis le 30/12/1899 (UTC ici).
        $raw = ($this->now - $age) / 86400 + 25569;

        return [
            'objid'         => $id,
            'objid_raw'     => $id,
            'sensor'        => $name,
            'sensor_raw'    => $name,
            'device'        => 'device-' . $device,
            'device_raw'    => 'device-' . $device,
            'parentid'      => $device,
            'parentid_raw'  => $device,
            'status'        => self::STATUS_TEXT[$status] ?? 'Unknown',
            'status_raw'    => $status,
            'message'       => $message,
            'message_raw'   => $message,
            'lastcheck'     => gmdate('n/j/Y g:i:s A', $this->now - $age),
            'lastcheck_raw' => $raw,
        ];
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
