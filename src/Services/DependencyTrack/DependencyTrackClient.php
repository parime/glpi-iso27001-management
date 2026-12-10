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

namespace GlpiPlugin\Grcmanager\Services\DependencyTrack;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #1442 : client en LECTURE SEULE de l'API REST v1 d'OWASP Dependency-Track. Uniquement des
 * requêtes GET, vers une liste fermée de chemins (ENDPOINTS) : aucune analyse, suppression, mise à
 * jour de projet ou envoi de nomenclature ne peut partir.
 *
 * Documentation officielle suivie :
 * - API REST, clé d'API d'une équipe, spécification OpenAPI servie par le serveur d'API sous
 *   /api/openapi.json : https://docs.dependencytrack.org/integrations/rest-api/
 * - spécification OpenAPI 4.14 (servie par l'image officielle dependencytrack/apiserver) :
 *   schéma de sécurité ApiKeyAuth = en-tête « X-Api-Key » ; opérations getVersion (GET /version),
 *   getSelf (GET /v1/team/self : équipe de la clé et ses droits), getProjects (GET /v1/project,
 *   pageNumber, pageSize, excludeInactive ; en-tête X-Total-Count), getFindingsByProject
 *   (GET /v1/finding/project/{uuid}, suppressed ; droit VIEW_VULNERABILITY), getViolationsByProject
 *   (GET /v1/violation/project/{uuid}, suppressed, pageNumber, pageSize ; droit VIEW_POLICY_VIOLATION).
 * - droits d'une équipe (VIEW_PORTFOLIO, VIEW_VULNERABILITY, VIEW_POLICY_VIOLATION ; les autres
 *   permettent de modifier Dependency-Track) :
 *   https://docs.dependencytrack.org/administration/users-and-permissions/
 *
 * La clé n'est envoyée que dans l'en-tête X-Api-Key (jamais dans l'adresse, alors que l'API accepte
 * aussi le paramètre apiKey) et n'apparaît dans aucun message. HTTPS seulement, sauf réglage
 * explicite d'un laboratoire (voir DependencyTrackConfig::ALLOW_HTTP_KEY). Les appels passent par
 * Http::send() (#658 : proxy de GLPI, délai, adresses internes seulement si l'administrateur les a
 * autorisées, redirections refusées). Transport injectable pour les tests.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string,
 *     headers?: array<string, string>}
 * @phpstan-type Transport Closure(string, string, array<string, string>): HttpResult
 */
final class DependencyTrackClient
{
    /** Seuls chemins lus (GET), sous l'adresse du serveur d'API. {uuid} : projet. */
    public const ENDPOINTS = [
        'version'    => '/api/version',
        'team'       => '/api/v1/team/self',
        'projects'   => '/api/v1/project',
        'findings'   => '/api/v1/finding/project/{uuid}',
        'violations' => '/api/v1/violation/project/{uuid}',
    ];

    /** Droit de l'équipe exigé par chaque lecture (spécification OpenAPI). */
    public const PERMISSIONS = [
        'projects'   => 'VIEW_PORTFOLIO',
        'findings'   => 'VIEW_VULNERABILITY',
        'violations' => 'VIEW_POLICY_VIOLATION',
    ];

    /** Projets et violations demandés par page (100 : valeur par défaut de l'API). */
    public const PAGE_SIZE = 100;

    /** Pages lues au plus par liste et par passage. */
    public const MAX_PAGES = 20;

    public const TIMEOUT = 30;
    public const MIN_TIMEOUT = 5;
    public const MAX_TIMEOUT = 300;

    public const ERROR_CONFIG = 'not_configured';
    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_NOT_FOUND = 'not_found';
    public const ERROR_RATE_LIMITED = 'rate_limited';
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';
    public const ERROR_UNAVAILABLE = 'unavailable';

    /** @var Transport */
    private Closure $transport;

    private readonly int $timeout;

