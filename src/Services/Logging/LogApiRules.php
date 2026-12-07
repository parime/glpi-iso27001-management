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

/**
 * Issue #924 : logique pure de la lecture par API des plateformes de journaux (Graylog, Elastic ou
 * OpenSearch, Splunk), sans base ni réseau : contrôle des réglages saisis, corps des requêtes et
 * lecture des réponses en hôtes émetteurs (nom, adresse, dernier événement).
 *
 * Chaque appel et chaque champ lu suit la documentation officielle citée ci-dessous ; ce qu'elle ne
 * précise pas est signalé ici et traité de façon tolérante, jamais deviné.
 *
 * Graylog, API de recherche par script (« Search Scripting API ») :
 *   https://go2docs.graylog.org/current/making_sense_of_your_log_data/simple_search_scripting_api.htm
 *   POST /api/search/aggregate, corps { query, timerange: { type: relative, range }, group_by:
 *   [{ field, limit }], metrics: [{ function: max, field }] } ; réponse JSON { schema: [{ column_type,
 *   field, function }], datarows: [[...]] }. Le type de la valeur « max » d'un champ date n'est pas
 *   documenté : un nombre (époque en millisecondes ou en secondes) et une date ISO 8601 sont acceptés.
 *   Jeton d'accès : https://go2docs.graylog.org/current/setting_up_graylog/rest_api_access_tokens.htm
 *   (authentification Basic « <jeton>:token »).
 *
 * Elasticsearch et OpenSearch, recherche avec agrégation composite paginée et maximum de la date :
 *   https://www.elastic.co/docs/api/doc/elasticsearch/operation/operation-search
 *   https://www.elastic.co/docs/reference/aggregations/search-aggregations-bucket-composite-aggregation
 *   https://www.elastic.co/docs/reference/aggregations/search-aggregations-metrics-max-aggregation
 *   https://docs.opensearch.org/latest/api-reference/search-apis/search/
 *   https://docs.opensearch.org/latest/aggregations/bucket/composite/
 *   https://docs.opensearch.org/latest/aggregations/metric/maximum/
 *   Réponse : aggregations.hosts.buckets[].key.host, buckets[].last.value (époque en ms) et
 *   value_as_string, aggregations.hosts.after_key pour la page suivante.
 *
 * Splunk, API REST (search/jobs en mode « blocking », puis résultats en JSON) :
 *   https://help.splunk.com/en/splunk-enterprise/leverage-rest-apis/rest-api-reference/10.0/search-endpoints/search-endpoint-descriptions
 *   (POST search/jobs : search, exec_mode=blocking, earliest_time, latest_time, max_count, timeout ;
 *   réponse <response><sid>…</sid></response> ; GET search/v2/jobs/{search_id}/results :
 *   output_mode=json, count=0 = tous les résultats ; réponse { results: [...] }).
 *   Commande metadata :
 *   https://help.splunk.com/en/splunk-enterprise/search/spl-search-reference/10.0/search-commands/metadata
 *   (« | metadata type=hosts index=* » : host, lastTime = dernier événement, recentTime = dernière
 *   indexation). Le format JSON de lastTime n'est pas documenté (« timestamp ») : époque en secondes
 *   (nombre ou texte) et date ISO 8601 sont acceptées.
 *   Jetons : https://help.splunk.com/en/splunk-enterprise/administer/manage-users-and-security/10.0/authenticate-into-the-splunk-platform-with-tokens/use-authentication-tokens
 *   (en-tête « Authorization: Bearer <jeton> »).
 */
final class LogApiRules
{
    public const GRAYLOG = 'graylog';
    public const ELASTIC = 'elastic';
    public const SPLUNK = 'splunk';

    /** Plateformes lisibles par API (clés de LogCoverageRules::PLATFORMS). */
    public const PLATFORMS = [self::GRAYLOG, self::ELASTIC, self::SPLUNK];

    /** Authentification d'Elastic ou d'OpenSearch : clé d'API d'Elastic, ou compte et mot de passe. */
    public const AUTH_APIKEY = 'apikey';
    public const AUTH_BASIC = 'basic';

    /** Hôtes lus au plus : au-delà, la lecture est refusée (rien n'est remplacé). */
    public const MAX_HOSTS = 20000;

