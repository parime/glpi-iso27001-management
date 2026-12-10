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
 * Issue #1442 : faux serveur d'API Dependency-Track, en mémoire, qui rend les réponses réelles d'un
 * serveur 4.14.8 du laboratoire, anonymisées (tests/fixtures/dependency-track/). Il n'accepte que
 * GET et la clé KEY dans l'en-tête X-Api-Key (sauf /api/version, public comme sur le vrai serveur) ;
 * la liste des projets porte l'en-tête X-Total-Count.
 */
final class MockDependencyTrack
{
    public const BASE = 'https://dtrack.example.test';
    public const KEY = 'odt_cleFictiveDeTest0123456789';
    public const PORTAIL = 'faae79e2-5cc8-4d28-ba3e-e138a21009fb';
    public const INTRANET = '682082dc-0364-4d50-a159-b41cc89b53bd';
    public const OUTIL = 'd5ea1178-bd51-4e2f-84ad-4a903d12e03c';

    /** @var list<array{method: string, url: string, headers: array<string, string>}> */
    public array $calls = [];

    /** @var array<string, int> chemin => code HTTP imposé */
    public array $failures = [];

    /** Droits rendus par /api/v1/team/self (null : ceux de la fixture). */
    public ?array $permissions = null;

    public static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/dependency-track/' . $name);
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int, error: string, headers: array<string, string>}
     */
    public function handle(string $method, string $url, array $headers): array
    {
        $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers];
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($method !== 'GET' || !str_starts_with($url, self::BASE . '/api/')) {
            return self::answer(405, '');
        }
        if (isset($this->failures[$path])) {
            return self::answer($this->failures[$path], '');
        }
        if ($path === '/api/version') {
            return self::answer(200, self::fixture('version.json'));
        }
        if (($headers['X-Api-Key'] ?? '') !== self::KEY) {
            return self::answer(401, '');
        }
        if ($path === '/api/v1/team/self') {
            $team = json_decode(self::fixture('team-self.json'), true);
            if ($this->permissions !== null) {
                $team['permissions'] = array_map(
                    static fn (string $name): array => ['name' => $name],
                    $this->permissions
                );
            }

            return self::answer(200, (string) json_encode($team));
        }
        if ($path === '/api/v1/project') {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $projects = json_decode(self::fixture('projects.json'), true);
            $size = (int) ($query['pageSize'] ?? 100);
            $page = array_slice($projects, ((int) ($query['pageNumber'] ?? 1) - 1) * $size, $size);

            return self::answer(200, (string) json_encode($page), ['x-total-count' => (string) count($projects)]);
        }
        if (preg_match('#^/api/v1/(finding|violation)/project/([0-9a-f-]{36})$#', $path, $m) === 1) {
            $file = match ($m[1] . ':' . $m[2]) {
                'finding:' . self::PORTAIL   => 'findings-portail.json',
                'finding:' . self::INTRANET  => 'findings-intranet.json',
                'violation:' . self::PORTAIL => 'violations-portail.json',
                default                      => '',
            };
            $body = $file === '' ? '[]' : self::fixture($file);

            return self::answer(200, $body, ['x-total-count' => (string) count(json_decode($body, true))]);
        }

        return self::answer(404, '');
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, body: string, retry_after: int, error: string, headers: array<string, string>}
     */
    private static function answer(int $status, string $body, array $headers = []): array
    {
        return ['status' => $status, 'body' => $body, 'retry_after' => 0, 'error' => '', 'headers' => $headers];
    }
}
