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

use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Access\MfaCoverageRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #852 : lecture d'Entra ID par un faux Microsoft Graph (en mémoire, aucun appel réseau).
 * Assertions sur des codes et des nombres, jamais sur des textes traduits.
 */
final class EntraGraphClientTest extends TestCase
{
    private const TENANT = 'exemple.onmicrosoft.com';
    private const CLIENT = '11111111-2222-3333-4444-555555555555';
    private const SECRET = 'secret-fictif';
    private const TOKEN = 'jeton-fictif';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /**
     * @param list<array{status: int, body: string}> $pages réponses successives du rapport
     */
    private function client(array $pages, int $tokenStatus = 200, string $secret = self::SECRET): EntraGraphClient
    {
        return new EntraGraphClient(
            self::TENANT,
            self::CLIENT,
            $secret,
            function (string $method, string $url, array $headers, ?string $body) use (&$pages, $tokenStatus): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
                if ($method === 'POST') {
                    return [
                        'status'      => $tokenStatus,
                        'body'        => $tokenStatus === 200 ? '{"access_token":"' . self::TOKEN . '"}' : '{}',
                        'retry_after' => 0,
                    ];
                }
                $page = array_shift($pages) ?? ['status' => 500, 'body' => ''];

                return $page + ['retry_after' => 0];
            }
        );
    }

    /**
     * @param list<array<string, mixed>> $value
     */
    private static function page(array $value, ?string $next = null): array
    {
        $body = ['value' => $value];
        if ($next !== null) {
            $body['@odata.nextLink'] = $next;
        }

        return ['status' => 200, 'body' => (string) json_encode($body)];
    }

    public function testReadsEveryPageWithTheTokenInTheHeaderOnly(): void
    {
        $result = $this->client([
            self::page(
                [['userPrincipalName' => 'a.demo@exemple.test', 'methodsRegistered' => ['fido2']]],
                EntraGraphClient::REPORT_URL . '?$skiptoken=page2'
            ),
            self::page([['userPrincipalName' => 'b.demo@exemple.test', 'methodsRegistered' => []]]),
        ])->fetchRegistrationDetails();

        self::assertSame('', $result['error']);
        self::assertTrue($result['complete']);
        self::assertSame(2, $result['pages']);
        self::assertCount(2, $result['items']);

        self::assertCount(3, $this->calls);
        self::assertSame('POST', $this->calls[0]['method']);
        self::assertStringStartsWith(EntraGraphClient::LOGIN_BASE . self::TENANT . '/', $this->calls[0]['url']);
        self::assertStringContainsString('grant_type=client_credentials', (string) $this->calls[0]['body']);
        foreach (array_slice($this->calls, 1) as $call) {
            self::assertSame('GET', $call['method']);
            self::assertStringStartsWith(EntraGraphClient::REPORT_URL, $call['url']);
            self::assertSame('Bearer ' . self::TOKEN, $call['headers']['Authorization']);
            self::assertNull($call['body']);
        }
        foreach ($this->calls as $call) {
            self::assertStringNotContainsString(self::SECRET, $call['url']);
            self::assertStringNotContainsString(self::TOKEN, $call['url']);
        }
    }

    public function testNextLinkToAnotherHostIsNotFollowed(): void
    {
        $result = $this->client([
            self::page([['userPrincipalName' => 'a.demo@exemple.test']], 'https://attaquant.example.test/steal'),
        ])->fetchRegistrationDetails();

        self::assertTrue($result['complete']);
        self::assertSame(1, $result['pages']);
        self::assertCount(2, $this->calls);
    }

    public function testPageLimitLeavesTheReadIncomplete(): void
    {
        $loop = self::page([['userPrincipalName' => 'a.demo@exemple.test']], EntraGraphClient::REPORT_URL . '?n');
        $result = $this->client([$loop, $loop, $loop])->fetchRegistrationDetails(2);

        self::assertFalse($result['complete']);
        self::assertSame('', $result['error']);
        self::assertSame(2, $result['pages']);
    }

    public function testErrorsAreCodesWithoutException(): void
    {
        self::assertSame(
            EntraGraphClient::ERROR_UNAUTHORIZED,
            $this->client([], 400)->fetchRegistrationDetails()['error']
        );
        self::assertSame(
            EntraGraphClient::ERROR_FORBIDDEN,
            $this->client([['status' => 403, 'body' => '']])->fetchRegistrationDetails()['error']
        );
        self::assertSame(
            EntraGraphClient::ERROR_RATE_LIMITED,
            $this->client([['status' => 429, 'body' => '']])->fetchRegistrationDetails()['error']
        );
        self::assertSame(
            EntraGraphClient::ERROR_INVALID,
            $this->client([['status' => 200, 'body' => 'not json']])->fetchRegistrationDetails()['error']
        );
        self::assertSame(EntraGraphClient::ERROR_UNREACHABLE, EntraGraphClient::errorOf(0));

        $this->calls = [];
        self::assertSame(
            EntraGraphClient::ERROR_CONFIG,
            $this->client([], 200, '')->fetchRegistrationDetails()['error']
        );
        self::assertSame([], $this->calls, 'Aucun appel sans secret.');
    }

    public function testIdentifiersAreValidated(): void
    {
        self::assertTrue(EntraGraphClient::isValidTenant('exemple.onmicrosoft.com'));
        self::assertTrue(EntraGraphClient::isValidTenant(self::CLIENT));
        self::assertFalse(EntraGraphClient::isValidTenant('exemple/../x'));
        self::assertFalse(EntraGraphClient::isValidTenant(''));
        self::assertTrue(EntraGraphClient::isValidClientId(self::CLIENT));
        self::assertFalse(EntraGraphClient::isValidClientId('exemple.onmicrosoft.com'));
    }

    public function testRowsUseTheCsvImportShape(): void
    {
        $rows = EntraGraphClient::rows([
            [
                'userPrincipalName' => 'a.demo@exemple.test',
                'methodsRegistered' => ['microsoftAuthenticatorPush', 'mobilePhone'],
                'isMfaRegistered'   => true,
                'isAdmin'           => true,
            ],
            ['userPrincipalName' => 'b.demo@exemple.test', 'methodsRegistered' => ['mobilePhone']],
            ['userPrincipalName' => '', 'methodsRegistered' => ['fido2']],
            ['methodsRegistered' => 'not a list'],
        ]);

        self::assertCount(2, $rows);
        self::assertSame('a.demo@exemple.test', $rows[0]['email']);
        self::assertTrue($rows[0]['admin']);
        self::assertTrue($rows[0]['mfa']);
        self::assertNull($rows[1]['admin']);
        self::assertNull($rows[1]['remote']);
        self::assertSame(MfaCoverageRules::LEVEL_STRONG, MfaCoverageRules::level($rows[0]['methods']));
        self::assertSame(MfaCoverageRules::LEVEL_WEAK, MfaCoverageRules::level($rows[1]['methods']));
    }
    /**
     * #917 : la tâche automatique attend le délai de Retry-After sur une réponse 429 puis redemande
     * la même page (https://learn.microsoft.com/en-us/graph/throttling) ; sur clic, aucune attente.
     */
    public function testScheduledReadingWaitsRetryAfterThenRetriesTheSamePage(): void
    {
        $responses = [
            ['status' => 429, 'body' => '', 'retry_after' => 7],
            ['status' => 200, 'retry_after' => 0, 'body' => (string) json_encode(['value' => [
                ['userPrincipalName' => 'a.demo@example.test', 'methodsRegistered' => ['fido2']],
            ]])],
        ];
        $urls = [];
        $slept = [];
        $transport = static function (string $method, string $url) use (&$responses, &$urls): array {
            if ($method === 'POST') {
                return ['status' => 200, 'body' => '{"access_token":"' . self::TOKEN . '"}', 'retry_after' => 0];
            }
            $urls[] = $url;

            return array_shift($responses) ?? ['status' => 500, 'body' => '', 'retry_after' => 0];
        };
        $sleep = static function (int $seconds) use (&$slept): void {
            $slept[] = $seconds;
        };
        $transport = \Closure::fromCallable($transport);
        $client = new EntraGraphClient(self::TENANT, self::CLIENT, self::SECRET, $transport, $sleep);

        $read = $client->readAccounts(true);
        self::assertSame('', $read['error']);
        self::assertTrue($read['complete']);
        self::assertCount(1, $read['rows']);
        self::assertSame([7], $slept);
        self::assertSame([EntraGraphClient::REPORT_URL, EntraGraphClient::REPORT_URL], $urls);

        // Sur clic : pas d'attente, code « trop de requêtes ».
        $responses = [['status' => 429, 'body' => '', 'retry_after' => 7]];
        $slept = [];
        $click = new EntraGraphClient(self::TENANT, self::CLIENT, self::SECRET, $transport, $sleep);
        $read = $click->readAccounts();
        self::assertSame(EntraGraphClient::ERROR_RATE_LIMITED, $read['error']);
        self::assertFalse($read['complete']);
        self::assertSame([], $read['rows']);
        self::assertSame([], $slept);
    }

    public function testReadAccountsReportsAnIncompleteReadAsTooLarge(): void
    {
        $loop = self::page([['userPrincipalName' => 'a.demo@example.test']], EntraGraphClient::REPORT_URL . '?n');
        $read = $this->client(array_fill(0, EntraGraphClient::MAX_PAGES + 1, $loop))->readAccounts();

        self::assertSame(EntraGraphClient::ERROR_TOO_LARGE, $read['error']);
        self::assertSame([], $read['rows']);
        self::assertSame('entra', $this->client([])->provider());
    }

    /**
     * #1086 : sans licence Microsoft Entra ID P1/P2, Graph répond par l'erreur documentée
     * « Authentication_RequestFromNonPremiumTenantOrB2CTenant », corps repris de
     * https://learn.microsoft.com/en-us/troubleshoot/entra/entra-id/users-groups-entra-apis/b2c-or-tenant-premium-license-sign-in-activities
     * (le statut n'y est pas donné : 403 et 400 ici, le code du corps fait foi).
     */
    public function testMissingPremiumLicenceIsReportedAsSuch(): void
    {
        $body = (string) json_encode(['error' => [
            'code'       => EntraGraphClient::NON_PREMIUM_CODE,
            'message'    => "Neither tenant is B2C or tenant doesn't have premium license",
            'innerError' => [
                'date' => '2021-03-04T07:53:51', 'request-id' => 'a0a074e6', 'client-request-id' => 'a0a074e6',
            ],
        ]]);
        foreach ([403, 400] as $status) {
            $read = $this->client([['status' => $status, 'body' => $body]])->readAccounts();
            self::assertSame(EntraGraphClient::ERROR_LICENSE, $read['error']);
            self::assertSame([], $read['rows']);
            self::assertFalse($read['complete']);
        }
        // Un autre refus reste un refus de permission.
        $denied = (string) json_encode(['error' => ['code' => 'Authorization_RequestDenied', 'message' => 'x']]);
        self::assertSame(
            EntraGraphClient::ERROR_FORBIDDEN,
            $this->client([['status' => 403, 'body' => $denied]])->readAccounts()['error']
        );
        self::assertSame('', EntraGraphClient::graphErrorCode('not json'));
    }

    public function testPrerequisitesAreCheckedOnePagePerRequest(): void
    {
        $licence = (string) json_encode(['error' => ['code' => EntraGraphClient::NON_PREMIUM_CODE]]);
        $client = $this->client([
            ['status' => 403, 'body' => $licence],
            self::page([['verifiedDomains' => [['name' => 'exemple.test']]]]),
            ['status' => 403, 'body' => ''],
            self::page([['id' => 'u1']], EntraGraphClient::V1 . 'users?$skiptoken=x'),
            self::page([]),
        ]);
        $checks = $client->checkPrerequisites();
        self::assertSame(
            [
                'mfa_report' => 'license_required', 'organization' => '', 'sites' => 'forbidden', 'users' => '',
                'groups' => '',
            ],
            $checks
        );
        $gets = array_values(array_filter($this->calls, static fn (array $c): bool => $c['method'] === 'GET'));
        self::assertCount(5, $gets, 'Une seule page par prérequis.');
        self::assertSame(EntraGraphClient::V1 . 'sites/getAllSites', $gets[2]['url']);

        $this->calls = [];
        $refused = $this->client([], 401)->checkPrerequisites();
        self::assertSame([EntraGraphClient::ERROR_UNAUTHORIZED], array_values(array_unique($refused)));
        self::assertCount(1, $this->calls, 'Jeton refusé : aucune autre requête.');
    }

    public function testFetchEntityReadsOneObject(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => '{"id":"u1","userPrincipalName":"a@exemple.test","userType":"Member"}'],
            ['status' => 404, 'body' => ''],
        ]);
        $found = $client->fetchEntity(EntraGraphClient::V1 . 'users/u1?$select=id,userPrincipalName,mail,userType');
        self::assertSame(['', 'a@exemple.test'], [$found['error'], $found['item']['userPrincipalName'] ?? '']);
        $missing = $client->fetchEntity(EntraGraphClient::V1 . 'users/u2');
        self::assertSame(EntraGraphClient::ERROR_NOT_FOUND, $missing['error']);
        $elsewhere = $client->fetchEntity('https://ailleurs.test/v1.0/users/u3');
        self::assertSame(EntraGraphClient::ERROR_INVALID, $elsewhere['error']);
    }

    /**
     * Issue #839 : prérequis d'Intune (Graph) et de Defender for Endpoint (autre jeton, autre hôte),
     * vérifiés seulement pour les fonctions demandées, une page chacun.
     */
    public function testEndpointPrerequisitesUseTheirOwnApi(): void
    {
        $disabled = (string) json_encode(['error' => ['code' => EntraGraphClient::DEFENDER_DISABLED_CODE]]);
        $client = $this->client([
            ['status' => 403, 'body' => ''],
            ['status' => 403, 'body' => $disabled],
            self::page([]),
        ]);
        $checks = $client->checkPrerequisites(['intune', 'defender']);
        self::assertSame(
            [
                'intune_devices' => 'forbidden', 'defender_machines' => 'license_required',
                'defender_vulnerabilities' => '',
            ],
            $checks
        );
        $posts = array_values(array_filter($this->calls, static fn (array $c): bool => $c['method'] === 'POST'));
        self::assertCount(2, $posts, 'Un jeton Graph, un jeton Defender.');
        self::assertStringContainsString(
            'scope=' . rawurlencode(EntraGraphClient::DEFENDER_SCOPE),
            (string) $posts[1]['body']
        );
        $gets = array_values(array_filter($this->calls, static fn (array $c): bool => $c['method'] === 'GET'));
        self::assertSame(EntraGraphClient::INTUNE_DEVICES_URL, $gets[0]['url']);
        self::assertSame(EntraGraphClient::DEFENDER_API . 'machines?$top=1', $gets[1]['url']);
        self::assertArrayNotHasKey('mfa_report', $checks, 'Fonctions non demandées : non vérifiées.');
    }
}