    /** Période lue (jours), réglable. */
    public const DEFAULT_LOOKBACK_DAYS = 30;
    public const MAX_LOOKBACK_DAYS = 365;

    /** Valeurs par défaut d'Elastic ou d'OpenSearch (schéma ECS) et de Splunk. */
    public const DEFAULT_INDEX = 'logs-*';
    public const DEFAULT_HOST_FIELD = 'host.name';
    public const DEFAULT_TIME_FIELD = '@timestamp';
    public const DEFAULT_SPLUNK_INDEX = '*';
    public const DEFAULT_GRAYLOG_FIELD = 'source';

    /**
     * Adresse du serveur, normalisée (sans « / » final), ou null si elle est refusée : https (http
     * seulement si les adresses internes sont autorisées), sans identifiant, paramètre ni ancre.
     */
    public static function normalizeBaseUrl(string $url, bool $allowHttp = false): ?string
    {
        $parts = parse_url(trim($url));
        if (
            !is_array($parts) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
        ) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || !($scheme === 'https' || ($scheme === 'http' && $allowHttp))) {
            return null;
        }
        if (preg_match('/^[a-z0-9.\-]+$|^\[[0-9a-f:.]+\]$/', $host) !== 1) {
            return null;
        }
        $path = (string) ($parts['path'] ?? '');
        if ($path !== '' && (preg_match('#^[A-Za-z0-9/_.\-~]*$#', $path) !== 1 || str_contains($path, '..'))) {
            return null;
        }
        // Chemins d'API recopiés par erreur : retirés, le client les ajoute lui-même.
        $path = preg_replace('#/(api|services)/?$#i', '', rtrim($path, '/')) ?? '';

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '') . $path;
    }

    /**
     * Index (ou motifs) d'Elastic ou d'OpenSearch séparés par des virgules : minuscules, chiffres,
     * « * », « - », « _ », « . » ; jamais « _all » ni un nom qui commence par « - » ou « _ ».
     */
    public static function normalizeIndex(string $value): ?string
    {
        $items = [];
        foreach (preg_split('/[\s,]+/', strtolower(trim($value))) ?: [] as $item) {
            if ($item === '') {
                continue;
            }
            if (preg_match('/^[a-z0-9*][a-z0-9*_.\-]{0,254}$/', $item) !== 1) {
                return null;
            }
            $items[$item] = true;
        }

        return $items === [] ? null : implode(',', array_keys($items));
    }

    /** Nom d'un champ (host.name, @timestamp, source, host.name.keyword). */
    public static function normalizeField(string $value): ?string
    {
        $value = trim($value);

        return preg_match('/^[A-Za-z0-9@_][A-Za-z0-9@_.\-]{0,127}$/', $value) === 1 ? $value : null;
    }

    /** Index de Splunk séparés par des espaces ou des virgules (« * », « main », « os_* »). */
    public static function normalizeSplunkIndex(string $value): ?string
    {
        $items = [];
        foreach (preg_split('/[\s,]+/', trim($value)) ?: [] as $item) {
            if ($item === '') {
                continue;
            }
            if (preg_match('/^[A-Za-z0-9_*][A-Za-z0-9_*\-]{0,79}$/', $item) !== 1) {
                return null;
            }
            $items[$item] = true;
        }

        return $items === [] ? null : implode(' ', array_keys($items));
    }

    public static function normalizeLookback(mixed $value): int
    {
        return is_numeric($value)
            ? max(1, min(self::MAX_LOOKBACK_DAYS, (int) $value))
            : self::DEFAULT_LOOKBACK_DAYS;
    }

    /**
     * Date d'un événement en « AAAA-MM-JJ HH:MM:SS » dans le fuseau du serveur GLPI : époque en
     * secondes ou en millisecondes (nombre ou texte), ou date ISO 8601. Null si illisible.
     */
    public static function toDateTime(mixed $value, ?string $timezone = null): ?string
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === null || $value === '' || is_bool($value) || is_array($value)) {
            return null;
        }
        $zone = new \DateTimeZone($timezone ?? date_default_timezone_get());
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            $number = (float) $value;
            if ($number <= 0) {
                return null;
            }
            // Au-delà de l'an 5138 en secondes : c'est une époque en millisecondes.
            $seconds = $number > 1.0e11 ? intdiv((int) $number, 1000) : (int) $number;

            return (new \DateTimeImmutable('@' . $seconds))->setTimezone($zone)->format('Y-m-d H:i:s');
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $value) !== 1) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone($zone)
                ->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Hôte émetteur relu : nom (255) ou adresse IP reconnue, dernier événement.
     *
     * @return array{host: string, ip: string, last_event: ?string}|null
     */
    public static function host(mixed $name, mixed $last, ?string $timezone = null): ?array
    {
        $name = is_scalar($name) ? trim((string) $name) : '';
        if ($name === '') {
            return null;
        }
        $isIp = filter_var($name, FILTER_VALIDATE_IP) !== false;

        return [
            'host'       => mb_substr($name, 0, 255),
            'ip'         => $isIp ? $name : '',
            'last_event' => self::toDateTime($last, $timezone),
        ];
    }

    /**
     * Fusion des hôtes lus (même nom) en gardant le dernier événement.
     *
     * @param list<array{host: string, ip: string, last_event: ?string}> $hosts
     * @return list<array{host: string, ip: string, last_event: ?string}>
     */
    public static function merge(array $hosts): array
    {
        $merged = [];
        foreach ($hosts as $host) {
            $key = mb_strtolower($host['host']);
            if (isset($merged[$key])) {
                $merged[$key]['last_event'] = LogCoverageRules::latest(
                    $merged[$key]['last_event'],
                    $host['last_event']
                );
                continue;
            }
            $merged[$key] = $host;
        }

        return array_values($merged);
    }

    // ------------------------------------------------------------------ Graylog.

    /**
     * Corps de POST /api/search/aggregate : sources groupées, date maximale, sur la période.
     *
     * @return array<string, mixed>
     */
    public static function graylogBody(string $field, int $lookbackDays): array
    {
        return [
            'query'     => '*',
            // « relative » : durée en secondes avant maintenant (exemples de la documentation).
            'timerange' => ['type' => 'relative', 'range' => $lookbackDays * 86400],
            'group_by'  => [['field' => $field, 'limit' => self::MAX_HOSTS + 1]],
            'metrics'   => [['function' => 'max', 'field' => 'timestamp']],
        ];
    }

    /**
     * Réponse JSON de l'agrégation de Graylog en hôtes, ou null si elle est illisible.
     *
     * @return list<array{host: string, ip: string, last_event: ?string}>|null
     */
    public static function parseGraylog(string $body, ?string $timezone = null): ?array
    {
        $data = json_decode($body, true);
        if (!is_array($data) || !is_array($data['schema'] ?? null) || !is_array($data['datarows'] ?? null)) {
            return null;
        }
        $group = null;
        $metric = null;
        foreach (array_values($data['schema']) as $index => $column) {
            if (!is_array($column)) {
                continue;
            }
            $type = (string) ($column['column_type'] ?? '');
            if ($type === 'grouping' && $group === null) {
                $group = $index;
            } elseif ($type === 'metric' && $metric === null) {
                $metric = $index;
            }
        }
        if ($group === null) {
            return null;
        }
        $hosts = [];
        foreach ($data['datarows'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $row = array_values($row);
            $host = self::host($row[$group] ?? null, $metric !== null ? ($row[$metric] ?? null) : null, $timezone);
            if ($host !== null) {
                $hosts[] = $host;
            }
        }

        return self::merge($hosts);
    }

    // ------------------------------------------------------------------ Elastic et OpenSearch.

    /**
     * Corps de POST /<index>/_search : aucun document, agrégation composite par hôte avec la date
     * maximale, sur la période ; $after reprend après la page précédente.
     *
     * @param array<string, mixed>|null $after
     * @return array<string, mixed>
     */
    public static function elasticBody(
        string $hostField,
        string $timeField,
        int $lookbackDays,
        int $pageSize,
        ?array $after = null
    ): array {
        $composite = [
            'size'    => $pageSize,
            'sources' => [['host' => ['terms' => ['field' => $hostField]]]],
        ];
        if ($after !== null) {
            $composite['after'] = $after;
        }

        return [
            'size'  => 0,
            'query' => ['range' => [$timeField => ['gte' => 'now-' . $lookbackDays . 'd']]],
            'aggs'  => [
                'hosts' => [
                    'composite' => $composite,
                    'aggs'      => ['last' => ['max' => ['field' => $timeField]]],
                ],
            ],
        ];
    }

    /**
     * Page de réponse d'Elastic ou d'OpenSearch : hôtes, clé de la page suivante, réponse complète
     * (aucun fragment en échec ni délai dépassé). Null si la réponse est illisible.
     *
     * @return array{hosts: list<array{host: string, ip: string, last_event: ?string}>,
     *     after: array<string, mixed>|null, complete: bool}|null
     */
    public static function parseElastic(string $body, ?string $timezone = null): ?array
    {
        $data = json_decode($body, true);
        $agg = is_array($data) ? ($data['aggregations']['hosts'] ?? null) : null;
        if (!is_array($agg) || !is_array($agg['buckets'] ?? null)) {
            return null;
        }
        $hosts = [];
        foreach ($agg['buckets'] as $bucket) {
            if (!is_array($bucket)) {
                continue;
            }
            // « value » : époque en millisecondes pour un champ date ; « value_as_string » à défaut.
            $last = $bucket['last']['value'] ?? ($bucket['last']['value_as_string'] ?? null);
            $host = self::host($bucket['key']['host'] ?? null, $last, $timezone);
            if ($host !== null) {
                $hosts[] = $host;
            }
        }
        $failed = (int) ($data['_shards']['failed'] ?? 0);

        return [
            'hosts'    => $hosts,
            'after'    => is_array($agg['after_key'] ?? null) && $agg['buckets'] !== [] ? $agg['after_key'] : null,
            'complete' => $failed === 0 && empty($data['timed_out']),
        ];
    }

    // ------------------------------------------------------------------ Splunk.

    /**
     * Recherche Splunk : commande « metadata » des hôtes sur les index choisis.
     */
    public static function splunkSearch(string $indexes): string
    {
        $parts = array_map(static fn (string $index): string => 'index=' . $index, explode(' ', $indexes));

        return '| metadata type=hosts ' . implode(' ', $parts);
    }

    /**
     * Paramètres de POST search/jobs : recherche bloquante, période, nombre de résultats gardés,
     * durée de conservation du travail de recherche (5 minutes).
     *
     * @return array<string, string>
     */
    public static function splunkJobParams(string $indexes, int $lookbackDays): array
    {
        return [
            'search'        => self::splunkSearch($indexes),
            'exec_mode'     => 'blocking',
            'earliest_time' => '-' . $lookbackDays . 'd',
            'latest_time'   => 'now',
            'max_count'     => (string) (self::MAX_HOSTS + 1),
            'timeout'       => '300',
        ];
    }

    /** Identifiant de la recherche dans la réponse XML de POST search/jobs, ou null. */
    public static function parseSplunkSid(string $body): ?string
    {
        if (preg_match('#<sid>\s*([^<\s]+)\s*</sid>#', $body, $m) !== 1) {
            // Réponse JSON (output_mode=json), tolérée.
            $data = json_decode($body, true);
            $sid = is_array($data) && is_scalar($data['sid'] ?? null) ? (string) $data['sid'] : '';
        } else {
            $sid = $m[1];
        }

        // Jamais « . » en tête : « .. » remonterait d'un niveau dans le chemin.
        return preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.\-]{0,199}$/', $sid) === 1 ? $sid : null;
    }

    /**
     * Résultats JSON de la recherche « metadata » en hôtes, ou null si illisibles.
     *
     * @return list<array{host: string, ip: string, last_event: ?string}>|null
     */
    public static function parseSplunkResults(string $body, ?string $timezone = null): ?array
    {
        $data = json_decode($body, true);
        if (!is_array($data) || !is_array($data['results'] ?? null)) {
            return null;
        }
        $hosts = [];
        foreach ($data['results'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $host = self::host($row['host'] ?? null, $row['lastTime'] ?? ($row['recentTime'] ?? null), $timezone);
            if ($host !== null) {
                $hosts[] = $host;
            }
        }

        return self::merge($hosts);
    }
}
