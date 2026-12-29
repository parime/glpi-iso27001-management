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

use GlpiPlugin\Grcmanager\Services\Incident\TrendVisionOneClient;
use GlpiPlugin\Grcmanager\Tests\Mock\MockTrendVisionOne;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1918 : client Trend Vision One contre la fausse API (en mémoire, aucun appel réseau).
 * Dates calculées depuis une heure fixe. Assertions sur des codes et des nombres.
 */
final class TrendVisionOneClientTest extends TestCase
{
    /** Heure de référence fixe des données fictives (15/06/2026 12:00 UTC). */
    private const NOW = 1781524800;

    private const SINCE = '2026-05-16T12:00:00Z';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /** @var list<int> */
    private array $sleeps = [];

    private function client(
        string $key,
        int $pageSize = 0,
        string $region = MockTrendVisionOne::REGION
    ): TrendVisionOneClient {
        $mock = new MockTrendVisionOne(self::NOW, $pageSize);

        return $this->clientFor(
            static fn (string $method, string $url, array $headers): array => $mock->handle($method, $url, $headers),
            $key,
            $region
        );
    }

    private function clientFor(
        \Closure $answer,
        string $key = MockTrendVisionOne::READER,
        string $region = MockTrendVisionOne::REGION
    ): TrendVisionOneClient {
        return new TrendVisionOneClient(
            $region,
            $key,
            function (string $method, string $url, array $headers, ?string $body) use ($answer): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

                return $answer($method, $url, $headers);
            },
            TrendVisionOneClient::TIMEOUT,
            function (int $microseconds): void {
                $this->sleeps[] = $microseconds;
            }
        );
    }

    /** Client dont chaque réponse est 200 avec ce corps. */
    private function answering(string $body): TrendVisionOneClient
    {
        return $this->clientFor(static fn (): array => ['status' => 200, 'body' => $body, 'retry_after' => 0]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function read(TrendVisionOneClient $client, string $list, ?int $maxPages = null): array
    {
        $items = [];
        $onItems = static function (array $page) use (&$items): void {
            $items = array_merge($items, $page);
        };
        $max = $maxPages ?? TrendVisionOneClient::MAX_PAGES[$list];
        $fetch = $list === 'alerts'
            ? $client->fetchAlerts(self::SINCE, $onItems, $max)
            : $client->fetchEndpoints($onItems, $max);

        return [$fetch, $items];
    }

    public function testConnectionCountsBothListsInTheChosenRegion(): void
    {
        $result = $this->client(MockTrendVisionOne::READER, 2)->testConnection(self::SINCE);

        self::assertTrue($result['ok']);
        self::assertSame('', $result['error']);
        // totalCount : tous les éléments, quelle que soit la page.
        self::assertSame(5, $result['endpoints']);
        self::assertSame(3, $result['alerts']);
        self::assertSame(['endpoints' => '', 'alerts' => ''], $result['checks']);
        self::assertCount(2, $this->calls);
    }

    public function testOnlyTheTwoDocumentedReadingsAreCalledAndTheKeyStaysInTheHeader(): void
    {
        $client = $this->client(MockTrendVisionOne::READER, 2);
        $this->read($client, 'endpoints');
        $this->read($client, 'alerts');

        self::assertCount(5, $this->calls);
        foreach ($this->calls as $call) {
            self::assertSame('GET', $call['method']);
            self::assertNull($call['body']);
            self::assertSame(MockTrendVisionOne::HOST, parse_url($call['url'], PHP_URL_HOST));
            self::assertContains(parse_url($call['url'], PHP_URL_PATH), TrendVisionOneClient::ENDPOINTS);
            self::assertStringNotContainsString(MockTrendVisionOne::READER, $call['url']);
            self::assertSame('Bearer ' . MockTrendVisionOne::READER, $call['headers']['Authorization']);
        }
        // Un appel par seconde au plus : une attente avant chaque appel sauf le premier.
        self::assertCount(4, $this->sleeps);
    }

    public function testAlertsAreReadFromTheGivenDateOldestFirst(): void
    {
        [$fetch, $items] = $this->read($this->client(MockTrendVisionOne::READER, 2), 'alerts');

        self::assertTrue($fetch['complete']);
        self::assertSame(3, $fetch['items']);
        self::assertSame(2, $fetch['pages']);
        $dates = array_column($items, 'createdDateTime');
        $sorted = $dates;
        sort($sorted);
        self::assertSame($sorted, $dates);

        $query = [];
        parse_str((string) parse_url($this->calls[0]['url'], PHP_URL_QUERY), $query);
        self::assertSame(self::SINCE, $query['startDateTime'] ?? '');
        self::assertSame('createdDateTime', $query['dateTimeTarget'] ?? '');
        self::assertSame('createdDateTime asc', $query['orderBy'] ?? '');
        self::assertSame('200', $query['top'] ?? '');
    }

    public function testPageLimitStopsWithoutErrorAndIsNotComplete(): void
    {
        [$fetch, $items] = $this->read($this->client(MockTrendVisionOne::READER, 2), 'endpoints', 1);

        self::assertFalse($fetch['complete']);
        self::assertSame('', $fetch['error']);
        self::assertCount(2, $items);
    }

    public function testNextLinkToAnotherHostOrAlreadyReadIsNeverFollowed(): void
    {
        [$fetch] = $this->read($this->client(MockTrendVisionOne::EVIL, 2), 'endpoints');
        self::assertSame(TrendVisionOneClient::ERROR_NEXT_LINK, $fetch['error']);
        self::assertFalse($fetch['complete']);
        self::assertCount(1, $this->calls);

        // Première page puis « même page » (jeton de départ) deux fois : arrêt, pas de boucle.
        $this->calls = [];
        [$fetch] = $this->read($this->client(MockTrendVisionOne::LOOP, 2), 'endpoints');
        self::assertSame(TrendVisionOneClient::ERROR_NEXT_LINK, $fetch['error']);
        self::assertLessThanOrEqual(3, count($this->calls));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function forbiddenLinks(): array
    {
        $path = '/v3.0/endpointSecurity/endpoints?skipToken=a';

        return [
            'http'               => ['http://' . MockTrendVisionOne::HOST . $path],
            'autre région'       => ['https://api.xdr.trendmicro.com' . $path],
            'hôte en suffixe'    => ['https://' . MockTrendVisionOne::HOST . '.evil.example.test' . $path],
            'identifiants'       => ['https://' . MockTrendVisionOne::HOST . '@evil.example.test' . $path],
            'utilisateur'        => ['https://user:pw@' . MockTrendVisionOne::HOST . $path],
            'autre port'         => ['https://' . MockTrendVisionOne::HOST . ':8443' . $path],
            'autre chemin'       => ['https://' . MockTrendVisionOne::HOST . '/v3.0/workbench/alerts?skipToken=a'],
            'adresse relative'   => [$path],
            'sans paramètre'     => ['https://' . MockTrendVisionOne::HOST . '/v3.0/endpointSecurity/endpoints'],
            'retour à la ligne'  => ['https://' . MockTrendVisionOne::HOST . $path . "\r\nX-Injection: 1"],
        ];
    }

    #[DataProvider('forbiddenLinks')]
    public function testForbiddenNextLinkStopsTheReading(string $link): void
    {
        [$fetch] = $this->read(
            $this->answering((string) json_encode(['items' => [['agentGuid' => 'a']], 'nextLink' => $link])),
            'endpoints'
        );

        self::assertSame(TrendVisionOneClient::ERROR_NEXT_LINK, $fetch['error']);
        self::assertSame(1, $fetch['items']);
        self::assertCount(1, $this->calls);
    }

    public function testErrorsAreReportedByList(): void
    {
        $denied = $this->client(MockTrendVisionOne::NO_ENDPOINTS)->testConnection(self::SINCE);
        self::assertTrue($denied['ok']);
        self::assertNull($denied['endpoints']);
        self::assertSame(TrendVisionOneClient::ERROR_FORBIDDEN, $denied['error']);
        self::assertSame(
            ['endpoints' => TrendVisionOneClient::ERROR_FORBIDDEN, 'alerts' => ''],
            $denied['checks']
        );

        // Clé refusée : un seul appel, l'autre liste ne répondrait pas mieux.
        $this->calls = [];
        $unknown = $this->client('unknown-key')->testConnection(self::SINCE);
        self::assertFalse($unknown['ok']);
        self::assertSame(TrendVisionOneClient::ERROR_UNAUTHORIZED, $unknown['error']);
        self::assertCount(1, $this->calls);

        [$fetch, $items] = $this->read($this->client(MockTrendVisionOne::RATE_LIMIT, 2), 'endpoints');
        self::assertSame(TrendVisionOneClient::ERROR_RATE_LIMITED, $fetch['error']);
        self::assertFalse($fetch['complete']);
        self::assertCount(2, $items);
    }

    public function testNothingIsSentWithoutAValidKeyOrRegion(): void
    {
        foreach (['', "key\r\nX-Injection: 1", 'clé accentuée'] as $key) {
            [$fetch] = $this->read($this->client($key), 'alerts');
            self::assertSame(TrendVisionOneClient::ERROR_UNAUTHORIZED, $fetch['error']);
        }
        [$fetch] = $this->read($this->client(MockTrendVisionOne::READER, 0, 'evil.example.test'), 'alerts');
        self::assertSame(TrendVisionOneClient::ERROR_REGION, $fetch['error']);
        self::assertSame([], $this->calls);
    }

    public function testUnexpectedOrOversizedAnswersAreRefused(): void
    {
        foreach (['', '<html></html>', '[]', '{"items":"x"}'] as $body) {
            [$fetch] = $this->read($this->answering($body), 'alerts');
            self::assertSame(TrendVisionOneClient::ERROR_INVALID, $fetch['error'], $body);
        }
        [$fetch] = $this->read(
            $this->answering(str_repeat(' ', TrendVisionOneClient::MAX_BODY + 1)),
            'alerts'
        );
        self::assertSame(TrendVisionOneClient::ERROR_TOO_LARGE, $fetch['error']);
    }

    public function testRegionsAreAClosedListOfTrendHosts(): void
    {
        self::assertSame('jp', TrendVisionOneClient::normalizeRegion(' JP '));
        self::assertNull(TrendVisionOneClient::normalizeRegion('mars'));
        self::assertNull(TrendVisionOneClient::normalizeRegion(null));
        self::assertArrayHasKey(TrendVisionOneClient::DEFAULT_REGION, TrendVisionOneClient::REGIONS);
        foreach (TrendVisionOneClient::REGIONS as $host) {
            self::assertMatchesRegularExpression(
                '/^api\.([a-z]+\.)?xdr\.trendmicro\.(com|co\.jp)$/',
                $host
            );
        }
    }

    public function testTimeoutIsBounded(): void
    {
        self::assertSame(TrendVisionOneClient::TIMEOUT, TrendVisionOneClient::normalizeTimeout(''));
        self::assertSame(TrendVisionOneClient::MIN_TIMEOUT, TrendVisionOneClient::normalizeTimeout('1'));
        self::assertSame(TrendVisionOneClient::MAX_TIMEOUT, TrendVisionOneClient::normalizeTimeout(9999));
        self::assertSame(45, TrendVisionOneClient::normalizeTimeout('45'));
    }
}
