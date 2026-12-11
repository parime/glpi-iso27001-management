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
 * Issue #1480 : faux serveur Tenable Security Center, en mémoire, bâti UNIQUEMENT sur la
 * documentation officielle de l'API (aucune instance n'était disponible) :
 * - clés d'API dans l'en-tête « x-apikey: accesskey=...; secretkey=...; », clé refusée = HTTP 400 :
 *   https://docs.tenable.com/security-center/best-practices/api/Content/APIKeyAuthorization.htm
 * - enveloppe type / response / error_code / error_msg / warnings / timestamp et chemins /rest/... :
 *   https://docs.tenable.com/security-center/api/index.htm
 * - GET /system (public), GET /currentUser, GET /repository, GET /hosts (réponse en liste) :
 *   https://docs.tenable.com/security-center/api/System.htm
 *   https://docs.tenable.com/security-center/api/Current-User.htm
 *   https://docs.tenable.com/security-center/api/Repository.htm
 *   https://docs.tenable.com/security-center/api/Hosts.htm
 * - POST /analysis (type vuln, sourceType, query, startOffset inclus, endOffset exclu, wasVuln ;
 *   réponse totalRecords, returnedRecords, startOffset, endOffset, results) et filtres de la query :
 *   https://docs.tenable.com/security-center/api/Analysis.htm
 *   https://docs.tenable.com/security-center/api/Query.htm
 *
 * Les fixtures (tests/fixtures/tenable-sc/) reprennent la forme des exemples de ces pages, avec des
 * noms et des adresses fictifs (example.test, plages de documentation RFC 5737). Le faux serveur
 * refuse toute autre méthode que GET, sauf POST sur /rest/analysis avec un corps conforme.
 */
final class MockTenableSc
{
    public const BASE = 'https://securitycenter.example.test';
    public const ACCESS = 'acces-fictif';
    public const SECRET = 'secret-fictif';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $calls = [];

    /** @var array<string, int> chemin => code HTTP imposé */
    public array $failures = [];

    /** Vulnérabilités rendues (null : la fixture). @var list<array<string, mixed>>|null */
    public ?array $vulnerabilities = null;

    /** Hôtes rendus (null : la fixture). @var list<array<string, mixed>>|null */
    public ?array $hosts = null;

    public static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/tenable-sc/' . $name);
    }

    public static function apiKeyHeader(string $access = self::ACCESS, string $secret = self::SECRET): string
    {
        return 'accesskey=' . $access . '; secretkey=' . $secret . ';';
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int, error: string}
     */
    public function handle(string $method, string $url, array $headers, ?string $body): array
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (!str_starts_with($url, self::BASE . '/rest/')) {
            return self::answer(404, '');
        }
        if ($method !== 'GET' && !($method === 'POST' && $path === '/rest/analysis')) {
            return self::answer(405, '');
        }
        if (isset($this->failures[$path])) {
            return self::answer($this->failures[$path], '');
        }
        if ($path === '/rest/system') {
            return self::answer(200, self::fixture('system.json'));
        }
        if (($headers['x-apikey'] ?? '') !== self::apiKeyHeader()) {
            // « Returned if your request specified invalid API keys. »
            return self::answer(400, self::envelope(null, 1, 'Invalid API keys.'));
        }

        return match ($path) {
            '/rest/currentUser' => self::answer(200, self::fixture('current-user.json')),
            '/rest/repository'  => self::answer(200, self::fixture('repositories.json')),
            '/rest/hosts'       => $this->hosts($url),
            '/rest/analysis'    => $method === 'POST' ? $this->analysis((string) $body) : self::answer(405, ''),
            default             => self::answer(404, ''),
        };
    }

    private function hosts(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $hosts = $this->hosts ?? json_decode(self::fixture('hosts.json'), true)['response'];
        $limit = (int) ($query['limit'] ?? 0);

        return self::answer(200, self::envelope($limit > 0 ? array_slice($hosts, 0, $limit) : $hosts));
    }

    /**
     * Analyse : corps conforme exigé (type vuln, cumulative, vulndetails, bornes entières),
     * filtres severity et repository appliqués, wasVuln excludeWas appliqué, page [start, end[.
     */
    private function analysis(string $body): array
    {
        $request = json_decode($body, true);
        $query = is_array($request) ? ($request['query'] ?? null) : null;
        if (
            !is_array($request) || !is_array($query)
            || ($request['type'] ?? '') !== 'vuln' || ($request['sourceType'] ?? '') !== 'cumulative'
            || ($query['tool'] ?? '') !== 'vulndetails' || !is_int($request['startOffset'] ?? null)
            || !is_int($request['endOffset'] ?? null) || !is_int($query['startOffset'] ?? null)
            || !is_int($query['endOffset'] ?? null)
        ) {
            return self::answer(400, self::envelope(null, 1, 'Invalid query.'));
        }
        $rows = $this->vulnerabilities ?? json_decode(self::fixture('vulnerabilities.json'), true);
        foreach ((array) ($query['filters'] ?? []) as $filter) {
            if (($filter['filterName'] ?? '') === 'severity') {
                $levels = array_map('intval', explode(',', (string) $filter['value']));
                $rows = array_filter(
                    $rows,
                    static fn (array $r): bool => in_array((int) $r['severity']['id'], $levels, true)
                );
            }
            if (($filter['filterName'] ?? '') === 'repository') {
                $id = (string) ($filter['value']['id'] ?? '');
                $rows = array_filter($rows, static fn (array $r): bool => (string) $r['repository']['id'] === $id);
            }
        }
        if (($request['wasVuln'] ?? '') === 'excludeWas') {
            $rows = array_filter($rows, static fn (array $r): bool => ($r['family']['type'] ?? '') !== 'was');
        }
        $rows = array_values($rows);
        $start = $request['startOffset'];
        $page = array_slice($rows, $start, max(0, $request['endOffset'] - $start));

        return self::answer(200, self::envelope([
            'totalRecords'             => (string) count($rows),
            'returnedRecords'          => count($page),
            'startOffset'              => (string) $start,
            'endOffset'                => (string) $request['endOffset'],
            'matchingDataElementCount' => '-1',
            'results'                  => $page,
        ]));
    }

    public static function envelope(mixed $response, int $errorCode = 0, string $message = ''): string
    {
        return (string) json_encode([
            'type'       => 'regular',
            'response'   => $response,
            'error_code' => $errorCode,
            'error_msg'  => $message,
            'warnings'   => [],
            'timestamp'  => 1765404982,
        ]);
    }

    /**
     * @return array{status: int, body: string, retry_after: int, error: string}
     */
    private static function answer(int $status, string $body): array
    {
        return ['status' => $status, 'body' => $body, 'retry_after' => 0, 'error' => ''];
    }
}
