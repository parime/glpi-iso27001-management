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
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrHttpCaller;

/**
 * Issue #1918 : client en LECTURE SEULE de l'API publique de Trend Vision One (v3.0). Deux GET
 * seulement (ENDPOINTS) : alertes Workbench et inventaire des postes. Aucune action (isolement,
 * script, changement d'état d'une alerte) ne peut partir.
 *
 * Documentation officielle suivie. La référence interactive de l'API (automation.trendmicro.com/xdr/
 * api-v3) demande un compte ; sont publics, et cités ici, les guides et le code publié par Trend :
 * - authentification « Authorization: Bearer <jeton> », exemple GET /v3.0/workbench/alerts, droits
 *   par rôle : https://automation.trendmicro.com/xdr/Guides/Authentication/
 * - création de la clé (Administration > API Keys, rôle, expiration d'un an par défaut) :
 *   https://automation.trendmicro.com/xdr/Guides/First-steps-toward-using-the-APIs/
 * - hôte par région : https://automation.trendmicro.com/xdr/Guides/Regional-Domains/ ; Canada, Afrique
 *   du Sud et Indonésie, absents de cette page, viennent des dépôts officiels :
 *   https://github.com/trendmicro/trendai-sentinel-ccf-data-connector (Supported Regions) et
 *   https://github.com/trendmicro/vision-one-mcp-server (option -region)
 * - limites (429 à reprendre plus tard, délai de 60 secondes puis 504) :
 *   https://automation.trendmicro.com/xdr/Guides/API-Request-Limits/
 * - alertes : startDateTime (24 heures en arrière par défaut), dateTimeTarget, orderBy, réponse
 *   totalCount, count, items, nextLink :
 *   https://github.com/trendmicro/tm-v1-pytv1/blob/main/src/pytmv1/api/alert.py
 *   https://github.com/trendmicro/tm-v1-api-mockup (mappings/xdr/v3/workbench/alert)
 *   page de 200 (top) et un appel par seconde : réglages du connecteur officiel pour Sentinel,
 *   https://github.com/trendmicro/trendai-sentinel-ccf-data-connector
 * - postes : GET /v3.0/endpointSecurity/endpoints (top 100 par défaut, orderBy agentGuid) :
 *   https://github.com/trendmicro/tm-v1-pytv1/blob/main/src/pytmv1/api/endpoint.py
 *
 * La clé d'API n'est envoyée que dans l'en-tête Authorization, à l'hôte de la région choisie ; elle
 * n'apparaît dans aucune adresse ni aucun message d'erreur. De nextLink, seuls le chemin attendu et
 * les paramètres sont repris, et seulement s'il désigne ce même hôte. Les appels passent par
 * EdrHttpCaller, donc par Http::send() (#658 : proxy de GLPI, délai, adresses internes et
 * redirections refusées). Le transport est injectable pour les tests.
 *
 * Erreurs non bloquantes : la lecture en cours s'arrête et reprend au passage suivant ; rien n'est
 * levé.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-type Fetch array{items: int, pages: int, complete: bool, error: string, retry_after: int}
 */
final class TrendVisionOneClient
{
    /** Régions publiées et hôte de l'API de chacune (liste fermée). */
    public const REGIONS = [
        'eu'    => 'api.eu.xdr.trendmicro.com',
        'uk'    => 'api.uk.xdr.trendmicro.com',
        'us'    => 'api.xdr.trendmicro.com',
        'ca'    => 'api.ca.xdr.trendmicro.com',
        'au'    => 'api.au.xdr.trendmicro.com',
        'in'    => 'api.in.xdr.trendmicro.com',
        'id'    => 'api.id.xdr.trendmicro.com',
        'jp'    => 'api.xdr.trendmicro.co.jp',
        'sg'    => 'api.sg.xdr.trendmicro.com',
        'mea'   => 'api.mea.xdr.trendmicro.com',
        'za'    => 'api.za.xdr.trendmicro.com',
        'usgov' => 'api.usgov.xdr.trendmicro.com',
    ];

    public const DEFAULT_REGION = 'eu';

    /** Seuls chemins lus, en GET. */
    public const ENDPOINTS = [
        'endpoints' => '/v3.0/endpointSecurity/endpoints',
        'alerts'    => '/v3.0/workbench/alerts',
    ];

    /** Droit du rôle de la clé pour chaque lecture (guide « Authentication »), affiché aux réglages. */
    public const PERMISSIONS = [
        'endpoints' => 'Endpoint Inventory: View',
        'alerts'    => 'Workbench: View, filter, and search',
    ];

    /** Paramètres de chaque liste : taille de page et tri de la documentation citée. */
    private const QUERIES = [
        'endpoints' => ['top' => '100', 'orderBy' => 'agentGuid asc'],
        'alerts'    => ['top' => '200', 'dateTimeTarget' => 'createdDateTime', 'orderBy' => 'createdDateTime asc'],
    ];

