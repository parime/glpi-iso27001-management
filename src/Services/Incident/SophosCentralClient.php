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

namespace GlpiPlugin\Grcmanager\Services\Incident;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #850 : client en LECTURE SEULE des API de Sophos Central (Sophos Fusion APIs). Seule
 * requête POST : la demande du jeton à Sophos ID ; ensuite uniquement des GET sur une liste fermée
 * de chemins (ENDPOINTS). Aucune action (isolement, analyse, acquittement d'alerte) ne peut partir.
 *
 * Documentation officielle publique suivie (developer.sophos.com) :
 * - jeton OAuth2 « client credentials » : POST https://id.sophos.com/api/v2/oauth2/token, corps
 *   application/x-www-form-urlencoded grant_type=client_credentials, client_id, client_secret,
 *   scope=token ; réponse access_token, expires_in (3600) :
 *   https://developer.sophos.com/concepts/access-tokens/
 *   https://developer.sophos.com/getting-started-tenant/
 * - identité et région : GET https://api.central.sophos.com/whoami/v1 (sans en-tête X-*-ID),
 *   id = identifiant du tenant (en-tête X-Tenant-ID), apiHosts.dataRegion = hôte des appels :
 *   https://developer.sophos.com/concepts/authentication/
 *   https://developer.sophos.com/reference/whoami-v1/whoami/whoami/
 *   https://developer.sophos.com/concepts/regions/
 * - postes : GET <dataRegion>/endpoint/v1/endpoints :
 *   https://developer.sophos.com/reference/endpoint-v1/endpoints/list-endpoints-by-tenant-id/
 * - alertes : GET <dataRegion>/common/v1/alerts (paramètre « from », pageSize, au plus 100
 *   éléments par page) : https://developer.sophos.com/reference/common-v1/alerts/get-alerts/
 * - pagination par clé (pageFromKey = pages.nextKey, absent à la dernière page ; 50 par défaut ;
 *   pageTotal=true donne pages.items) : https://developer.sophos.com/concepts/pagination/
 * - limites de débit (10 appels par seconde recommandés, 100 par minute imposés, 429 à
 *   reprendre plus tard) : https://developer.sophos.com/concepts/rate-limits/
 * - codes d'erreur (401 identifiants refusés ou jeton expiré, 403 droit absent, 404, 429) :
 *   https://developer.sophos.com/concepts/errors/
 * - rôle des identifiants « Service Principal Read-Only » (voit tout, ne modifie rien) :
 *   https://docs.sophos.com/central/customer/help/en-us/ManageYourProducts/GlobalSettings/AccessControl/APICredentials/
 *
 * Le secret n'est envoyé qu'à Sophos ID, dans le corps de la requête ; le jeton obtenu n'est gardé
 * qu'en mémoire pour le passage en cours. Ni l'un ni l'autre n'apparaît dans une adresse ou un
 * message d'erreur. Les appels passent par Http::send() (#658 : proxy de GLPI, délai, adresses
 * internes refusées, redirections refusées). Le transport est injectable pour les tests.
 *
 * Erreurs non bloquantes : la lecture en cours s'arrête et reprend au passage suivant ; rien
 * n'est levé.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-type Fetch array{items: int, pages: int, complete: bool, error: string, retry_after: int}
 */
final class SophosCentralClient
{
    public const TOKEN_URL = 'https://id.sophos.com/api/v2/oauth2/token';
    public const WHOAMI_URL = 'https://api.central.sophos.com/whoami/v1';

    /** Seuls chemins lus (GET), sur l'hôte de la région des données. */
    public const ENDPOINTS = [
        'endpoints' => '/endpoint/v1/endpoints',
        'alerts'    => '/common/v1/alerts',
    ];

    /** Rôle à donner aux identifiants d'API (documentation de Sophos Central, voir l'en-tête). */
    public const ROLE = 'Service Principal Read-Only';

    /**
     * Prérequis affichés à l'écran de réglage et vérifiés par testConnection() : l'authentification
     * (jeton puis « Who am I? » d'un tenant), puis chaque liste lue.
     */
    public const PREREQUISITES = [
        'tenant'    => self::WHOAMI_URL,
        'endpoints' => self::ENDPOINTS['endpoints'],
        'alerts'    => self::ENDPOINTS['alerts'],
    ];

    /**
     * Taille de page demandée. Postes : non envoyée (50 par défaut, seule valeur que la
     * documentation garantit) ; alertes : 100, la page ne contenant jamais plus de 100 alertes.
     */
    public const PAGE_SIZE = ['alerts' => 100];

    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_NOT_FOUND = 'not_found';
    public const ERROR_RATE_LIMITED = 'rate_limited';
    public const ERROR_UNREACHABLE = 'unreachable';
    /** Adresse interne refusée par Http::send(). */
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';
    /** Identifiants d'un partenaire, d'une organisation ou d'un distributeur, pas d'un tenant. */
    public const ERROR_NOT_TENANT = 'not_tenant';
    /** Hôte régional absent ou d'une forme inattendue. */
    public const ERROR_REGION = 'bad_region';

