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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Training;

use GlpiPlugin\Grcmanager\Services\Training\MantraClient;
use GlpiPlugin\Grcmanager\Services\Training\MantraRules;
use GlpiPlugin\Grcmanager\Tests\Mock\MockMantra;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1225 : client de l'API publique de Mantra contre le faux serveur en mémoire bâti sur la
 * spécification officielle (aucun appel réseau), et règles de correspondance. Assertions sur des
 * codes et des nombres, jamais sur des textes traduits.
 */
final class MantraClientTest extends TestCase
{
    private const BASE = 'https://api.example.test/v1';

    private MockMantra $mock;

    protected function setUp(): void
    {
        $this->mock = new MockMantra();
    }

    private function client(
        string $clientId = MockMantra::CLIENT,
        string $secret = MockMantra::SECRET,
        int $company = 0
    ): MantraClient {
        $mock = $this->mock;

        return new MantraClient(
            self::BASE,
            $clientId,
            $secret,
            $company,
            static function (string $method, string $url, array $headers, ?string $body) use ($mock): array {
                $parts = parse_url($url);
                $query = [];
                parse_str((string) ($parts['query'] ?? ''), $query);

                return $mock->handle($method, (string) $parts['path'], $query, $headers, $body);
            }
        );
    }

    public function testTokenThenReadOnlyCallsOnDocumentedRoutes(): void
    {
        $client = $this->client();
        $lessons = $client->fetchAll('lessons', ['language' => 'fr']);
        $users = $client->fetchAll('users');
        $progress = $client->fetchAll('progress');
        $simulations = $client->fetchAll('simulations');

        self::assertSame(MockMantra::COMPANY, $client->company());
        self::assertTrue($lessons['complete']);
        self::assertCount(2, $lessons['items']);
        self::assertSame(80, (int) $lessons['meta']['min_score_to_pass']);
        self::assertCount(4, $users['items']);
        self::assertCount(7, $progress['items']);
        self::assertCount(5, $simulations['items']);
        // Un seul jeton par client, puis uniquement des lectures.
        $methods = array_column($this->mock->calls, 'method');
        self::assertSame(['POST'], array_values(array_unique(array_slice($methods, 0, 1))));
        self::assertSame(['GET'], array_values(array_unique(array_slice($methods, 1))));
        $tokens = array_filter($this->mock->calls, static fn (array $c): bool => $c['path'] === '/v1/token');
        self::assertCount(1, $tokens);
        foreach (array_slice($this->mock->calls, 1) as $call) {
            self::assertStringStartsWith('/v1/companies/' . MockMantra::COMPANY . '/', $call['path']);
            self::assertSame((string) MantraClient::PAGE_SIZE, (string) $call['query']['page_size']);
        }
    }

    public function testPaginationReadsEveryPage(): void
    {
        $client = $this->client();
        self::assertSame('', $client->authenticate());
        $page = $client->page('progress', ['page' => '1', 'page_size' => '10']);
        self::assertSame(7, $page['total']);
        self::assertSame(1, $page['pages']);
        // page_size ramené à 10 au minimum (documenté) : une seule page.
        $page = $client->page('progress', ['page' => '1', 'page_size' => '1']);
        self::assertCount(7, $page['items']);
    }

    public function testErrors(): void
    {
        self::assertSame(MantraClient::ERROR_UNAUTHORIZED, $this->client('autre', 'autre')->authenticate());
        self::assertSame(MantraClient::ERROR_CONFIG, $this->client('', '')->authenticate());
        // Plusieurs sociétés sans réglage : à choisir.
        $multi = $this->client(MockMantra::MULTI_CLIENT);
        self::assertSame(MantraClient::ERROR_COMPANY, $multi->authenticate());
        self::assertSame([MockMantra::COMPANY, MockMantra::OTHER_COMPANY], $multi->companies());
        $chosen = $this->client(MockMantra::MULTI_CLIENT, MockMantra::SECRET, MockMantra::OTHER_COMPANY);
        self::assertSame('', $chosen->authenticate());
        // Société réglée hors du jeton.
        $outside = $this->client(MockMantra::CLIENT, MockMantra::SECRET, 9999);
        self::assertSame(MantraClient::ERROR_COMPANY, $outside->authenticate());
        // Société sans données de sensibilisation : 404 documenté, les simulations restent lisibles.
        $nodata = $this->client(MockMantra::NODATA_CLIENT);
        self::assertSame(MantraClient::ERROR_NOT_FOUND, $nodata->fetchAll('users')['error']);
        self::assertFalse($nodata->fetchAll('users')['complete']);
        self::assertSame('', $nodata->fetchAll('simulations')['error']);
        $status = static fn (int $code): array => ['status' => $code, 'body' => '', 'retry_after' => 0];
        self::assertSame(MantraClient::ERROR_UNAVAILABLE, MantraClient::errorOf($status(503)));
        self::assertSame(MantraClient::ERROR_UNREACHABLE, MantraClient::errorOf($status(0)));
    }

