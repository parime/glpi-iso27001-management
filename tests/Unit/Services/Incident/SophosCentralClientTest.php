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

namespace GlpiPlugin\Grcmanager\Tests\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Incident\SophosCentralClient;
use GlpiPlugin\Grcmanager\Tests\Mock\MockSophosCentral;
use PHPUnit\Framework\TestCase;

/**
 * Issue #850 : client Sophos Central contre le faux serveur (en mémoire, aucun appel réseau).
 * Assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class SophosCentralClientTest extends TestCase
{
    private MockSophosCentral $mock;

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /** @var list<int> */
    private array $sleeps = [];

    private function client(string $clientId, int $pageSize = 50, ?string $secret = null): SophosCentralClient
    {
        $this->mock = new MockSophosCentral($pageSize);

        return new SophosCentralClient(
            $clientId,
            $secret ?? MockSophosCentral::secret($clientId),
            function (string $method, string $url, array $headers, ?string $body): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

                return $this->mock->handle($method, $url, $headers, $body);
            },
            SophosCentralClient::TIMEOUT,
            function (int $microseconds): void {
                $this->sleeps[] = $microseconds;
            }
        );
    }

    public function testConnectionAuthenticatesFindsTheRegionAndCountsBothLists(): void
    {
        $client = $this->client(MockSophosCentral::READER);
        $result = $client->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame('', $result['error']);
        self::assertSame(4, $result['endpoints']);
        self::assertSame(4, $result['alerts']);
        self::assertSame(['tenant' => '', 'endpoints' => '', 'alerts' => ''], $result['checks']);
        self::assertSame(MockSophosCentral::TENANT_ID, $client->tenantId());
        self::assertSame(MockSophosCentral::DATA_REGION, $client->dataRegion());

        // Jeton, « Who am I? », puis une page de chaque liste.
        self::assertSame('POST', $this->calls[0]['method']);
        self::assertSame(SophosCentralClient::TOKEN_URL, $this->calls[0]['url']);
        self::assertSame(SophosCentralClient::WHOAMI_URL, $this->calls[1]['url']);
        self::assertArrayNotHasKey('X-Tenant-ID', $this->calls[1]['headers']);
        foreach (array_slice($this->calls, 2) as $call) {
            self::assertSame('GET', $call['method']);
            self::assertStringStartsWith(MockSophosCentral::DATA_REGION . '/', $call['url']);
            self::assertSame(MockSophosCentral::TENANT_ID, $call['headers']['X-Tenant-ID']);
            self::assertSame('Bearer mock-jwt.' . MockSophosCentral::READER, $call['headers']['Authorization']);
        }
    }

    public function testTheSecretIsSentOnlyInTheBodyOfTheTokenRequest(): void
    {
        $this->client(MockSophosCentral::READER)->testConnection();
        $secret = MockSophosCentral::secret(MockSophosCentral::READER);

        self::assertStringContainsString('client_secret=' . $secret, (string) $this->calls[0]['body']);
        foreach ($this->calls as $index => $call) {
            self::assertStringNotContainsString($secret, $call['url']);
            self::assertStringNotContainsString($secret, implode(' ', $call['headers']));
            if ($index > 0) {
                self::assertNull($call['body']);
            }
        }
    }

    public function testRefusedCredentialsStopEverythingAfterTheTokenRequest(): void
    {
        $result = $this->client(MockSophosCentral::READER, 50, 'wrong-secret')->testConnection();

        self::assertFalse($result['ok']);
        self::assertSame(SophosCentralClient::ERROR_UNAUTHORIZED, $result['error']);
        self::assertSame(
            array_fill_keys(['tenant', 'endpoints', 'alerts'], SophosCentralClient::ERROR_UNAUTHORIZED),
            $result['checks']
        );
        self::assertCount(1, $this->calls);
    }

    public function testPartnerCredentialsAreRefusedBeforeAnyDataCall(): void
    {
        $result = $this->client(MockSophosCentral::PARTNER)->testConnection();

        self::assertFalse($result['ok']);
        self::assertSame(SophosCentralClient::ERROR_NOT_TENANT, $result['error']);
        self::assertCount(2, $this->calls);
    }

    public function testMissingAlertRightIsReportedWithoutFailingTheConnection(): void
    {
        $result = $this->client(MockSophosCentral::NO_ALERTS)->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame(SophosCentralClient::ERROR_FORBIDDEN, $result['error']);
        self::assertSame('', $result['checks']['endpoints']);
        self::assertSame(SophosCentralClient::ERROR_FORBIDDEN, $result['checks']['alerts']);
        self::assertNull($result['alerts']);
    }

    public function testFetchAllFollowsTheNextKeyUntilItIsAbsent(): void
    {
        $client = $this->client(MockSophosCentral::READER, 2);
        $seen = [];
        $fetch = $client->fetchAll('endpoints', [], function (array $items) use (&$seen): void {
            $seen = array_merge($seen, array_column($items, 'hostname'));
        });

        self::assertTrue($fetch['complete']);
        self::assertSame(4, $fetch['items']);
        self::assertSame(2, $fetch['pages']);
        self::assertCount(4, array_unique($seen));
        // Postes : taille de page non envoyée (valeur par défaut documentée) ; deuxième page par clé.
        $pages = array_values(array_filter(
            $this->calls,
            static fn (array $c): bool => str_contains($c['url'], '/endpoints')
        ));
        self::assertStringNotContainsString('pageSize', $pages[0]['url']);
        self::assertStringContainsString('pageFromKey=2', $pages[1]['url']);
    }

    public function testAlertsAreAskedByPagesOfAHundredFromTheGivenDate(): void
    {
        $client = $this->client(MockSophosCentral::READER);
        $client->fetchAll('alerts', ['from' => '2026-01-01T00:00:00.000Z'], static function (array $items): void {
        });
        $last = end($this->calls);

        self::assertStringContainsString('/common/v1/alerts?', $last['url']);
        self::assertStringContainsString('pageSize=100', $last['url']);
        self::assertStringContainsString('from=2026-01-01T00%3A00%3A00.000Z', $last['url']);
    }

    public function testRateLimitStopsTheReadingWithoutError(): void
    {
        $client = $this->client(MockSophosCentral::RATE_LIMIT, 2);
        $fetch = $client->fetchAll('endpoints', [], static function (array $items): void {
        });

        self::assertFalse($fetch['complete']);
        self::assertSame(SophosCentralClient::ERROR_RATE_LIMITED, $fetch['error']);
        self::assertSame(30, $fetch['retry_after']);
        self::assertSame(2, $fetch['items']);
    }

    public function testCallsAreSpacedToStayUnderTenPerSecond(): void
    {
        $this->client(MockSophosCentral::READER)->testConnection();

        // 4 appels : au plus 3 attentes, chacune de 100 ms au plus.
        self::assertLessThanOrEqual(3, count($this->sleeps));
        foreach ($this->sleeps as $sleep) {
            self::assertLessThanOrEqual(SophosCentralClient::MIN_INTERVAL_US, $sleep);
        }
    }

    public function testOnlyReadingsLeaveTheClient(): void
    {
        $client = $this->client(MockSophosCentral::READER);
        $client->testConnection();
        $client->fetchAll('alerts', [], static function (array $items): void {
        });
        $client->page('unknown', []);

        $methods = array_count_values(array_column($this->calls, 'method'));
        self::assertSame(1, $methods['POST'] ?? 0);
        foreach ($this->calls as $call) {
            if ($call['method'] === 'POST') {
                self::assertSame(SophosCentralClient::TOKEN_URL, $call['url']);
            }
        }
        self::assertSame(SophosCentralClient::ERROR_NOT_FOUND, $client->page('unknown', [])['error']);
    }

    public function testTimeoutIsBounded(): void
    {
        self::assertSame(SophosCentralClient::TIMEOUT, SophosCentralClient::normalizeTimeout(''));
        self::assertSame(SophosCentralClient::MIN_TIMEOUT, SophosCentralClient::normalizeTimeout('1'));
        self::assertSame(SophosCentralClient::MAX_TIMEOUT, SophosCentralClient::normalizeTimeout(10000));
    }
}
