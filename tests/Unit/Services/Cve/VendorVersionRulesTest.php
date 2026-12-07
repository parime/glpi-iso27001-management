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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Cve;

use GlpiPlugin\Grcmanager\Services\Cve\VendorVersionRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1350 : réponses fictives (versions 900.x, dates de 2099).
 * - Chrome : forme des publications de l'API VersionHistory
 *   (https://developer.chrome.com/docs/web-platform/versionhistory/reference) : `releases[]` avec
 *   `name`, `serving.startTime` (RFC 3339), `fraction`, `version`.
 * - Edge : forme de la liste `https://edgeupdates.microsoft.com/api/products/stable` (adresse
 *   citée par https://learn.microsoft.com/microsoft-edge/webview2/how-to/set-preview-channel) :
 *   tableau de produits `Product`, `Releases[]` avec `Platform`, `ProductVersion`, `PublishedTime`.
 */
final class VendorVersionRulesTest extends TestCase
{
    private const TODAY = '2099-03-01';

    public function testChromeUrlAsksForFullyRolledOutStableReleasesOfTheLast45Days(): void
    {
        $url = (string) VendorVersionRules::chromeUrl(VendorVersionRules::WINDOWS, self::TODAY);

        $this->assertStringStartsWith(
            'https://versionhistory.googleapis.com/v1/chrome/platforms/win/channels/stable/versions/all/releases?',
            $url
        );
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('fraction=1,starttime>2099-01-15T00:00:00Z', $query['filter']);
        $this->assertSame('starttime desc', $query['order_by']);
        foreach (['mac', 'linux'] as $platform) {
            $url = (string) VendorVersionRules::chromeUrl($platform, self::TODAY);
            $this->assertStringContainsString('/platforms/' . $platform . '/', $url);
        }
        $this->assertNull(VendorVersionRules::chromeUrl('android', self::TODAY));
        $this->assertNull(VendorVersionRules::chromeUrl('win', 'demain'));
    }

    public function testChromeReferenceIsTheLatestFullRolloutDatedFromItsFirstFullRollout(): void
    {
        $response = ['releases' => [
            self::chromeRelease('win', '900.0.1000.20', '2099-02-20T19:00:00.123456Z'),
            self::chromeRelease('win', '900.0.1000.20', '2099-02-18T10:00:00Z'),
            self::chromeRelease('win', '900.0.1000.10', '2099-02-10T10:00:00Z'),
        ]];

        $this->assertSame(
            ['ok' => true, 'reason' => '', 'version' => '900.0.1000.20', 'released' => '2099-02-18'],
            VendorVersionRules::parseChrome($response, VendorVersionRules::WINDOWS, self::TODAY)
        );
    }

    public function testChromeWithoutReleaseIsStale(): void
    {
        // Sans publication correspondant au filtre, l'API renvoie un objet vide.
        $this->assertSame('stale', VendorVersionRules::parseChrome([], 'linux', self::TODAY)['reason']);
        $old = ['releases' => [self::chromeRelease('linux', '900.0.1.1', '2099-01-10T00:00:00Z')]];
        $result = VendorVersionRules::parseChrome($old, 'linux', self::TODAY);
        $this->assertFalse($result['ok']);
        $this->assertSame('stale', $result['reason']);
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function unexpectedChromeResponses(): iterable
    {
        $good = self::chromeRelease('win', '900.0.1000.20', '2099-02-20T19:00:00Z');
        yield 'pas un objet' => ['texte'];
        yield 'releases pas une liste' => [['releases' => ['a' => $good]]];
        yield 'version libre' => [['releases' => [['version' => 'latest'] + $good]]];
        $mac = self::chromeRelease('mac', '900.0.1000.20', '2099-02-20T19:00:00Z');
        yield 'autre plateforme' => [['releases' => [$mac]]];
        yield 'déploiement partiel' => [['releases' => [['fraction' => 0.5] + $good]]];
        yield 'date illisible' => [['releases' => [['serving' => ['startTime' => '20/02/2099']] + $good]]];
        yield 'date impossible' => [['releases' => [['serving' => ['startTime' => '2099-02-30T00:00:00Z']] + $good]]];
        yield 'sans serving' => [['releases' => [array_diff_key($good, ['serving' => true])]]];
    }

    #[DataProvider('unexpectedChromeResponses')]
    public function testUnexpectedChromeResponseIsRejected(mixed $response): void
    {
        $this->assertSame(
            ['ok' => false, 'reason' => 'unexpected', 'version' => '', 'released' => ''],
            VendorVersionRules::parseChrome($response, VendorVersionRules::WINDOWS, self::TODAY)
        );
    }

    public function testEdgeReferenceByPlatformIgnoresMobileAndOtherChannels(): void
    {
        $response = [
            ['Product' => 'Beta', 'Releases' => [self::edgeRelease('Windows', '999.0.1.1', '2099-02-27T08:00:00')]],
            ['Product' => 'Stable', 'Releases' => [
                self::edgeRelease('Windows', '900.0.500.10', '2099-02-01T08:00:00'),
                self::edgeRelease('Windows', '900.0.500.61', '2099-02-25T10:21:00'),
                self::edgeRelease('Windows', '900.0.500.61', '2099-02-24T09:57:00'),
                self::edgeRelease('MacOS', '900.0.500.61', '2099-02-23T21:29:00'),
                self::edgeRelease('iOS', '901.0.1.1', '2099-02-27T02:01:00'),
                self::edgeRelease('Android', '901.0.1.1', '2099-02-27T03:09:00'),
            ]],
        ];

        $result = VendorVersionRules::parseEdge($response, self::TODAY);

        $this->assertTrue($result['ok']);
        $this->assertSame(
            ['ok' => true, 'reason' => '', 'version' => '900.0.500.61', 'released' => '2099-02-24'],
            $result['platforms']['windows']
        );
        $this->assertSame('2099-02-23', $result['platforms']['mac']['released']);
        // Aucune publication Linux dans la liste : pas de référence.
        $this->assertSame('stale', $result['platforms']['linux']['reason']);
    }

    public function testEdgePlatformOlderThan45DaysIsRejected(): void
    {
        $response = [['Product' => 'Stable', 'Releases' => [
            self::edgeRelease('Linux', '900.0.1.1', '2099-01-14T23:59:00'),
            self::edgeRelease('Windows', '900.0.1.1', '2099-01-15T00:00:00'),
        ]]];

        $result = VendorVersionRules::parseEdge($response, self::TODAY);

        $this->assertSame('stale', $result['platforms']['linux']['reason']);
        $this->assertTrue($result['platforms']['windows']['ok']);
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function unexpectedEdgeResponses(): iterable
    {
        $good = self::edgeRelease('Windows', '900.0.500.61', '2099-02-25T10:21:00');
        yield 'objet au lieu d\'un tableau' => [['Product' => 'Stable', 'Releases' => [$good]]];
        yield 'pas de canal stable' => [[['Product' => 'Beta', 'Releases' => [$good]]]];
        yield 'produit sans nom' => [[['Releases' => [$good]]]];
        yield 'version libre' => [[['Product' => 'Stable', 'Releases' => [['ProductVersion' => 'latest'] + $good]]]];
        $zoned = ['PublishedTime' => '2099-02-25T10:21:00Z'] + $good;
        yield 'date avec fuseau' => [[['Product' => 'Stable', 'Releases' => [$zoned]]]];
        $withoutPlatform = array_diff_key($good, ['Platform' => true]);
        yield 'plateforme absente' => [[['Product' => 'Stable', 'Releases' => [$withoutPlatform]]]];
    }

    #[DataProvider('unexpectedEdgeResponses')]
    public function testUnexpectedEdgeResponseIsRejected(mixed $response): void
    {
        $this->assertSame(
            ['ok' => false, 'reason' => 'unexpected', 'platforms' => []],
            VendorVersionRules::parseEdge($response, self::TODAY)
        );
    }

    public function testProductsAndPlatforms(): void
    {
        $this->assertSame('chrome', VendorVersionRules::productForPrefix('cpe:2.3:a:google:chrome'));
        $this->assertSame('edge', VendorVersionRules::productForPrefix('cpe:2.3:a:microsoft:edge_chromium'));
        $this->assertSame('edge', VendorVersionRules::productForPrefix(' CPE:2.3:A:MICROSOFT:EDGE '));
        $this->assertNull(VendorVersionRules::productForPrefix('cpe:2.3:a:mozilla:firefox'));

        $this->assertSame('windows', VendorVersionRules::platformForFamily('windows-server'));
        $this->assertSame('linux', VendorVersionRules::platformForFamily('debian'));
        $this->assertSame('mac', VendorVersionRules::platformForFamily('macos'));
        $this->assertNull(VendorVersionRules::platformForFamily('esxi'));
        $this->assertNull(VendorVersionRules::platformForFamily(''));
    }

    public function testCompareVersions(): void
    {
        $this->assertSame(1, VendorVersionRules::compare('900.0.1000.20', '900.0.1000.9'));
        $this->assertSame(0, VendorVersionRules::compare('900', '900.0.0.0'));
        $this->assertSame(-1, VendorVersionRules::compare('9.10', '10.1'));
        $this->assertNull(VendorVersionRules::compare('900.0-beta', '900.0'));
        $this->assertNull(VendorVersionRules::compare('', '1'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function chromeRelease(string $platform, string $version, string $start): array
    {
        return [
            'name'          => "chrome/platforms/$platform/channels/stable/versions/$version/releases/1700000000",
            'serving'       => ['startTime' => $start],
            'fraction'      => 1,
            'version'       => $version,
            'fractionGroup' => '1',
            'pinnable'      => true,
            'rolloutData'   => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function edgeRelease(string $platform, string $version, string $published): array
    {
        return [
            'ReleaseId'          => 1,
            'Platform'           => $platform,
            'Architecture'       => 'x64',
            'CVEs'               => ['CVE-2099-0001'],
            'SeverityLevel'      => 'Critical',
            'ProductVersion'     => $version,
            'Artifacts'          => [],
            'PublishedTime'      => $published,
            'ExpectedExpiryDate' => '2100-01-01T00:00:00',
        ];
    }
}
