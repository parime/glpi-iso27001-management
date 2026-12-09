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

use GlpiPlugin\Grcmanager\Services\Incident\EsetProtectClient;
use GlpiPlugin\Grcmanager\Tests\Mock\MockEsetProtect;
use PHPUnit\Framework\TestCase;

/**
 * Issue #850 : client ESET Connect contre le faux serveur (en mémoire, aucun appel réseau).
 * Assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class EsetProtectClientTest extends TestCase
{
    private MockEsetProtect $mock;

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /** @var list<int> */
    private array $sleeps = [];

    private function client(
        string $username,
        int $pageSize = 0,
        ?string $password = null,
        string $region = MockEsetProtect::REGION
    ): EsetProtectClient {
        $this->mock = new MockEsetProtect($pageSize);

        return new EsetProtectClient(
            $region,
            $username,
            $password ?? MockEsetProtect::password($username),
            function (string $method, string $url, array $headers, ?string $body): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

                return $this->mock->handle($method, $url, $headers, $body);
            },
            EsetProtectClient::TIMEOUT,
            function (int $microseconds): void {
                $this->sleeps[] = $microseconds;
            }
        );
    }

    public function testConnectionSignsInAndReadsBothListsInTheChosenRegion(): void
    {
        $result = $this->client(MockEsetProtect::READER)->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame('', $result['error']);
        self::assertSame(5, $result['devices']);
        self::assertFalse($result['devices_more']);
        // totalSize (chaîne JSON d'un entier 64 bits) : toutes les détections, quelle que soit la page.
        self::assertSame(5, $result['detections']);
        self::assertSame(['token' => '', 'devices' => '', 'detections' => ''], $result['checks']);

        self::assertSame('POST', $this->calls[0]['method']);
        self::assertSame('https://eu.business-account.iam.eset.systems/oauth/token', $this->calls[0]['url']);
        self::assertStringStartsWith('https://eu.device-management.eset.systems/v1/devices?', $this->calls[1]['url']);
        self::assertStringStartsWith(
            'https://eu.incident-management.eset.systems/v1/detections?',
            $this->calls[2]['url']
        );
        foreach (array_slice($this->calls, 1) as $call) {
            self::assertSame('GET', $call['method']);
            self::assertStringStartsWith('Bearer mock-jwt.', $call['headers']['Authorization']);
        }
    }

    public function testThePasswordIsSentOnlyInTheBodyOfTheTokenRequest(): void
    {
        $this->client(MockEsetProtect::READER)->testConnection();
        $password = MockEsetProtect::password(MockEsetProtect::READER);

        self::assertStringContainsString('grant_type=password', (string) $this->calls[0]['body']);
        self::assertStringContainsString('password=' . urlencode($password), (string) $this->calls[0]['body']);
        foreach ($this->calls as $index => $call) {
            self::assertStringNotContainsString($password, urldecode($call['url']));
            self::assertStringNotContainsString($password, implode(' ', $call['headers']));
            if ($index > 0) {
                self::assertNull($call['body']);
            }
        }
    }

    public function testRefusedCredentialsStopEverythingAfterTheTokenRequest(): void
    {
        $result = $this->client(MockEsetProtect::READER, 0, 'wrong-password')->testConnection();

        self::assertFalse($result['ok']);
        self::assertSame(EsetProtectClient::ERROR_UNAUTHORIZED, $result['error']);
        self::assertSame(
            array_fill_keys(['token', 'devices', 'detections'], EsetProtectClient::ERROR_UNAUTHORIZED),
            $result['checks']
        );
        self::assertCount(1, $this->calls);
    }

    public function testAnUnknownRegionSendsNothing(): void
    {
        $result = $this->client(MockEsetProtect::READER, 0, null, 'mars')->testConnection();

        self::assertSame(EsetProtectClient::ERROR_REGION, $result['error']);
        self::assertSame([], $this->calls);
        self::assertSame('jpn', EsetProtectClient::normalizeRegion(' JPN '));
        self::assertNull(EsetProtectClient::normalizeRegion('eu.evil.example.test'));
    }

    public function testMissingDetectionRightIsReportedWithoutFailingTheConnection(): void
    {
        $result = $this->client(MockEsetProtect::NO_DETECTIONS)->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame(EsetProtectClient::ERROR_FORBIDDEN, $result['error']);
        self::assertSame('', $result['checks']['devices']);
        self::assertSame(EsetProtectClient::ERROR_FORBIDDEN, $result['checks']['detections']);
        self::assertNull($result['detections']);
    }

    public function testFetchAllFollowsTheNextPageTokenUntilItIsAbsent(): void
    {
        $client = $this->client(MockEsetProtect::READER, 2);
        $seen = [];
        $fetch = $client->fetchAll('devices', [], function (array $items) use (&$seen): void {
            $seen = array_merge($seen, array_column($items, 'uuid'));
        });

        self::assertTrue($fetch['complete']);
        self::assertSame(5, $fetch['items']);
        self::assertSame(3, $fetch['pages']);
        self::assertCount(5, array_unique($seen));
        $pages = array_values(array_filter(
            $this->calls,
            static fn (array $c): bool => str_contains($c['url'], '/v1/devices')
        ));
        self::assertStringContainsString('pageSize=' . EsetProtectClient::PAGE_SIZE, $pages[0]['url']);
        self::assertStringNotContainsString('pageToken', $pages[0]['url']);
        self::assertStringContainsString('pageToken=off-2', $pages[1]['url']);
    }

    public function testDetectionsAreAskedFromTheGivenStartTime(): void
    {
        $client = $this->client(MockEsetProtect::READER);
        $client->fetchAll('detections', ['startTime' => '2026-01-01T00:00:00Z'], static function (array $items): void {
        });
        $last = end($this->calls);

        self::assertStringContainsString('/v1/detections?', $last['url']);
        self::assertStringContainsString('startTime=2026-01-01T00%3A00%3A00Z', $last['url']);
    }

    public function testRateLimitStopsTheReadingWithoutError(): void
    {
        $client = $this->client(MockEsetProtect::RATE_LIMIT, 2);
        $fetch = $client->fetchAll('devices', [], static function (array $items): void {
        });

        self::assertFalse($fetch['complete']);
        self::assertSame(EsetProtectClient::ERROR_RATE_LIMITED, $fetch['error']);
        self::assertSame(2, $fetch['items']);
    }

    public function testAPendingAnswerIsAskedAgainWithItsResponseId(): void
    {
        $client = $this->client(MockEsetProtect::PENDING);
        $fetch = $client->fetchAll('devices', [], static function (array $items): void {
        });

        self::assertTrue($fetch['complete']);
        self::assertSame(5, $fetch['items']);
        $devices = array_values(array_filter(
            $this->calls,
            static fn (array $c): bool => str_contains($c['url'], '/v1/devices')
        ));
        self::assertCount(2, $devices);
        self::assertSame($devices[0]['url'], $devices[1]['url']);
        self::assertArrayNotHasKey('response-id', $devices[0]['headers']);
        self::assertSame(MockEsetProtect::RESPONSE_ID, $devices[1]['headers']['response-id']);
        self::assertContains(EsetProtectClient::PENDING_WAIT_US, $this->sleeps);
    }

    public function testCallsAreSpacedToStayUnderTenPerSecond(): void
    {
        $this->client(MockEsetProtect::READER)->testConnection();

        // 3 appels : au plus 2 attentes, chacune de 100 ms au plus.
        self::assertLessThanOrEqual(2, count($this->sleeps));
        foreach ($this->sleeps as $sleep) {
            self::assertLessThanOrEqual(EsetProtectClient::MIN_INTERVAL_US, $sleep);
        }
    }

    public function testOnlyReadingsLeaveTheClient(): void
    {
        $client = $this->client(MockEsetProtect::READER);
        $client->testConnection();
        $client->fetchAll('detections', [], static function (array $items): void {
        });
        $client->page('unknown', []);

        $methods = array_count_values(array_column($this->calls, 'method'));
        self::assertSame(1, $methods['POST'] ?? 0);
        foreach ($this->calls as $call) {
            if ($call['method'] === 'POST') {
                self::assertSame(EsetProtectClient::tokenUrl('eu'), $call['url']);
            }
            self::assertMatchesRegularExpression('#^https://eu\.[a-z.-]+\.eset\.systems/#', $call['url']);
        }
        self::assertSame(EsetProtectClient::ERROR_NOT_FOUND, $client->page('unknown', [])['error']);
    }

    public function testStatusCodesFollowTheDocumentation(): void
    {
        self::assertSame(EsetProtectClient::ERROR_PENDING, EsetProtectClient::errorOf(202));
        self::assertSame('', EsetProtectClient::errorOf(200));
        self::assertSame(EsetProtectClient::ERROR_UNAVAILABLE, EsetProtectClient::errorOf(503));
        self::assertSame(EsetProtectClient::ERROR_UNAVAILABLE, EsetProtectClient::errorOf(504));
        self::assertSame(EsetProtectClient::ERROR_STATUS, EsetProtectClient::errorOf(400));
    }

    public function testTimeoutIsBounded(): void
    {
        self::assertSame(EsetProtectClient::TIMEOUT, EsetProtectClient::normalizeTimeout(''));
        self::assertSame(EsetProtectClient::MIN_TIMEOUT, EsetProtectClient::normalizeTimeout('1'));
        self::assertSame(EsetProtectClient::MAX_TIMEOUT, EsetProtectClient::normalizeTimeout(10000));
    }
}
