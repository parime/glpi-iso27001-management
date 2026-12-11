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

namespace GlpiPlugin\Grcmanager\Tests\Services\TenableSc;

use GlpiPlugin\Grcmanager\Services\TenableSc\TenableScClient;
use GlpiPlugin\Grcmanager\Tests\Mock\MockTenableSc;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1480 : client Tenable Security Center contre le faux serveur bâti sur la documentation
 * officielle de l'API. Lecture seule : des GET, et un seul POST, la requête d'analyse documentée,
 * au corps fixe ; clés dans l'en-tête x-apikey, jamais dans l'adresse.
 */
final class TenableScClientTest extends TestCase
{
    private MockTenableSc $mock;

    private function client(
        string $access = MockTenableSc::ACCESS,
        string $secret = MockTenableSc::SECRET
    ): TenableScClient {
        $this->mock = new MockTenableSc();

        return new TenableScClient(
            MockTenableSc::BASE,
            $access,
            $secret,
            fn (string $method, string $url, array $headers, ?string $body): array
                => $this->mock->handle($method, $url, $headers, $body)
        );
    }

    public function testConnectionReadsVersionAccountAndEachReading(): void
    {
        $result = $this->client()->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame('', $result['error']);
        self::assertSame('6.4.0', $result['version']);
        self::assertSame('glpi-lecture', $result['user']);
        self::assertSame(['user' => '', 'repositories' => '', 'hosts' => '', 'analysis' => ''], $result['checks']);
        self::assertCount(2, $result['repositories']);
        // Gravités 1 à 4, sans l'analyse d'applications web : 5 résultats dans la fixture.
        self::assertSame(5, $result['vulnerabilities']);
        // /system est appelé avant toute connexion : sans clé.
        self::assertArrayNotHasKey('x-apikey', $this->mock->calls[0]['headers']);
        self::assertSame(MockTenableSc::apiKeyHeader(), $this->mock->calls[1]['headers']['x-apikey']);
    }

    public function testOnlyGetRequestsAndTheDocumentedAnalysisPostAreSent(): void
    {
        $client = $this->client();
        $client->testConnection();
        $client->repositories();
        $client->hosts();
        $client->vulnerabilities(0, 20000);

        foreach ($this->mock->calls as $call) {
            $path = (string) parse_url($call['url'], PHP_URL_PATH);
            self::assertStringStartsWith(MockTenableSc::BASE . '/rest/', $call['url']);
            self::assertStringNotContainsString(MockTenableSc::SECRET, $call['url']);
            self::assertStringNotContainsString(MockTenableSc::ACCESS, $call['url']);
            if ($call['method'] === 'POST') {
                self::assertSame('/rest/analysis', $path);
                $body = json_decode((string) $call['body'], true);
                self::assertSame('vuln', $body['type']);
                self::assertSame('cumulative', $body['sourceType']);
                self::assertSame('vulndetails', $body['query']['tool']);
                self::assertSame('excludeWas', $body['wasVuln']);
            } else {
                self::assertSame('GET', $call['method']);
                self::assertNull($call['body']);
            }
        }
        self::assertSame(['GET', 'POST'], array_values(array_unique(array_column($this->mock->calls, 'method'))));
    }

    public function testAnalysisBodyIsFixedApartFromThePageAndTheRepository(): void
    {
        $all = TenableScClient::analysisBody(0, 500);
        self::assertSame(
            [['filterName' => 'severity', 'operator' => '=', 'value' => '1,2,3,4']],
            $all['query']['filters']
        );
        self::assertSame(0, $all['startOffset']);
        self::assertSame(500, $all['endOffset']);
        $one = TenableScClient::analysisBody(500, 1000, 7);
        self::assertSame(
            ['filterName' => 'repository', 'operator' => '=', 'value' => ['id' => 7]],
            $one['query']['filters'][1]
        );
        self::assertSame(500, $one['query']['startOffset']);
        self::assertSame(1000, $one['query']['endOffset']);
    }

