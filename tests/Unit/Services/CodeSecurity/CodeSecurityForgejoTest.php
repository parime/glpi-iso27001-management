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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\CodeSecurity;

use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityClient;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1106 : lecture seule de Forgejo et de Gitea sur un faux serveur (aucun appel réseau), aux
 * réponses construites d'après le Swagger de l'API v1 (« repoGet », « issueListIssues », « getVersion »).
 * Données fictives ; le jeton est construit au moment du test.
 */
final class CodeSecurityForgejoTest extends TestCase
{
    private const SERVER = 'https://forgejo.example.test';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    private static function token(): string
    {
        return implode('-', ['jeton', 'fictif', 'forgejo']);
    }

    /**
     * @param array<string, array{0: int, 1: string}> $answers chemin (« ?page=n » pour les tickets) => [statut, corps]
     * @param list<string> $labels
     */
    private function client(
        array $answers,
        string $server = self::SERVER,
        array $labels = ['Kind/Security', 'sécurité']
    ): CodeSecurityClient {
        $this->calls = [];

        return new CodeSecurityClient(
            CodeSecurityClient::GITHUB_API,
            '',
            '',
            '',
            function (string $method, string $url, array $headers, ?string $body) use ($answers): array {
                $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
                $path = (string) parse_url($url, PHP_URL_PATH);
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $key = isset($query['page']) ? $path . '?page=' . $query['page'] : $path;
                [$status, $answer] = $answers[$key] ?? [404, '{"message":"The target couldn\'t be found."}'];

                return ['status' => $status, 'body' => $answer, 'retry_after' => 0];
            },
            $server,
            self::token(),
            $labels
        );
    }

