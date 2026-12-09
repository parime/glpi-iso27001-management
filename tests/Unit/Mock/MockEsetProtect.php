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
 * Issue #850 : faux ESET Connect (authentification, Device Management, Incident Management) d'une
 * région, données entièrement fictives, utilisé en mémoire par les tests (transport injecté dans
 * EsetProtectClient).
 *
 * Construit d'après la documentation officielle publique (help.eset.com/eset_connect), sans champ
 * inventé :
 * - POST https://<région>.business-account.iam.eset.systems/oauth/token, corps
 *   application/x-www-form-urlencoded grant_type=password, username, password ; réponse
 *   access_token, refresh_token, token_type « Bearer », expires_in ; erreurs « 4xx » sans corps
 *   décrit : https://help.eset.com/eset_connect/en-US/authentication_oauth_token_post.html
 * - GET https://<région>.device-management.eset.systems/v1/devices (devices[], nextPageToken) :
 *   https://help.eset.com/eset_connect/en-US/device_management_v1_devices_get.html
 * - GET https://<région>.incident-management.eset.systems/v1/detections (startTime inclusif,
 *   detections[], nextPageToken, totalSize ; 400, 401, 403, 404, 429, 500, 502, 503, 504) :
 *   https://help.eset.com/eset_connect/en-US/incident_management_v1_detections_get.html
 * - pagination (pageSize 50 par défaut, 1000 au plus, pageToken = nextPageToken, rien à la
 *   dernière page) : https://help.eset.com/eset_connect/en-US/pagination.html
 * - réponse en attente (202 et en-tête response-id, puis la même requête avec cet en-tête) :
 *   https://help.eset.com/eset_connect/en-US/how_api_works.html
 * Les corps d'erreur ne sont pas décrits par la documentation (schéma vide) : le faux serveur
 * répond un corps vide. Le jeton de pagination est opaque dans la documentation : ici, un
 * décalage encodé.
 *
 * Comptes (username ; le mot de passe attendu est « <username>-pass ») :
 * - reader@example.test    : tout est lisible ;
 * - nodetect@example.test  : détections refusées (403) ;
 * - ratelimit@example.test : 429 à partir de la deuxième page des postes ;
 * - pending@example.test   : la liste des postes répond d'abord 202 (response-id), puis les données ;
 * - tout autre             : 400 à la demande du jeton.
 * Toute méthode autre que GET vers l'API reçoit 405 : ESET ne doit jamais recevoir d'action.
 */
final class MockEsetProtect
{
    public const READER = 'reader@example.test';
    public const NO_DETECTIONS = 'nodetect@example.test';
    public const RATE_LIMIT = 'ratelimit@example.test';
    public const PENDING = 'pending@example.test';

    public const REGION = 'eu';
    public const RESPONSE_ID = '3f1c2a7e-0d4b-4c3a-9e2f-850000000001';

    /** @var list<array{method: string, url: string}> */
    public array $calls = [];

    private int $now;

    private bool $pendingServed = false;

    /**
     * @param int $pageSize taille de page imposée (plus petite que demandée pour éprouver la
     *     pagination) ; 0 : celle demandée
     */
    public function __construct(private readonly int $pageSize = 0, ?int $now = null)
    {
        $this->now = $now ?? time();
    }

    public static function password(string $username): string
    {
        return $username . '-pass';
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int, headers: array<string, string>}
     */
    public function handle(string $method, string $url, array $headers, ?string $body): array
    {
        $this->calls[] = ['method' => strtoupper($method), 'url' => $url];
        $headers = array_change_key_case($headers);
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        $path = (string) ($parts['path'] ?? '');
        if ($host === self::REGION . '.business-account.iam.eset.systems' && $path === '/oauth/token') {
            return $this->token($method, $headers, (string) $body);
        }
        if (strtoupper($method) !== 'GET') {
            return $this->status(405);
        }
        $user = $this->userOf((string) ($headers['authorization'] ?? ''));
        if ($user === null) {
            return $this->status(401);
        }
        $query = [];
        parse_str((string) ($parts['query'] ?? ''), $query);
        $size = (int) ($query['pageSize'] ?? 0);
        $size = $size <= 0 ? 50 : min(1000, $size);
        if ($this->pageSize > 0) {
            $size = min($size, $this->pageSize);
        }
        $offset = $this->offsetOf((string) ($query['pageToken'] ?? ''));
        if ($offset === null) {
            return $this->status(400);
        }

        if ($host === self::REGION . '.device-management.eset.systems' && $path === '/v1/devices') {
            if ($user === self::RATE_LIMIT && $offset > 0) {
                return $this->status(429);
            }
            if ($user === self::PENDING && !$this->pendingServed) {
                if (($headers['response-id'] ?? '') !== self::RESPONSE_ID) {
                    return ['status' => 202, 'body' => '', 'retry_after' => 0,
                        'headers' => ['response-id' => self::RESPONSE_ID]];
                }
                $this->pendingServed = true;
            }

            return $this->paged('devices', $this->devices(), $offset, $size, false);
        }
        if ($host === self::REGION . '.incident-management.eset.systems' && $path === '/v1/detections') {
            if ($user === self::NO_DETECTIONS) {
                return $this->status(403);
            }

            return $this->paged(
                'detections',
                $this->detections((string) ($query['startTime'] ?? '')),
                $offset,
                $size,
                true
            );
        }

        return $this->status(404);
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int, headers: array<string, string>}
     */
    private function token(string $method, array $headers, string $body): array
    {
        $form = [];
        parse_str($body, $form);
        $user = (string) ($form['username'] ?? '');
        $known = [self::READER, self::NO_DETECTIONS, self::RATE_LIMIT, self::PENDING];
        if (
            strtoupper($method) !== 'POST'
            || !str_starts_with((string) ($headers['content-type'] ?? ''), 'application/x-www-form-urlencoded')
            || ($form['grant_type'] ?? '') !== 'password'
            || !in_array($user, $known, true)
            || ($form['password'] ?? '') !== self::password($user)
        ) {
            return $this->status(400);
        }

        return $this->json([
            'access_token'  => 'mock-jwt.' . base64_encode($user),
            'refresh_token' => 'mock-refresh',
            'token_type'    => 'Bearer',
            'expires_in'    => 3600,
        ]);
    }