    /** Pages lues au plus par liste et par passage : la suite est lue au passage suivant. */
    public const MAX_PAGES = 40;

    /** Écart minimal entre deux appels, en microsecondes (10 appels par seconde au plus). */
    public const MIN_INTERVAL_US = 100000;

    public const TIMEOUT = 20;
    public const MIN_TIMEOUT = 5;
    public const MAX_TIMEOUT = 300;

    /** @var Transport */
    private Closure $transport;

    /** @var Closure(int): void */
    private Closure $sleeper;

    private readonly int $timeout;

    private ?string $accessToken = null;
    private string $tenantId = '';
    private string $dataRegion = '';
    private float $lastCall = 0.0;

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param (Closure(int): void)|null $sleeper attente en microsecondes (usleep par défaut)
     */
    public function __construct(
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $clientSecret,
        ?Closure $transport = null,
        int $timeout = self::TIMEOUT,
        ?Closure $sleeper = null
    ) {
        $this->timeout = self::normalizeTimeout($timeout);
        $seconds = $this->timeout;
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            ?string $body
        ) use ($seconds): array {
            $error = null;
            $response = Http::send($method, $url, $headers, $error, $seconds, $body);

            return $response + ['error' => (string) $error];
        };
        $this->sleeper = $sleeper ?? static function (int $microseconds): void {
            usleep($microseconds);
        };
    }

    public function timeout(): int
    {
        return $this->timeout;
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

    /** Identifiant du tenant donné par « Who am I? » (vide avant authenticate()). */
    public function tenantId(): string
    {
        return $this->tenantId;
    }

    /** Hôte de la région des données (vide avant authenticate()). */
    public function dataRegion(): string
    {
        return $this->dataRegion;
    }

    /**
     * Jeton auprès de Sophos ID, puis « Who am I? » : identifiant du tenant et hôte régional. Code
     * d'erreur, '' si tout va bien. Une seule fois par client (le jeton vaut une heure).
     */
    public function authenticate(): string
    {
        if ($this->accessToken !== null) {
            return '';
        }
        $result = $this->call('POST', self::TOKEN_URL, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept'       => 'application/json',
        ], http_build_query([
            'grant_type'    => 'client_credentials',
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'scope'         => 'token',
        ], '', '&', PHP_QUERY_RFC1738));
        $error = $this->errorOfResult($result);
        if ($error !== '') {
            // Sophos ID : identifiants refusés. La documentation ne précise pas le code (400 ou
            // 401) : les deux sont lus comme un refus des identifiants.
            return in_array($result['status'], [400, 401, 403], true) ? self::ERROR_UNAUTHORIZED : $error;
        }
        $token = SophosCentralParser::token($result['body']);
        if ($token === null) {
            return self::ERROR_INVALID;
        }
        $whoami = $this->call('GET', self::WHOAMI_URL, [
            'Authorization' => 'Bearer ' . $token,
            'Accept'        => 'application/json',
        ], null);
        $error = $this->errorOfResult($whoami);
        if ($error !== '') {
            return $error;
        }
        $who = SophosCentralParser::whoami($whoami['body']);
        if ($who === null) {
            return self::ERROR_INVALID;
        }
        if ($who['type'] !== 'tenant') {
            return self::ERROR_NOT_TENANT;
        }
        $region = SophosCentralParser::normalizeDataRegion($who['data_region']);
        if ($region === null) {
            return self::ERROR_REGION;
        }
        $this->accessToken = $token;
        $this->tenantId = $who['id'];
        $this->dataRegion = $region;

        return '';
    }

    /**
     * Test de connexion : authentification, puis une page d'un élément de chaque liste, avec le
     * nombre total (pageTotal=true). « checks » donne le code d'erreur de chaque prérequis ('' :
     * lu) ; si l'authentification échoue, les listes ne sont pas interrogées et reprennent son code.
     *
     * @return array{ok: bool, error: string, endpoints: int|null, alerts: int|null,
     *     checks: array<string, string>}
     */
    public function testConnection(): array
    {
        $auth = $this->authenticate();
        if ($auth !== '') {
            return [
                'ok' => false, 'error' => $auth, 'endpoints' => null, 'alerts' => null,
                'checks' => array_fill_keys(array_keys(self::PREREQUISITES), $auth),
            ];
        }
        $checks = ['tenant' => ''];
        $counts = [];
        foreach (['endpoints', 'alerts'] as $list) {
            $page = $this->page($list, ['pageSize' => '1', 'pageTotal' => 'true']);
            $checks[$list] = $page['error'];
            $counts[$list] = $page['error'] === '' ? ($page['total'] ?? count($page['items'])) : null;
        }

        return [
            'ok'        => $checks['endpoints'] === '',
            'error'     => $checks['endpoints'] !== '' ? $checks['endpoints'] : $checks['alerts'],
            'endpoints' => $counts['endpoints'],
            'alerts'    => $counts['alerts'],
            'checks'    => $checks,
        ];
    }

    /**
     * Lit une liste page par page (clé), en passant chaque page à $onItems. S'arrête à la première
     * erreur ou après $maxPages pages (complete = false).
     *
     * @param array<string, string> $query
     * @param callable(list<array<string, mixed>>): void $onItems
     * @return Fetch
     */
    public function fetchAll(string $list, array $query, callable $onItems, int $maxPages = self::MAX_PAGES): array
    {
        if (isset(self::PAGE_SIZE[$list])) {
            $query += ['pageSize' => (string) self::PAGE_SIZE[$list]];
        }
        $count = 0;
        $pages = 0;
        $key = null;
        do {
            if ($pages >= $maxPages) {
                return ['items' => $count, 'pages' => $pages, 'complete' => false, 'error' => '', 'retry_after' => 0];
            }
            $page = $this->page($list, $key === null ? $query : $query + ['pageFromKey' => $key]);
            if ($page['error'] !== '') {
                return [
                    'items' => $count, 'pages' => $pages, 'complete' => false,
                    'error' => $page['error'], 'retry_after' => $page['retry_after'],
                ];
            }
            $pages++;
            $count += count($page['items']);
            if ($page['items'] !== []) {
                $onItems($page['items']);
            }
            $key = $page['next_key'];
        } while ($key !== null && $page['items'] !== []);

        return ['items' => $count, 'pages' => $pages, 'complete' => true, 'error' => '', 'retry_after' => 0];
    }

    /**
     * Une page d'une liste (authentification faite au besoin).
     *
     * @param array<string, string> $query
     * @return array{items: list<array<string, mixed>>, next_key: string|null, total: int|null,
     *     error: string, retry_after: int}
     */
    public function page(string $list, array $query): array
    {
        $empty = ['items' => [], 'next_key' => null, 'total' => null, 'error' => '', 'retry_after' => 0];
        if (!isset(self::ENDPOINTS[$list])) {
            return ['error' => self::ERROR_NOT_FOUND] + $empty;
        }
        $auth = $this->authenticate();
        if ($auth !== '') {
            return ['error' => $auth] + $empty;
        }
        $url = $this->dataRegion . self::ENDPOINTS[$list]
            . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $result = $this->call('GET', $url, [
            'Authorization' => 'Bearer ' . (string) $this->accessToken,
            'X-Tenant-ID'   => $this->tenantId,
            'Accept'        => 'application/json',
        ], null);
        $error = $this->errorOfResult($result);
        if ($error !== '') {
            return ['error' => $error, 'retry_after' => max(0, $result['retry_after'])] + $empty;
        }
        $page = SophosCentralParser::page($result['body']);
        if ($page === null) {
            return ['error' => self::ERROR_INVALID] + $empty;
        }

        return $page + ['error' => '', 'retry_after' => 0];
    }

    public static function errorOf(int $status): string
    {
        return match (true) {
            $status >= 200 && $status < 300 => '',
            $status === 0                   => self::ERROR_UNREACHABLE,
            $status === 401                 => self::ERROR_UNAUTHORIZED,
            $status === 403                 => self::ERROR_FORBIDDEN,
            $status === 404                 => self::ERROR_NOT_FOUND,
            $status === 429                 => self::ERROR_RATE_LIMITED,
            default                         => self::ERROR_STATUS,
        };
    }

    /**
     * @param HttpResult $result
     */
    private function errorOfResult(array $result): string
    {
        $error = self::errorOf($result['status']);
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

        return $error;
    }

    /**
     * Un appel, espacé d'au moins MIN_INTERVAL_US du précédent (limites de débit de Sophos).
     *
     * @param array<string, string> $headers
     * @return HttpResult
     */
    private function call(string $method, string $url, array $headers, ?string $body): array
    {
        $elapsed = (int) ((microtime(true) - $this->lastCall) * 1000000);
        if ($this->lastCall > 0 && $elapsed < self::MIN_INTERVAL_US) {
            ($this->sleeper)(self::MIN_INTERVAL_US - $elapsed);
        }
        $this->lastCall = microtime(true);

        return ($this->transport)($method, $url, $headers, $body);
    }
}
