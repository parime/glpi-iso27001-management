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
 * Issue #1918 : fausse API Trend Vision One (région eu), données entièrement fictives, utilisée en
 * mémoire par les tests (transport injecté dans TrendVisionOneClient).
 *
 * Construite d'après les sources officielles publiques, sans champ inventé :
 * - alertes : https://github.com/trendmicro/tm-v1-api-mockup
 *   (mappings/xdr/v3/workbench/alert/get_alert_list_200.json) ;
 * - postes, erreurs (error.code, error.message, error.number), nextLink et totalCount :
 *   https://github.com/trendmicro/tm-v1-pytv1/blob/main/src/pytmv1/model/common.py
 * - jeton « Bearer » : https://automation.trendmicro.com/xdr/Guides/Authentication/
 * - 429 : https://automation.trendmicro.com/xdr/Guides/API-Request-Limits/
 *
 * Non décrits par ces sources, donc choisis ici sans prétendre imiter le vrai service : le contenu
 * de skipToken et les messages d'erreur.
 *
 * Clés : READER (tout est lisible), NO_ENDPOINTS (inventaire refusé, 403), RATE_LIMIT (429 dès la
 * deuxième page de postes), EVIL (nextLink vers un autre hôte), LOOP (nextLink vers la même page) ;
 * toute autre : 401. Tout ce qui n'est pas une des deux lectures reçoit 405 ou 404.
 */
final class MockTrendVisionOne
{
    public const READER = 'fictive-key-reader';
    public const NO_ENDPOINTS = 'fictive-key-noendpoints';
    public const RATE_LIMIT = 'fictive-key-ratelimit';
    public const EVIL = 'fictive-key-evil';
    public const LOOP = 'fictive-key-loop';

    public const REGION = 'eu';
    public const HOST = 'api.eu.xdr.trendmicro.com';

    /** Adresse fictive de la console (lien workbenchLink des alertes). */
    public const CONSOLE = 'https://portal.eu.xdr.trendmicro.com/index.html#/workbench/alerts/';

    private const ALERTS = '/v3.0/workbench/alerts';
    private const ENDPOINTS = '/v3.0/endpointSecurity/endpoints';

    /** @var list<array{method: string, url: string}> */
    public array $calls = [];

    /**
     * @param int $now référence des dates fictives (heure de la session de test, jamais l'horloge)
     * @param int $pageSize taille de page imposée pour éprouver la pagination ; 0 : celle demandée
     */
    public function __construct(private readonly int $now, private readonly int $pageSize = 0)
    {
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int}
     */
    public function handle(string $method, string $url, array $headers): array
    {
        $this->calls[] = ['method' => $method, 'url' => $url];
        $parts = parse_url($url);
        $path = (string) ($parts['path'] ?? '');
        if (
            ($parts['scheme'] ?? '') !== 'https'
            || ($parts['host'] ?? '') !== self::HOST
            || !in_array($path, [self::ALERTS, self::ENDPOINTS], true)
        ) {
            return $this->error(404, 'NotFound');
        }
        if ($method !== 'GET') {
            return $this->error(405, 'MethodNotAllowed');
        }
        $key = (string) preg_replace('/^Bearer /', '', array_change_key_case($headers)['authorization'] ?? '');
        if (!in_array($key, [self::READER, self::NO_ENDPOINTS, self::RATE_LIMIT, self::EVIL, self::LOOP], true)) {
            return $this->error(401, 'Unauthorized');
        }
        $query = [];
        parse_str((string) ($parts['query'] ?? ''), $query);
        if (isset($query['skipToken'])) {
            $query = (array) json_decode((string) base64_decode((string) $query['skipToken'], true), true);
        }
        $offset = (int) ($query['offset'] ?? 0);
        if ($path === self::ENDPOINTS) {
            if ($key === self::NO_ENDPOINTS) {
                return $this->error(403, 'AccessDenied');
            }
            if ($key === self::RATE_LIMIT && $offset > 0) {
                return $this->error(429, 'TooManyRequests');
            }
        }

        $items = $path === self::ENDPOINTS ? $this->endpoints() : $this->alerts($query);

        return $this->paged($path, $items, $query, $key);
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param array<mixed> $query
     * @return array{status: int, body: string, retry_after: int}
     */
    private function paged(string $path, array $items, array $query, string $key): array
    {
        $offset = (int) ($query['offset'] ?? 0);
        $top = $this->pageSize > 0 ? $this->pageSize : max(1, (int) ($query['top'] ?? 50));
        $page = array_slice($items, $offset, $top);
        $body = ['totalCount' => count($items), 'count' => count($page), 'items' => $page];
        if ($offset + $top < count($items)) {
            $next = ['offset' => $key === self::LOOP ? 0 : $offset + $top] + $query;
            $body['nextLink'] = 'https://' . ($key === self::EVIL ? 'evil.example.test' : self::HOST) . $path
                . '?skipToken=' . rawurlencode(base64_encode((string) json_encode($next)));
        }

        return ['status' => 200, 'body' => (string) json_encode($body), 'retry_after' => 0];
    }

    /**
     * @return array{status: int, body: string, retry_after: int}
     */
    private function error(int $status, string $code): array
    {
        return [
            'status'      => $status,
            'body'        => (string) json_encode(['error' => ['code' => $code, 'message' => 'Fictive error']]),
            'retry_after' => $status === 429 ? 60 : 0,
        ];
    }

    private function date(float $daysAgo): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $this->now - (int) ($daysAgo * 86400));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function endpoints(): array
    {
        return [
            $this->endpoint(1, 'POSTE-TV-01', '', 1.0, 'enabled'),
            // Nom changé dans la console : rapprochement par numéro de série.
            $this->endpoint(2, 'LAPTOP-RENOMME', 'TVFICT02', 2.0, 'enabled'),
            // Protection présente, capteur de détection et réponse arrêté.
            $this->endpoint(3, 'SRV-TV-03', '', 1.0, 'disabled'),
            // Pas vu depuis 30 jours : pas compté actif.
            $this->endpoint(4, 'POSTE-ANCIEN-04', '', 30.0, 'enabled'),
            // Aucun ordinateur GLPI de ce nom.
            $this->endpoint(5, 'INCONNU-05', '', 1.0, 'enabled'),
        ];
    }

