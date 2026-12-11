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

namespace GlpiPlugin\Grcmanager\Services\TenableSc;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #1480 : client en LECTURE SEULE de l'API REST de Tenable Security Center (anciennement
 * Tenable.sc). Liste fermée de lectures (ENDPOINTS) : rien n'est jamais créé, modifié, supprimé,
 * partagé ni lancé dans Security Center (pas d'analyse, pas d'acceptation de risque, pas de score).
 *
 * Documentation officielle suivie :
 * - authentification par clés d'API, en-tête « x-apikey: accesskey=ACCESS_KEY; secretkey=SECRET_KEY; »,
 *   clés liées à un compte et limitées à ses droits, Security Center 5.13 ou plus, clé refusée =
 *   HTTP 400 (« Returned if your request specified invalid API keys », droits insuffisants compris) :
 *   https://docs.tenable.com/security-center/best-practices/api/Content/APIKeyAuthorization.htm
 *   https://docs.tenable.com/security-center/Content/APIKeyAuthentication.htm
 * - adresse des ressources « http://host:port/rest/resource-name » :
 *   https://docs.tenable.com/security-center/api/index.htm
 * - GET /system (« should only be called prior to login ») :
 *   https://docs.tenable.com/security-center/api/System.htm
 * - GET /currentUser : https://docs.tenable.com/security-center/api/Current-User.htm
 * - GET /repository (paramètre fields) : https://docs.tenable.com/security-center/api/Repository.htm
 * - GET /hosts (paramètres fields, limit) : https://docs.tenable.com/security-center/api/Hosts.htm
 * - POST /analysis, type « vuln », sourceType « cumulative », query de l'outil « vulndetails »,
 *   startOffset inclus et endOffset exclu (« The results are inclusive of the startOffset parameter
 *   value and exclusive of the endOffset parameter value »), wasVuln « excludeWas » :
 *   https://docs.tenable.com/security-center/api/Analysis.htm
 * - objet query : type, tool, startOffset et endOffset obligatoires pour « vulndetails », filtres
 *   « severity » (liste d'entiers) et « repository » (valeur { "id": <entier> }) :
 *   https://docs.tenable.com/security-center/api/Query.htm
 *
 * Seule exception au GET : Security Center ne publie AUCUNE lecture des vulnérabilités en GET. Sa
 * documentation ne connaît que POST /analysis (« Processes a query for analysis »), une requête de
 * lecture qui ne modifie rien. Le corps est construit ici, toujours le même hormis les bornes de
 * page et le dépôt (analysisBody()) : jamais de saisie libre, jamais d'autre chemin en POST. POST
 * /query (enregistrer une requête), /analysis/download et tout PATCH ou DELETE sont exclus.
 *
 * Les clés ne sont envoyées que dans l'en-tête x-apikey (jamais dans l'adresse) et n'apparaissent
 * dans aucun message. HTTPS seulement ; certificat vérifié sauf choix explicite de l'administrateur
 * (certificat auto-signé, fréquent sur une installation interne). Les appels passent par
 * Http::send() (#658 : proxy de GLPI, délai, adresses internes seulement si l'administrateur les a
 * autorisées, redirections refusées). Transport injectable pour les tests.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 */
final class TenableScClient
{
    /** Seules lectures, sous l'adresse du serveur. */
    public const ENDPOINTS = [
        'system'       => ['GET', '/rest/system'],
        'user'         => ['GET', '/rest/currentUser'],
        'repositories' => ['GET', '/rest/repository'],
        'hosts'        => ['GET', '/rest/hosts'],
        // Lecture des vulnérabilités : POST documenté, voir l'en-tête de la classe.
        'analysis'     => ['POST', '/rest/analysis'],
    ];

    /** Requête de chaque lecture, affichée dans le tableau des prérequis. */
    public const CHECKS = [
        'user'         => 'GET /rest/currentUser',
        'repositories' => 'GET /rest/repository',
        'hosts'        => 'GET /rest/hosts',
        'analysis'     => 'POST /rest/analysis (vuln, vulndetails)',
    ];

    public const REPOSITORY_FIELDS = 'id,name,type,dataFormat,vulnCount,lastVulnUpdate';
    public const HOST_FIELDS = 'id,uuid,name,ipAddress,os,firstSeen,lastSeen,macAddress,netBios,systemType';

    /** Vulnérabilités demandées par page de l'analyse. */
    public const PAGE_SIZE = 500;

    /** Gravités lues (severity.id 1 à 4) : les informations (0) ne sont pas des vulnérabilités. */
    public const SEVERITIES = '1,2,3,4';

    public const TIMEOUT = 60;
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
    public const ERROR_API = 'api_error';
    public const ERROR_STATUS = 'http_error';
    public const ERROR_UNAVAILABLE = 'unavailable';

    /** @var Transport */
    private Closure $transport;

    private readonly int $timeout;

