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
 * Issue #850 : client en LECTURE SEULE des API de CrowdStrike Falcon. Liste fermée d'opérations
 * (ENDPOINTS), toutes rattachées par la documentation à un droit en lecture (« Hosts: READ »,
 * « Alerts: READ ») ; deux requêtes POST seulement : la demande du jeton et la lecture des alertes
 * par identifiant (PostEntitiesAlertsV2, « Retrieves all Alerts given their composite ids »). Aucune
 * action (isolement, masquage, changement d'état d'une alerte) ne peut partir.
 *
 * Documentation officielle publique suivie (CrowdStrike Developer Center, sans compte) :
 * - adresses par cloud (us-1 api.crowdstrike.com, us-2 api.us-2.crowdstrike.com, eu-1
 *   api.eu-1.crowdstrike.com, us-gov-1 api.laggar.gcw.crowdstrike.com), client d'API créé dans
 *   « Support and resources > API Clients & Keys », jeton valable 30 minutes :
 *   https://developer.crowdstrike.com/llms.txt
 * - jeton : POST /oauth2/token, paramètres de formulaire client_id, client_secret ; réponse
 *   access_token, token_type, expires_in :
 *   https://developer.crowdstrike.com/api-reference/operations/oauth2AccessToken.md
 *   https://developer.crowdstrike.com/api-reference/collections/oauth2.md
 * - postes : GET /devices/queries/devices/v1 (offset entier, limit 1 à 5000), puis
 *   GET /devices/entities/devices/v2 (ids répété, 100 au plus), droit « Hosts: READ » :
 *   https://developer.crowdstrike.com/api-reference/operations/QueryDevicesByFilter.md
 *   https://developer.crowdstrike.com/api-reference/operations/GetDeviceDetailsV2.md
 *   (format « multi » et maximum de 100 : définition de l'opération dans le SDK officiel,
 *   https://github.com/CrowdStrike/falconpy/blob/main/src/falconpy/_endpoint/_hosts.py)
 * - alertes : GET /alerts/queries/alerts/v2 (filter FQL, sort, offset, limit 100 par défaut),
 *   puis POST /alerts/entities/alerts/v2 (corps composite_ids), droit « Alerts: READ » :
 *   https://developer.crowdstrike.com/api-reference/operations/GetQueriesAlertsV2.md
 *   https://developer.crowdstrike.com/api-reference/operations/PostEntitiesAlertsV2.md
 * - filtre de date FQL (date UTC entre apostrophes, opérateur >=) :
 *   https://developer.crowdstrike.com/api-reference/falcon-query-language.md
 * - forme des réponses (meta.pagination offset, limit, total ; errors ; resources) et pagination
 *   par offset et total : https://developer.crowdstrike.com/sdks/python/responses.md
 *
 * Le secret n'est envoyé qu'au service de jeton du cloud choisi, dans le corps de la requête ; le
 * jeton obtenu n'est gardé qu'en mémoire pour le passage en cours. Ni l'un ni l'autre n'apparaît
 * dans une adresse ou un message d'erreur. Les adresses sont fixées par la documentation (seul le
 * cloud se choisit). Les appels passent par Http::send() (#658 : proxy de GLPI, délai, adresses
 * internes refusées, redirections refusées). Le transport est injectable pour les tests.
 *
 * Erreurs non bloquantes : la lecture en cours s'arrête et reprend au passage suivant ; rien
 * n'est levé.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-type Fetch array{items: int, pages: int, complete: bool, error: string, retry_after: int}
 */
final class CrowdStrikeFalconClient
{
    /** Clouds publiés et hôte de l'API de chacun. */
    public const CLOUDS = [
        'us-1'     => 'api.crowdstrike.com',
        'us-2'     => 'api.us-2.crowdstrike.com',
        'eu-1'     => 'api.eu-1.crowdstrike.com',
        'us-gov-1' => 'api.laggar.gcw.crowdstrike.com',
    ];

    public const DEFAULT_CLOUD = 'eu-1';

    public const TOKEN_PATH = '/oauth2/token';

    /** Seules opérations appelées : méthode et chemin. */
    public const ENDPOINTS = [
        'devices'        => ['GET', '/devices/queries/devices/v1'],
        'device_details' => ['GET', '/devices/entities/devices/v2'],
        'alerts'         => ['GET', '/alerts/queries/alerts/v2'],
        'alert_details'  => ['POST', '/alerts/entities/alerts/v2'],
    ];

    /**
     * Droit du client d'API pour chaque lecture, affiché à l'écran de réglage (« Scope » de chaque
     * opération dans la documentation).
     */
    public const PERMISSIONS = [
        'token'   => 'API client (client ID, secret)',
        'devices' => 'Hosts: Read',
        'alerts'  => 'Alerts: Read',
    ];

    /** Identifiants de postes demandés par page (1 à 5000 selon la documentation). */
    public const DEVICES_PAGE = 500;

    /** Identifiants par lecture du détail des postes (100 au plus selon la définition officielle). */
    public const DETAILS_BATCH = 100;