    private function userOf(string $authorization): ?string
    {
        if (preg_match('/^Bearer mock-jwt\.([A-Za-z0-9+\/=]+)$/', $authorization, $m) !== 1) {
            return null;
        }
        $user = base64_decode($m[1], true);

        return is_string($user) && $user !== '' ? $user : null;
    }

    private function offsetOf(string $token): ?int
    {
        if ($token === '') {
            return 0;
        }

        return preg_match('/^off-(\d+)$/', $token, $m) === 1 ? (int) $m[1] : null;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array{status: int, body: string, retry_after: int, headers: array<string, string>}
     */
    private function paged(string $key, array $items, int $offset, int $size, bool $withTotal): array
    {
        $body = [$key => array_slice($items, $offset, $size)];
        if ($offset + $size < count($items)) {
            $body['nextPageToken'] = 'off-' . ($offset + $size);
        }
        if ($withTotal) {
            // Entier 64 bits : rendu en chaîne par le format JSON de protobuf.
            $body['totalSize'] = (string) count($items);
        }

        return $this->json($body);
    }

    /**
     * Postes fictifs, champs de l'exemple de réponse de GET /v1/devices.
     *
     * @return list<array<string, mixed>>
     */
    private function devices(): array
    {
        return [
            $this->device(
                'd1000000-0000-4000-8000-000000000001',
                'POSTE-ESET-01',
                'POSTE-ESET-01',
                '',
                'OK',
                'FINISHED',
                1
            ),
            // Nom affiché changé dans la console : rapprochement par numéro de série du BIOS.
            $this->device(
                'd1000000-0000-4000-8000-000000000002',
                'Portable compta',
                'PC-COMPTA-02',
                'MP10FICT02',
                'ATTENTION_REQUIRED',
                'FINISHED',
                2,
                3
            ),
            $this->device(
                'd1000000-0000-4000-8000-000000000003',
                'SRV-ESET-03',
                'SRV-ESET-03',
                '',
                'ATTENTION_RECOMMENDED',
                'FINISHED',
                1,
                1
            ),
            // Poste silencieux depuis 30 jours : pas compté actif.
            $this->device(
                'd1000000-0000-4000-8000-000000000004',
                'POSTE-ANCIEN-04',
                'POSTE-ANCIEN-04',
                '',
                'OK',
                'FINISHED',
                30
            ),
            // Poste découvert sur le réseau, jamais inscrit : pas géré.
            $this->device(
                'd1000000-0000-4000-8000-000000000005',
                'INCONNU-05',
                '',
                '',
                'UNSPECIFIED',
                'PENDING',
                0
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function device(
        string $uuid,
        string $displayName,
        string $hostname,
        string $serial,
        string $functionality,
        string $enrollment,
        int $daysAgo,
        int $problems = 0
    ): array {
        $item = [
            'uuid'                      => $uuid,
            'displayName'               => $displayName,
            'originalDisplayName'       => $hostname,
            'description'               => '',
            'deviceType'                => 'DEVICE_TYPE_DESKTOP',
            'enrollmentStatus'          => 'DEVICE_ENROLLMENT_STATUS_' . $enrollment,
            'functionalityStatus'       => 'DEVICE_FUNCTIONALITY_STATUS_' . $functionality,
            'functionalityProblemCount' => (string) $problems,
            'isMuted'                   => false,
            'isMobile'                  => false,
            'operatingSystem'           => [
                'displayName' => 'Microsoft Windows 11 Pro',
                'familyId'    => '1',
                'version'     => ['name' => '10.0.22631'],
            ],
            'deployedComponents'        => [
                ['displayName' => 'ESET Management Agent', 'version' => ['name' => '11.1.2039.0']],
                ['displayName' => 'ESET Endpoint Security', 'version' => ['name' => '11.1.2039.0']],
            ],
            'hardwareProfiles'          => [[
                'bios'         => ['manufacturer' => 'LENOVO', 'serialNumber' => $serial],
                'manufacturer' => 'LENOVO',
                'model'        => 'ThinkPad',
            ]],
            'primaryLocalIpAddress'     => '192.168.1.10',
            'parentGroupUuid'           => '00000000-0000-4000-8000-000000000850',
        ];
        if ($hostname !== '') {
            $item['systemHostname'] = $hostname;
        }
        if ($daysAgo > 0) {
            $item['lastSyncTime'] = gmdate('Y-m-d\TH:i:s\Z', $this->now - $daysAgo * 86400 + 3600);
        }

        return $item;
    }

    /**
     * Détections fictives (champs de l'exemple de GET /v1/detections), filtrées par startTime
     * (inclusif).
     *
     * @return list<array<string, mixed>>
     */
    private function detections(string $startTime): array
    {
        $detections = [
            $this->detection(
                'e2000000-0000-4000-8000-000000000001',
                'Win32/Fictif.A',
                'DETECTION_CATEGORY_ANTIVIRUS',
                'SEVERITY_LEVEL_HIGH',
                'd1000000-0000-4000-8000-000000000001',
                5
            ),
            $this->detection(
                'e2000000-0000-4000-8000-000000000002',
                '(Blocked by) PUA blacklist',
                'DETECTION_CATEGORY_WEB_ACCESS',
                'SEVERITY_LEVEL_MEDIUM',
                'd1000000-0000-4000-8000-000000000002',
                4
            ),
            $this->detection(
                'e2000000-0000-4000-8000-000000000003',
                'TCP Port scanning attack',
                'DETECTION_CATEGORY_NETWORK_INTRUSION',
                'SEVERITY_LEVEL_LOW',
                'd9999999-0000-4000-8000-000000000099',
                3
            ),
            // Informative : non proposée comme incident.
            $this->detection(
                'e2000000-0000-4000-8000-000000000004',
                'Rule_name_100663',
                'DETECTION_CATEGORY_HIPS_RULE',
                'SEVERITY_LEVEL_INFORMATIONAL',
                'd1000000-0000-4000-8000-000000000003',
                2
            ),
            // Vulnérabilité applicative : relève de la gestion des vulnérabilités.
            $this->detection(
                'e2000000-0000-4000-8000-000000000005',
                'CVE-2026-0000',
                'DETECTION_CATEGORY_VULNERABILITY',
                'SEVERITY_LEVEL_HIGH',
                'd1000000-0000-4000-8000-000000000003',
                1
            ),
        ];
        if ($startTime === '') {
            return $detections;
        }
        $limit = strtotime($startTime);

        return array_values(array_filter(
            $detections,
            static fn (array $detection): bool => strtotime($detection['occurTime']) >= $limit
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function detection(
        string $uuid,
        string $displayName,
        string $category,
        string $severity,
        string $deviceUuid,
        int $daysAgo
    ): array {
        return [
            'uuid'             => $uuid,
            'category'         => $category,
            'context'          => [
                'circumstances' => 'Détection fictive',
                'deviceUuid'    => $deviceUuid,
                'process'       => ['path' => 'C:\\Fictif\\outil.exe'],
                'userName'      => 'FICTIF\\utilisateur',
            ],
            'displayName'      => $displayName,
            'objectHashSha1'   => str_repeat('a', 40),
            'objectHashSha256' => str_repeat('b', 64),
            'objectName'       => 'eicar.com',
            'objectTypeName'   => 'File',
            'objectUrl'        => '',
            'occurTime'        => gmdate('Y-m-d\TH:i:s.123\Z', $this->now - $daysAgo * 86400),
            'responses'        => [[
                'displayName'           => 'Cleaned by deleting',
                'protectionName'        => 'Real-time file system protection',
                'deviceRestartRequired' => false,
            ]],
            'severityLevel'    => $severity,
            'typeName'         => 'Trojan',
        ];
    }

    /**
     * @return array{status: int, body: string, retry_after: int, headers: array<string, string>}
     */
    private function status(int $status): array
    {
        return ['status' => $status, 'body' => '', 'retry_after' => 0, 'headers' => []];
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status: int, body: string, retry_after: int, headers: array<string, string>}
     */
    private function json(array $body): array
    {
        return ['status' => 200, 'body' => (string) json_encode($body), 'retry_after' => 0, 'headers' => []];
    }
}
