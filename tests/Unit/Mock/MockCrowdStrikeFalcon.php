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
 * Issue #850 : fausse API CrowdStrike Falcon (cloud eu-1), données entièrement fictives, utilisée
 * en mémoire par les tests (transport injecté dans CrowdStrikeFalconClient).
 *
 * Construite d'après la documentation officielle publique (developer.crowdstrike.com), sans champ
 * inventé :
 * - hôte du cloud eu-1 : https://developer.crowdstrike.com/llms.txt
 * - POST /oauth2/token, paramètres de formulaire client_id, client_secret ; réponse access_token,
 *   token_type, expires_in :
 *   https://developer.crowdstrike.com/api-reference/operations/oauth2AccessToken.md
 * - GET /devices/queries/devices/v1 (offset entier, limit 1 à 5000 ; resources = identifiants) :
 *   https://developer.crowdstrike.com/api-reference/operations/QueryDevicesByFilter.md
 * - GET /devices/entities/devices/v2 (ids répété, 100 au plus ; resources = postes) :
 *   https://developer.crowdstrike.com/api-reference/operations/GetDeviceDetailsV2.md
 *   https://github.com/CrowdStrike/falconpy/blob/main/src/falconpy/_endpoint/_hosts.py
 * - GET /alerts/queries/alerts/v2 (filter FQL, sort, offset, limit 100 par défaut, 10000 au plus) :
 *   https://developer.crowdstrike.com/api-reference/operations/GetQueriesAlertsV2.md
 * - POST /alerts/entities/alerts/v2 (corps composite_ids ; resources = alertes) :
 *   https://developer.crowdstrike.com/api-reference/operations/PostEntitiesAlertsV2.md
 * - filtre de date FQL : https://developer.crowdstrike.com/api-reference/falcon-query-language.md
 * - enveloppe meta (query_time, pagination offset/limit/total, powered_by, trace_id), errors
 *   (code, message), resources : https://developer.crowdstrike.com/sdks/python/responses.md
 *
 * Non décrits par la documentation, donc choisis ici sans prétendre imiter le vrai service : le
 * code de réussite du jeton (201 ; le client accepte tout code 2xx), le code d'un refus des
 * identifiants (401) et le contenu des messages d'erreur.
 *
 * Clients (client_id ; le secret attendu est « <client_id>-secret ») :
 * - reader   : tout est lisible ;
 * - noalerts : alertes refusées (403, droit « Alerts: READ » absent) ;
 * - ratelimit : 429 à partir de la deuxième page d'identifiants de postes ;
 * - tout autre : 401 à la demande du jeton.
 * Toute opération hors de la liste lue par le connecteur reçoit 405 (méthode) ou 404 (chemin) :
 * CrowdStrike ne doit jamais recevoir d'action.
 */
final class MockCrowdStrikeFalcon
{
    public const READER = 'reader';
    public const NO_ALERTS = 'noalerts';
    public const RATE_LIMIT = 'ratelimit';

    public const CLOUD = 'eu-1';
    public const HOST = 'api.eu-1.crowdstrike.com';

    /** Adresse fictive de la console (lien falcon_host_link des alertes). */
    public const CONSOLE = 'https://falcon.eu-1.crowdstrike.com';

    private const TRACE_ID = 'f0000000-0000-4000-8000-000000000850';

    /** @var list<array{method: string, url: string}> */
    public array $calls = [];

    /**
     * @param int $now référence des dates fictives (heure de la session de test, jamais l'horloge)
     * @param int $pageSize taille de page imposée (plus petite que demandée pour éprouver la
     *     pagination) ; 0 : celle demandée
     */
    public function __construct(private readonly int $now, private readonly int $pageSize = 0)
    {
    }

