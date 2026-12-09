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
 * Issue #850 : client en LECTURE SEULE d'ESET PROTECT par ESET Connect. Seule requête POST : la
 * demande du jeton (OAuth) ; ensuite uniquement des GET sur une liste fermée de chemins
 * (ENDPOINTS). Aucune action (tâche, isolement, résolution de détection) ne peut partir.
 *
 * Documentation officielle publique suivie (help.eset.com/eset_connect, ESET Connect 3.15) :
 * - prérequis réseau et domaines par région (EU, DE, US, JPN, CA ; un domaine par service :
 *   <région>.business-account.iam.eset.systems pour l'authentification,
 *   <région>.device-management.eset.systems, <région>.incident-management.eset.systems) :
 *   https://help.eset.com/eset_connect/en-US/prerequisites.html
 * - compte API dédié (ESET PROTECT Hub, ESET Business Account ou ESET MSP Administrator 2, case
 *   « Integrations ») : https://help.eset.com/eset_connect/en-US/create_api_user_account.html
 * - jeton : POST https://<région>.business-account.iam.eset.systems/oauth/token, corps
 *   application/x-www-form-urlencoded grant_type=password, username, password ; réponse
 *   access_token, refresh_token, token_type « Bearer », expires_in (jeton valable 60 minutes) :
 *   https://help.eset.com/eset_connect/en-US/authentication_oauth_token_post.html
 *   https://help.eset.com/eset_connect/en-US/authenticate_api_user.html
 *   (le type client_credentials a été retiré en version 2.5 :
 *   https://help.eset.com/eset_connect/en-US/release_notes.html)
 * - en-tête Authorization: Bearer <JWT> : https://help.eset.com/eset_connect/en-US/authorization.html
 * - postes : GET https://<région>.device-management.eset.systems/v1/devices :
 *   https://help.eset.com/eset_connect/en-US/device_management_v1_devices_get.html
 * - détections (ESET PROTECT) : GET https://<région>.incident-management.eset.systems/v1/detections
 *   (startTime inclusif, pageSize, pageToken ; totalSize) :
 *   https://help.eset.com/eset_connect/en-US/incident_management_v1_detections_get.html
 *   https://help.eset.com/eset_connect/en-US/incident_management.html (v1 : ESET PROTECT)
 * - pagination : pageSize 50 par défaut, 1000 au plus ; pageToken vide pour la première page,
 *   nextPageToken absent ou vide à la dernière : https://help.eset.com/eset_connect/en-US/pagination.html
 * - limite de débit : 10 appels par seconde (par identifiants, compte et adresse), 429 au-delà :
 *   https://help.eset.com/eset_connect/en-US/rate_limits.html
 * - réponse en attente : 202 avec l'en-tête response-id, à redemander à l'identique avec cet
 *   en-tête ; 504 après 120 secondes : https://help.eset.com/eset_connect/en-US/how_api_works.html
 * - codes : https://help.eset.com/eset_connect/en-US/error_codes.html
 *
 * Le mot de passe n'est envoyé qu'au service d'authentification de la région choisie, dans le
 * corps de la requête ; le jeton obtenu n'est gardé qu'en mémoire pour le passage en cours. Ni
 * l'un ni l'autre n'apparaît dans une adresse ou un message d'erreur. Les adresses sont fixées par
 * la documentation (seule la région se choisit). Les appels passent par Http::send() (#658 :
 * proxy de GLPI, délai, adresses internes refusées, redirections refusées). Le transport est
 * injectable pour les tests.
 *
 * Erreurs non bloquantes : la lecture en cours s'arrête et reprend au passage suivant ; rien
 * n'est levé.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string,
 *     headers?: array<string, string>}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-type Fetch array{items: int, pages: int, complete: bool, error: string, retry_after: int}
 */
final class EsetProtectClient
{
    /** Régions publiées (prérequis réseau). */
    public const REGIONS = ['eu', 'de', 'us', 'ca', 'jpn'];

    public const DEFAULT_REGION = 'eu';

    /** Seuls chemins lus (GET) : service (sous-domaine) et chemin. */
    public const ENDPOINTS = [
        'devices'    => ['device-management', '/v1/devices'],
        'detections' => ['incident-management', '/v1/detections'],
    ];

    /**
     * Droit ESET PROTECT de chaque lecture, affiché à l'écran de réglage. « Integrations » : case
     * du compte API (création du compte) ; « Groups & Computers: Read » : liste des droits d'ESET
     * PROTECT (https://help.eset.com/protect_cloud/en-US/admin_ar_permissions_list.html). La
     * documentation ne rattache pas explicitement /v1/detections à un droit (voir la PR).
     */
    public const PERMISSIONS = [
        'token'      => 'Integrations',
        'devices'    => 'Groups & Computers: Read',
        'detections' => 'Groups & Computers: Read',
    ];

