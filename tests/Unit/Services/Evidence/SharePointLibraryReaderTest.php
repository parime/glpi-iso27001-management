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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Evidence;

use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Evidence\SharePointLibraryReader;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1449 : lecture d'une bibliothèque SharePoint par Graph, seulement en GET (hors jeton),
 * sans téléchargement : seuls les fichiers acceptés sont retenus.
 */
final class SharePointLibraryReaderTest extends TestCase
{
    private const TENANT = '11111111-2222-3333-4444-555555555555';
    private const CLIENT = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

    /** @var list<array{method: string, url: string}> */
    private array $calls = [];

    /**
     * @param list<array{status: int, body: string}> $responses
     */
    private function reader(array $responses): SharePointLibraryReader
    {
        return new SharePointLibraryReader(new EntraGraphClient(
            self::TENANT,
            self::CLIENT,
            'fictitious-secret',
            function (string $method, string $url) use (&$responses): array {
                $this->calls[] = ['method' => $method, 'url' => $url];
                if ($method === 'POST') {
                    return ['status' => 200, 'body' => '{"access_token":"t"}', 'retry_after' => 0];
                }

                return (array_shift($responses) ?? ['status' => 500, 'body' => '']) + ['retry_after' => 0];
            }
        ));
    }

    /**
     * @param array<string, mixed> $data
     * @return array{status: int, body: string}
     */
    private static function ok(array $data): array
    {
        return ['status' => 200, 'body' => (string) json_encode($data)];
    }

    /**
     * @param array<string, mixed> $facet
     * @return array<string, mixed>
     */
    private static function item(string $name, int $size, string $day, array $facet): array
    {
        return ['name' => $name, 'size' => $size, 'lastModifiedDateTime' => $day . 'T10:00:00Z'] + $facet;
    }

    public function testReadsOnlyFilesOfTheAllowedLibraryFolder(): void
    {
        $result = $this->reader([
            self::ok(['id' => 'contoso.sharepoint.com,aaa,bbb']),
            self::ok(['value' => [
                ['id' => 'b!other', 'name' => 'Archives'],
                ['id' => 'b!docs', 'name' => 'Documents'],
            ]]),
            self::ok(['value' => [
                self::item('Backup report.pdf', 1200, '2026-03-04', ['file' => []]),
                self::item('Sub', 0, '2026-03-06', ['folder' => ['childCount' => 1]]),
                self::item('tool.exe', 10, '2026-03-05', ['file' => []]),
                self::item('big.pdf', 999999, '2026-03-05', ['file' => []]),
            ]]),
        ])->read('https://contoso.sharepoint.com/sites/Quality', 'documents', 'Audits/2026', 5000);

        $this->assertSame('', $result['error']);
        $this->assertSame(['Backup report.pdf'], array_column($result['files'], 'name'));
        $this->assertSame(2, $result['ignored']);
        $gets = array_values(array_filter($this->calls, static fn (array $c): bool => $c['method'] !== 'POST'));
        $this->assertCount(3, $gets);
        foreach ($gets as $call) {
            $this->assertSame('GET', $call['method']);
            $this->assertStringStartsWith(EntraGraphClient::V1, $call['url']);
        }
        $this->assertStringContainsString('sites/contoso.sharepoint.com:/sites/Quality', $gets[0]['url']);
        $this->assertStringContainsString('drives/b!docs/root:/Audits/2026:/children', $gets[2]['url']);
    }

    public function testMissingLibraryOrRefusedAccessIsAnErrorCode(): void
    {
        $missing = $this->reader([
            self::ok(['id' => 'contoso.sharepoint.com,aaa,bbb']),
            self::ok(['value' => [['id' => 'b!docs', 'name' => 'Documents']]]),
        ])->read('https://contoso.sharepoint.com/sites/Quality', 'Evidence', '', 5000);
        $this->assertSame(SharePointLibraryReader::ERROR_LIBRARY, $missing['error']);

        $forbidden = $this->reader([['status' => 403, 'body' => '{}']])
            ->read('https://contoso.sharepoint.com/sites/Quality', 'Documents', '', 5000);
        $this->assertSame(EntraGraphClient::ERROR_FORBIDDEN, $forbidden['error']);

        $this->calls = [];
        $invalid = $this->reader([])->read('https://evil.example.com/sites/Q', 'Documents', '', 5000);
        $this->assertSame(EntraGraphClient::ERROR_INVALID, $invalid['error']);
        $this->assertSame([], $this->calls, 'Aucune requête pour une adresse refusée.');
    }