    public static function secret(string $clientId): string
    {
        return $clientId . '-secret';
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    public function handle(string $method, string $url, array $headers, ?string $body): array
    {
        $method = strtoupper($method);
        $this->calls[] = ['method' => $method, 'url' => $url];
        $headers = array_change_key_case($headers);
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') !== self::HOST) {
            return $this->error(404, 'unknown host');
        }
        $path = (string) ($parts['path'] ?? '');
        $query = $this->query((string) ($parts['query'] ?? ''));
        $routes = [
            '/oauth2/token'                => 'POST',
            '/devices/queries/devices/v1'  => 'GET',
            '/devices/entities/devices/v2' => 'GET',
            '/alerts/queries/alerts/v2'    => 'GET',
            '/alerts/entities/alerts/v2'   => 'POST',
        ];
        if (!isset($routes[$path])) {
            return $this->error(404, 'not found');
        }
        if ($routes[$path] !== $method) {
            return $this->error(405, 'method not allowed');
        }
        if ($path === '/oauth2/token') {
            return $this->token($headers, (string) $body);
        }
        $client = $this->clientOf((string) ($headers['authorization'] ?? ''));
        if ($client === null) {
            return $this->error(401, 'access denied, authorization failed');
        }

        return match ($path) {
            '/devices/queries/devices/v1'  => $this->queryDevices($client, $query),
            '/devices/entities/devices/v2' => $this->deviceDetails($query['ids'] ?? []),
            '/alerts/queries/alerts/v2'    => $client === self::NO_ALERTS
                ? $this->error(403, 'access denied, authorization failed')
                : $this->queryAlerts($query),
            default                        => $client === self::NO_ALERTS
                ? $this->error(403, 'access denied, authorization failed')
                : $this->alertDetails((string) $body, $headers),
        };
    }