    /**
     * @param string $baseUrl adresse du serveur d'API, déjà normalisée (DependencyTrackConfig::normalizeUrl())
     * @param Transport|null $transport transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $apiKey,
        ?Closure $transport = null,
        int $timeout = self::TIMEOUT
    ) {
        $this->timeout = self::normalizeTimeout($timeout);
        $seconds = $this->timeout;
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers
        ) use ($seconds): array {
            $error = null;
            $responseHeaders = [];
            $response = Http::send($method, $url, $headers, $error, $seconds, null, true, $responseHeaders);

            return $response + ['error' => (string) $error, 'headers' => $responseHeaders];
        };
    }

    /** Délai saisi ramené entre MIN_TIMEOUT et MAX_TIMEOUT ; vide ou non numérique : défaut. */
    public static function normalizeTimeout(mixed $value): int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if (!is_int($value) && !(is_string($value) && preg_match('/^\d+$/', $value) === 1)) {
            return self::TIMEOUT;
        }

        return max(self::MIN_TIMEOUT, min(self::MAX_TIMEOUT, (int) $value));
    }

    /** Adresse d'une lecture, sans paramètre ; '' pour un chemin hors de la liste. */
    public function url(string $endpoint, string $projectUuid = ''): string
    {
        $path = self::ENDPOINTS[$endpoint] ?? '';
        if ($path === '' || $this->baseUrl === '') {
            return '';
        }
        if (str_contains($path, '{uuid}')) {
            if (!DependencyTrackParser::isUuid($projectUuid)) {
                return '';
            }
            $path = str_replace('{uuid}', strtolower($projectUuid), $path);
        }

        return $this->baseUrl . $path;
    }

    /**
     * Test de connexion : version du serveur (sans clé), puis l'équipe de la clé et ses droits
     * (getSelf). « checks » : code de chaque lecture ('' si le droit est donné, « forbidden »
     * sinon). « extra » : droits de la clé qui permettent de modifier Dependency-Track.
     *
     * @return array{ok: bool, error: string, version: string, team: string, projects: int|null,
     *     checks: array<string, string>, extra: list<string>}
     */
    public function testConnection(): array
    {
        $result = [
            'ok' => false, 'error' => '', 'version' => '', 'team' => '', 'projects' => null,
            'checks' => array_fill_keys(array_keys(self::PERMISSIONS), self::ERROR_CONFIG), 'extra' => [],
        ];
        $version = $this->get('version', [], '', false);
        if ($version['error'] !== '') {
            $result['error'] = $version['error'];
            $result['checks'] = array_fill_keys(array_keys(self::PERMISSIONS), $version['error']);

            return $result;
        }
        $result['version'] = DependencyTrackParser::version($version['body']);
        $team = $this->get('team', []);
        if ($team['error'] !== '') {
            $result['error'] = $team['error'];
            $result['checks'] = array_fill_keys(array_keys(self::PERMISSIONS), $team['error']);

            return $result;
        }
        $self = DependencyTrackParser::team($team['body']);
        if ($self === null) {
            $result['error'] = self::ERROR_INVALID;

            return $result;
        }
        $result['team'] = $self['name'];
        foreach (self::PERMISSIONS as $key => $permission) {
            $result['checks'][$key] = in_array($permission, $self['permissions'], true) ? '' : self::ERROR_FORBIDDEN;
        }
        $result['extra'] = DependencyTrackParser::writePermissions($self['permissions']);
        if ($result['checks']['projects'] === '') {
            $page = $this->get('projects', ['excludeInactive' => 'true', 'pageSize' => '1', 'pageNumber' => '1']);
            if ($page['error'] === '') {
                $result['projects'] = $page['total'];
            } else {
                $result['checks']['projects'] = $page['error'];
            }
        }
        $result['ok'] = $result['checks']['projects'] === '';
        $result['error'] = $result['ok'] ? '' : $result['checks']['projects'];

        return $result;
    }

    /**
     * Projets actifs, page par page.
     *
     * @return array{items: list<array<string, mixed>>, complete: bool, error: string}
     */
    public function projects(int $maxPages = self::MAX_PAGES): array
    {
        return $this->paged('projects', '', ['excludeInactive' => 'true'], $maxPages);
    }

    /**
     * Constats (findings) d'un projet, supprimés compris (leur état d'analyse compte comme preuve).
     * La liste n'est pas paginée par l'API.
     *
     * @return array{items: list<array<string, mixed>>, complete: bool, error: string}
     */
    public function findings(string $projectUuid): array
    {
        $page = $this->get('findings', ['suppressed' => 'true'], $projectUuid);
        if ($page['error'] !== '') {
            return ['items' => [], 'complete' => false, 'error' => $page['error']];
        }
        $items = DependencyTrackParser::list($page['body']);

        return $items === null
            ? ['items' => [], 'complete' => false, 'error' => self::ERROR_INVALID]
            : ['items' => $items, 'complete' => true, 'error' => ''];
    }

    /**
     * Violations des règles (policies) d'un projet, supprimées comprises.
     *
     * @return array{items: list<array<string, mixed>>, complete: bool, error: string}
     */
    public function violations(string $projectUuid, int $maxPages = self::MAX_PAGES): array
    {
        return $this->paged('violations', $projectUuid, ['suppressed' => 'true'], $maxPages);
    }

    /**
     * @param array<string, string> $query
     * @return array{items: list<array<string, mixed>>, complete: bool, error: string}
     */
    private function paged(string $endpoint, string $projectUuid, array $query, int $maxPages): array
    {
        $items = [];
        for ($number = 1; $number <= $maxPages; $number++) {
            $page = $this->get(
                $endpoint,
                $query + ['pageSize' => (string) self::PAGE_SIZE, 'pageNumber' => (string) $number],
                $projectUuid
            );
            if ($page['error'] !== '') {
                return ['items' => $items, 'complete' => false, 'error' => $page['error']];
            }
            $list = DependencyTrackParser::list($page['body']);
            if ($list === null) {
                return ['items' => $items, 'complete' => false, 'error' => self::ERROR_INVALID];
            }
            array_push($items, ...$list);
            $total = $page['total'];
            if ($list === [] || count($list) < self::PAGE_SIZE || ($total !== null && count($items) >= $total)) {
                return ['items' => $items, 'complete' => true, 'error' => ''];
            }
        }

        return ['items' => $items, 'complete' => false, 'error' => ''];
    }

    /**
     * Un GET sur un chemin de la liste. $withKey = false pour /api/version, qui ne demande pas de clé.
     *
     * @param array<string, string> $query
     * @return array{body: string, total: int|null, error: string}
     */
    private function get(string $endpoint, array $query, string $projectUuid = '', bool $withKey = true): array
    {
        $url = $this->url($endpoint, $projectUuid);
        if ($url === '' || ($withKey && $this->apiKey === '')) {
            return ['body' => '', 'total' => null, 'error' => self::ERROR_CONFIG];
        }
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $headers = ['Accept' => 'application/json'];
        if ($withKey) {
            $headers['X-Api-Key'] = $this->apiKey;
        }
        $result = ($this->transport)('GET', $url, $headers);
        $error = self::errorOfResult($result);
        if ($error !== '') {
            return ['body' => '', 'total' => null, 'error' => $error];
        }
        $total = array_change_key_case($result['headers'] ?? [])['x-total-count'] ?? null;

        return [
            'body'  => $result['body'],
            'total' => is_string($total) && ctype_digit(trim($total)) ? (int) trim($total) : null,
            'error' => '',
        ];
    }

    public static function errorOf(int $status): string
    {
        return match (true) {
            $status >= 200 && $status < 300 => '',
            $status === 0                   => self::ERROR_UNREACHABLE,
            // getSelf : 400 « Invalid API key supplied ».
            $status === 400, $status === 401 => self::ERROR_UNAUTHORIZED,
            $status === 403                 => self::ERROR_FORBIDDEN,
            $status === 404                 => self::ERROR_NOT_FOUND,
            $status === 429                 => self::ERROR_RATE_LIMITED,
            in_array($status, [500, 502, 503, 504], true) => self::ERROR_UNAVAILABLE,
            default                         => self::ERROR_STATUS,
        };
    }

    /**
     * @param HttpResult $result
     */
    private static function errorOfResult(array $result): string
    {
        $transportError = (string) ($result['error'] ?? '');
        if (
            $result['status'] === 0
            && (
                str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
            )
        ) {
            return self::ERROR_INTERNAL;
        }

        return self::errorOf($result['status']);
    }
}