    /** Pages lues au plus par passage : 20 000 postes, 8 000 alertes (la suite au passage suivant). */
    public const MAX_PAGES = ['endpoints' => 200, 'alerts' => 40];

    /** Réponse la plus longue décodée, en octets (une page d'alertes détaillées reste bien en dessous). */
    public const MAX_BODY = 33554432;

    public const ERROR_UNAUTHORIZED = EdrHttpCaller::ERROR_UNAUTHORIZED;
    public const ERROR_FORBIDDEN = EdrHttpCaller::ERROR_FORBIDDEN;
    public const ERROR_NOT_FOUND = EdrHttpCaller::ERROR_NOT_FOUND;
    public const ERROR_RATE_LIMITED = EdrHttpCaller::ERROR_RATE_LIMITED;
    public const ERROR_UNREACHABLE = EdrHttpCaller::ERROR_UNREACHABLE;
    public const ERROR_INTERNAL = EdrHttpCaller::ERROR_INTERNAL;
    public const ERROR_STATUS = EdrHttpCaller::ERROR_STATUS;
    public const ERROR_UNAVAILABLE = EdrHttpCaller::ERROR_UNAVAILABLE;
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_TOO_LARGE = 'too_large';
    /** Région absente de la liste publiée. */
    public const ERROR_REGION = 'bad_region';
    /** Page suivante vers un autre hôte ou un autre chemin : jamais suivie. */
    public const ERROR_NEXT_LINK = 'bad_next_link';

    /** Erreurs après lesquelles l'autre liste ne répondrait pas mieux. */
    public const BLOCKING_ERRORS = [
        self::ERROR_REGION, self::ERROR_UNAUTHORIZED, self::ERROR_RATE_LIMITED,
        self::ERROR_UNREACHABLE, self::ERROR_INTERNAL, self::ERROR_UNAVAILABLE,
    ];

    /** Écart minimal entre deux appels, en microsecondes (un appel par seconde, voir l'en-tête). */
    public const MIN_INTERVAL_US = 1000000;

    /** Trend coupe lui-même au bout de 60 secondes. */
    public const TIMEOUT = 60;
    public const MIN_TIMEOUT = 5;
    public const MAX_TIMEOUT = 300;

    private readonly EdrHttpCaller $http;

    private readonly string $region;

    /**
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     * @param (Closure(int): void)|null $sleeper attente en microsecondes (usleep par défaut)
     */
    public function __construct(
        string $region,
        #[\SensitiveParameter] private readonly string $apiKey,
        ?Closure $transport = null,
        int $timeout = self::TIMEOUT,
        ?Closure $sleeper = null
    ) {
        $this->region = self::normalizeRegion($region) ?? '';
        $this->http = new EdrHttpCaller(
            self::normalizeTimeout($timeout),
            $transport,
            $sleeper,
            self::MIN_INTERVAL_US
        );
    }