    /** @return list<array{status: int, body: string}> site puis bibliothèque */
    private static function library(): array
    {
        return [
            self::ok(['id' => 'contoso.sharepoint.com,aaa,bbb']),
            self::ok(['value' => [['id' => 'b!docs', 'name' => 'Documents']]]),
        ];
    }

    public function testTheNewestFileIsFoundOnTheLastPageOfALargeFolder(): void
    {
        $pages = [];
        for ($page = 1; $page <= 8; $page++) {
            $items = [];
            for ($i = 0; $i < 200; $i++) {
                $items[] = self::item("old-$page-$i.pdf", 10, '2025-01-01', ['file' => []]);
            }
            $next = ['@odata.nextLink' => EntraGraphClient::V1 . 'drives/b!docs/root/children?$skiptoken=' . $page];
            $pages[] = self::ok(['value' => $items] + $next);
        }
        // Une page peut être vide et suivie d'une autre.
        $pages[] = self::ok(['value' => [], '@odata.nextLink' => EntraGraphClient::V1 . 'drives/b!docs/last']);
        $pages[] = self::ok(['value' => [self::item('newest.pdf', 10, '2026-03-04', ['file' => []])]]);
        $result = $this->reader([...self::library(), ...$pages])
            ->read('https://contoso.sharepoint.com/sites/Quality', 'Documents', '', 5000);
        $this->assertSame('', $result['error']);
        $this->assertSame(['newest.pdf'], array_column($result['files'], 'name'));

        // Limite de pages atteinte, ou suite hors de Graph : une erreur, jamais un « plus récent » douteux.
        $limited = $this->reader([...self::library(), ...$pages])
            ->read('https://contoso.sharepoint.com/sites/Quality', 'Documents', '', 5000, 9);
        $this->assertSame(EntraGraphClient::ERROR_TOO_LARGE, $limited['error']);
        $this->assertSame([], $limited['files']);
        $elsewhere = $this->reader([
            ...self::library(),
            self::ok(['value' => [], '@odata.nextLink' => 'https://evil.example.com/next']),
        ])->read('https://contoso.sharepoint.com/sites/Quality', 'Documents', '', 5000);
        $this->assertSame(EntraGraphClient::ERROR_TOO_LARGE, $elsewhere['error']);
    }

    public function testOnlyTheProposedFileIsDownloaded(): void
    {
        $url = 'https://contoso.sharepoint.com/_layouts/15/download.aspx?tempauth=x';
        $item = self::item('Report #1 (é).pdf', 7, '2026-03-04', ['file' => []]) + [
            '@microsoft.graph.downloadUrl' => $url,
        ];
        $date = (new \DateTimeImmutable('2026-03-04T10:00:00Z'))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        $fetch = fn (array $responses, int $max = 5000): array => $this->reader([...self::library(), ...$responses])
            ->fetchFile(
                'https://contoso.sharepoint.com/sites/Quality',
                'Documents',
                'Audits/2026',
                'Report #1 (é).pdf',
                $date,
                $max
            );

        $this->assertSame(
            ['content' => 'content', 'error' => ''],
            $fetch([self::ok($item), ['status' => 200, 'body' => 'content']])
        );
        $this->assertStringContainsString(
            'drives/b!docs/root:/Audits/2026/Report%20%231%20%28%C3%A9%29.pdf?',
            $this->calls[3]['url']
        );
        $this->assertSame($url, $this->calls[4]['url']);

        $changed = ['lastModifiedDateTime' => '2026-03-05T10:00:00Z'] + $item;
        $this->assertSame(SharePointLibraryReader::ERROR_CHANGED, $fetch([self::ok($changed)])['error']);
        $this->assertSame(
            SharePointLibraryReader::ERROR_CHANGED,
            $fetch([['status' => 404, 'body' => '{}']])['error']
        );
        $malware = $item + ['malware' => ['description' => 'x']];
        $this->assertSame(SharePointLibraryReader::ERROR_MALWARE, $fetch([self::ok($malware)])['error']);
        $this->assertSame(SharePointLibraryReader::ERROR_FILE_SIZE, $fetch([self::ok($item)], 5)['error']);
        $this->assertSame(
            SharePointLibraryReader::ERROR_FILE_SIZE,
            $fetch([self::ok($item), ['status' => 200, 'body' => 'content too long']], 10)['error']
        );
        $this->assertSame(
            EntraGraphClient::ERROR_FORBIDDEN,
            $fetch([self::ok($item), ['status' => 403, 'body' => '']])['error']
        );
        $plain = ['@microsoft.graph.downloadUrl' => 'http://contoso.sharepoint.com/x'] + $item;
        $this->assertSame(EntraGraphClient::ERROR_INVALID, $fetch([self::ok($plain)])['error']);
    }
}