    /** Taille de page demandée (1000 au plus selon la documentation). */
    public const PAGE_SIZE = 500;

    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_NOT_FOUND = 'not_found';
    public const ERROR_RATE_LIMITED = 'rate_limited';
    public const ERROR_UNREACHABLE = 'unreachable';
    /** Adresse interne refusée par Http::send(). */
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';
    /** 500, 502, 503 (maintenance) ou 504 : « Try again later ». */
    public const ERROR_UNAVAILABLE = 'unavailable';
    /** Réponse toujours en attente (202) après les nouvelles demandes. */
    public const ERROR_PENDING = 'pending';
    /** Région absente de la liste publiée. */
    public const ERROR_REGION = 'bad_region';

    /** Pages lues au plus par liste et par passage : la suite est lue au passage suivant. */
    public const MAX_PAGES = 40;

    /** Écart minimal entre deux appels, en microsecondes (10 appels par seconde au plus). */
    public const MIN_INTERVAL_US = 100000;

    /** Réponse en attente (202) : nouvelles demandes et attente entre elles. */
    public const PENDING_ATTEMPTS = 6;
    public const PENDING_WAIT_US = 5000000;

    public const TIMEOUT = 30;
    public const MIN_TIMEOUT = 5;
    public const MAX_TIMEOUT = 300;

    /** @var Transport */
    private Closure $transport;

    /** @var Closure(int): void */
    private Closure $sleeper;

    private readonly int $timeout;

    private readonly string $region;

