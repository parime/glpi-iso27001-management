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
 * Issue #850 : faux Sophos Central (Sophos ID, « Who am I? », API régionale), données entièrement
 * fictives, utilisé en mémoire par les tests (transport injecté dans SophosCentralClient).
 *
 * Construit d'après la documentation officielle publique (developer.sophos.com), sans champ inventé :
 * - POST https://id.sophos.com/api/v2/oauth2/token, corps grant_type=client_credentials,
 *   client_id, client_secret, scope=token ; réponse reprise de l'exemple du guide
 *   (access_token, errorCode, expires_in 3600, message, refresh_token, token_type, trackingId) :
 *   https://developer.sophos.com/getting-started-tenant/
 * - GET https://api.central.sophos.com/whoami/v1 : id, idType, apiHosts (global, dataRegion) :
 *   https://developer.sophos.com/concepts/authentication/
 * - GET <dataRegion>/endpoint/v1/endpoints et /common/v1/alerts, en-têtes Authorization: Bearer et
 *   X-Tenant-ID, pagination par clé (pageFromKey, pages.nextKey absent à la fin, pageTotal donne
 *   pages.items), objets et valeurs des exemples de réponse :
 *   https://developer.sophos.com/reference/endpoint-v1/endpoints/list-endpoints-by-tenant-id/
 *   https://developer.sophos.com/reference/common-v1/alerts/get-alerts/
 *   https://developer.sophos.com/concepts/pagination/
 * - erreurs : objet { error, message, correlationId } avec 400, 401, 403, 405, 429 :
 *   https://developer.sophos.com/concepts/errors/
 * La documentation ne précise pas le code renvoyé par Sophos ID pour des identifiants refusés :
 * le faux serveur répond 401 (supposition, voir la PR).
 *
 * Identifiants (client_id ; le secret attendu est « <client_id>-secret ») :
 * - mock-reader    : tenant lisible en entier (région api-eu01) ;
 * - mock-partner   : identifiants d'un partenaire (idType partner, sans dataRegion) ;
 * - mock-noalerts  : alertes refusées (403) ;
 * - mock-ratelimit : 429 à partir de la deuxième page des postes ;
 * - tout autre     : 401 à la demande du jeton.
 * Toute méthode autre que GET vers l'API reçoit 405 : Sophos ne doit jamais recevoir d'action.
 */
final class MockSophosCentral
{
    public const READER = 'mock-reader';
    public const PARTNER = 'mock-partner';
    public const NO_ALERTS = 'mock-noalerts';
    public const RATE_LIMIT = 'mock-ratelimit';

    public const TENANT_ID = '7e29b4c2-e68a-4617-bfe1-844666b5300f';
    public const DATA_REGION = 'https://api-eu01.central.sophos.com';

    /** @var list<array{method: string, url: string}> */
    public array $calls = [];

    private int $now;

