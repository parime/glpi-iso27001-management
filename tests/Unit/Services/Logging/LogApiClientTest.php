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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Logging;

use GlpiPlugin\Grcmanager\Services\Logging\LogApiClient;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #924 : lecture par API de Graylog, d'Elastic ou d'OpenSearch et de Splunk, sur de faux
 * serveurs (aucun appel réseau) qui renvoient les formats des documentations officielles citées dans
 * LogApiRules, avec des données fictives (example.test, 192.0.2.x).
 */
final class LogApiClientTest extends TestCase
{
    private const BASE = 'https://logs.example.test:9443';
    private const SECRET = 'secret-fictif-924';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /**
     * @param \Closure(string, string, ?string): array{0: int, 1: string} $server méthode, chemin, corps => réponse
     * @param array<string, string> $options
     */
    private function client(
        string $platform,
        \Closure $server,
        array $options = [],
        string $secret = self::SECRET
    ): LogApiClient {
        $this->calls = [];

        return new LogApiClient(
            $platform,
            self::BASE,
            $secret,
            $options,
            function (string $method, string $url, array $headers, ?string $body) use ($server): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
                [$status, $answer] = $server($method, substr($url, strlen(self::BASE)), $body);

                return ['status' => $status, 'body' => $answer, 'retry_after' => 0];
            }
        );
    }

    private function noSecretSent(): void
    {
        foreach ($this->calls as $call) {
            $this->assertStringNotContainsString(self::SECRET, $call['url']);
            $this->assertStringNotContainsString(self::SECRET, (string) $call['body']);
        }
    }

    // ------------------------------------------------------------------ Graylog.

    private static function graylogAnswer(): string
    {
        // Forme de la réponse JSON de /api/search/aggregate (documentation de la Search Scripting API).
        return (string) json_encode([
            'schema'   => [
                ['column_type' => 'grouping', 'type' => 'string', 'field' => 'source', 'name' => 'grouping: source'],
                [
                    'column_type' => 'metric', 'type' => 'date', 'function' => 'max', 'field' => 'timestamp',
                    'name' => 'metric: max(timestamp)',
                ],
            ],
            'datarows' => [
                ['srv-web01.example.test', '2026-12-01T10:00:00.000Z'],
                ['192.0.2.10', 1764583200000],
                ['', '2026-12-01T10:00:00.000Z'],
            ],
            'metadata' => ['effective_timerange' => ['type' => 'absolute']],
        ]);
    }

    public function testGraylogAggregatesSourcesWithTheTokenInTheHeader(): void
    {
        $client = $this->client(
            Rules::GRAYLOG,
            static fn (string $method, string $path): array => $method === 'POST' && $path === '/api/search/aggregate'
                ? [200, self::graylogAnswer()] : [404, '']
        );
        $result = $client->fetch(30, 'UTC');
        $this->assertSame('', $result['error']);
        $this->assertTrue($result['complete']);
        $this->assertSame([
            ['host' => 'srv-web01.example.test', 'ip' => '', 'last_event' => '2026-12-01 10:00:00'],
            ['host' => '192.0.2.10', 'ip' => '192.0.2.10', 'last_event' => '2025-12-01 10:00:00'],
        ], $result['hosts']);

        $call = $this->calls[0];
        $this->assertSame('Basic ' . base64_encode(self::SECRET . ':token'), $call['headers']['Authorization']);
        $this->assertSame('GLPI', $call['headers']['X-Requested-By']);
        $body = json_decode((string) $call['body'], true);
        $this->assertSame(['type' => 'relative', 'range' => 30 * 86400], $body['timerange']);
        $this->assertSame('source', $body['group_by'][0]['field']);
        $this->assertSame(['function' => 'max', 'field' => 'timestamp'], $body['metrics'][0]);
        $this->noSecretSent();
    }

    public function testGraylogErrorsReplaceNothing(): void
    {
        $cases = [
            [401, LogApiClient::ERROR_UNAUTHORIZED],
            [403, LogApiClient::ERROR_FORBIDDEN],
            [500, LogApiClient::ERROR_STATUS],
        ];
        foreach ($cases as [$status, $error]) {
            $result = $this->client(Rules::GRAYLOG, static fn (): array => [$status, '{}'])->fetch(30);
            $this->assertSame($error, $result['error']);
            $this->assertFalse($result['complete']);
            $this->assertSame([], $result['hosts']);
        }
        $result = $this->client(Rules::GRAYLOG, static fn (): array => [200, '<html>'])->fetch(30);
        $this->assertSame(LogApiClient::ERROR_INVALID, $result['error']);
    }

    // ------------------------------------------------------------------ Elastic et OpenSearch.

    /**
     * Page d'une agrégation composite (forme de la documentation d'Elastic et d'OpenSearch).
     *
     * @param list<string> $hosts
     */
    private static function elasticPage(array $hosts, bool $failedShard = false): string
    {
        $buckets = [];
        foreach ($hosts as $i => $host) {
            $buckets[] = [
                'key'       => ['host' => $host],
                'doc_count' => 3,
                'last'      => [
                    'value'           => 1764583200000.0 + $i * 1000,
                    'value_as_string' => '2025-12-01T10:00:00.000Z',
                ],
            ];
        }
        $aggregation = ['buckets' => $buckets];
        if ($hosts !== []) {
            $aggregation['after_key'] = ['host' => end($hosts)];
        }

        return (string) json_encode([
            'took'         => 5,
            'timed_out'    => false,
            '_shards'      => [
                'total' => 2, 'successful' => $failedShard ? 1 : 2, 'skipped' => 0, 'failed' => $failedShard ? 1 : 0,
            ],
            'hits'         => ['total' => ['value' => 10, 'relation' => 'gte'], 'max_score' => null, 'hits' => []],
            'aggregations' => ['hosts' => $aggregation],
        ]);
    }

    public function testElasticPagesThroughTheCompositeAggregation(): void
    {
        $first = [];
        for ($i = 0; $i < LogApiClient::PAGE_SIZE; $i++) {
            $first[] = sprintf('host-%04d.example.test', $i);
        }
        $client = $this->client(
            Rules::ELASTIC,
            static function (string $method, string $path, ?string $body) use ($first): array {
                if ($method !== 'POST' || $path !== '/logs-*,filebeat-*/_search') {
                    return [404, ''];
                }
                $request = json_decode((string) $body, true);

                return isset($request['aggs']['hosts']['composite']['after'])
                    ? [200, self::elasticPage(['zz-last.example.test'])]
                    : [200, self::elasticPage($first)];
            },
            ['index' => 'logs-*,filebeat-*', 'host_field' => 'host.name', 'time_field' => '@timestamp']
        );
        $result = $client->fetch(14, 'UTC');
        $this->assertSame('', $result['error']);
        $this->assertCount(LogApiClient::PAGE_SIZE + 1, $result['hosts']);
        $this->assertCount(2, $this->calls, 'Deux pages.');
        $this->assertSame('ApiKey ' . self::SECRET, $this->calls[0]['headers']['Authorization']);
        $request = json_decode((string) $this->calls[1]['body'], true);
        $this->assertSame(0, $request['size'], 'Aucun document lu.');
        $this->assertSame(['gte' => 'now-14d'], $request['query']['range']['@timestamp']);
        $this->assertSame(['host' => end($first)], $request['aggs']['hosts']['composite']['after']);
        $this->assertSame(['max' => ['field' => '@timestamp']], $request['aggs']['hosts']['aggs']['last']);
        $this->assertSame('2025-12-01 10:00:00', $result['hosts'][0]['last_event']);
        $this->noSecretSent();
    }

    public function testOpenSearchBasicAuthAndPartialAnswer(): void
    {
        $client = $this->client(
            Rules::ELASTIC,
            static fn (): array => [200, self::elasticPage(['srv-db01'], true)],
            ['auth' => Rules::AUTH_BASIC, 'username' => 'glpi-reader']
        );
        $result = $client->fetch(30);
        $this->assertSame(LogApiClient::ERROR_INCOMPLETE, $result['error'], 'Fragment en échec : rien de remplacé.');
        $this->assertSame([], $result['hosts']);
        $this->assertSame(
            'Basic ' . base64_encode('glpi-reader:' . self::SECRET),
            $this->calls[0]['headers']['Authorization']
        );
        $this->assertStringEndsWith('/' . Rules::DEFAULT_INDEX . '/_search', $this->calls[0]['url']);

        $notFound = '{"error":{"type":"index_not_found_exception"}}';
        $missing = $this->client(Rules::ELASTIC, static fn (): array => [404, $notFound]);
        $this->assertSame(LogApiClient::ERROR_NOT_FOUND, $missing->fetch(30)['error']);
    }

    // ------------------------------------------------------------------ Splunk.

    public function testSplunkRunsABlockingMetadataSearchThenReadsTheResults(): void
    {
        $client = $this->client(
            Rules::SPLUNK,
            static function (string $method, string $path): array {
                if ($method === 'POST' && $path === '/services/search/jobs') {
                    // Réponse de POST search/jobs (exemple de la référence de l'API REST).
                    return [201, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<response>\n"
                        . "  <sid>1764583200.924</sid>\n</response>\n"];
                }
                $results = '/services/search/v2/jobs/1764583200.924/results?output_mode=json&count=0';
                if ($method === 'GET' && $path === $results) {
                    // Forme de GET search/v2/jobs/{search_id}/results avec output_mode=json.
                    return [200, (string) json_encode([
                        'init_offset' => 0,
                        'messages'    => [],
                        'preview'     => false,
                        'results'     => [
                            [
                                'firstTime' => '1764000000', 'host' => 'srv-app01', 'lastTime' => '1764583200',
                                'recentTime' => '1764583260', 'totalCount' => '42', 'type' => 'hosts',
                            ],
                            ['host' => '192.0.2.20', 'lastTime' => '1764496800', 'type' => 'hosts'],
                        ],
                    ])];
                }

                return [404, ''];
            },
            ['index' => 'main os_*']
        );
        $result = $client->fetch(7, 'UTC');
        $this->assertSame('', $result['error']);
        $this->assertSame([
            ['host' => 'srv-app01', 'ip' => '', 'last_event' => '2025-12-01 10:00:00'],
            ['host' => '192.0.2.20', 'ip' => '192.0.2.20', 'last_event' => '2025-11-30 10:00:00'],
        ], $result['hosts']);
        $this->assertSame('Bearer ' . self::SECRET, $this->calls[0]['headers']['Authorization']);
        parse_str((string) $this->calls[0]['body'], $params);
        $this->assertSame('| metadata type=hosts index=main index=os_*', $params['search']);
        $this->assertSame('blocking', $params['exec_mode']);
        $this->assertSame('-7d', $params['earliest_time']);
        $this->assertSame('Bearer ' . self::SECRET, $this->calls[1]['headers']['Authorization']);
        $this->noSecretSent();
    }

    public function testSplunkWithoutSearchIdReplacesNothing(): void
    {
        $result = $this->client(Rules::SPLUNK, static fn (): array => [201, '<response></response>'])->fetch(30);
        $this->assertSame(LogApiClient::ERROR_INVALID, $result['error']);
        $this->assertCount(1, $this->calls, 'Aucune lecture de résultats sans identifiant.');
    }

    // ------------------------------------------------------------------ Communs.

    public function testNotConfiguredAndTransportErrors(): void
    {
        $result = $this->client(Rules::SPLUNK, static fn (): array => [200, ''], [], '')->fetch(30);
        $this->assertSame(LogApiClient::ERROR_CONFIG, $result['error']);
        $this->assertSame([], $this->calls, 'Rien n\'est envoyé sans secret.');

        $unknown = new LogApiClient('syslog', self::BASE, self::SECRET);
        $this->assertSame(LogApiClient::ERROR_CONFIG, $unknown->fetch(30)['error']);

        $internal = new LogApiClient(
            Rules::GRAYLOG,
            self::BASE,
            self::SECRET,
            [],
            static fn (): array => [
                'status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'internal_address: 192.0.2.1',
            ]
        );
        $this->assertSame(LogApiClient::ERROR_INTERNAL, $internal->fetch(30)['error']);
        $down = new LogApiClient(
            Rules::GRAYLOG,
            self::BASE,
            self::SECRET,
            [],
            static fn (): array => [
                'status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'transport_error: timeout',
            ]
        );
        $this->assertSame(LogApiClient::ERROR_UNREACHABLE, $down->fetch(30)['error']);
    }

    public function testOnlyReadPathsAreAllowed(): void
    {
        $this->assertTrue(LogApiClient::isReadPath(Rules::GRAYLOG, '/api/search/aggregate'));
        $this->assertFalse(LogApiClient::isReadPath(Rules::GRAYLOG, '/api/system/inputs'));
        $this->assertTrue(LogApiClient::isReadPath(Rules::ELASTIC, '/logs-*/_search'));
        $this->assertFalse(LogApiClient::isReadPath(Rules::ELASTIC, '/logs-*/_delete_by_query'));
        $this->assertFalse(LogApiClient::isReadPath(Rules::ELASTIC, '/_all/_doc'));
        $this->assertTrue(LogApiClient::isReadPath(Rules::SPLUNK, '/services/search/v2/jobs/1.2/results'));
        $this->assertFalse(LogApiClient::isReadPath(Rules::SPLUNK, '/services/search/jobs/1.2/control'));
    }
}