    /**
     * @param list<string> $labels
     * @return array<string, mixed>
     */
    private static function issue(int $number, string $title, array $labels, string $state = 'open'): array
    {
        return [
            'id' => 100 + $number, 'number' => $number, 'title' => $title, 'state' => $state,
            'html_url' => self::SERVER . '/demo/shop/issues/' . $number,
            'created_at' => '2026-02-01T08:00:00Z', 'pull_request' => null,
            'labels' => array_map(static fn (string $name): array => ['id' => 1, 'name' => $name], $labels),
        ];
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    private static function shop(): array
    {
        return [
            '/api/v1/repos/demo/shop'               => [200, (string) json_encode([
                'id' => 2, 'full_name' => 'demo/shop', 'has_issues' => true,
                'html_url' => self::SERVER . '/demo/shop',
            ])],
            '/api/v1/repos/demo/shop/issues?page=1' => [200, (string) json_encode([
                self::issue(1, 'Update example-lib (CVE-2026-1106)', ['sécurité', 'Priority/High']),
                // Étiquette absente du dépôt : le serveur renvoie aussi les autres tickets.
                self::issue(2, 'Typo in the README', ['Kind/Documentation']),
                self::issue(3, 'Old fix', ['Kind/Security'], 'closed'),
                ['pull_request' => ['merged' => false]] + self::issue(4, 'Bump example-lib', ['Kind/Security']),
            ])],
            '/api/v1/repos/demo/shop/issues?page=2' => [200, '[]'],
        ];
    }

    public function testReadsOnlyTheOpenSecurityIssues(): void
    {
        $result = $this->client(self::shop())->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop');

        $this->assertTrue($result['complete']);
        $this->assertSame('', $result['error']);
        $this->assertFalse($result['truncated']);
        $this->assertSame([
            Rules::CATEGORY_DEPENDENCY => Rules::SCAN_UNAVAILABLE,
            Rules::CATEGORY_SECRET     => Rules::SCAN_UNAVAILABLE,
            Rules::CATEGORY_CODE       => Rules::SCAN_UNAVAILABLE,
            Rules::CATEGORY_ISSUE      => Rules::SCAN_OK,
        ], $result['scans']);
        $this->assertCount(1, $result['alerts']);
        $alert = $result['alerts'][0];
        $this->assertSame(Rules::CATEGORY_ISSUE, $alert['category']);
        $this->assertSame('1', $alert['key']);
        $this->assertSame(Rules::HIGH, $alert['severity']);
        $this->assertSame('CVE-2026-1106', $alert['reference']);
        $this->assertSame(self::SERVER . '/demo/shop/issues/1', $alert['url']);
        $this->assertSame('2026-02-01 08:00:00', $alert['detected']);
    }

    public function testRequestsAreReadOnlyWithTheTokenInAHeader(): void
    {
        $this->client(self::shop())->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop');

        $this->assertCount(3, $this->calls);
        foreach ($this->calls as $call) {
            $this->assertSame('GET', $call['method']);
            $this->assertNull($call['body']);
            $this->assertSame('token ' . self::token(), $call['headers']['Authorization']);
            $this->assertStringNotContainsString(self::token(), $call['url']);
            $path = (string) parse_url($call['url'], PHP_URL_PATH);
            $this->assertTrue(CodeSecurityClient::isForgejoReadPath($path), $path);
        }
        parse_str((string) parse_url($this->calls[1]['url'], PHP_URL_QUERY), $query);
        $this->assertSame('open', $query['state']);
        $this->assertSame('issues', $query['type']);
        $this->assertSame('Kind/Security,sécurité', $query['labels']);
        $this->assertSame((string) CodeSecurityClient::FORGEJO_PAGE, $query['limit']);
    }

    public function testMissingRepositoryOrDisabledIssues(): void
    {
        $client = $this->client([]);
        $result = $client->fetch(Rules::PROVIDER_FORGEJO, 'demo/missing');
        $this->assertTrue($result['complete']);
        $this->assertSame(Rules::SCAN_UNAVAILABLE, $result['scans'][Rules::CATEGORY_ISSUE]);
        $this->assertCount(1, $this->calls);

        $client = $this->client(['/api/v1/repos/demo/shop' => [200, '{"full_name":"demo/shop","has_issues":false}']]);
        $result = $client->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop');
        $this->assertTrue($result['complete']);
        $this->assertSame([], $result['alerts']);
        $this->assertSame(Rules::SCAN_UNAVAILABLE, $result['scans'][Rules::CATEGORY_ISSUE]);
        $this->assertCount(1, $this->calls);
    }

    public function testErrorsAndRefusedPaths(): void
    {
        $refused = $this->client(['/api/v1/repos/demo/shop' => [401, '{"message":"token is required"}']]);
        $result = $refused->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop');
        $this->assertFalse($result['complete']);
        $this->assertSame(CodeSecurityClient::ERROR_UNAUTHORIZED, $result['error']);

        $broken = $this->client(['/api/v1/repos/demo/shop' => [500, 'oops']]);
        $error = $broken->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop')['error'];
        $this->assertSame(CodeSecurityClient::ERROR_STATUS, $error);

        $invalid = $this->client(['/api/v1/repos/demo/shop' => [200, 'not json']]);
        $error = $invalid->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop')['error'];
        $this->assertSame(CodeSecurityClient::ERROR_INVALID, $error);

        $client = $this->client([]);
        foreach (['demo/../admin', 'demo/shop/extra', 'demo', 'demo/sh op'] as $path) {
            $error = $client->fetch(Rules::PROVIDER_FORGEJO, $path)['error'];
            $this->assertSame(CodeSecurityClient::ERROR_REFUSED, $error, $path);
        }
        $this->assertSame([], $this->calls);
        $this->assertFalse(CodeSecurityClient::isForgejoReadPath('/api/v1/admin/users'));
        $this->assertFalse(CodeSecurityClient::isForgejoReadPath('/api/v1/repos/demo/shop/contents'));
    }

    public function testSecondPageAndTruncation(): void
    {
        $page = static function (int $from): string {
            $rows = [];
            for ($i = $from; $i < $from + CodeSecurityClient::FORGEJO_PAGE; $i++) {
                $rows[] = self::issue($i, 'Issue ' . $i, ['Kind/Security']);
            }

            return (string) json_encode($rows);
        };
        $answers = self::shop();
        $answers['/api/v1/repos/demo/shop/issues?page=1'] = [200, $page(1)];
        $answers['/api/v1/repos/demo/shop/issues?page=2'] = [200, $page(51)];
        $result = $this->client($answers)->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop');

        $this->assertCount(CodeSecurityClient::PER_PAGE, $result['alerts']);
        $this->assertTrue($result['truncated']);
        $this->assertCount(1 + CodeSecurityClient::FORGEJO_MAX_PAGES, $this->calls);
    }

    public function testServerUnderASubPath(): void
    {
        $answers = [];
        foreach (self::shop() as $path => $answer) {
            $answers['/git' . $path] = $answer;
        }
        $result = $this->client($answers, 'https://192.0.2.10/git')->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop');
        $this->assertTrue($result['complete']);
        $this->assertCount(1, $result['alerts']);
        $this->assertStringStartsWith('https://192.0.2.10/git/api/v1/repos/demo/shop', $this->calls[0]['url']);
    }

    public function testConnectionTestReadsOnlyTheVersion(): void
    {
        $client = $this->client(['/api/v1/version' => [200, '{"version":"15.0.12+gitea-1.22.0"}']]);
        $this->assertSame([Rules::PROVIDER_FORGEJO => ''], $client->test());
        $this->assertSame('GET', $this->calls[0]['method']);
        $this->assertSame(self::SERVER . '/api/v1/version', $this->calls[0]['url']);
        $this->assertSame('token ' . self::token(), $this->calls[0]['headers']['Authorization']);

        $client = $this->client(['/api/v1/version' => [401, '{"message":"access token does not exist"}']]);
        $this->assertSame([Rules::PROVIDER_FORGEJO => CodeSecurityClient::ERROR_UNAUTHORIZED], $client->test());
    }

    public function testWithoutServerNothingIsCalled(): void
    {
        $client = $this->client([], '');
        $this->assertFalse($client->hasProvider(Rules::PROVIDER_FORGEJO));
        $error = $client->fetch(Rules::PROVIDER_FORGEJO, 'demo/shop')['error'];
        $this->assertSame(CodeSecurityClient::ERROR_CONFIG, $error);
        $this->assertSame([], $client->test());
        $this->assertSame([], $this->calls);
    }
}
