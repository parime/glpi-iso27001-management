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

namespace GlpiPlugin\Grcmanager\Services\Training;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #1225 : client en LECTURE SEULE de l'API publique de Mantra (LibraCyber).
 *
 * Documentation officielle suivie : https://api.mantra.ms/docs/ (Swagger UI), spécification
 * https://api.mantra.ms/docs/openapi2-production.yaml (« mantra-public-api » 1.0.0, Swagger 2.0,
 * basePath /v1, schéma https ; sans « host », l'API est donc servie par api.mantra.ms) :
 * - POST /token (corps JSON TokenRequestParams { client_id, client_secret }) : JWTTokenResponseDTO
 *   { access_token, token_type « Bearer », expires_in, companies_id[] } ; 400 paramètres, 401
 *   identifiants refusés ;
 * - en-tête « authorization: Bearer <access_token> » sur les autres routes ;
 * - GET /companies/{company_id}/awareness/lessons (AwarenessLessonsDTO), /awareness/users
 *   (AwarenessUsersDTO), /awareness/lesson-progress (AwarenessLessonProgressPageDTO) : items,
 *   pagination, meta { min_score_to_pass, generated_at } ; 400, 401, 403 (jeton ou société), 404
 *   (aucune donnée de sensibilisation pour la société), 502, 503, 504 ;
 * - GET /companies/{company_id}/simulations (SimulationsDTO) : items, pagination ;
 * - pagination commune (PaginationDTO) : page (1 par défaut), page_size (50 par défaut, ramené entre
 *   10 et 1000), total_items, total_pages, next, previous.
 *
 * Non utilisé : /awareness/users/{user_id}/certificate (attestation PDF à l'unité, jusqu'à 4 min de
 * rendu) ; aucune autre route n'existe dans la spécification. Seuls POST /token et des GET sur la liste
 * fermée ENDPOINTS partent vers Mantra : rien n'y est jamais modifié.
 *
 * Le secret ne figure ni dans l'adresse, ni dans un message d'erreur, ni dans un journal. Appels par
 * Http::send() (proxy de GLPI, délai, redirections refusées, adresses internes seulement si
 * l'administrateur les a autorisées). Transport injectable pour les tests (faux serveur
 * tests/Unit/Mock/MockMantra.php).
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 * @phpstan-type Fetch array{items: list<array<string, mixed>>, meta: array<string, mixed>, total: int,
 *     complete: bool, error: string}
 */
final class MantraClient
{
    /** Seuls chemins lus (GET), relatifs à /companies/{company_id}. */
    public const ENDPOINTS = [
        'lessons'     => '/awareness/lessons',
        'users'       => '/awareness/users',
        'progress'    => '/awareness/lesson-progress',
        'simulations' => '/simulations',
    ];

    public const ERROR_CONFIG = 'not_configured';
    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_NOT_FOUND = 'not_found';
    public const ERROR_COMPANY = 'company';
    public const ERROR_UNAVAILABLE = 'unavailable';
    public const ERROR_RATE_LIMITED = 'rate_limited';
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_STATUS = 'http_error';

    /** Taille des pages demandées (l'API accepte de 10 à 1000). */
    public const PAGE_SIZE = 500;

    /** Pages lues au plus par liste et par passage. */
    public const MAX_PAGES = 200;

    /** Délai d'attente d'une requête par défaut, en secondes, réglable entre MIN et MAX. */
    public const TIMEOUT = 30;
    public const MIN_TIMEOUT = 5;
    public const MAX_TIMEOUT = 300;

    /** @var Transport */
    private Closure $transport;

    private readonly int $timeout;

    private string $token = '';

    /** @var list<int> */
    private array $companies = [];

    /**
     * @param string $baseUrl adresse de l'API, déjà normalisée (MantraRules::normalizeBaseUrl())
     * @param int $companyId société réglée (0 : la seule du jeton)
     * @param Transport|null $transport Transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $clientSecret,
        private readonly int $companyId = 0,
        ?Closure $transport = null,
        int $timeout = self::TIMEOUT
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
    }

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

    public function timeout(): int
    {
        return $this->timeout;
    }

    private function isConfigured(): bool
    {
        return $this->baseUrl !== '' && trim($this->clientId) !== '' && $this->clientSecret !== '';
    }

    /**
     * Société lue (après authenticate()) : la réglée si le jeton y a accès, sinon la seule du jeton.
     */
    public function company(): int
    {
        return MantraRules::chooseCompany($this->companyId, $this->companies);
    }

    /** @return list<int> sociétés accessibles au jeton (après authenticate()) */
    public function companies(): array
    {
        return $this->companies;
    }

    /**
     * Demande du jeton (POST /token). Renvoie le code d'erreur, vide si le jeton est obtenu et
     * qu'une société est lisible.
     */
    public function authenticate(): string
    {
        if (!$this->isConfigured()) {
            return self::ERROR_CONFIG;
        }
        if ($this->token !== '') {
            return $this->company() > 0 ? '' : self::ERROR_COMPANY;
        }
        $result = ($this->transport)(
            'POST',
            $this->baseUrl . '/token',
            ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            (string) json_encode(['client_id' => trim($this->clientId), 'client_secret' => $this->clientSecret])
        );
        if (in_array((int) $result['status'], [400, 401], true)) {
            return self::ERROR_UNAUTHORIZED;
        }
        $error = self::errorOf($result);
        if ($error !== '') {
            return $error;
        }
        $data = json_decode((string) $result['body'], true);
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;
        if (!is_string($token) || $token === '') {
            return self::ERROR_INVALID;
        }
        $this->token = $token;
        $this->companies = [];
        foreach (is_array($data['companies_id'] ?? null) ? $data['companies_id'] : [] as $company) {
            if (is_int($company) && $company > 0) {
                $this->companies[] = $company;
            }
        }

        return $this->company() > 0 ? '' : self::ERROR_COMPANY;
    }

