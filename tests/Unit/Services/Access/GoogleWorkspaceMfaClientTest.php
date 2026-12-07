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

use GlpiPlugin\Grcmanager\Services\Access\GoogleMfaConfig;
use GlpiPlugin\Grcmanager\Services\Access\GoogleWorkspaceMfaClient;
use GlpiPlugin\Grcmanager\Services\Access\MfaCoverageRules;
use GlpiPlugin\Grcmanager\Services\Access\RetryBudget;
use PHPUnit\Framework\TestCase;

/**
 * Issue #917 : lecture de Google Workspace par un faux serveur en mémoire (aucun appel réseau), bâti
 * sur la documentation officielle : jeton par assertion JWT RS256 (iss, scope, aud, iat, exp, sub)
 * envoyée en POST à https://oauth2.googleapis.com/token, puis users.list (customer, pageToken,
 * nextPageToken, champs isEnrolledIn2Sv, isEnforcedIn2Sv, isAdmin, isDelegatedAdmin, suspended).
 * La clé RSA est générée pour le test. Données fictives (example.test).
 */
final class GoogleWorkspaceMfaClientTest extends TestCase
{
    private const ACCOUNT = 'grc-reader@example-project.iam.gserviceaccount.test';
    private const ADMIN = 'admin@example.test';
    private const TOKEN = 'jeton-google-fictif';

    private static string $privateKey = '';
    private static string $publicKey = '';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /** @var list<int> */
    private array $slept = [];

