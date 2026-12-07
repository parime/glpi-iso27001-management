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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\AttackSurface;

use GlpiPlugin\Grcmanager\Services\AttackSurface\AttackSurfaceRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #856 : règles pures de la surface d'attaque externe. Réponse crt.sh fictive bâtie sur les
 * champs réellement reçus (issuer_ca_id, issuer_name, common_name, name_value, id, not_before,
 * not_after, serial_number, result_count), exports Shodan et Censys fictifs bâtis sur leur
 * documentation officielle ; domaines et adresses réservés à la documentation. Assertions sur des
 * codes, jamais sur des textes.
 */
final class AttackSurfaceRulesTest extends TestCase
{
    private static function fixture(string $name): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/attack-surface/' . $name);
    }

    public function testDomainAndHostNormalisation(): void
    {
        $this->assertSame('example.test', Rules::normalizeDomain(' Example.TEST. '));
        $this->assertNull(Rules::normalizeDomain('https://example.test'));
        $this->assertNull(Rules::normalizeDomain('user@example.test'));
        $this->assertNull(Rules::normalizeDomain('localhost'));

        $wildcard = null;
        $this->assertSame('example.test', Rules::normalizeHost('*.example.test', $wildcard));
        $this->assertTrue($wildcard);
        $this->assertSame('vpn.example.test', Rules::normalizeHost('VPN.Example.Test.', $wildcard));
        $this->assertFalse($wildcard);
        $this->assertNull(Rules::normalizeHost('user@example.test'));
        $this->assertNull(Rules::normalizeHost('192.0.2.10'));
        $this->assertNull(Rules::normalizeHost('Test Intermediate - example.test'));

        $this->assertTrue(Rules::belongsTo('vpn.example.test', 'example.test'));
        $this->assertTrue(Rules::belongsTo('example.test', 'example.test'));
        $this->assertFalse(Rules::belongsTo('m.otherexample.test', 'example.test'));
    }

    public function testCrtShUrlSendsOnlyTheDomain(): void
    {
        $url = Rules::crtShUrl('example.test');
        $this->assertSame('https://crt.sh/?q=%25.example.test&output=json&deduplicate=Y', $url);
    }

    public function testCrtShAnswerIsGroupedByName(): void
    {
        $parsed = Rules::parseCrtSh(self::fixture('crtsh-example-test.json'), 'example.test');
        $this->assertSame(Rules::STATUS_OK, $parsed['status']);
        $this->assertFalse($parsed['truncated']);
        $this->assertSame(
            ['example.test', 'old-intranet.example.test', 'vpn.example.test', 'www.example.test'],
            array_keys($parsed['hosts'])
        );
        $apex = $parsed['hosts']['example.test'];
        $this->assertTrue($apex['wildcard']);
        $this->assertSame(2, $apex['cert_count']);
        $this->assertSame('2025-01-10 00:00:00', $apex['first_seen']);
        $this->assertSame('2026-12-25 22:56:35', $apex['cert_expiry']);
        $this->assertSame('Example Test CA', $apex['issuer']);
        // Deux écritures du même nom dans un certificat : un seul certificat compté.
        $this->assertSame(1, $parsed['hosts']['vpn.example.test']['cert_count']);
        $this->assertFalse($parsed['hosts']['www.example.test']['wildcard']);
    }

    public function testCrtShAnswersThatAreNotUsable(): void
    {
        $bad = Rules::parseCrtSh('<html>502 Bad Gateway</html>', 'example.test');
        $this->assertSame(Rules::STATUS_INVALID, $bad['status']);
        $object = Rules::parseCrtSh('{"name_value":"a.example.test"}', 'example.test');
        $this->assertSame(Rules::STATUS_INVALID, $object['status']);
        $this->assertSame(Rules::STATUS_OK, Rules::parseCrtSh('[]', 'example.test')['status']);
        $this->assertSame([], Rules::parseCrtSh('[1, "x", null]', 'example.test')['hosts']);

        $this->assertSame(Rules::STATUS_UNAVAILABLE, Rules::httpStatus(502, '', 'http_status: HTTP 502'));
        $this->assertSame(Rules::STATUS_UNAVAILABLE, Rules::httpStatus(0, '', 'transport_error: timeout'));
        $this->assertSame(Rules::STATUS_REFUSED, Rules::httpStatus(0, '', 'internal_address'));
        $this->assertSame(Rules::STATUS_RATE_LIMITED, Rules::httpStatus(429, '', 'http_status: HTTP 429'));
        $this->assertSame(Rules::STATUS_OK, Rules::httpStatus(200, '[]', null));
    }

    public function testCrtShAnswerIsCapped(): void
    {
        $entries = [];
        for ($i = 0; $i < Rules::MAX_HOSTS + 5; $i++) {
            $entries[] = ['name_value' => 'h' . $i . '.example.test', 'not_after' => '2026-01-01T00:00:00'];
        }
        $parsed = Rules::parseCrtSh((string) json_encode($entries), 'example.test');
        $this->assertCount(Rules::MAX_HOSTS, $parsed['hosts']);
        $this->assertTrue($parsed['truncated']);
    }

    public function testShodanBannersOneJsonPerLine(): void
    {
        $content = self::fixture('shodan-example-test.json');
        foreach ([$content, (string) gzencode($content)] as $file) {
            $parsed = Rules::parseExport(Rules::SOURCE_SHODAN, $file);
            $this->assertSame('', $parsed['error']);
            $this->assertSame(1, $parsed['skipped']);
            $this->assertCount(3, $parsed['services']);
            $vpn = $parsed['services'][0];
            $this->assertSame('192.0.2.10', $vpn['ip']);
            $this->assertSame(443, $vpn['port']);
            $this->assertSame('tcp', $vpn['transport']);
            $this->assertSame('Example VPN 9.1', $vpn['product']);
            $this->assertSame(['vpn.example.test', 'example.test'], $vpn['hostnames']);
            $this->assertSame(['CVE-2026-0001'], $vpn['vulns']);
            $this->assertSame('2026-11-30 10:15:00', $vpn['observed_at']);
        }
    }

    public function testCensysHostRecords(): void
    {
        $parsed = Rules::parseExport(Rules::SOURCE_CENSYS, self::fixture('censys-hosts-example-test.json'));
        $this->assertSame('', $parsed['error']);
        $this->assertCount(3, $parsed['services']);
        $this->assertSame(['192.0.2.10', 443, 'tcp', 'HTTPS'], [
            $parsed['services'][0]['ip'], $parsed['services'][0]['port'], $parsed['services'][0]['transport'],
            $parsed['services'][0]['service'],
        ]);
        $this->assertSame(['vpn.example.test'], $parsed['services'][0]['hostnames']);
        $this->assertSame('2026-11-30 08:59:00', $parsed['services'][0]['observed_at']);
        // Date de l'hôte quand le service n'a pas la sienne.
        $this->assertSame('2026-11-30 09:00:00', $parsed['services'][1]['observed_at']);
        $this->assertSame('udp', $parsed['services'][2]['transport']);

        // Un seul hôte (« censys view ») est accepté aussi.
        $single = Rules::parseExport(Rules::SOURCE_CENSYS, (string) json_encode([
            'ip' => '198.51.100.7', 'services' => [['port' => 25, 'service_name' => 'SMTP']],
        ]));
        $this->assertSame('', $single['error']);
        $this->assertSame(25, $single['services'][0]['port']);
    }

    public function testWrongFilesAreRefused(): void
    {
        // Export Censys choisi comme Shodan, et l'inverse : aucun service lu.
        $censys = self::fixture('censys-hosts-example-test.json');
        $shodan = self::fixture('shodan-example-test.json');
        $this->assertSame('format', Rules::parseExport(Rules::SOURCE_SHODAN, $censys)['error']);
        $this->assertSame('format', Rules::parseExport(Rules::SOURCE_CENSYS, $shodan)['error']);
        $this->assertSame('format', Rules::parseExport(Rules::SOURCE_CENSYS, '{"ip": "192.0.2.1",')['error']);
        $this->assertSame('format', Rules::parseExport('nessus', '[]')['error']);
        $this->assertSame('format', Rules::parseExport(Rules::SOURCE_SHODAN, "\x1f\x8b" . 'not gzip')['error']);
        // Adresse ou port invalides : la ligne est ignorée.
        $parsed = Rules::parseExport(Rules::SOURCE_SHODAN, '{"ip_str": "not-an-ip", "port": 80}' . "\n"
            . '{"ip_str": "192.0.2.1", "port": 70000}');
        $this->assertSame('format', $parsed['error']);
        $this->assertSame(2, $parsed['skipped']);
    }

    public function testVerdicts(): void
    {
        $none = ['assets' => [], 'records' => [], 'certificates' => [], 'traefik' => [], 'monitors' => [],
            'published' => false];
        $this->assertSame(Rules::VERDICT_UNKNOWN, Rules::verdict($none, false));
        $this->assertSame(Rules::VERDICT_REVIEWED, Rules::verdict($none, true));
        $this->assertSame(Rules::VERDICT_UNDECLARED, Rules::verdict(['traefik' => ['web / app']] + $none, false));
        $this->assertSame(Rules::VERDICT_KNOWN, Rules::verdict(['published' => true] + $none, false));

        $this->assertSame('app.example.test', Rules::hostOf('https://App.Example.Test:8443/login?x=1'));
        $this->assertSame('app.example.test', Rules::hostOf('app.example.test.'));
        $this->assertSame('', Rules::hostOf(''));
    }
}