    /**
     * @param int $pageSize taille de page par défaut (50 selon la documentation ; plus petite pour
     *     éprouver la pagination)
     */
    public function __construct(private readonly int $pageSize = 50, ?int $now = null)
    {
        $this->now = $now ?? time();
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
        $this->calls[] = ['method' => strtoupper($method), 'url' => $url];
        $headers = array_change_key_case($headers);
        if ($url === 'https://id.sophos.com/api/v2/oauth2/token') {
            return $this->token($method, $headers, (string) $body);
        }
        if (strtoupper($method) !== 'GET') {
            return $this->error(405, 'methodNotAllowed');
        }
        $client = $this->clientOf((string) ($headers['authorization'] ?? ''));
        if ($client === null) {
            return $this->error(401, 'unauthorized');
        }
        $parts = parse_url($url);
        $query = [];
        parse_str((string) ($parts['query'] ?? ''), $query);
        $base = $parts['scheme'] . '://' . $parts['host'];
        $path = (string) ($parts['path'] ?? '');
        if ($base . $path === 'https://api.central.sophos.com/whoami/v1') {
            return $this->whoami($client);
        }
        if ($base !== self::DATA_REGION || ($headers['x-tenant-id'] ?? '') !== self::TENANT_ID) {
            return $this->error(400, 'badRequest');
        }

        return match ($path) {
            '/endpoint/v1/endpoints' => $this->paged($this->endpoints(), $query, $client === self::RATE_LIMIT),
            '/common/v1/alerts'      => $client === self::NO_ALERTS
                ? $this->error(403, 'forbidden')
                : $this->paged($this->alerts((string) ($query['from'] ?? '')), $query, false),
            default                  => $this->error(404, 'notFound'),
        };
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    private function token(string $method, array $headers, string $body): array
    {
        $form = [];
        parse_str($body, $form);
        if (
            strtoupper($method) !== 'POST'
            || !str_starts_with((string) ($headers['content-type'] ?? ''), 'application/x-www-form-urlencoded')
            || ($form['grant_type'] ?? '') !== 'client_credentials'
            || ($form['scope'] ?? '') !== 'token'
        ) {
            return $this->error(400, 'badRequest');
        }
        $client = (string) ($form['client_id'] ?? '');
        $known = [self::READER, self::PARTNER, self::NO_ALERTS, self::RATE_LIMIT];
        if (!in_array($client, $known, true) || ($form['client_secret'] ?? '') !== self::secret($client)) {
            return $this->error(401, 'unauthorized');
        }

        return $this->json(200, [
            'access_token'  => 'mock-jwt.' . $client,
            'errorCode'     => 'success',
            'expires_in'    => 3600,
            'message'       => 'OK',
            'refresh_token' => 'mock-refresh',
            'token_type'    => 'bearer',
            'trackingId'    => '00000000-0000-4000-8000-000000000850',
        ]);
    }

    /**
     * @return array{status: int, body: string, retry_after: int}
     */
    private function whoami(string $client): array
    {
        if ($client === self::PARTNER) {
            return $this->json(200, [
                'id'       => '5ac55058-622d-4929-8e5d-8ff554f312fe',
                'idType'   => 'partner',
                'apiHosts' => ['global' => 'https://api.central.sophos.com'],
            ]);
        }

        return $this->json(200, [
            'id'       => self::TENANT_ID,
            'idType'   => 'tenant',
            'apiHosts' => ['global' => 'https://api.central.sophos.com', 'dataRegion' => self::DATA_REGION],
        ]);
    }

    private function clientOf(string $authorization): ?string
    {
        if (preg_match('/^Bearer mock-jwt\.(mock-[a-z]+)$/', $authorization, $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $query
     * @return array{status: int, body: string, retry_after: int}
     */
    private function paged(array $items, array $query, bool $rateLimit): array
    {
        $size = isset($query['pageSize']) ? (int) $query['pageSize'] : $this->pageSize;
        if ($size < 1 || $size > 1000) {
            return $this->error(400, 'badRequest');
        }
        $from = (int) ($query['pageFromKey'] ?? 0);
        if ($rateLimit && $from > 0) {
            return $this->error(429, 'tooManyRequests', 30);
        }
        $page = array_slice($items, $from, $size);
        $pages = ['fromKey' => (string) $from, 'size' => $size, 'maxSize' => 1000];
        if ($from + $size < count($items)) {
            $pages['nextKey'] = (string) ($from + $size);
        }
        if (($query['pageTotal'] ?? '') === 'true') {
            $pages['total'] = (int) ceil(count($items) / $size);
            $pages['items'] = count($items);
        }

        return $this->json(200, ['items' => $page, 'pages' => $pages]);
    }

    /**
     * Postes fictifs, champs de l'exemple « full » de la documentation.
     *
     * @return list<array<string, mixed>>
     */
    private function endpoints(): array
    {
        return [
            $this->endpoint('4f725e46-a174-45a7-a352-49ed15840ab1', 'POSTE-SOPHOS-01', 'good', true, 1, 'windows'),
            $this->endpoint(
                '5a8c2e10-1b2c-4d3e-8f90-0a1b2c3d4e02',
                'MAC-SOPHOS-02',
                'bad',
                true,
                2,
                'macOS',
                'C02FICTIF02',
            ),
            $this->endpoint('6b9d3f21-2c3d-4e4f-9a01-1b2c3d4e5f03', 'SRV-SOPHOS-03', 'suspicious', false, 3, 'linux'),
            // Poste silencieux depuis 30 jours : pas compté actif.
            $this->endpoint('7cae4032-3d4e-4f50-8b12-2c3d4e5f6a04', 'POSTE-ANCIEN-04', 'unknown', null, 30, 'windows'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function endpoint(
        string $id,
        string $hostname,
        string $health,
        ?bool $tamper,
        int $daysAgo,
        string $platform,
        string $serial = ''
    ): array {
        $item = [
            'id'       => $id,
            'type'     => $platform === 'linux' ? 'server' : 'computer',
            'tenant'   => ['id' => self::TENANT_ID],
            'hostname' => $hostname,
            'health'   => [
                'overall'  => $health,
                'threats'  => ['status' => $health === 'bad' ? 'bad' : 'good'],
                'services' => [
                    'status'         => $health === 'suspicious' ? 'bad' : 'good',
                    'serviceDetails' => [['name' => 'Sophos Anti-Virus', 'status' => 'running']],
                ],
            ],
            'os'       => [
                'isServer' => $platform === 'linux', 'platform' => $platform,
                'name' => $platform === 'macOS'
                    ? 'macOS Sonoma'
                    : ($platform === 'linux' ? 'Ubuntu 24.04' : 'Windows 11 Pro'),
                'majorVersion' => 10, 'minorVersion' => 0, 'build' => 17134,
            ],
            'ipv4Addresses'    => ['10.10.10.100'],
            'associatedPerson' => ['viaLogin' => $hostname . '\\admin'],
            'assignedProducts' => [
                ['code' => 'coreAgent', 'version' => '2024.3.1.2', 'status' => 'installed'],
                ['code' => 'interceptX', 'version' => '2024.3.2.1', 'status' => 'installed'],
            ],
            'lastSeenAt' => gmdate('Y-m-d\TH:i:s.700\Z', $this->now - $daysAgo * 3600 * 24 + 3600),
            'online'     => $daysAgo <= 1,
        ];
        if ($tamper !== null) {
            $item['tamperProtectionSupported'] = true;
            $item['tamperProtectionEnabled'] = $tamper;
        }
        if ($serial !== '') {
            $item['serialNumber'] = $serial;
        }

        return $item;
    }

    /**
     * Alertes fictives (champs de l'exemple de la documentation), filtrées par « from » (inclusif).
     *
     * @return list<array<string, mixed>>
     */
    private function alerts(string $from): array
    {
        $alerts = [
            $this->alert(
                'a5ded91c-6575-435c-a6b4-64b94f904801',
                'malware',
                'high',
                'Event::Endpoint::Threat',
                'POSTE-SOPHOS-01',
                '4f725e46-a174-45a7-a352-49ed15840ab1',
                5,
            ),
            $this->alert(
                'f9415c5f-e0e9-41d7-8126-1956223a6602',
                'pua',
                'medium',
                'Event::Endpoint::PUADetected',
                'MAC-SOPHOS-02',
                '5a8c2e10-1b2c-4d3e-8f90-0a1b2c3d4e02',
                4,
            ),
            $this->alert(
                'b1c2d3e4-f5a6-4b7c-8d9e-0f1a2b3c4d03',
                'runtimeDetections',
                'high',
                'Event::Endpoint::CoreSuspiciousBehaviour',
                'HOTE-INCONNU-99',
                '9f0e1d2c-3b4a-4c5d-8e6f-7a8b9c0d1e99',
                3,
            ),
            // Catégorie de santé : non proposée comme incident.
            $this->alert(
                'c2d3e4f5-a6b7-4c8d-9e0f-1a2b3c4d5e04',
                'updating',
                'medium',
                'Event::Endpoint::OutOfDate',
                'POSTE-ANCIEN-04',
                '7cae4032-3d4e-4f50-8b12-2c3d4e5f6a04',
                2,
            ),
        ];
        if ($from === '') {
            return $alerts;
        }
        $limit = strtotime($from);

        return array_values(array_filter(
            $alerts,
            static fn (array $alert): bool => strtotime($alert['raisedAt'] . 'Z') >= $limit
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function alert(
        string $id,
        string $category,
        string $severity,
        string $type,
        string $host,
        string $agentId,
        int $daysAgo
    ): array {
        return [
            'id'             => $id,
            'allowedActions' => ['acknowledge'],
            'category'       => $category,
            'description'    => sprintf('Détection fictive %s sur %s', $category, $host),
            'groupKey'       => 'MSxFdmVudDo6RW5kcG9pbnQ6Ok91dE9mRGF0ZSw1MTMs',
            'managedAgent'   => ['id' => $agentId, 'type' => 'computer', 'name' => $host],
            'person'         => ['id' => '17dd896f-ee9f-4f7d-a2a2-6a8c0b48ff15', 'name' => 'Utilisateur Fictif'],
            'product'        => 'endpoint',
            'raisedAt'       => gmdate('Y-m-d\TH:i:s.780', $this->now - $daysAgo * 86400),
            'severity'       => $severity,
            'tenant'         => ['id' => self::TENANT_ID, 'name' => 'Societe Fictive'],
            'type'           => $type,
        ];
    }

    /**
     * @return array{status: int, body: string, retry_after: int}
     */
    private function error(int $status, string $error, int $retryAfter = 0): array
    {
        return $this->json($status, [
            'error'         => $error,
            'message'       => 'Mock error',
            'correlationId' => '59763C8E-B687-47D0-8F7B-88113425CE3B',
        ], $retryAfter);
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status: int, body: string, retry_after: int}
     */
    private function json(int $status, array $body, int $retryAfter = 0): array
    {
        return ['status' => $status, 'body' => (string) json_encode($body), 'retry_after' => $retryAfter];
    }
}
