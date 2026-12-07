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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Access;

use GlpiPlugin\Grcmanager\Services\Access\MfaCoverageRules;
use GlpiPlugin\Grcmanager\Services\Access\OktaMfaClient;
use PHPUnit\Framework\TestCase;

/**
 * Issue #917 : lecture d'Okta par un faux serveur en mémoire (aucun appel réseau), bâti sur la
 * documentation officielle : GET /api/v1/users (pagination par l'en-tête Link rel="next"),
 * GET /api/v1/users/{userId}/factors (tableau de facteurs, champ status), jeton « SSWS », réponse 429
 * avec X-Rate-Limit-Reset (secondes depuis l'époque UTC). Données fictives (example.test).
 * Assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class OktaMfaClientTest extends TestCase
{
    private const DOMAIN = 'example.okta.com';
    private const TOKEN = 'jeton-okta-fictif';
    private const BASE = 'https://example.okta.com';

    /** @var list<array{method: string, url: string, headers: array<string, string>}> */
    private array $calls = [];

    /** @var list<int> */
    private array $slept = [];

    /**
     * Faux serveur : $routes associe une adresse à une liste de réponses successives.
     *
     * @param array<string, list<array<string, mixed>>> $routes
     */
    private function client(array $routes, string $token = self::TOKEN, string $domain = self::DOMAIN): OktaMfaClient
    {
        return new OktaMfaClient(
            $domain,
            $token,
            function (string $method, string $url, array $headers, ?string $body) use (&$routes): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers];
                $response = isset($routes[$url]) ? array_shift($routes[$url]) : null;

                return ($response ?? ['status' => 404, 'body' => '{}']) + ['retry_after' => 0, 'headers' => []];
            },
            function (int $seconds): void {
                $this->slept[] = $seconds;
            },
            static fn (): int => 1_000_000
        );
    }

    /**
     * Utilisateur au format de l'exemple de réponse de la documentation (id, status, profile.login,
     * profile.email).
     *
     * @return array<string, mixed>
     */
    private static function user(string $id, string $login, string $status = 'ACTIVE'): array
    {
        return ['id' => $id, 'status' => $status, 'profile' => ['login' => $login, 'email' => $login]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function factor(string $type, string $status = 'ACTIVE', string $provider = 'OKTA'): array
    {
        return [
            'id'         => 'fct' . md5($type . $status),
            'factorType' => $type,
            'provider'   => $provider,
            'status'     => $status,
        ];
    }

    /**
     * @param list<mixed> $body
     * @return array<string, mixed>
     */
    private static function json(array $body, string $link = ''): array
    {
        $headers = $link === '' ? [] : ['link' => $link];

        return ['status' => 200, 'body' => (string) json_encode($body), 'headers' => $headers];
    }

    public function testReadsEveryPageAndTheActiveFactorsWithTheTokenInTheHeaderOnly(): void
    {
        $next = self::BASE . '/api/v1/users?after=00u2&limit=200';
        $client = $this->client([
            self::BASE . '/api/v1/users?limit=200'      => [self::json(
                [self::user('00u1', 'ada.demo@example.test'), self::user('00u9', 'old.demo@example.test', 'SUSPENDED')],
                '<' . self::BASE . '/api/v1/users?limit=200>; rel="self", <' . $next . '>; rel="next"'
            )],
            $next                                        => [self::json(
                [self::user('00u2', 'bob.demo@example.test')],
                '<' . $next . '>; rel="self"'
            )],
            self::BASE . '/api/v1/users/00u1/factors'    => [self::json([
                self::factor('push'),
                self::factor('sms'),
                self::factor('token:software:totp', 'PENDING_ACTIVATION'),
            ])],
            self::BASE . '/api/v1/users/00u2/factors'    => [self::json([self::factor('sms')])],
        ]);

        $read = $client->readAccounts();
        self::assertSame('', $read['error']);
        self::assertTrue($read['complete']);
        self::assertCount(2, $read['rows'], 'Le compte suspendu est ignoré.');
        self::assertSame('ada.demo@example.test', $read['rows'][0]['account']);
        self::assertSame(['push', 'sms'], $read['rows'][0]['methods'], 'Seuls les facteurs ACTIVE comptent.');
        self::assertNull($read['rows'][0]['mfa']);
        self::assertNull($read['rows'][0]['admin']);
        self::assertSame(MfaCoverageRules::LEVEL_STRONG, MfaCoverageRules::level($read['rows'][0]['methods']));
        self::assertSame(MfaCoverageRules::LEVEL_WEAK, MfaCoverageRules::level($read['rows'][1]['methods']));
        self::assertSame('okta', $client->provider());

        self::assertCount(4, $this->calls, 'Pas de requête de facteurs pour le compte suspendu.');
        foreach ($this->calls as $call) {
            self::assertSame('GET', $call['method']);
            self::assertStringStartsWith(self::BASE . '/api/v1/users', $call['url']);
            self::assertSame('SSWS ' . self::TOKEN, $call['headers']['Authorization']);
            self::assertStringNotContainsString(self::TOKEN, $call['url']);
        }
    }

    public function testNextLinkToAnotherHostIsNotFollowed(): void
    {
        $read = $this->client([
            self::BASE . '/api/v1/users?limit=200' => [
                self::json([], '<https://attaquant.example.test/api/v1/users?after=x>; rel="next"'),
            ],
        ])->readAccounts();

        self::assertTrue($read['complete']);
        self::assertCount(1, $this->calls);
    }

    public function testTooManyUsersOnAClickReplaceNothing(): void
    {
        $users = [];
        for ($i = 0; $i <= OktaMfaClient::MAX_USERS; $i++) {
            $users[] = self::user('00u' . $i, 'user' . $i . '@example.test');
        }
        $read = $this->client([self::BASE . '/api/v1/users?limit=200' => [self::json($users)]])->readAccounts();

        self::assertSame(OktaMfaClient::ERROR_TOO_LARGE, $read['error']);
        self::assertFalse($read['complete']);
        self::assertSame([], $read['rows']);
        self::assertCount(1, $this->calls, 'Aucune requête de facteurs avant de savoir que tout tient.');
    }

    public function testRateLimitWaitsUntilTheResetOnlyForTheScheduledReading(): void
    {
        $limited = ['status' => 429, 'body' => '{}', 'headers' => ['x-rate-limit-reset' => '1000009']];
        $routes = [
            self::BASE . '/api/v1/users?limit=200'   => [
                $limited,
                self::json([self::user('00u1', 'ada.demo@example.test')]),
            ],
            self::BASE . '/api/v1/users/00u1/factors' => [self::json([self::factor('webauthn')])],
        ];

        $read = $this->client($routes)->readAccounts(true);
        self::assertSame('', $read['error']);
        self::assertSame([10], $this->slept, 'Attente jusqu\'à X-Rate-Limit-Reset (+1 s).');
        self::assertSame(['webauthn'], $read['rows'][0]['methods']);

        $this->slept = [];
        $click = $this->client($routes)->readAccounts();
        self::assertSame(OktaMfaClient::ERROR_RATE_LIMITED, $click['error']);
        self::assertSame([], $this->slept);
    }

    public function testErrorsAreCodesAndNothingIsSentWithoutConfiguration(): void
    {
        self::assertSame(
            OktaMfaClient::ERROR_UNAUTHORIZED,
            $this->client([self::BASE . '/api/v1/users?limit=200' => [['status' => 401, 'body' => '{}']]])
                ->readAccounts()['error']
        );
        self::assertSame(
            OktaMfaClient::ERROR_FORBIDDEN,
            $this->client([
                self::BASE . '/api/v1/users?limit=200'   => [self::json([self::user('00u1', 'ada.demo@example.test')])],
                self::BASE . '/api/v1/users/00u1/factors' => [['status' => 403, 'body' => '{}']],
            ])->readAccounts()['error']
        );
        self::assertSame(
            OktaMfaClient::ERROR_INVALID,
            $this->client([self::BASE . '/api/v1/users?limit=200' => [['status' => 200, 'body' => 'pas du json']]])
                ->readAccounts()['error']
        );

        $this->calls = [];
        self::assertSame(OktaMfaClient::ERROR_CONFIG, $this->client([], '')->readAccounts()['error']);
        self::assertSame(OktaMfaClient::ERROR_CONFIG, $this->client([], self::TOKEN, 'https://x/../')->test());
        self::assertSame([], $this->calls, 'Aucun appel sans jeton ni domaine valide.');
    }

    public function testConnectionTestSendsASingleRequest(): void
    {
        $client = $this->client([
            self::BASE . '/api/v1/users?limit=1' => [self::json([self::user('00u1', 'ada.demo@example.test')])],
        ]);

        self::assertSame('', $client->test());
        self::assertCount(1, $this->calls);
        self::assertSame(1, $client->requests());
    }

    public function testDomainsAreValidated(): void
    {
        self::assertTrue(OktaMfaClient::isValidDomain('example.okta.com'));
        self::assertTrue(OktaMfaClient::isValidDomain('login.example.test'));
        self::assertFalse(OktaMfaClient::isValidDomain('https://example.okta.com'));
        self::assertFalse(OktaMfaClient::isValidDomain('example.okta.com/api'));
        self::assertFalse(OktaMfaClient::isValidDomain(''));
    }
}