    /** Région publiée (en minuscules), ou null. */
    public static function normalizeRegion(mixed $value): ?string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return isset(self::REGIONS[$value]) ? $value : null;
    }

    /** Délai saisi ramené entre MIN_TIMEOUT et MAX_TIMEOUT ; vide ou non numérique : défaut. */
    public static function normalizeTimeout(mixed $value): int
    {
        return EdrHttpCaller::boundedTimeout($value, self::TIMEOUT, self::MIN_TIMEOUT, self::MAX_TIMEOUT);
    }

    /**
     * Test de connexion : première page de chaque liste, avec le nombre total (totalCount).
     * « checks » donne le code d'erreur de chaque lecture ('' : lue). Réussi si les alertes se
     * lisent : l'inventaire des postes peut être refusé par le rôle de la clé.
     *
     * @return array{ok: bool, error: string, endpoints: int|null, alerts: int|null, checks: array<string, string>}
     */
    public function testConnection(string $alertsSince): array
    {
        $alerts = $this->page('alerts', $this->firstUrl('alerts', $alertsSince));
        $endpoints = in_array($alerts['error'], self::BLOCKING_ERRORS, true)
            ? $alerts
            : $this->page('endpoints', $this->firstUrl('endpoints', ''));

        return [
            'ok'        => $alerts['error'] === '',
            'error'     => $alerts['error'] !== '' ? $alerts['error'] : $endpoints['error'],
            'endpoints' => $endpoints['error'] === '' ? ($endpoints['total'] ?? count($endpoints['items'])) : null,
            'alerts'    => $alerts['error'] === '' ? ($alerts['total'] ?? count($alerts['items'])) : null,
            'checks'    => ['endpoints' => $endpoints['error'], 'alerts' => $alerts['error']],
        ];
    }

    /**
     * Inventaire des postes, page par page.
     *
     * @param callable(list<array<string, mixed>>): void $onItems
     * @return Fetch
     */
    public function fetchEndpoints(callable $onItems, int $maxPages = self::MAX_PAGES['endpoints']): array
    {
        return $this->fetch('endpoints', '', $onItems, $maxPages);
    }

    /**
     * Alertes Workbench créées depuis $since (UTC), de la plus ancienne à la plus récente.
     *
     * @param callable(list<array<string, mixed>>): void $onItems
     * @return Fetch
     */
    public function fetchAlerts(string $since, callable $onItems, int $maxPages = self::MAX_PAGES['alerts']): array
    {
        return $this->fetch('alerts', $since, $onItems, $maxPages);
    }

    /**
     * Suit nextLink jusqu'à la dernière page, la première erreur ou $maxPages pages
     * (complete = false dans ces deux derniers cas).
     *
     * @param callable(list<array<string, mixed>>): void $onItems
     * @return Fetch
     */
    private function fetch(string $list, string $since, callable $onItems, int $maxPages): array
    {
        $fetch = ['items' => 0, 'pages' => 0, 'complete' => false, 'error' => '', 'retry_after' => 0];
        $url = $this->firstUrl($list, $since);
        $seen = [];
        while ($url !== '' && $fetch['pages'] < $maxPages) {
            $seen[$url] = true;
            $page = $this->page($list, $url);
            $fetch['error'] = $page['error'];
            $fetch['retry_after'] = $page['retry_after'];
            if ($page['error'] !== '') {
                return $fetch;
            }
            $fetch['pages']++;
            $fetch['items'] += count($page['items']);
            if ($page['items'] !== []) {
                $onItems($page['items']);
            }
            $url = '';
            if ($page['next_link'] !== '') {
                $url = $this->nextUrl($list, $page['next_link']) ?? '';
                // Autre hôte, autre chemin ou page déjà lue : on ne suit pas.
                if ($url === '' || isset($seen[$url])) {
                    $fetch['error'] = self::ERROR_NEXT_LINK;

                    return $fetch;
                }
            }
        }
        $fetch['complete'] = $url === '';

        return $fetch;
    }

    /** Adresse de la première page d'une liste. */
    private function firstUrl(string $list, string $since): string
    {
        $query = self::QUERIES[$list];
        if ($since !== '') {
            $query = ['startDateTime' => TrendVisionOneParser::apiDate($since)] + $query;
        }

        return 'https://' . (self::REGIONS[$this->region] ?? '') . self::ENDPOINTS[$list] . '?'
            . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Adresse de la page suivante, reconstruite sur l'hôte de la région et le chemin de la liste ;
     * null si nextLink désigne autre chose.
     */
    private function nextUrl(string $list, string $nextLink): ?string
    {
        $parts = parse_url($nextLink);
        $host = self::REGIONS[$this->region] ?? '';
        if (
            !is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || strtolower($parts['host'] ?? '') !== $host
            || isset($parts['user'])
            || isset($parts['pass'])
            || ($parts['port'] ?? 443) !== 443
            || ($parts['path'] ?? '') !== self::ENDPOINTS[$list]
            || preg_match('/^[\x21-\x7E]+$/', $parts['query'] ?? '') !== 1
        ) {
            return null;
        }

        return 'https://' . $host . self::ENDPOINTS[$list] . '?' . $parts['query'];
    }

    /**
     * Une page d'une liste.
     *
     * @return array{items: list<array<string, mixed>>, next_link: string, total: int|null,
     *     error: string, retry_after: int}
     */
    private function page(string $list, string $url): array
    {
        $failed = ['items' => [], 'next_link' => '', 'total' => null, 'retry_after' => 0];
        if ($this->region === '') {
            return ['error' => self::ERROR_REGION] + $failed;
        }
        // Clé vide ou avec un caractère interdit dans un en-tête : rien ne part.
        if (preg_match('/^[\x21-\x7E]+$/', $this->apiKey) !== 1) {
            return ['error' => self::ERROR_UNAUTHORIZED] + $failed;
        }
        $result = $this->http->call('GET', $url, [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept'        => 'application/json',
        ], null);
        $error = EdrHttpCaller::resultError($result);
        if ($error !== '') {
            return ['error' => $error, 'retry_after' => max(0, $result['retry_after'])] + $failed;
        }
        if (strlen($result['body']) > self::MAX_BODY) {
            return ['error' => self::ERROR_TOO_LARGE] + $failed;
        }
        $page = TrendVisionOneParser::page($result['body']);

        return $page === null
            ? ['error' => self::ERROR_INVALID] + $failed
            : $page + ['error' => '', 'retry_after' => 0];
    }
}
