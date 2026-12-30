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
 * Issue #1969 : faux serveur Centreon (API REST v2), données entièrement fictives.
 *
 * Écrit d'après la spécification OpenAPI officielle
 * (https://github.com/centreon/centreon/blob/develop/centreon/doc/API/centreon-api.yaml) : chemins,
 * paramètres limit (10 par défaut), page, search, sort_by, types, states, status_types, enveloppe
 * {"result": [...], "meta": {...}}, champs des schémas Monitoring.HostMain, Monitoring.ResourceMain et
 * Downtime.Host, meta.total plafonné à 1 000 avec meta.is_approximate, corps {"code", "message"} des
 * refus. Réponse de /platform/versions : https://docs.centreon.com/docs/api/rest-api-v2/.
 *
 * Choix du faux serveur là où la documentation ne dit rien, d'après le code source de Centreon :
 * - /platform/versions répond sans jeton ; un jeton inconnu ou expiré reçoit 401 ;
 * - resources_problems : tout état autre que UP, OK et PENDING ;
 * - une page au-delà de la dernière est vide ;
 * - un hôte interne « _Module_Meta » figure dans la liste des hôtes.
 *
 * Jetons reconnus (fictifs) :
 * - VIEWER_TOKEN    : sept hôtes, leurs problèmes et leurs maintenances ;
 * - MANY_TOKEN      : 1 200 hôtes et 1 300 problèmes, pour la pagination ;
 * - EMPTY_TOKEN     : utilisateur sans groupe d'accès, tout est vide ;
 * - FORBIDDEN_TOKEN : 403 ;
 * - tout autre jeton : 401.
 * Toute méthode autre que GET reçoit 405. GET generate-and-reload répond 204 comme le vrai serveur, et
 * l'appel est noté dans $reloads : il ne doit jamais arriver.
 */
final class MockCentreon
{
    public const VIEWER_TOKEN = 'mockcentreonviewertoken';
    public const MANY_TOKEN = 'mockcentreonmanytoken';
    public const EMPTY_TOKEN = 'mockcentreonemptytoken';
    public const FORBIDDEN_TOKEN = 'mockcentreonforbiddentoken';

    public const VERSION = '24.10.5';
    public const MANY_HOSTS = 1200;
    public const MANY_PROBLEMS = 1300;

    private const BASE = '/centreon/api/latest';
    private const HOST_STATES = [0 => 'UP', 1 => 'DOWN', 2 => 'UNREACHABLE', 4 => 'PENDING'];
    private const SERVICE_STATES = [0 => 'OK', 1 => 'WARNING', 2 => 'CRITICAL', 3 => 'UNKNOWN', 4 => 'PENDING'];

    /** Rechargements de la configuration demandés (doit rester à zéro). */
    public int $reloads = 0;

    private int $now;

    /**
     * @param int|null $maxLimit le serveur renvoie au plus ce nombre de lignes par page
     * @param bool $repeatLastPage une page au-delà de la dernière répète la dernière
     */
    public function __construct(
        ?int $now = null,
        private readonly ?int $maxLimit = null,
        private readonly bool $repeatLastPage = false
    ) {
        $this->now = $now ?? time();
    }

    /**
     * @param string $query chaîne de requête brute
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    public function handle(string $method, string $path, string $query, array $headers): array
    {
        if (strtoupper($method) !== 'GET') {
            return $this->refusal(405, 'Method Not Allowed');
        }
        if ($path === self::BASE . '/platform/versions') {
            [$major, $minor, $fix] = explode('.', self::VERSION);
            $web = ['version' => self::VERSION, 'major' => $major, 'minor' => $minor, 'fix' => $fix];

            return $this->json(200, ['web' => $web, 'widgets' => (object) [], 'modules' => (object) []]);
        }
        $token = (string) (array_change_key_case($headers)['x-auth-token'] ?? '');
        if ($token === self::FORBIDDEN_TOKEN) {
            return $this->refusal(403, 'You are not authorized to access this resource');
        }
        if (!in_array($token, [self::VIEWER_TOKEN, self::MANY_TOKEN, self::EMPTY_TOKEN], true)) {
            return $this->refusal(401, 'Invalid credentials.');
        }
        if ($path === self::BASE . '/configuration/monitoring-servers/generate-and-reload') {
            $this->reloads++;

            return ['status' => 204, 'body' => '', 'retry_after' => 0];
        }
        $params = [];
        parse_str($query, $params);
        $many = $token === self::MANY_TOKEN;
        $rows = match ($path) {
            self::BASE . '/monitoring/hosts'           => $many ? $this->manyHosts() : $this->hosts(),
            self::BASE . '/monitoring/resources'       => self::filterResources(
                $many ? $this->manyProblems() : $this->resources(),
                $params
            ),
            self::BASE . '/monitoring/hosts/downtimes' => $many ? [] : $this->filterDowntimes($params),
            default                                    => null,
        };
        if ($rows === null) {
            return $this->refusal(404, 'Not Found');
        }

        return $this->listing($token === self::EMPTY_TOKEN ? [] : $rows, $params, $path);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<mixed> $params
     * @return array{status: int, body: string, retry_after: int}
     */
    private function listing(array $rows, array $params, string $path): array
    {
        $limit = (int) ($params['limit'] ?? 10);
        $page = (int) ($params['page'] ?? 1);
        if ($limit < 1 || $page < 1) {
            return $this->refusal(400, 'Invalid pagination');
        }
        $size = min($limit, $this->maxLimit ?? $limit);
        $last = max(1, (int) ceil(count($rows) / $size));
        $shown = $this->repeatLastPage ? min($page, $last) : $page;
        $meta = ['page' => $page, 'limit' => $size, 'search' => (object) [], 'sort_by' => (object) []];
        $total = count($rows);
        if (str_ends_with($path, '/resources')) {
            $meta['is_approximate'] = $total > 1000;
            $total = min($total, 1000);
        }

        return $this->json(200, [
            'result' => array_slice($rows, ($shown - 1) * $size, $size),
            'meta'   => $meta + ['total' => $total],
        ]);
    }

    /**
     * Filtres types, states (resources_problems) et status_types.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<mixed> $params
     * @return list<array<string, mixed>>
     */
    private static function filterResources(array $rows, array $params): array
    {
        $list = static fn (string $name): array => (array) json_decode((string) ($params[$name] ?? '[]'), true);
        $types = $list('types');
        $problems = in_array('resources_problems', $list('states'), true);
        $hard = $list('status_types') === ['hard'];

        return array_values(array_filter($rows, static fn (array $row): bool
            => ($types === [] || in_array($row['type'], $types, true))
            && (!$problems || !in_array($row['status']['name'], ['UP', 'OK', 'PENDING'], true))
            && (!$hard || str_contains($row['tries'], '(H)'))));
    }

    /**
     * Recherche documentée : {"$and":[{"end_time":{"$gt":…}},{"is_cancelled":{"$neq":1}}]}.
     *
     * @param array<mixed> $params
     * @return list<array<string, mixed>>
     */
    private function filterDowntimes(array $params): array
    {
        $search = json_decode((string) ($params['search'] ?? ''), true);
        $after = (int) ($search['$and'][0]['end_time']['$gt'] ?? 0);
        $noCancelled = ($search['$and'][1]['is_cancelled']['$neq'] ?? null) === 1;

        return array_values(array_filter($this->downtimes(), static fn (array $row): bool
            => (int) strtotime($row['end_time']) > $after && (!$noCancelled || !$row['is_cancelled'])));
    }

    private function date(int $offset): string
    {
        // Fuseau du serveur Centreon, différent de celui de GLPI : la date porte son décalage.
        return (new \DateTimeImmutable('@' . ($this->now + $offset)))
            ->setTimezone(new \DateTimeZone('+05:00'))->format(\DATE_ATOM);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function hosts(): array
    {
        return [
            $this->host(11, 'srv-web01', '192.0.2.11', 1),
            $this->host(12, 'srv-db01.example.test', 'srv-db01.example.test', 0, 1, 1),
            $this->host(13, 'sw-branch', '192.0.2.13', 2),
            $this->host(14, 'srv-new', '192.0.2.14', 4),
            // Panne pas encore confirmée (SOFT).
            $this->host(15, 'srv-soft', '192.0.2.15', 1, 0),
            $this->host(16, 'srv-app01', '192.0.2.16', 0),
            $this->host(17, '_Module_Meta', '', 0),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function manyHosts(): array
    {
        return array_map(
            fn (int $i): array => $this->host(1000 + $i, sprintf('host%04d', $i), '', 0),
            range(1, self::MANY_HOSTS)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function host(int $id, string $name, string $address, int $state, int $type = 1, int $depth = 0): array
    {
        return [
            'id'                       => $id,
            'alias'                    => 'Alias of ' . $name,
            'display_name'             => $name,
            'name'                     => $name,
            'state'                    => $state,
            'poller_id'                => 1,
            'acknowledged'             => false,
            'address_ip'               => $address,
            'check_attempt'            => 1,
            'checked'                  => $state !== 4,
            'last_check'               => $state === 4 ? null : $this->date(-60),
            'last_state_change'        => $this->date(-3600),
            'max_check_attempts'       => 3,
            'output'                   => 'OK - rta 0.100ms lost 0%',
            'passive_checks'           => false,
            'state_type'               => $type,
            'timezone'                 => ':Asia/Karachi',
            'scheduled_downtime_depth' => $depth,
            'criticality'              => null,
            'services'                 => [],
        ];
    }

    /**
     * Hôtes et services dans tous les états : le filtre du pilote ne garde que les problèmes confirmés.
     *
     * @return list<array<string, mixed>>
     */
    public function resources(): array
    {
        return [
            $this->resource(11, null, 'srv-web01', 1, "CRITICAL - Host unreachable\n<script>alert(1)</script>", 3600),
            $this->resource(13, null, 'sw-branch', 2, 'Parent down', 3000),
            $this->resource(14, null, 'srv-new', 4, null, 60),
            $this->resource(15, null, 'srv-soft', 1, 'CRITICAL - Host unreachable', 30, ['tries' => '1/3 (S)']),
            $this->resource(16, null, 'srv-app01', 0, 'OK', 90000),
            $this->resource(11, 21, 'Ping', 2, 'CRITICAL - 192.0.2.11 lost 100%', 3500, ['is_acknowledged' => true]),
            $this->resource(12, 22, 'Disk-/', 1, 'WARNING: Disk used 92%', 7200, ['is_in_downtime' => true]),
            $this->resource(16, 23, 'Memory', 3, 'UNKNOWN: SNMP timeout', 600),
            $this->resource(16, 24, 'Load', 2, 'CRITICAL: Load 1 min 42', 1200),
            $this->resource(16, 25, 'Cpu', 0, 'OK: CPU 3%', 1200),
            $this->resource(16, 26, 'Swap', 4, null, 60),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function manyProblems(): array
    {
        return array_map(
            fn (int $i): array => $this->resource(1000 + ($i % 1200) + 1, 5000 + $i, 'Ping', 1, 'WARNING', $i),
            range(1, self::MANY_PROBLEMS)
        );
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function resource(
        int $hostId,
        ?int $serviceId,
        string $name,
        int $state,
        ?string $output,
        int $age,
        array $changes = []
    ): array {
        $isHost = $serviceId === null;

        return $changes + [
            'uuid'                   => 'h' . $hostId . ($isHost ? '' : '-s' . $serviceId),
            'type'                   => $isHost ? 'host' : 'service',
            'short_type'             => $isHost ? 'h' : 's',
            'id'                     => $serviceId ?? $hostId,
            'host_id'                => $hostId,
            'service_id'             => $serviceId,
            'name'                   => $name,
            'alias'                  => null,
            'fqdn'                   => null,
            'monitoring_server_name' => 'Central',
            'parent'                 => $isHost ? null : ['type' => 'host', 'id' => $hostId, 'name' => 'h' . $hostId],
            'status'                 => [
                'code' => $state,
                'name' => ($isHost ? self::HOST_STATES : self::SERVICE_STATES)[$state],
            ],
            'is_in_downtime'         => false,
            'is_acknowledged'        => false,
            'duration'               => '1h',
            'last_status_change'     => $this->date(-$age),
            'tries'                  => '3/3 (H)',
            'last_check'             => '1m',
            'information'            => $output,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function downtimes(): array
    {
        return [
            // En cours sur srv-db01 ; terminée et annulée : écartées par la recherche.
            $this->downtime(301, 12, -1800, 5400, true),
            $this->downtime(302, 12, -90000, -80000, true),
            $this->downtime(303, 16, 600, 7200, false, true),
            // Prévues sur srv-app01 : la plus proche est gardée.
            $this->downtime(304, 16, 172800, 180000, false),
            $this->downtime(305, 16, 86400, 90000, false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function downtime(
        int $id,
        int $hostId,
        int $from,
        int $until,
        bool $started,
        bool $cancelled = false
    ): array {
        return [
            'id'                => $id,
            'author_id'         => 3,
            'author_name'       => 'operator',
            'host_id'           => $hostId,
            'comment'           => 'Fictitious maintenance',
            'duration'          => $until - $from,
            'entry_time'        => $this->date($from - 600),
            'start_time'        => $this->date($from),
            'end_time'          => $this->date($until),
            'deletion_time'     => $cancelled ? $this->date(-60) : null,
            'actual_start_time' => $started ? $this->date($from) : null,
            'actual_end_time'   => null,
            'is_started'        => $started,
            'is_cancelled'      => $cancelled,
            'is_fixed'          => true,
        ];
    }

    /**
     * @return array{status: int, body: string, retry_after: int}
     */
    private function refusal(int $status, string $message): array
    {
        return $this->json($status, ['code' => $status, 'message' => $message]);
    }

    /**
     * @param array<mixed> $data
     * @return array{status: int, body: string, retry_after: int}
     */
    private function json(int $status, array $data): array
    {
        return ['status' => $status, 'body' => (string) json_encode($data), 'retry_after' => 0];
    }
}