    public function testConnectionTestCountsOnly(): void
    {
        $test = $this->client()->testConnection();
        self::assertTrue($test['ok']);
        self::assertSame(4, $test['users']);
        self::assertSame(5, $test['simulations']);
        self::assertSame('', $test['warning']);
        $failed = $this->client('autre', 'autre')->testConnection();
        self::assertFalse($failed['ok']);
        self::assertSame(MantraClient::ERROR_UNAUTHORIZED, $failed['error']);
    }

    public function testSecretNeverInUrls(): void
    {
        $this->client()->fetchAll('users');
        foreach ($this->mock->calls as $call) {
            self::assertStringNotContainsString(MockMantra::SECRET, $call['path'] . json_encode($call['query']));
        }
    }

    public function testParticipationMapping(): void
    {
        $finished = MantraRules::participation([
            'status' => 'finished', 'score' => 95, 'completion_date' => '2026-03-04',
        ]);
        self::assertSame(['completed', '2026-03-04', 'passed', 95.0], array_values((array) $finished));
        $viewed = MantraRules::participation([
            'status' => 'viewed', 'score' => 40.5, 'completion_date' => '2026-03-04T10:00:00Z',
        ]);
        self::assertSame(['completed', '2026-03-04', 'failed', 40.5], array_values((array) $viewed));
        foreach (['ongoing', 'not_started', 'not_available_in_user_language'] as $status) {
            $pending = MantraRules::participation(['status' => $status, 'score' => 50]);
            self::assertSame('pending', $pending['completion_status'] ?? null);
        }
        self::assertNull(MantraRules::participation(['status' => 'not_subscribed']));
        self::assertNull(MantraRules::participation(['status' => 'unknown']));
    }

    public function testSimulationsGroupedByMonth(): void
    {
        $months = MantraRules::groupByMonth([
            ['user' => ['email' => 'a@example.test'], 'template' => ['name' => 'PHPUNIT-T1'],
                'sent_date' => '2026-03-02T09:00:00Z',
                'open_date' => '2026-03-02T09:10:00Z', 'click_date' => null, 'reported_date' => '2026-03-02T09:20:00Z',
                'user_was_compromised' => false],
            ['user' => ['email' => 'b@example.test'], 'template' => ['name' => 'PHPUNIT-T2'],
                'sent_date' => '2026-03-01',
                'click_date' => '2026-03-01', 'user_was_compromised' => true],
            ['user' => ['email' => 'c@example.test'], 'sent_date' => '2026-04-01'],
            ['user' => ['email' => ''], 'sent_date' => '2026-04-01'],
            ['user' => ['email' => 'd@example.test'], 'sent_date' => 'illisible'],
        ]);
        self::assertSame(['2026-03', '2026-04'], array_keys($months));
        self::assertSame('2026-03-01', $months['2026-03']['first']);
        self::assertSame(['PHPUNIT-T1', 'PHPUNIT-T2'], $months['2026-03']['templates']);
        self::assertSame(['a@example.test', '1', '1', '0', '0', '1', '2026-03-02'], $months['2026-03']['rows'][0]);
        self::assertSame(['b@example.test', '1', '0', '1', '1', '0', '2026-03-01'], $months['2026-03']['rows'][1]);
        self::assertCount(1, $months['2026-04']['rows']);
        self::assertSame(
            MantraRules::fingerprint($months['2026-03']['rows']),
            MantraRules::fingerprint(array_reverse($months['2026-03']['rows']))
        );
    }

    public function testSettings(): void
    {
        self::assertSame(MantraRules::DEFAULT_BASE_URL, MantraRules::normalizeBaseUrl(''));
        $normalized = MantraRules::normalizeBaseUrl(' https://API.example.test/v1/ ');
        self::assertSame('https://api.example.test/v1', $normalized);
        self::assertNull(MantraRules::normalizeBaseUrl('http://api.example.test/v1'));
        self::assertSame('http://10.0.0.5:8098/v1', MantraRules::normalizeBaseUrl('http://10.0.0.5:8098/v1', true));
        self::assertNull(MantraRules::normalizeBaseUrl('https://user:pass@api.example.test/v1'));
        self::assertNull(MantraRules::normalizeBaseUrl('https://api.example.test/v1?x=1'));
        self::assertSame(0, MantraRules::normalizeCompanyId('abc'));
        self::assertSame(12, MantraRules::normalizeCompanyId(' 12 '));
        self::assertSame(86400, MantraRules::normalizeFrequency('123'));
        self::assertSame(3600, MantraRules::normalizeFrequency('3600'));
        self::assertSame(MantraClient::TIMEOUT, MantraClient::normalizeTimeout(''));
        self::assertSame(MantraClient::MAX_TIMEOUT, MantraClient::normalizeTimeout('9999'));
        self::assertSame('fr', MantraRules::language('fr_FR'));
        self::assertSame('en', MantraRules::language(''));
        self::assertSame(50.0, MantraRules::completionRate(1, 2));
        self::assertNull(MantraRules::completionRate(0, 0));
        self::assertSame(7, MantraRules::chooseCompany(0, [7]));
        self::assertSame(0, MantraRules::chooseCompany(0, [7, 8]));
        self::assertSame(8, MantraRules::chooseCompany(8, [7, 8]));
    }
}