    /** Identifiants d'alertes demandés par page (valeur par défaut de la documentation). */
    public const ALERTS_PAGE = 100;

    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_NOT_FOUND = 'not_found';
    public const ERROR_RATE_LIMITED = 'rate_limited';
    public const ERROR_UNREACHABLE = 'unreachable';
    /** Adresse interne refusée par Http::send(). */
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';
    /** 500, 502, 503 ou 504. */
    public const ERROR_UNAVAILABLE = 'unavailable';
    /** Cloud absent de la liste publiée. */
    public const ERROR_CLOUD = 'bad_cloud';

    /** Pages lues au plus par liste et par passage : la suite est lue au passage suivant. */
    public const MAX_PAGES = 40;

    /** Écart minimal entre deux appels, en microsecondes (choix du plugin, par prudence). */
    public const MIN_INTERVAL_US = 100000;

    public const TIMEOUT = 30;
    public const MIN_TIMEOUT = 5;
    public const MAX_TIMEOUT = 300;

    /** @var Transport */
    private Closure $transport;

    /** @var Closure(int): void */
    private Closure $sleeper;

    private readonly int $timeout;

    private readonly string $cloud;

    private ?string $accessToken = null;
    private float $lastCall = 0.0;

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param (Closure(int): void)|null $sleeper attente en microsecondes (usleep par défaut)
     */
    public function __construct(
        string $cloud,
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $clientSecret,
        ?Closure $transport = null,
        int $timeout = self::TIMEOUT,
        ?Closure $sleeper = null
    ) {
        $this->cloud = self::normalizeCloud($cloud) ?? '';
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

    public function cloud(): string
    {
        return $this->cloud;
    }

    /** Cloud publié (en minuscules), ou null. */
    public static function normalizeCloud(mixed $value): ?string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return isset(self::CLOUDS[$value]) ? $value : null;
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

    /** Adresse de base de l'API du cloud. */
    public static function baseUrl(string $cloud): string
    {
        return 'https://' . self::CLOUDS[$cloud];
    }

    /**
     * Jeton auprès du service OAuth2 du cloud. Code d'erreur, '' si tout va bien. Une seule fois
     * par client (le jeton vaut 30 minutes, un passage dure bien moins).
     */
    public function authenticate(): string
    {
        if ($this->accessToken !== null) {
            return '';
        }
        if ($this->cloud === '') {
            return self::ERROR_CLOUD;
        }
        $result = $this->call('POST', self::baseUrl($this->cloud) . self::TOKEN_PATH, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept'       => 'application/json',
        ], http_build_query([
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
        ], '', '&', PHP_QUERY_RFC1738));
        $error = $this->errorOfResult($result);
        if ($error !== '') {
            // La documentation ne décrit pas le code d'un refus des identifiants : 400, 401 et 403
            // sont lus comme tel.
            return in_array($result['status'], [400, 401, 403], true) ? self::ERROR_UNAUTHORIZED : $error;
        }
        $token = CrowdStrikeFalconParser::token($result['body']);
        if ($token === null) {
            return self::ERROR_INVALID;
        }
        $this->accessToken = $token;

        return '';
    }

    /**
     * Test de connexion : authentification, puis une page d'un identifiant de chaque liste, avec
     * le nombre total (meta.pagination.total). « checks » donne le code d'erreur de chaque
     * prérequis ('' : lu) ; si l'authentification échoue, les listes ne sont pas interrogées et
     * reprennent son code.
     *
     * @return array{ok: bool, error: string, devices: int|null, alerts: int|null,
     *     checks: array<string, string>}
     */
    public function testConnection(): array
    {
        $auth = $this->authenticate();
        if ($auth !== '') {
            return [
                'ok' => false, 'error' => $auth, 'devices' => null, 'alerts' => null,
                'checks' => array_fill_keys(array_keys(self::PERMISSIONS), $auth),
            ];
        }
        $devices = $this->ids('devices', ['limit' => '1', 'offset' => '0']);
        $alerts = $this->ids('alerts', ['limit' => '1', 'offset' => '0']);

        return [
            'ok'      => $devices['error'] === '',
            'error'   => $devices['error'] !== '' ? $devices['error'] : $alerts['error'],
            'devices' => $devices['error'] === '' ? ($devices['total'] ?? count($devices['ids'])) : null,
            'alerts'  => $alerts['error'] === '' ? ($alerts['total'] ?? count($alerts['ids'])) : null,
            'checks'  => ['token' => '', 'devices' => $devices['error'], 'alerts' => $alerts['error']],
        ];
    }

    /**
     * Postes : identifiants page par page (offset, total), puis leur détail par lots de
     * DETAILS_BATCH, passé à $onItems. S'arrête à la première erreur ou après $maxPages pages
     * (complete = false).
     *
     * @param callable(list<array<string, mixed>>): void $onItems
     * @return Fetch
     */
    public function fetchDevices(callable $onItems, int $maxPages = self::MAX_PAGES): array
    {
        return $this->fetch('devices', [], self::DEVICES_PAGE, $onItems, $maxPages);
    }

