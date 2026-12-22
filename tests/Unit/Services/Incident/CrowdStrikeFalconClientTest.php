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

use GlpiPlugin\Grcmanager\Services\Incident\CrowdStrikeFalconClient;
use GlpiPlugin\Grcmanager\Tests\Mock\MockCrowdStrikeFalcon;
use PHPUnit\Framework\TestCase;

/**
 * Issue #850 : client CrowdStrike Falcon contre la fausse API (en mémoire, aucun appel réseau).
 * Dates fictives calculées depuis une heure fixe. Assertions sur des codes et des nombres, jamais
 * sur des textes traduits.
 */
final class CrowdStrikeFalconClientTest extends TestCase
{
    /** Heure de référence fixe des données fictives (15/06/2026 12:00 UTC). */
    private const NOW = 1781524800;

    private MockCrowdStrikeFalcon $mock;

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    private function client(
        string $clientId,
        int $pageSize = 0,
        ?string $secret = null,
        string $cloud = MockCrowdStrikeFalcon::CLOUD
    ): CrowdStrikeFalconClient {
        $this->mock = new MockCrowdStrikeFalcon(self::NOW, $pageSize);

        return new CrowdStrikeFalconClient(
            $cloud,
            $clientId,
            $secret ?? MockCrowdStrikeFalcon::secret($clientId),
            function (string $method, string $url, array $headers, ?string $body): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

                return $this->mock->handle($method, $url, $headers, $body);
            },
            CrowdStrikeFalconClient::TIMEOUT,
            static function (int $microseconds): void {
            }
        );
    }

    public function testConnectionGetsATokenAndCountsBothListsInTheChosenCloud(): void
    {
        $result = $this->client(MockCrowdStrikeFalcon::READER)->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame('', $result['error']);
        // meta.pagination.total : tous les éléments, quelle que soit la page.
        self::assertSame(5, $result['devices']);
        self::assertSame(4, $result['alerts']);
        self::assertSame(['token' => '', 'devices' => '', 'alerts' => ''], $result['checks']);

        self::assertSame('POST', $this->calls[0]['method']);
        self::assertSame('https://api.eu-1.crowdstrike.com/oauth2/token', $this->calls[0]['url']);
        $base = 'https://api.eu-1.crowdstrike.com';
        self::assertStringStartsWith($base . '/devices/queries/devices/v1?', $this->calls[1]['url']);
        self::assertStringStartsWith($base . '/alerts/queries/alerts/v2?', $this->calls[2]['url']);
        foreach (array_slice($this->calls, 1) as $call) {
            self::assertSame('GET', $call['method']);
            self::assertStringStartsWith('Bearer mock-token.', $call['headers']['Authorization']);
        }
    }

    public function testTheSecretIsSentOnlyInTheBodyOfTheTokenRequest(): void
    {
        $secret = MockCrowdStrikeFalcon::secret(MockCrowdStrikeFalcon::READER);
        $this->client(MockCrowdStrikeFalcon::READER)->fetchDevices(static function (array $items): void {
        });

        self::assertGreaterThan(2, count($this->calls));
        self::assertStringContainsString('client_secret=' . rawurlencode($secret), (string) $this->calls[0]['body']);
        foreach ($this->calls as $index => $call) {
            self::assertStringNotContainsString($secret, $call['url']);
            self::assertStringNotContainsString($secret, implode(' ', $call['headers']));
            if ($index > 0) {
                self::assertStringNotContainsString($secret, (string) $call['body']);
            }
        }
    }

    public function testOnlyTheDocumentedReadOperationsAreCalled(): void
    {
        $client = $this->client(MockCrowdStrikeFalcon::READER, 2);
        $client->fetchDevices(static function (array $items): void {
        });
        $client->fetchAlerts('2026-01-01T00:00:00Z', static function (array $items): void {
        });

        $allowed = [];
        foreach (CrowdStrikeFalconClient::ENDPOINTS as [$method, $path]) {
            $allowed[] = $method . ' ' . $path;
        }
        $allowed[] = 'POST ' . CrowdStrikeFalconClient::TOKEN_PATH;
        foreach ($this->calls as $call) {
            $path = (string) parse_url($call['url'], PHP_URL_PATH);
            self::assertContains($call['method'] . ' ' . $path, $allowed);
        }
        // Une seule demande de jeton pour tout le passage.
        self::assertSame(1, count(array_filter(
            $this->calls,
            static fn (array $call): bool => str_ends_with($call['url'], CrowdStrikeFalconClient::TOKEN_PATH)
        )));
        // Seules requêtes POST : le jeton et la lecture des alertes par identifiant.
        $posts = array_values(array_unique(array_map(
            static fn (array $call): string => (string) parse_url($call['url'], PHP_URL_PATH),
            array_filter($this->calls, static fn (array $call): bool => $call['method'] === 'POST')
        )));
        sort($posts);
        self::assertSame(['/alerts/entities/alerts/v2', '/oauth2/token'], $posts);
    }

    public function testDevicesArePagedByOffsetAndTheirDetailsReadByIds(): void
    {
        $seen = [];
        $fetch = $this->client(MockCrowdStrikeFalcon::READER, 2)->fetchDevices(
            static function (array $items) use (&$seen): void {
                foreach ($items as $item) {
                    $seen[] = $item['device_id'];
                }
            }
        );

        self::assertTrue($fetch['complete']);
        self::assertSame('', $fetch['error']);
        self::assertSame(5, $fetch['items']);
        // Pages de 2 identifiants : 3 pages pour 5 postes.
        self::assertSame(3, $fetch['pages']);
        self::assertCount(5, array_unique($seen));
        $details = array_values(array_filter(
            $this->calls,
            static fn (array $call): bool => str_contains($call['url'], '/devices/entities/devices/v2?')
        ));
        self::assertCount(3, $details);
        // Format « multi » : ids répété.
        self::assertSame(2, substr_count($details[0]['url'], 'ids='));
    }

    public function testAlertsAreFilteredByDateSortedAndReadByCompositeIds(): void
    {
        $since = gmdate('Y-m-d\TH:i:s\Z', self::NOW - 30 * 86400);
        $read = [];
        $fetch = $this->client(MockCrowdStrikeFalcon::READER, 2)->fetchAlerts(
            $since,
            static function (array $items) use (&$read): void {
                foreach ($items as $item) {
                    $read[] = $item['created_timestamp'];
                }
            }
        );

        self::assertTrue($fetch['complete']);
        // L'alerte d'il y a 40 jours n'est pas lue.
        self::assertSame(3, $fetch['items']);
        $sorted = $read;
        sort($sorted);
        self::assertSame($sorted, $read);
        $query = (string) parse_url($this->calls[1]['url'], PHP_URL_QUERY);
        parse_str($query, $params);
        self::assertSame("created_timestamp:>='" . $since . "'", $params['filter'] ?? '');
        self::assertSame('created_timestamp|asc', $params['sort'] ?? '');
        $post = array_values(array_filter(
            $this->calls,
            static fn (array $call): bool => str_ends_with($call['url'], '/alerts/entities/alerts/v2')
        ));
        self::assertNotSame([], $post);
        $body = json_decode((string) $post[0]['body'], true);
        self::assertIsArray($body['composite_ids'] ?? null);
        self::assertSame('application/json', $post[0]['headers']['Content-Type'] ?? '');
    }

    public function testErrorsAreReturnedAsCodesWithoutException(): void
    {
        $refused = $this->client('inconnu')->testConnection();
        self::assertFalse($refused['ok']);
        self::assertSame(CrowdStrikeFalconClient::ERROR_UNAUTHORIZED, $refused['error']);
        self::assertSame(
            array_fill_keys(
                array_keys(CrowdStrikeFalconClient::PERMISSIONS),
                CrowdStrikeFalconClient::ERROR_UNAUTHORIZED
            ),
            $refused['checks']
        );
        // Une seule requête : la demande du jeton.
        self::assertCount(1, $this->calls);

        $this->calls = [];
        $noAlerts = $this->client(MockCrowdStrikeFalcon::NO_ALERTS)->testConnection();
        self::assertTrue($noAlerts['ok']);
        self::assertSame(CrowdStrikeFalconClient::ERROR_FORBIDDEN, $noAlerts['checks']['alerts']);
        self::assertNull($noAlerts['alerts']);

        $limited = $this->client(MockCrowdStrikeFalcon::RATE_LIMIT, 2)->fetchDevices(
            static function (array $items): void {
            }
        );
        self::assertFalse($limited['complete']);
        self::assertSame(CrowdStrikeFalconClient::ERROR_RATE_LIMITED, $limited['error']);
        self::assertSame(2, $limited['items']);

        $this->calls = [];
        $badCloud = $this->client(MockCrowdStrikeFalcon::READER, 0, null, 'mars')->testConnection();
        self::assertSame(CrowdStrikeFalconClient::ERROR_CLOUD, $badCloud['error']);
        self::assertSame([], $this->calls);
    }

    public function testInternalAddressAndServerErrorsAreMapped(): void
    {
        $client = new CrowdStrikeFalconClient(
            'eu-1',
            'x',
            'y',
            static fn (string $method, string $url, array $headers, ?string $body): array
                => ['status' => 0, 'body' => '', 'retry_after' => 0, 'error' => 'internal_address: refused'],
            CrowdStrikeFalconClient::TIMEOUT,
            static function (int $microseconds): void {
            }
        );
        self::assertSame(CrowdStrikeFalconClient::ERROR_INTERNAL, $client->authenticate());
        self::assertSame(CrowdStrikeFalconClient::ERROR_UNAVAILABLE, CrowdStrikeFalconClient::errorOf(503));
        self::assertSame(CrowdStrikeFalconClient::ERROR_RATE_LIMITED, CrowdStrikeFalconClient::errorOf(429));
        self::assertSame('', CrowdStrikeFalconClient::errorOf(201));
    }

    public function testCloudsAndTimeoutsAreNormalized(): void
    {
        self::assertSame('us-gov-1', CrowdStrikeFalconClient::normalizeCloud(' US-GOV-1 '));
        self::assertNull(CrowdStrikeFalconClient::normalizeCloud('https://evil.example'));
        self::assertSame('https://api.us-2.crowdstrike.com', CrowdStrikeFalconClient::baseUrl('us-2'));
        self::assertSame(CrowdStrikeFalconClient::TIMEOUT, CrowdStrikeFalconClient::normalizeTimeout('abc'));
        self::assertSame(CrowdStrikeFalconClient::MAX_TIMEOUT, CrowdStrikeFalconClient::normalizeTimeout('99999'));
        self::assertSame(CrowdStrikeFalconClient::MIN_TIMEOUT, CrowdStrikeFalconClient::normalizeTimeout(1));
    }
}
