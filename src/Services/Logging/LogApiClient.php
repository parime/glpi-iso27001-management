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

namespace GlpiPlugin\Grcmanager\Services\Logging;

use Closure;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiRules as Rules;

/**
 * Issue #924 : client en LECTURE SEULE des plateformes de journaux (sources : voir LogApiRules).
 *
 * - Graylog : POST /api/search/aggregate (recherche, rien n'est créé ni modifié).
 * - Elastic ou OpenSearch : POST /<index>/_search (recherche sans document, agrégation paginée).
 * - Splunk : POST /services/search/jobs (travail de recherche « metadata », gardé 5 minutes par
 *   Splunk), puis GET /services/search/v2/jobs/<sid>/results.
 *
 * Tout autre chemin est refusé avant l'envoi. Secret seulement dans l'en-tête Authorization, jamais
 * dans l'adresse, un message d'erreur ni un journal. Appels par Http::send() (#658 : proxy de GLPI,
 * délai, redirections refusées, adresses internes seulement si l'administrateur les a autorisées,
 * User-Agent générique du plugin). Transport injectable pour les tests.
 *
 * @phpstan-type HttpResult array{status: int, body: string, retry_after: int, error?: string}
 * @phpstan-type Transport Closure(string, string, array<string, string>, ?string): HttpResult
 */
final class LogApiClient
{
    public const ERROR_CONFIG = 'not_configured';
    public const ERROR_REFUSED = 'request_refused';
    public const ERROR_UNAUTHORIZED = 'unauthorized';
    public const ERROR_FORBIDDEN = 'forbidden';
    public const ERROR_NOT_FOUND = 'not_found';
    public const ERROR_INTERNAL = 'internal_address';
    public const ERROR_UNREACHABLE = 'unreachable';
    public const ERROR_STATUS = 'http_error';
    public const ERROR_INVALID = 'invalid_response';
    public const ERROR_INCOMPLETE = 'incomplete';
    public const ERROR_TOO_MANY = 'too_many_hosts';

    /** Hôtes par page de l'agrégation composite d'Elastic ou d'OpenSearch. */
    public const PAGE_SIZE = 1000;

    public const TIMEOUT = 60;

    /** Chemins appelés, tous de lecture (après l'adresse du serveur). */
    private const READ_PATHS = [
        Rules::GRAYLOG => ['#^/api/search/aggregate$#'],
        Rules::ELASTIC => ['#^/[a-z0-9*][a-z0-9*_.,\-]*/_search$#'],
        Rules::SPLUNK  => [
            '#^/services/search/jobs$#',
            '#^/services/search/v2/jobs/[A-Za-z0-9_][A-Za-z0-9_.\-]*/results$#',
        ],
    ];

    /** @var Transport */
    private Closure $transport;

    /**
     * @param string $baseUrl adresse normalisée (LogApiRules::normalizeBaseUrl())
     * @param array{auth?: string, username?: string, index?: string, host_field?: string,
     *     time_field?: string, field?: string} $options
     * @param Transport|null $transport transport HTTP (Http::send() par défaut)
     */
    public function __construct(
        private readonly string $platform,
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $secret,
        private readonly array $options = [],
        ?Closure $transport = null
    ) {
        $this->transport = $transport ?? static function (
            string $method,
            string $url,
            array $headers,
            ?string $body
        ): array {
            $error = null;
            $response = Http::send($method, $url, $headers, $error, self::TIMEOUT, $body);

            return $response + ['error' => (string) $error];
        };
    }

    public function platform(): string
    {
        return $this->platform;
    }