    /**
     * Paramètres de requête, les valeurs répétées gardées en liste (format « multi »).
     *
     * @return array<string, list<string>>
     */
    private function query(string $query): array
    {
        $values = [];
        foreach ($query === '' ? [] : explode('&', $query) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $values[rawurldecode($key)][] = rawurldecode($value);
        }

        return $values;
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    private function token(array $headers, string $body): array
    {
        $form = [];
        parse_str($body, $form);
        $client = (string) ($form['client_id'] ?? '');
        if (
            !str_starts_with((string) ($headers['content-type'] ?? ''), 'application/x-www-form-urlencoded')
            || !in_array($client, [self::READER, self::NO_ALERTS, self::RATE_LIMIT], true)
            || ($form['client_secret'] ?? '') !== self::secret($client)
        ) {
            return $this->error(401, 'access denied, invalid client');
        }

        return [
            'status'      => 201,
            'body'        => (string) json_encode([
                'access_token' => 'mock-token.' . base64_encode($client),
                'token_type'   => 'bearer',
                'expires_in'   => 1799,
            ]),
            'retry_after' => 0,
        ];
    }

    private function clientOf(string $authorization): ?string
    {
        if (preg_match('/^Bearer mock-token\.([A-Za-z0-9+\/=]+)$/', $authorization, $m) !== 1) {
            return null;
        }
        $client = base64_decode($m[1], true);

        return is_string($client) && $client !== '' ? $client : null;
    }

    /**
     * @param array<string, list<string>> $query
     * @return array{status: int, body: string, retry_after: int}
     */
    private function queryDevices(string $client, array $query): array
    {
        $limit = (int) ($query['limit'][0] ?? 100);
        $offset = (int) ($query['offset'][0] ?? 0);
        if ($limit < 1 || $limit > 5000 || $offset < 0) {
            return $this->error(400, 'invalid limit or offset');
        }
        if ($client === self::RATE_LIMIT && $offset > 0) {
            return $this->error(429, 'API rate limit exceeded');
        }

        return $this->paged(array_column($this->devices(), 'device_id'), $offset, $limit);
    }

    /**
     * @param list<string> $ids
     * @return array{status: int, body: string, retry_after: int}
     */
    private function deviceDetails(array $ids): array
    {
        if ($ids === [] || count($ids) > 100) {
            return $this->error(400, 'between 1 and 100 ids');
        }
        $devices = array_values(array_filter(
            $this->devices(),
            static fn (array $device): bool => in_array($device['device_id'], $ids, true)
        ));

        return $this->envelope($devices, null);
    }

    /**
     * Identifiants des alertes, filtrées par created_timestamp:>='…' et triées par date de
     * création croissante (« created_timestamp|asc »).
     *
     * @param array<string, list<string>> $query
     * @return array{status: int, body: string, retry_after: int}
     */
    private function queryAlerts(array $query): array
    {
        $limit = (int) ($query['limit'][0] ?? 100);
        $offset = (int) ($query['offset'][0] ?? 0);
        if ($limit < 0 || $limit > 10000 || $offset < 0) {
            return $this->error(400, 'invalid limit or offset');
        }
        $limit = $limit === 0 ? 100 : $limit;
        $filter = (string) ($query['filter'][0] ?? '');
        $since = null;
        if ($filter !== '') {
            if (preg_match("/^created_timestamp:>='([^']+)'$/", $filter, $m) !== 1) {
                return $this->error(400, 'unsupported filter in this mock');
            }
            $since = strtotime($m[1]);
        }
        $alerts = array_values(array_filter(
            $this->alerts(),
            static fn (array $alert): bool => $since === null || strtotime($alert['created_timestamp']) >= $since
        ));
        if (($query['sort'][0] ?? '') === 'created_timestamp|asc') {
            usort($alerts, static fn (array $a, array $b): int
                => strcmp($a['created_timestamp'], $b['created_timestamp']));
        }

        return $this->paged(array_column($alerts, 'composite_id'), $offset, $limit);
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    private function alertDetails(string $body, array $headers): array
    {
        $json = json_decode($body, true);
        $ids = is_array($json) ? ($json['composite_ids'] ?? null) : null;
        if (
            !str_starts_with((string) ($headers['content-type'] ?? ''), 'application/json')
            || !is_array($ids)
            || $ids === []
        ) {
            return $this->error(400, 'composite_ids is required');
        }

        return $this->envelope(array_values(array_filter(
            $this->alerts(),
            static fn (array $alert): bool => in_array($alert['composite_id'], $ids, true)
        )), null);
    }

    /**
     * @param list<string> $ids
     * @return array{status: int, body: string, retry_after: int}
     */
    private function paged(array $ids, int $offset, int $limit): array
    {
        if ($this->pageSize > 0) {
            $limit = min($limit, $this->pageSize);
        }

        return $this->envelope(
            array_slice($ids, $offset, $limit),
            ['offset' => $offset, 'limit' => $limit, 'total' => count($ids)]
        );
    }

    /**
     * Postes fictifs, champs de la réponse documentée de GetDeviceDetailsV2.
     *
     * @return list<array<string, mixed>>
     */
    private function devices(): array
    {
        return [
            $this->device('a1000000000000000000000000000001', 'POSTE-CS-01', '', 1),
            // Nom changé dans la console : rapprochement par numéro de série.
            $this->device('a1000000000000000000000000000002', 'LAPTOP-RENOMME', 'CSFICT02', 2),
            $this->device('a1000000000000000000000000000003', 'SRV-CS-03', '', 1),
            // Pas vu depuis 30 jours : pas compté actif.
            $this->device('a1000000000000000000000000000004', 'POSTE-ANCIEN-04', '', 30),
            // Aucun ordinateur GLPI de ce nom.
            $this->device('a1000000000000000000000000000005', 'INCONNU-05', '', 1),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function device(string $id, string $hostname, string $serial, int $daysAgo): array
    {
        return [
            'agent_version'   => '7.20.19012.0',
            'cid'             => 'c0000000000000000000000000000850',
            'device_id'       => $id,
            'device_policies' => [],
            'first_seen'      => gmdate('Y-m-d\TH:i:s\Z', $this->now - 400 * 86400),
            'hostname'        => $hostname,
            'last_seen'       => gmdate('Y-m-d\TH:i:s\Z', $this->now - $daysAgo * 86400 + 3600),
            'local_ip'        => '192.168.1.20',
            'mac_address'     => '00-00-5e-00-53-01',
            'os_product_name' => 'Windows 11 Pro',
            'os_version'      => 'Windows 11',
            'platform_name'   => 'Windows',
            'serial_number'   => $serial,
            'status'          => 'normal',
            'tags'            => [],
        ];
    }

    /**
     * Alertes fictives, champs de la réponse documentée de PostEntitiesAlertsV2.
     *
     * @return list<array<string, mixed>>
     */
    private function alerts(): array
    {
        return [
            $this->alert(1, 'a1000000000000000000000000000001', 'High', 70, 5, self::CONSOLE . '/detections/1'),
            $this->alert(2, 'a1000000000000000000000000000002', 'Medium', 50, 4, ''),
            // Poste inconnu de la console ; lien piégé, à ne pas garder.
            $this->alert(3, 'a9999999999999999999999999999999', 'Low', 30, 3, 'javascript:alert(1)'),
            // Plus ancienne que la première lecture (30 jours) : pas lue.
            $this->alert(4, 'a1000000000000000000000000000003', 'Critical', 90, 40, ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function alert(
        int $n,
        string $agentId,
        string $severityName,
        int $severity,
        int $daysAgo,
        string $link
    ): array
    {
        $cid = 'c0000000000000000000000000000850';

        return [
            'agent_id'          => $agentId,
            'cid'               => $cid,
            'cmdline'           => 'powershell.exe -enc FICTIF',
            'composite_id'      => $cid . ':ind:' . $agentId . ':' . (1000000000 + $n) . '-10197-850' . $n,
            'created_timestamp' => gmdate('Y-m-d\TH:i:s.000\Z', $this->now - $daysAgo * 86400),
            'description'       => 'Description fictive de l alerte ' . $n,
            'display_name'      => 'Alerte fictive ' . $n,
            'falcon_host_link'  => $link,
            'filename'          => 'outil.exe',
            'filepath'          => '\\Device\\HarddiskVolume3\\Fictif\\outil.exe',
            'md5'               => str_repeat('c', 32),
            'name'              => 'FictiveDetection' . $n,
            'product'           => 'epp',
            'severity'          => $severity,
            'severity_name'     => $severityName,
            'sha256'            => str_repeat('d', 64),
            'status'            => 'new',
            'tactic'            => 'Execution',
            'tactic_id'         => 'TA0002',
            'technique'         => 'Command and Scripting Interpreter',
            'technique_id'      => 'T1059',
            'timestamp'         => gmdate('Y-m-d\TH:i:s.000\Z', $this->now - $daysAgo * 86400),
            'type'              => 'ldt',
            'user_name'         => 'utilisateur.fictif',
            'device'            => [],
        ];
    }

    /**
     * @param list<mixed> $resources
     * @param array{offset: int, limit: int, total: int}|null $pagination
     * @return array{status: int, body: string, retry_after: int}
     */
    private function envelope(array $resources, ?array $pagination): array
    {
        $meta = ['query_time' => 0.01, 'powered_by' => 'mock-850', 'trace_id' => self::TRACE_ID];
        if ($pagination !== null) {
            $meta['pagination'] = $pagination;
        }

        return [
            'status'      => 200,
            'body'        => (string) json_encode(['meta' => $meta, 'errors' => [], 'resources' => $resources]),
            'retry_after' => 0,
        ];
    }

    /**
     * @return array{status: int, body: string, retry_after: int}
     */
    private function error(int $status, string $message): array
    {
        return [
            'status'      => $status,
            'body'        => (string) json_encode([
                'meta'      => ['query_time' => 0.0, 'powered_by' => 'mock-850', 'trace_id' => self::TRACE_ID],
                'errors'    => [['code' => $status, 'message' => $message]],
                'resources' => [],
            ]),
            'retry_after' => 0,
        ];
    }
}