    private ?string $accessToken = null;
    private float $lastCall = 0.0;

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param (Closure(int): void)|null $sleeper attente en microsecondes (usleep par défaut)
     */
    public function __construct(
        string $region,
        private readonly string $username,
        #[\SensitiveParameter] private readonly string $password,
        ?Closure $transport = null,
        int $timeout = self::TIMEOUT,
        ?Closure $sleeper = null
    ) {
        $this->region = self::normalizeRegion($region) ?? '';
        $this->timeout = self::normalizeTimeout($timeout);
        $seconds = $this->timeout;
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            ?string $body
        ) use ($seconds): array {
            $error = null;
            $responseHeaders = [];
            $response = Http::send($method, $url, $headers, $error, $seconds, $body, true, $responseHeaders);

            return $response + ['error' => (string) $error, 'headers' => $responseHeaders];
        };
        $this->sleeper = $sleeper ?? static function (int $microseconds): void {
            usleep($microseconds);
        };
    }

    public function timeout(): int
    {
        return $this->timeout;
    }

    public function region(): string
    {
        return $this->region;
    }

    /** Région publiée (en minuscules), ou null. */
    public static function normalizeRegion(mixed $value): ?string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($value, self::REGIONS, true) ? $value : null;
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

    /** Adresse du service d'authentification de la région. */
    public static function tokenUrl(string $region): string
    {
        return 'https://' . $region . '.business-account.iam.eset.systems/oauth/token';
    }

    /** Adresse d'une liste lue, dans la région (sans paramètre). */
    public static function listUrl(string $region, string $list): string
    {
        [$service, $path] = self::ENDPOINTS[$list];

        return 'https://' . $region . '.' . $service . '.eset.systems' . $path;
    }

    /**
     * Jeton auprès du service d'authentification de la région. Code d'erreur, '' si tout va bien.
     * Une seule fois par client (le jeton vaut 60 minutes, un passage dure bien moins).
     */
    public function authenticate(): string
    {
        if ($this->accessToken !== null) {
            return '';
        }
        if ($this->region === '') {
            return self::ERROR_REGION;
        }
        $result = $this->call('POST', self::tokenUrl($this->region), [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept'       => 'application/json',
        ], http_build_query([
            'grant_type' => 'password',
            'username'   => $this->username,
            'password'   => $this->password,
        ], '', '&', PHP_QUERY_RFC1738));
        $error = $this->errorOfResult($result);
        if ($error !== '') {
            // Service OAuth : « 4xx An unexpected error response » sans plus de détail ; un refus
            // des identifiants est la cause attendue.
            return $result['status'] >= 400 && $result['status'] < 500 && $result['status'] !== 429
                ? self::ERROR_UNAUTHORIZED : $error;
        }
        $token = EsetProtectParser::token($result['body']);
        if ($token === null) {
            return self::ERROR_INVALID;
        }
        $this->accessToken = $token;

        return '';
    }

    /**
     * Test de connexion : authentification, puis une page de chaque liste. « checks » donne le
     * code d'erreur de chaque prérequis ('' : lu) ; si l'authentification échoue, les listes ne
     * sont pas interrogées et reprennent son code. Postes : nombre lus sur une page (la liste ne
     * donne pas de total ; « more » si d'autres pages suivent). Détections : totalSize.
     *
     * @return array{ok: bool, error: string, devices: int|null, devices_more: bool,
     *     detections: int|null, checks: array<string, string>}
     */
    public function testConnection(): array
    {
        $auth = $this->authenticate();
        if ($auth !== '') {
            return [
                'ok' => false, 'error' => $auth, 'devices' => null, 'devices_more' => false, 'detections' => null,
                'checks' => array_fill_keys(array_keys(self::PERMISSIONS), $auth),
            ];
        }
        $devices = $this->page('devices', ['pageSize' => (string) self::PAGE_SIZE]);
        $detections = $this->page('detections', ['pageSize' => '1']);

        return [
            'ok'           => $devices['error'] === '',
            'error'        => $devices['error'] !== '' ? $devices['error'] : $detections['error'],
            'devices'      => $devices['error'] === '' ? count($devices['items']) : null,
            'devices_more' => $devices['next_token'] !== null,
            'detections'   => $detections['error'] === ''
                ? ($detections['total'] ?? count($detections['items'])) : null,
            'checks'       => ['token' => '', 'devices' => $devices['error'], 'detections' => $detections['error']],
        ];
    }

    /**
     * Lit une liste page par page (pageToken), en passant chaque page à $onItems. S'arrête à la
     * première erreur ou après $maxPages pages (complete = false).
     *
     * @param array<string, string> $query
     * @param callable(list<array<string, mixed>>): void $onItems
     * @return Fetch
     */
    public function fetchAll(string $list, array $query, callable $onItems, int $maxPages = self::MAX_PAGES): array
    {
        $query += ['pageSize' => (string) self::PAGE_SIZE];
        $count = 0;
        $pages = 0;
        $token = null;
        do {
            if ($pages >= $maxPages) {
                return ['items' => $count, 'pages' => $pages, 'complete' => false, 'error' => '', 'retry_after' => 0];
            }
            $page = $this->page($list, $token === null ? $query : $query + ['pageToken' => $token]);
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
            $token = $page['next_token'];
        } while ($token !== null && $page['items'] !== []);

        return ['items' => $count, 'pages' => $pages, 'complete' => true, 'error' => '', 'retry_after' => 0];
    }

    /**
     * Une page d'une liste (authentification faite au besoin).
     *
     * @param array<string, string> $query
     * @return array{items: list<array<string, mixed>>, next_token: string|null, total: int|null,
     *     error: string, retry_after: int}
     */
    public function page(string $list, array $query): array
    {
        $empty = ['items' => [], 'next_token' => null, 'total' => null, 'error' => '', 'retry_after' => 0];
        if (!isset(self::ENDPOINTS[$list])) {
            return ['error' => self::ERROR_NOT_FOUND] + $empty;
        }
        $auth = $this->authenticate();
        if ($auth !== '') {
            return ['error' => $auth] + $empty;
        }
        $url = self::listUrl($this->region, $list)
            . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $result = $this->call('GET', $url, [
            'Authorization' => 'Bearer ' . (string) $this->accessToken,
            'Accept'        => 'application/json',
        ], null);
        $error = $this->errorOfResult($result);
        if ($error !== '') {
            return ['error' => $error, 'retry_after' => max(0, $result['retry_after'])] + $empty;
        }
        $page = EsetProtectParser::page($result['body'], $list);
        if ($page === null) {
            return ['error' => self::ERROR_INVALID] + $empty;
        }

        return $page + ['error' => '', 'retry_after' => 0];
    }

    public static function errorOf(int $status): string
    {
        return match (true) {
            $status === 202                 => self::ERROR_PENDING,
            $status >= 200 && $status < 300 => '',
            $status === 0                   => self::ERROR_UNREACHABLE,
            $status === 401                 => self::ERROR_UNAUTHORIZED,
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
    private function errorOfResult(array $result): string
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

    /**
     * Un appel, espacé d'au moins MIN_INTERVAL_US du précédent (limite de débit d'ESET Connect).
     * Réponse en attente (202 avec response-id) : la même requête est renvoyée avec cet en-tête,
     * PENDING_ATTEMPTS fois au plus ; ensuite le 202 est rendu (lecture reprise au passage suivant).
     *
     * @param array<string, string> $headers
     * @return HttpResult
     */
    private function call(string $method, string $url, array $headers, ?string $body): array
    {
        $result = $this->send($method, $url, $headers, $body);
        for ($attempt = 0; $attempt < self::PENDING_ATTEMPTS && $result['status'] === 202; $attempt++) {
            $responseId = (string) (array_change_key_case($result['headers'] ?? [])['response-id'] ?? '');
            if ($responseId === '' || preg_match('/^[A-Za-z0-9-]{1,64}$/', $responseId) !== 1) {
                break;
            }
            ($this->sleeper)(self::PENDING_WAIT_US);
            $result = $this->send($method, $url, $headers + ['response-id' => $responseId], $body);
        }

        return $result;
    }

    /**
     * @param array<string, string> $headers
     * @return HttpResult
     */
    private function send(string $method, string $url, array $headers, ?string $body): array
    {
        $elapsed = (int) ((microtime(true) - $this->lastCall) * 1000000);
        if ($this->lastCall > 0 && $elapsed < self::MIN_INTERVAL_US) {
            ($this->sleeper)(self::MIN_INTERVAL_US - $elapsed);
        }
        $this->lastCall = microtime(true);

        return ($this->transport)($method, $url, $headers, $body);
    }
}