    public function testVulnerabilitiesAreReadPageByPageAndPerRepository(): void
    {
        $client = $this->client();
        $rows = [];
        for ($i = 0; $i < 1203; $i++) {
            $rows[] = [
                'pluginID' => (string) (10000 + $i), 'severity' => ['id' => '2'], 'ip' => '192.0.2.50',
                'port' => '0', 'protocol' => 'TCP', 'family' => ['type' => 'active'],
                'repository' => ['id' => $i < 3 ? '2' : '1'],
            ];
        }
        $this->mock->vulnerabilities = $rows;
        $read = $client->vulnerabilities(0, 20000);

        self::assertTrue($read['complete']);
        self::assertCount(1203, $read['items']);
        self::assertSame(1203, $read['total']);
        self::assertCount(3, $this->mock->calls);
        self::assertSame(1000, json_decode((string) $this->mock->calls[2]['body'], true)['startOffset']);

        $capped = $client->vulnerabilities(0, 600);
        self::assertFalse($capped['complete']);
        self::assertCount(600, $capped['items']);

        $repository = $client->vulnerabilities(2, 20000);
        self::assertTrue($repository['complete']);
        self::assertCount(3, $repository['items']);
    }

    public function testRefusedKeysAndUnreachableServerAreReported(): void
    {
        $result = $this->client('acces-faux')->testConnection();
        self::assertFalse($result['ok']);
        self::assertSame(TenableScClient::ERROR_UNAUTHORIZED, $result['error']);
        self::assertSame(TenableScClient::ERROR_UNAUTHORIZED, $result['checks']['analysis']);

        $client = $this->client();
        $this->mock->failures['/rest/system'] = 0;
        self::assertSame(TenableScClient::ERROR_UNREACHABLE, $client->testConnection()['error']);
    }

    public function testMissingHostsReadingDoesNotStopTheConnectionTest(): void
    {
        $client = $this->client();
        $this->mock->failures['/rest/hosts'] = 404;
        $result = $client->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame(TenableScClient::ERROR_NOT_FOUND, $result['checks']['hosts']);
    }

    public function testAnErrorCodeInTheEnvelopeIsAnError(): void
    {
        $client = new TenableScClient(
            MockTenableSc::BASE,
            MockTenableSc::ACCESS,
            MockTenableSc::SECRET,
            static fn (string $method, string $url, array $headers, ?string $body): array => [
                'status' => 200, 'body' => MockTenableSc::envelope(null, 1, 'Refus'), 'retry_after' => 0,
            ]
        );
        self::assertSame(TenableScClient::ERROR_API, $client->repositories()['error']);
    }

    public function testKeysThatWouldBreakTheHeaderAreRefusedBeforeAnyCall(): void
    {
        self::assertFalse(TenableScClient::isValidKey('a;b'));
        self::assertFalse(TenableScClient::isValidKey('a=b'));
        self::assertFalse(TenableScClient::isValidKey("a\nb"));
        self::assertFalse(TenableScClient::isValidKey(''));
        self::assertTrue(TenableScClient::isValidKey(MockTenableSc::ACCESS));

        $client = $this->client('acces;injecte');
        self::assertSame(TenableScClient::ERROR_CONFIG, $client->repositories()['error']);
        self::assertSame([], $this->mock->calls);
        self::assertSame('', $client->url('delete'));
    }

    public function testStatusCodesMapToErrors(): void
    {
        self::assertSame('', TenableScClient::errorOf(200));
        self::assertSame(TenableScClient::ERROR_UNAUTHORIZED, TenableScClient::errorOf(400));
        self::assertSame(TenableScClient::ERROR_UNAUTHORIZED, TenableScClient::errorOf(401));
        self::assertSame(TenableScClient::ERROR_FORBIDDEN, TenableScClient::errorOf(403));
        self::assertSame(TenableScClient::ERROR_NOT_FOUND, TenableScClient::errorOf(404));
        self::assertSame(TenableScClient::ERROR_RATE_LIMITED, TenableScClient::errorOf(429));
        self::assertSame(TenableScClient::ERROR_UNAVAILABLE, TenableScClient::errorOf(503));
        self::assertSame(TenableScClient::ERROR_STATUS, TenableScClient::errorOf(418));
        self::assertSame(60, TenableScClient::normalizeTimeout('abc'));
        self::assertSame(5, TenableScClient::normalizeTimeout('1'));
        self::assertSame(300, TenableScClient::normalizeTimeout(9000));
    }
}