    /**
     * Alertes créées depuis $since (UTC, incluse), de la plus ancienne à la plus récente :
     * identifiants page par page, puis leur détail, passé à $onItems.
     *
     * @param callable(list<array<string, mixed>>): void $onItems
     * @return Fetch
     */
    public function fetchAlerts(string $since, callable $onItems, int $maxPages = self::MAX_PAGES): array
    {
        $query = ['sort' => 'created_timestamp|asc'];
        if ($since !== '') {
            $query['filter'] = "created_timestamp:>='" . CrowdStrikeFalconParser::apiDate($since) . "'";
        }

        return $this->fetch('alerts', $query, self::ALERTS_PAGE, $onItems, $maxPages);
    }

    /**
     * @param array<string, string> $query
     * @param callable(list<array<string, mixed>>): void $onItems
     * @return Fetch
     */
    private function fetch(string $list, array $query, int $pageSize, callable $onItems, int $maxPages): array
    {
        $count = 0;
        $pages = 0;
        $offset = 0;
        while (true) {
            if ($pages >= $maxPages) {
                return ['items' => $count, 'pages' => $pages, 'complete' => false, 'error' => '', 'retry_after' => 0];
            }
            $page = $this->ids($list, $query + ['limit' => (string) $pageSize, 'offset' => (string) $offset]);
            if ($page['error'] !== '') {
                return [
                    'items' => $count, 'pages' => $pages, 'complete' => false,
                    'error' => $page['error'], 'retry_after' => $page['retry_after'],
                ];
            }
            $pages++;
            foreach (array_chunk($page['ids'], self::DETAILS_BATCH) as $batch) {
                $details = $this->details($list, $batch);
                if ($details['error'] !== '') {
                    return [
                        'items' => $count, 'pages' => $pages, 'complete' => false,
                        'error' => $details['error'], 'retry_after' => $details['retry_after'],
                    ];
                }
                $count += count($details['items']);
                if ($details['items'] !== []) {
                    $onItems($details['items']);
                }
            }
            $offset += count($page['ids']);
            if ($page['ids'] === [] || $page['total'] === null || $offset >= $page['total']) {
                break;
            }
        }

        return ['items' => $count, 'pages' => $pages, 'complete' => true, 'error' => '', 'retry_after' => 0];
    }

    /**
     * Une page d'identifiants (postes ou alertes).
     *
     * @param array<string, string> $query
     * @return array{ids: list<string>, total: int|null, error: string, retry_after: int}
     */
    public function ids(string $list, array $query): array
    {
        $empty = ['ids' => [], 'total' => null, 'error' => '', 'retry_after' => 0];
        if (!in_array($list, ['devices', 'alerts'], true)) {
            return ['error' => self::ERROR_NOT_FOUND] + $empty;
        }
        $result = $this->request($list, http_build_query($query, '', '&', PHP_QUERY_RFC3986), null);
        if ($result['error'] !== '') {
            return ['error' => $result['error'], 'retry_after' => $result['retry_after']] + $empty;
        }
        $page = CrowdStrikeFalconParser::ids($result['body']);
        if ($page === null) {
            return ['error' => self::ERROR_INVALID] + $empty;
        }

        return $page + ['error' => '', 'retry_after' => 0];
    }

    /**
     * Détail d'un lot d'identifiants : postes (GET, ids répété) ou alertes (POST, composite_ids).
     *
     * @param list<string> $ids
     * @return array{items: list<array<string, mixed>>, error: string, retry_after: int}
     */
    private function details(string $list, array $ids): array
    {
        $empty = ['items' => [], 'error' => '', 'retry_after' => 0];
        if ($list === 'devices') {
            $query = implode('&', array_map(static fn (string $id): string => 'ids=' . rawurlencode($id), $ids));
            $result = $this->request('device_details', $query, null);
        } else {
            $result = $this->request(
                'alert_details',
                '',
                (string) json_encode(['composite_ids' => $ids], JSON_UNESCAPED_SLASHES)
            );
        }
        if ($result['error'] !== '') {
            return ['error' => $result['error'], 'retry_after' => $result['retry_after']] + $empty;
        }
        $items = CrowdStrikeFalconParser::resources($result['body']);
        if ($items === null) {
            return ['error' => self::ERROR_INVALID] + $empty;
        }

        return ['items' => $items] + $empty;
    }

    /**
     * Appel d'une opération de la liste fermée (authentification faite au besoin).
     *
     * @return array{body: string, error: string, retry_after: int}
     */
    private function request(string $endpoint, string $query, ?string $body): array
    {
        $auth = $this->authenticate();
        if ($auth !== '') {
            return ['body' => '', 'error' => $auth, 'retry_after' => 0];
        }
        [$method, $path] = self::ENDPOINTS[$endpoint];
        $headers = [
            'Authorization' => 'Bearer ' . (string) $this->accessToken,
            'Accept'        => 'application/json',
        ];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        $result = $this->call(
            $method,
            self::baseUrl($this->cloud) . $path . ($query === '' ? '' : '?' . $query),
            $headers,
            $body
        );

        return [
            'body'        => $result['body'],
            'error'       => $this->errorOfResult($result),
            'retry_after' => max(0, $result['retry_after']),
        ];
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
     * Un appel, espacé d'au moins MIN_INTERVAL_US du précédent.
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