    /**
     * @param string $baseUrl adresse du serveur, déjà normalisée (TenableScConfig::normalizeUrl())
     * @param Transport|null $transport transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $accessKey,
        #[\SensitiveParameter] private readonly string $secretKey,
        ?Closure $transport = null,
        int $timeout = self::TIMEOUT,
        bool $verifyTls = true
    ) {
        $this->timeout = self::normalizeTimeout($timeout);
        $seconds = $this->timeout;
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            ?string $body
        ) use (
            $seconds,
            $verifyTls
        ): array {
            $error = null;
            $response = Http::send($method, $url, $headers, $error, $seconds, $body, $verifyTls);

            return $response + ['error' => (string) $error];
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

    /**
     * Clé utilisable dans l'en-tête x-apikey : caractères visibles, sans « ; » ni « = » qui
     * casseraient le format « accesskey=...; secretkey=...; ».
     */
    public static function isValidKey(#[\SensitiveParameter] string $key): bool
    {
        return preg_match('/^[\x21-\x7E]{1,256}$/', $key) === 1 && strpbrk($key, ';=') === false;
    }

    /** Adresse d'une lecture, sans paramètre ; '' pour une lecture hors de la liste. */
    public function url(string $endpoint): string
    {
        $path = self::ENDPOINTS[$endpoint][1] ?? '';

        return $path === '' || $this->baseUrl === '' ? '' : $this->baseUrl . $path;
    }

    /**
     * Corps de la seule requête POST : analyse cumulative des vulnérabilités (outil vulndetails),
     * gravités 1 à 4, sans les vulnérabilités d'applications web (WAS), une page [start, end[ ; un
     * dépôt si $repositoryId > 0. Les vulnérabilités dont le risque est accepté ne sont pas rendues
     * (comportement par défaut documenté du filtre acceptRiskStatus).
     *
     * @return array<string, mixed>
     */
    public static function analysisBody(int $start, int $end, int $repositoryId = 0): array
    {
        $filters = [['filterName' => 'severity', 'operator' => '=', 'value' => self::SEVERITIES]];
        if ($repositoryId > 0) {
            $filters[] = ['filterName' => 'repository', 'operator' => '=', 'value' => ['id' => $repositoryId]];
        }

        return [
            'type'        => 'vuln',
            'sourceType'  => 'cumulative',
            'wasVuln'     => 'excludeWas',
            'query'       => [
                'type'        => 'vuln',
                'tool'        => 'vulndetails',
                'startOffset' => $start,
                'endOffset'   => $end,
                'filters'     => $filters,
            ],
            'startOffset' => $start,
            'endOffset'   => $end,
        ];
    }

    /**
     * Test de connexion : serveur (GET /system, sans clé), compte de la clé (GET /currentUser),
     * puis chaque lecture une fois, au plus petit volume. « checks » : code de chaque lecture
     * ('' si elle répond).
     *
     * @return array{ok: bool, error: string, version: string, user: string, role: string,
     *     repositories: list<array<string, mixed>>, vulnerabilities: int|null, checks: array<string, string>}
     */
    public function testConnection(): array
    {
        $result = [
            'ok' => false, 'error' => '', 'version' => '', 'user' => '', 'role' => '', 'repositories' => [],
            'vulnerabilities' => null, 'checks' => array_fill_keys(array_keys(self::CHECKS), self::ERROR_CONFIG),
        ];
        $system = $this->request('system', [], null, false);
        if ($system['error'] !== '') {
            $result['error'] = $system['error'];
            $result['checks'] = array_fill_keys(array_keys(self::CHECKS), $system['error']);

            return $result;
        }
        $result['version'] = TenableScParser::version($system['response']);
        $user = $this->request('user', ['fields' => 'id,username,role']);
        $self = $user['error'] === '' ? TenableScParser::user($user['response']) : null;
        if ($self === null) {
            $result['error'] = $user['error'] !== '' ? $user['error'] : self::ERROR_INVALID;
            $result['checks'] = array_fill_keys(array_keys(self::CHECKS), $result['error']);

            return $result;
        }
        $result['user'] = $self['username'];
        $result['role'] = $self['role'];
        $result['checks']['user'] = '';
        $repositories = $this->repositories();
        $result['checks']['repositories'] = $repositories['error'];
        $result['repositories'] = $repositories['items'];
        $hosts = $this->request('hosts', ['fields' => 'id,uuid', 'limit' => '1']);
        $result['checks']['hosts'] = $hosts['error'] !== ''
            ? $hosts['error']
            : (TenableScParser::hosts($hosts['response']) === null ? self::ERROR_INVALID : '');
        $page = $this->analysisPage(0, 1);
        $result['checks']['analysis'] = $page['error'];
        $result['vulnerabilities'] = $page['total'];
        $result['ok'] = $page['error'] === '';
        $result['error'] = $page['error'];

        return $result;
    }

    /**
     * Dépôts visibles du compte.
     *
     * @return array{items: list<array<string, mixed>>, error: string}
     */
    public function repositories(): array
    {
        $answer = $this->request('repositories', ['fields' => self::REPOSITORY_FIELDS]);
        if ($answer['error'] !== '') {
            return ['items' => [], 'error' => $answer['error']];
        }
        $items = TenableScParser::repositories($answer['response']);

        return $items === null ? ['items' => [], 'error' => self::ERROR_INVALID] : ['items' => $items, 'error' => ''];
    }

    /**
     * Hôtes vus par Security Center (liste entière : la pagination de GET /hosts n'est pas décrite
     * assez précisément pour être suivie).
     *
     * @return array{items: list<array<string, mixed>>, error: string}
     */
    public function hosts(): array
    {
        $answer = $this->request('hosts', ['fields' => self::HOST_FIELDS]);
        if ($answer['error'] !== '') {
            return ['items' => [], 'error' => $answer['error']];
        }
        $items = TenableScParser::hosts($answer['response']);

        return $items === null ? ['items' => [], 'error' => self::ERROR_INVALID] : ['items' => $items, 'error' => ''];
    }

    /**
     * Vulnérabilités, page par page, d'un dépôt ($repositoryId > 0) ou de tous ; au plus $max.
     *
     * @return array{items: list<array<string, mixed>>, total: int|null, complete: bool, error: string}
     */
    public function vulnerabilities(int $repositoryId, int $max): array
    {
        $items = [];
        $total = null;
        for ($start = 0; $start < $max; $start += self::PAGE_SIZE) {
            $page = $this->analysisPage($start, $start + self::PAGE_SIZE, $repositoryId);
            if ($page['error'] !== '') {
                return ['items' => $items, 'total' => $total, 'complete' => false, 'error' => $page['error']];
            }
            $total = $page['total'];
            array_push($items, ...$page['results']);
            $short = count($page['results']) < self::PAGE_SIZE;
            if ($short || ($total !== null && $start + self::PAGE_SIZE >= $total)) {
                $complete = count($items) <= $max;

                return [
                    'items' => array_slice($items, 0, $max), 'total' => $total, 'complete' => $complete, 'error' => '',
                ];
            }
        }

        return ['items' => array_slice($items, 0, $max), 'total' => $total, 'complete' => false, 'error' => ''];
    }

    /**
     * @return array{results: list<array<string, mixed>>, total: int|null, error: string}
     */
    private function analysisPage(int $start, int $end, int $repositoryId = 0): array
    {
        $answer = $this->request('analysis', [], self::analysisBody($start, $end, $repositoryId));
        if ($answer['error'] !== '') {
            return ['results' => [], 'total' => null, 'error' => $answer['error']];
        }
        $page = TenableScParser::analysisPage($answer['response']);

        return $page === null
            ? ['results' => [], 'total' => null, 'error' => self::ERROR_INVALID]
            : ['results' => $page['results'], 'total' => $page['total'], 'error' => ''];
    }

    /**
     * Une lecture de la liste. $withKey = false pour GET /system, appelé avant toute connexion.
     *
     * @param array<string, string>     $query
     * @param array<string, mixed>|null $body corps JSON (POST /analysis seulement)
     * @return array{response: mixed, error: string}
     */
    private function request(string $endpoint, array $query, ?array $body = null, bool $withKey = true): array
    {
        $url = $this->url($endpoint);
        $method = self::ENDPOINTS[$endpoint][0] ?? '';
        $keys = self::isValidKey($this->accessKey) && self::isValidKey($this->secretKey);
        if ($url === '' || ($withKey && !$keys) || ($method === 'POST') !== ($body !== null)) {
            return ['response' => null, 'error' => self::ERROR_CONFIG];
        }
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $headers = ['Accept' => 'application/json'];
        if ($withKey) {
            $headers['x-apikey'] = 'accesskey=' . $this->accessKey . '; secretkey=' . $this->secretKey . ';';
        }
        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = (string) json_encode($body, JSON_UNESCAPED_SLASHES);
        }
        $result = ($this->transport)($method, $url, $headers, $payload);
        $error = self::errorOfResult($result);
        if ($error !== '') {
            return ['response' => null, 'error' => $error];
        }
        $envelope = TenableScParser::envelope($result['body']);
        if ($envelope === null) {
            return ['response' => null, 'error' => self::ERROR_INVALID];
        }
        if ($envelope['error_code'] !== 0) {
            return ['response' => null, 'error' => self::ERROR_API];
        }

        return ['response' => $envelope['response'], 'error' => ''];
    }

    public static function errorOf(int $status): string
    {
        return match (true) {
            $status >= 200 && $status < 300 => '',
            $status === 0                   => self::ERROR_UNREACHABLE,
            // Clé refusée ou droits insuffisants : 400 d'après la documentation des clés d'API.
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