    public static function isReadPath(string $platform, string $path): bool
    {
        foreach (self::READ_PATHS[$platform] ?? [] as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lecture des hôtes émetteurs des $lookbackDays derniers jours. complete = false en cas
     * d'erreur ou de réponse partielle : l'appelant ne remplace alors rien.
     *
     * @return array{hosts: list<array{host: string, ip: string, last_event: ?string}>, complete: bool,
     *     error: string}
     */
    public function fetch(int $lookbackDays, ?string $timezone = null): array
    {
        $failed = static fn (string $error): array => ['hosts' => [], 'complete' => false, 'error' => $error];
        if (!in_array($this->platform, Rules::PLATFORMS, true) || $this->baseUrl === '' || $this->secret === '') {
            return $failed(self::ERROR_CONFIG);
        }
        $lookbackDays = Rules::normalizeLookback($lookbackDays);
        $result = match ($this->platform) {
            Rules::GRAYLOG => $this->fetchGraylog($lookbackDays, $timezone),
            Rules::ELASTIC => $this->fetchElastic($lookbackDays, $timezone),
            default        => $this->fetchSplunk($lookbackDays, $timezone),
        };
        if ($result['error'] !== '') {
            return $failed($result['error']);
        }
        if (count($result['hosts']) > Rules::MAX_HOSTS) {
            return $failed(self::ERROR_TOO_MANY);
        }

        return ['hosts' => $result['hosts'], 'complete' => true, 'error' => ''];
    }

    /**
     * @return array{hosts: list<array{host: string, ip: string, last_event: ?string}>, error: string}
     */
    private function fetchGraylog(int $days, ?string $timezone): array
    {
        $field = Rules::normalizeField((string) ($this->options['field'] ?? '')) ?? Rules::DEFAULT_GRAYLOG_FIELD;
        $response = $this->call('POST', '/api/search/aggregate', [
            // Jeton d'accès de Graylog : nom d'utilisateur = jeton, mot de passe = « token ».
            'Authorization'  => 'Basic ' . base64_encode($this->secret . ':token'),
            'Accept'         => 'application/json',
            'Content-Type'   => 'application/json',
            // Exigé par Graylog pour une requête POST (exemples de la documentation).
            'X-Requested-By' => 'GLPI',
        ], (string) json_encode(Rules::graylogBody($field, $days)));
        if ($response['error'] !== '') {
            return ['hosts' => [], 'error' => $response['error']];
        }
        $hosts = Rules::parseGraylog($response['body'], $timezone);

        return $hosts === null ? ['hosts' => [], 'error' => self::ERROR_INVALID] : ['hosts' => $hosts, 'error' => ''];
    }

    /**
     * @return array{hosts: list<array{host: string, ip: string, last_event: ?string}>, error: string}
     */
    private function fetchElastic(int $days, ?string $timezone): array
    {
        $index = Rules::normalizeIndex((string) ($this->options['index'] ?? '')) ?? Rules::DEFAULT_INDEX;
        $hostField = Rules::normalizeField((string) ($this->options['host_field'] ?? ''))
            ?? Rules::DEFAULT_HOST_FIELD;
        $timeField = Rules::normalizeField((string) ($this->options['time_field'] ?? ''))
            ?? Rules::DEFAULT_TIME_FIELD;
        $auth = ($this->options['auth'] ?? Rules::AUTH_APIKEY) === Rules::AUTH_BASIC
            ? 'Basic ' . base64_encode((string) ($this->options['username'] ?? '') . ':' . $this->secret)
            // Clé d'API d'Elastic : valeur « encoded » donnée à sa création.
            : 'ApiKey ' . $this->secret;
        $headers = ['Authorization' => $auth, 'Accept' => 'application/json', 'Content-Type' => 'application/json'];
        $hosts = [];
        $after = null;
        $maxPages = intdiv(Rules::MAX_HOSTS, self::PAGE_SIZE) + 1;
        for ($page = 0; $page < $maxPages; $page++) {
            $body = Rules::elasticBody($hostField, $timeField, $days, self::PAGE_SIZE, $after);
            $response = $this->call('POST', '/' . $index . '/_search', $headers, (string) json_encode($body));
            if ($response['error'] !== '') {
                return ['hosts' => [], 'error' => $response['error']];
            }
            $parsed = Rules::parseElastic($response['body'], $timezone);
            if ($parsed === null) {
                return ['hosts' => [], 'error' => self::ERROR_INVALID];
            }
            if (!$parsed['complete']) {
                return ['hosts' => [], 'error' => self::ERROR_INCOMPLETE];
            }
            array_push($hosts, ...$parsed['hosts']);
            if ($parsed['after'] === null || count($parsed['hosts']) < self::PAGE_SIZE) {
                return ['hosts' => Rules::merge($hosts), 'error' => ''];
            }
            $after = $parsed['after'];
        }

        return ['hosts' => [], 'error' => self::ERROR_TOO_MANY];
    }

    /**
     * @return array{hosts: list<array{host: string, ip: string, last_event: ?string}>, error: string}
     */
    private function fetchSplunk(int $days, ?string $timezone): array
    {
        $indexes = Rules::normalizeSplunkIndex((string) ($this->options['index'] ?? '')) ?? Rules::DEFAULT_SPLUNK_INDEX;
        $auth = ['Authorization' => 'Bearer ' . $this->secret];
        $job = $this->call(
            'POST',
            '/services/search/jobs',
            $auth + ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query(Rules::splunkJobParams($indexes, $days), '', '&', PHP_QUERY_RFC3986)
        );
        if ($job['error'] !== '') {
            return ['hosts' => [], 'error' => $job['error']];
        }
        $sid = Rules::parseSplunkSid($job['body']);
        if ($sid === null) {
            return ['hosts' => [], 'error' => self::ERROR_INVALID];
        }
        $results = $this->call(
            'GET',
            '/services/search/v2/jobs/' . $sid . '/results',
            $auth + ['Accept' => 'application/json'],
            null,
            ['output_mode' => 'json', 'count' => '0']
        );
        if ($results['error'] !== '') {
            return ['hosts' => [], 'error' => $results['error']];
        }
        $hosts = Rules::parseSplunkResults($results['body'], $timezone);

        return $hosts === null ? ['hosts' => [], 'error' => self::ERROR_INVALID] : ['hosts' => $hosts, 'error' => ''];
    }

    /**
     * Un appel vers un chemin de lecture autorisé ; le corps est renvoyé tel quel.
     *
     * @param array<string, string> $headers
     * @param array<string, string> $query
     * @return array{body: string, error: string}
     */
    private function call(string $method, string $path, array $headers, ?string $body, array $query = []): array
    {
        if (!self::isReadPath($this->platform, $path)) {
            return ['body' => '', 'error' => self::ERROR_REFUSED];
        }
        $url = $this->baseUrl . $path . ($query !== [] ? '?' . http_build_query($query) : '');
        $result = ($this->transport)($method, $url, $headers, $body);
        $status = (int) $result['status'];
        if ($status === 0) {
            $transportError = (string) ($result['error'] ?? '');

            return ['body' => '', 'error' => str_starts_with($transportError, Http::ERROR_INTERNAL)
                || str_starts_with($transportError, Http::ERROR_GLPI_CONTEXT)
                ? self::ERROR_INTERNAL : self::ERROR_UNREACHABLE];
        }

        return ['body' => $status >= 200 && $status < 300 ? (string) $result['body'] : '', 'error' => match (true) {
            $status === 401                 => self::ERROR_UNAUTHORIZED,
            $status === 403                 => self::ERROR_FORBIDDEN,
            $status === 404                 => self::ERROR_NOT_FOUND,
            $status < 200 || $status >= 300 => self::ERROR_STATUS,
            default                         => '',
        }];
    }
}
