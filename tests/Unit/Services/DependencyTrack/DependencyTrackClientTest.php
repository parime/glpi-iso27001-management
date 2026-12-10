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

namespace GlpiPlugin\Grcmanager\Tests\Services\DependencyTrack;

use GlpiPlugin\Grcmanager\Services\DependencyTrack\DependencyTrackClient;
use GlpiPlugin\Grcmanager\Tests\Mock\MockDependencyTrack;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1442 : client Dependency-Track contre le faux serveur (réponses réelles du laboratoire,
 * anonymisées). Lecture seule : uniquement des GET, clé dans l'en-tête, jamais dans l'adresse.
 */
final class DependencyTrackClientTest extends TestCase
{
    private MockDependencyTrack $mock;

    private function client(string $key = MockDependencyTrack::KEY): DependencyTrackClient
    {
        $this->mock = new MockDependencyTrack();

        return new DependencyTrackClient(
            MockDependencyTrack::BASE,
            $key,
            fn (string $method, string $url, array $headers): array => $this->mock->handle($method, $url, $headers)
        );
    }

    public function testConnectionReadsVersionTeamPermissionsAndProjectCount(): void
    {
        $result = $this->client()->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame('4.14.8', $result['version']);
        self::assertSame(3, $result['projects']);
        self::assertSame(['projects' => '', 'findings' => '', 'violations' => ''], $result['checks']);
        self::assertSame([], $result['extra']);
        self::assertSame(['GET'], array_values(array_unique(array_column($this->mock->calls, 'method'))));
        foreach ($this->mock->calls as $call) {
            self::assertStringNotContainsString(MockDependencyTrack::KEY, $call['url']);
            self::assertStringStartsWith('https://', $call['url']);
        }
        // /api/version est public : la clé n'y est pas envoyée.
        self::assertArrayNotHasKey('X-Api-Key', $this->mock->calls[0]['headers']);
        self::assertSame(MockDependencyTrack::KEY, $this->mock->calls[1]['headers']['X-Api-Key']);
    }

    public function testMissingPermissionAndWritePermissionsAreReported(): void
    {
        $client = $this->client();
        $this->mock->permissions = ['VIEW_PORTFOLIO', 'VIEW_VULNERABILITY', 'BOM_UPLOAD', 'PORTFOLIO_MANAGEMENT'];
        $result = $client->testConnection();

        self::assertTrue($result['ok']);
        self::assertSame(DependencyTrackClient::ERROR_FORBIDDEN, $result['checks']['violations']);
        self::assertSame(['BOM_UPLOAD', 'PORTFOLIO_MANAGEMENT'], $result['extra']);
    }

    public function testWrongKeyIsUnauthorizedAndUnreachableServerIsReported(): void
    {
        $result = $this->client('odt_mauvaise')->testConnection();
        self::assertFalse($result['ok']);
        self::assertSame(DependencyTrackClient::ERROR_UNAUTHORIZED, $result['error']);

        $client = $this->client();
        $this->mock->failures['/api/version'] = 0;
        self::assertSame(DependencyTrackClient::ERROR_UNREACHABLE, $client->testConnection()['error']);
    }

    public function testProjectsAreReadPageByPageUntilTheTotal(): void
    {
        $projects = $this->client()->projects();

        self::assertTrue($projects['complete']);
        self::assertSame('', $projects['error']);
        self::assertCount(3, $projects['items']);
        self::assertStringContainsString('excludeInactive=true', $this->mock->calls[0]['url']);
        self::assertStringContainsString('pageNumber=1', $this->mock->calls[0]['url']);
    }

    public function testFindingsAndViolationsIncludeSuppressedOnes(): void
    {
        $client = $this->client();
        $findings = $client->findings(MockDependencyTrack::PORTAIL);
        $violations = $client->violations(MockDependencyTrack::PORTAIL);

        self::assertCount(10, $findings['items']);
        self::assertCount(4, $violations['items']);
        self::assertSame(
            MockDependencyTrack::BASE . '/api/v1/finding/project/' . MockDependencyTrack::PORTAIL . '?suppressed=true',
            $this->mock->calls[0]['url']
        );
        self::assertStringContainsString('suppressed=true', $this->mock->calls[1]['url']);
    }

    public function testOnlyKnownPathsAndValidProjectIdentifiersAreCalled(): void
    {
        $client = $this->client();
        self::assertSame('', $client->url('delete'));
        self::assertSame('', $client->url('findings', '../../v1/user'));
        $result = $client->findings('pas-un-uuid');
        self::assertSame(DependencyTrackClient::ERROR_CONFIG, $result['error']);
        self::assertSame([], $this->mock->calls);
    }

    public function testStatusCodesMapToErrors(): void
    {
        self::assertSame('', DependencyTrackClient::errorOf(200));
        self::assertSame(DependencyTrackClient::ERROR_UNAUTHORIZED, DependencyTrackClient::errorOf(400));
        self::assertSame(DependencyTrackClient::ERROR_FORBIDDEN, DependencyTrackClient::errorOf(403));
        self::assertSame(DependencyTrackClient::ERROR_NOT_FOUND, DependencyTrackClient::errorOf(404));
        self::assertSame(DependencyTrackClient::ERROR_RATE_LIMITED, DependencyTrackClient::errorOf(429));
        self::assertSame(DependencyTrackClient::ERROR_UNAVAILABLE, DependencyTrackClient::errorOf(503));
        self::assertSame(DependencyTrackClient::ERROR_STATUS, DependencyTrackClient::errorOf(418));
        self::assertSame(30, DependencyTrackClient::normalizeTimeout('abc'));
        self::assertSame(5, DependencyTrackClient::normalizeTimeout('1'));
        self::assertSame(300, DependencyTrackClient::normalizeTimeout(9000));
    }
}