    public static function guid(int $n): string
    {
        return '19180000-0000-4000-8000-00000000000' . $n;
    }

    /**
     * @return array<string, mixed>
     */
    private function endpoint(int $n, string $name, string $serial, float $daysAgo, string $sensor): array
    {
        return [
            'agentGuid'       => self::guid($n),
            'endpointName'    => $name,
            'type'            => str_starts_with($name, 'SRV') ? 'server' : 'desktop',
            'osName'          => 'Windows 11',
            'osVersion'       => '10.0.22631',
            'osPlatform'      => 'windows',
            'serialNumber'    => $serial,
            'isolationStatus' => 'off',
            'eppAgent'        => [
                'status'                => 'on',
                'version'               => '14.0.12345',
                'lastConnectedDateTime' => $this->date($daysAgo),
            ],
            'edrSensor'       => [
                'connectivity'          => 'connected',
                'status'                => $sensor,
                'version'               => '1.2.0.5',
                'lastConnectedDateTime' => $this->date($daysAgo),
            ],
        ];
    }

    /**
     * Alertes créées depuis startDateTime, triées selon orderBy.
     *
     * @param array<mixed> $query
     * @return list<array<string, mixed>>
     */
    private function alerts(array $query): array
    {
        $since = (string) ($query['startDateTime'] ?? $this->date(1));
        $alerts = array_values(array_filter([
            $this->alert(3, self::guid(9), 'POSTE-ABSENT', 'low', 3, 'javascript:alert(1)'),
            $this->alert(2, self::guid(2), 'LAPTOP-RENOMME', 'medium', 4, self::CONSOLE . 'WB-1918-2'),
            $this->alert(1, self::guid(1), 'POSTE-TV-01', 'high', 5, self::CONSOLE . 'WB-1918-1'),
            // Plus ancienne que la première lecture (30 jours) : pas lue.
            $this->alert(4, self::guid(4), 'POSTE-ANCIEN-04', 'critical', 40, ''),
        ], static fn (array $alert): bool => $alert['createdDateTime'] >= $since));

        return ($query['orderBy'] ?? '') === 'createdDateTime asc'
            ? array_reverse($this->byDateDesc($alerts))
            : $alerts;
    }

    /**
     * @param list<array<string, mixed>> $alerts
     * @return list<array<string, mixed>>
     */
    private function byDateDesc(array $alerts): array
    {
        usort($alerts, static fn (array $a, array $b): int => $b['createdDateTime'] <=> $a['createdDateTime']);

        return $alerts;
    }

    /**
     * @return array<string, mixed>
     */
    private function alert(int $n, string $guid, string $host, string $severity, int $daysAgo, string $link): array
    {
        return [
            'schemaVersion'       => '1.12',
            'id'                  => 'WB-1918-20260601-0000' . $n,
            'investigationStatus' => 'New',
            'status'              => 'Open',
            'workbenchLink'       => $link,
            'alertProvider'       => 'SAE',
            'model'               => 'Modele fictif ' . $n,
            'score'               => 64,
            'severity'            => $severity,
            'createdDateTime'     => $this->date($daysAgo),
            'updatedDateTime'     => $this->date($daysAgo),
            'description'         => 'Description fictive ' . $n,
            'impactScope'         => [
                'desktopCount' => 1,
                'entities'     => [
                    ['entityType' => 'account', 'entityValue' => 'fictif\\utilisateur', 'entityId' => 'fictif'],
                    [
                        'entityType'  => 'host',
                        'entityValue' => ['guid' => $guid, 'name' => $host, 'ips' => ['192.0.2.10']],
                        'entityId'    => $guid,
                    ],
                ],
            ],
            'matchedRules'        => [[
                'id'             => '19180000-0000-4000-9000-000000000001',
                'name'           => 'Regle fictive',
                'matchedFilters' => [[
                    'id'                => '19180000-0000-4000-a000-000000000001',
                    'name'              => 'Filtre fictif',
                    // T1088 : retiré d'ATT&CK, encore présent dans l'exemple officiel.
                    'mitreTechniqueIds' => ['V9.T1548.002', 'T1112', 'T1088', 'T1112'],
                ]],
            ]],
            'indicators'          => [
                ['id' => 1, 'type' => 'command_line', 'field' => 'processCmd', 'value' => 'outil.exe -fictif'],
                ['id' => 2, 'type' => 'fullpath', 'field' => 'processFilePath', 'value' => 'C:\\Fictif\\outil.exe'],
            ],
        ];
    }
}