    public static function setUpBeforeClass(): void
    {
        if (!function_exists('openssl_pkey_new')) {
            return;
        }
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false) {
            return;
        }
        openssl_pkey_export($key, $pem);
        self::$privateKey = (string) $pem;
        self::$publicKey = (string) (openssl_pkey_get_details($key)['key'] ?? '');
    }

    protected function setUp(): void
    {
        if (self::$privateKey === '') {
            self::markTestSkipped('Extension openssl absente.');
        }
    }

    /**
     * @param list<array<string, mixed>> $pages réponses successives de users.list
     */
    private function client(array $pages, int $tokenStatus = 200, ?string $key = null): GoogleWorkspaceMfaClient
    {
        return new GoogleWorkspaceMfaClient(
            self::ACCOUNT,
            $key ?? self::$privateKey,
            self::ADMIN,
            'my_customer',
            function (string $method, string $url, array $headers, ?string $body) use (&$pages, $tokenStatus): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
                if ($method === 'POST') {
                    return [
                        'status'      => $tokenStatus,
                        'body'        => $tokenStatus === 200
                            ? '{"access_token":"' . self::TOKEN . '","token_type":"Bearer","expires_in":3600}'
                            : '{"error":"invalid_grant"}',
                        'retry_after' => 0,
                    ];
                }

                return (array_shift($pages) ?? ['status' => 500, 'body' => '']) + ['retry_after' => 0];
            },
            function (int $seconds): void {
                $this->slept[] = $seconds;
            },
            static fn (): int => 1_700_000_000
        );
    }

    /**
     * @param list<array<string, mixed>> $users
     * @return array<string, mixed>
     */
    private static function page(array $users, ?string $next = null): array
    {
        $body = ['kind' => 'admin#directory#users', 'users' => $users];
        if ($next !== null) {
            $body['nextPageToken'] = $next;
        }

        return ['status' => 200, 'body' => (string) json_encode($body)];
    }

    public function testSignedAssertionThenEveryPageWithTheTokenInTheHeaderOnly(): void
    {
        $result = $this->client([
            self::page([
                ['primaryEmail' => 'ada.demo@example.test', 'isEnrolledIn2Sv' => true, 'isEnforcedIn2Sv' => true,
                    'isAdmin' => true, 'isDelegatedAdmin' => false, 'suspended' => false],
                ['primaryEmail' => 'old.demo@example.test', 'isEnrolledIn2Sv' => false, 'suspended' => true],
            ], 'page-2'),
            self::page([
                ['primaryEmail' => 'bob.demo@example.test', 'isEnrolledIn2Sv' => false, 'isEnforcedIn2Sv' => false,
                    'isAdmin' => false, 'isDelegatedAdmin' => true, 'suspended' => false],
            ]),
        ])->readAccounts();

        self::assertSame('', $result['error']);
        self::assertTrue($result['complete']);
        self::assertCount(2, $result['rows'], 'Le compte suspendu est ignoré.');
        self::assertSame([GoogleWorkspaceMfaClient::METHOD_2SV], $result['rows'][0]['methods']);
        self::assertTrue($result['rows'][0]['mfa']);
        self::assertTrue($result['rows'][0]['admin']);
        self::assertTrue($result['rows'][1]['admin'], 'Un administrateur délégué compte comme administrateur.');
        self::assertFalse($result['rows'][1]['mfa']);
        self::assertSame(1, $result['notes']['not_enforced']);
        self::assertSame(
            MfaCoverageRules::LEVEL_STRONG,
            MfaCoverageRules::level($result['rows'][0]['methods'], (bool) $result['rows'][0]['mfa'])
        );
        self::assertSame(MfaCoverageRules::LEVEL_NONE, MfaCoverageRules::level($result['rows'][1]['methods'], false));

        self::assertCount(3, $this->calls);
        // Demande de jeton : assertion JWT signée RS256, revendications documentées.
        self::assertSame('POST', $this->calls[0]['method']);
        self::assertSame(GoogleWorkspaceMfaClient::TOKEN_URL, $this->calls[0]['url']);
        parse_str((string) $this->calls[0]['body'], $form);
        self::assertSame(GoogleWorkspaceMfaClient::GRANT_TYPE, $form['grant_type']);
        [$header, $claims, $signature] = explode('.', (string) $form['assertion']);
        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT'], json_decode(self::decode($header), true));
        $claims64 = $claims;
        $claims = json_decode(self::decode($claims), true);
        self::assertSame(self::ACCOUNT, $claims['iss']);
        self::assertSame(self::ADMIN, $claims['sub']);
        self::assertSame(GoogleWorkspaceMfaClient::SCOPE, $claims['scope']);
        self::assertSame(GoogleWorkspaceMfaClient::TOKEN_URL, $claims['aud']);
        self::assertSame(3600, $claims['exp'] - $claims['iat']);
        $signed = $header . '.' . $claims64;
        self::assertSame(1, openssl_verify($signed, self::decode($signature), self::$publicKey, OPENSSL_ALGO_SHA256));
        // Lecture : GET, jeton dans l'en-tête seulement, page suivante par pageToken.
        foreach (array_slice($this->calls, 1) as $call) {
            self::assertSame('GET', $call['method']);
            self::assertStringStartsWith(GoogleWorkspaceMfaClient::USERS_URL . '?customer=my_customer', $call['url']);
            self::assertSame('Bearer ' . self::TOKEN, $call['headers']['Authorization']);
        }
        self::assertStringContainsString('pageToken=page-2', $this->calls[2]['url']);
        foreach ($this->calls as $call) {
            self::assertStringNotContainsString(self::TOKEN, $call['url']);
            self::assertStringNotContainsString('PRIVATE KEY', (string) $call['body']);
        }
    }

    public function testRateLimitWaitsOnlyForTheScheduledReading(): void
    {
        $limited = ['status' => 403, 'body' => '{"error":{"errors":[{"reason":"userRateLimitExceeded"}]}}'];
        $ok = self::page([['primaryEmail' => 'ada.demo@example.test', 'isEnrolledIn2Sv' => true]]);

        $read = $this->client([$limited, $limited, $ok])->readAccounts(true);
        self::assertSame('', $read['error']);
        self::assertSame([1, 2], $this->slept, 'Attente exponentielle 1, 2… secondes.');

        $this->slept = [];
        self::assertSame(
            GoogleWorkspaceMfaClient::ERROR_RATE_LIMITED,
            $this->client([['status' => 429, 'body' => '']])->readAccounts()['error']
        );
        self::assertSame([], $this->slept);
        // Un 403 sans raison de limite est un refus.
        self::assertSame(
            GoogleWorkspaceMfaClient::ERROR_FORBIDDEN,
            $this->client([['status' => 403, 'body' => '{"error":{"errors":[{"reason":"forbidden"}]}}']])
                ->readAccounts()['error']
        );
    }

    public function testErrorsAreCodesWithoutException(): void
    {
        self::assertSame(GoogleWorkspaceMfaClient::ERROR_UNAUTHORIZED, $this->client([], 400)->readAccounts()['error']);
        self::assertSame(
            GoogleWorkspaceMfaClient::ERROR_INVALID,
            $this->client([['status' => 200, 'body' => 'x']])->readAccounts()['error']
        );

        $this->calls = [];
        self::assertSame(GoogleWorkspaceMfaClient::ERROR_KEY, $this->client([], 200, 'pas une clé')->test());
        self::assertSame([], $this->calls, 'Aucun appel avec une clé illisible.');
        $none = new GoogleWorkspaceMfaClient('', '', '', 'my_customer', static fn (): array => []);
        self::assertSame(GoogleWorkspaceMfaClient::ERROR_CONFIG, $none->readAccounts()['error']);
    }

    public function testConnectionTestRequestsATokenAndOneAccount(): void
    {
        $client = $this->client([self::page([])]);

        self::assertSame('', $client->test());
        self::assertCount(2, $this->calls);
        self::assertStringContainsString('maxResults=1', $this->calls[1]['url']);
    }

    public function testServiceAccountKeyIsParsed(): void
    {
        $json = (string) json_encode([
            'type'         => 'service_account',
            'client_email' => self::ACCOUNT,
            'private_key'  => self::$privateKey,
            'client_id'    => '123456789',
        ]);
        $key = GoogleMfaConfig::parseKey($json);
        self::assertSame(['client_email' => self::ACCOUNT, 'private_key' => self::$privateKey], $key);
        self::assertNull(GoogleMfaConfig::parseKey('{"client_email":"x"}'));
        self::assertNull(GoogleMfaConfig::parseKey('pas du json'));
        self::assertTrue(GoogleWorkspaceMfaClient::isValidCustomer('my_customer'));
        self::assertTrue(GoogleWorkspaceMfaClient::isValidCustomer('C01abc23d'));
        self::assertFalse(GoogleWorkspaceMfaClient::isValidCustomer('C01&x=1'));
    }

    public function testRetryBudgetLimits(): void
    {
        $slept = [];
        $budget = new RetryBudget(5, static function (int $s) use (&$slept): void {
            $slept[] = $s;
        });
        self::assertTrue($budget->wait(3, 1));
        self::assertFalse($budget->wait(3, 2), 'Budget dépassé.');
        self::assertFalse($budget->wait(1, RetryBudget::MAX_ATTEMPTS + 1), 'Trop d\'essais.');
        self::assertSame([3], $slept);
        self::assertSame(2, $budget->remaining());
        self::assertFalse(RetryBudget::none()->wait(1, 1));
        self::assertSame([1, 2, 4, 8, 16, 16], array_map([RetryBudget::class, 'backoff'], [1, 2, 3, 4, 5, 6]));
    }

    private static function decode(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/') . str_repeat('=', (4 - strlen($part) % 4) % 4));
    }
}