    /**
     * Test de connexion : le jeton, puis une page de dix personnes et de dix simulations (nombres
     * totaux seulement). Rien n'est enregistré.
     *
     * @return array{ok: bool, error: string, company: int, companies: list<int>, users: int|null,
     *     simulations: int|null, warning: string}
     */
    public function testConnection(): array
    {
        $error = $this->authenticate();
        $out = [
            'ok' => false, 'error' => $error, 'company' => $this->company(), 'companies' => $this->companies,
            'users' => null, 'simulations' => null, 'warning' => '',
        ];
        if ($error !== '') {
            return $out;
        }
        $users = $this->page('users', ['page' => '1', 'page_size' => '10']);
        $simulations = $this->page('simulations', ['page' => '1', 'page_size' => '10']);
        $out['ok'] = true;
        $out['users'] = $users['error'] === '' ? $users['total'] : null;
        $out['simulations'] = $simulations['error'] === '' ? $simulations['total'] : null;
        $out['warning'] = $users['error'] !== '' ? $users['error'] : $simulations['error'];

        return $out;
    }

    /**
     * Lit toute une liste, page par page. complete = false en cas d'erreur ou au-delà de MAX_PAGES :
     * l'appelant ne supprime alors rien.
     *
     * @param array<string, string> $query
     * @return Fetch
     */
    public function fetchAll(string $endpoint, array $query = [], int $maxPages = self::MAX_PAGES): array
    {
        $out = ['items' => [], 'meta' => [], 'total' => 0, 'complete' => false, 'error' => ''];
        $error = $this->authenticate();
        if ($error !== '') {
            return ['error' => $error] + $out;
        }
        $page = 1;
        do {
            if ($page > $maxPages) {
                return $out;
            }
            $result = $this->page(
                $endpoint,
                $query + ['page' => (string) $page, 'page_size' => (string) self::PAGE_SIZE]
            );
            if ($result['error'] !== '') {
                return ['error' => $result['error']] + $out;
            }
            array_push($out['items'], ...$result['items']);
            $out['meta'] = $result['meta'] !== [] ? $result['meta'] : $out['meta'];
            $out['total'] = $result['total'];
            $page++;
        } while ($page <= $result['pages'] && $result['items'] !== []);
        $out['complete'] = true;

        return $out;
    }

    /**
     * Une page d'une liste.
     *
     * @param array<string, string> $query
     * @return array{items: list<array<string, mixed>>, meta: array<string, mixed>, total: int, pages: int,
     *     error: string}
     */
    public function page(string $endpoint, array $query): array
    {
        $empty = ['items' => [], 'meta' => [], 'total' => 0, 'pages' => 0, 'error' => ''];
        if (!isset(self::ENDPOINTS[$endpoint])) {
            return ['error' => self::ERROR_NOT_FOUND] + $empty;
        }
        $error = $this->authenticate();
        if ($error !== '') {
            return ['error' => $error] + $empty;
        }
        $url = $this->baseUrl . '/companies/' . $this->company() . self::ENDPOINTS[$endpoint]
            . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        $result = ($this->transport)('GET', $url, [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept'        => 'application/json',
        ], null);
        $error = self::errorOf($result);
        if ($error !== '') {
            return ['error' => $error] + $empty;
        }
        $data = json_decode((string) $result['body'], true);
        if (!is_array($data) || !is_array($data['items'] ?? null)) {
            return ['error' => self::ERROR_INVALID] + $empty;
        }
        $items = [];
        foreach ($data['items'] as $item) {
            if (is_array($item)) {
                $items[] = $item;
            }
        }
        $pagination = is_array($data['pagination'] ?? null) ? $data['pagination'] : [];

        return [
            'items' => $items,
            'meta'  => is_array($data['meta'] ?? null) ? $data['meta'] : [],
            'total' => max(0, (int) ($pagination['total_items'] ?? count($items))),
            'pages' => max(1, (int) ($pagination['total_pages'] ?? 1)),
            'error' => '',
        ];
    }

    /**
     * @param array{status: int, body: string, retry_after: int, error?: string} $result
     */
    public static function errorOf(array $result): string
    {
        $status = (int) $result['status'];
        if ($status === 0) {
            $transportError = (string) ($result['error'] ?? '');

            return str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
                ? self::ERROR_INTERNAL : self::ERROR_UNREACHABLE;
        }

        return match (true) {
            $status >= 200 && $status < 300            => '',
            $status === 401                            => self::ERROR_UNAUTHORIZED,
            $status === 403                            => self::ERROR_FORBIDDEN,
            $status === 404                            => self::ERROR_NOT_FOUND,
            $status === 429                            => self::ERROR_RATE_LIMITED,
            in_array($status, [502, 503, 504], true)   => self::ERROR_UNAVAILABLE,
            default                                    => self::ERROR_STATUS,
        };
    }
}
