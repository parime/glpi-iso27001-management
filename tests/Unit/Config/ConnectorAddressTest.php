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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Config;

use GlpiPlugin\Grcmanager\Config\ConnectorAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1288 : adresse d'un serveur saisie en champs séparés, sans adresse complète dans la requête
 * (pare-feu applicatif). Fonctions pures, données fictives.
 */
final class ConnectorAddressTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool, string}> */
    public static function partsProvider(): iterable
    {
        yield 'name only' => ['zabbix.example.test', '', false, 'https://zabbix.example.test'];
        yield 'name, path and port' => [
            'Zabbix.Example.test/zabbix/', '8443', false, 'https://zabbix.example.test:8443/zabbix',
        ];
        yield 'http when ticked' => ['status.example.test', '3001', true, 'http://status.example.test:3001'];
        yield 'IPv4' => ['192.0.2.10', '8061', false, 'https://192.0.2.10:8061'];
        yield 'IPv6 bare' => ['2001:db8::10', '9419', false, 'https://[2001:db8::10]:9419'];
        yield 'IPv6 in brackets with port' => ['[2001:db8::10]:9419', '', false, 'https://[2001:db8::10]:9419'];
        yield 'port written after the host' => [
            'opmanager.example.test:8061', '', false, 'https://opmanager.example.test:8061',
        ];
        yield 'same port twice' => [
            'opmanager.example.test:8061', '8061', false, 'https://opmanager.example.test:8061',
        ];
        yield 'pasted https scheme is removed' => [
            'https://vault.example.test', '', false, 'https://vault.example.test',
        ];
        yield 'pasted http scheme counts as ticked' => [
            'http://veeam.example.test', '9419', false, 'http://veeam.example.test:9419',
        ];
        yield 'spaces trimmed' => ['  gitlab.example.test  ', ' 443 ', false, 'https://gitlab.example.test:443'];
        yield 'empty' => ['', '', false, ''];
        yield 'empty host, port only' => ['', '443', false, ConnectorAddress::INVALID];
        yield 'two different ports' => ['opmanager.example.test:8061', '443', false, ConnectorAddress::INVALID];
        yield 'port out of range' => ['zabbix.example.test', '70000', false, ConnectorAddress::INVALID];
        yield 'port zero' => ['zabbix.example.test', '0', false, ConnectorAddress::INVALID];
        yield 'port not a number' => ['zabbix.example.test', '80a', false, ConnectorAddress::INVALID];
        yield 'credentials' => ['user:secret@zabbix.example.test', '', false, ConnectorAddress::INVALID];
        yield 'query' => ['zabbix.example.test/api?x=1', '', false, ConnectorAddress::INVALID];
        yield 'fragment' => ['zabbix.example.test/#top', '', false, ConnectorAddress::INVALID];
        yield 'parent path' => ['zabbix.example.test/a/../b', '', false, ConnectorAddress::INVALID];
        yield 'space in the host' => ['zabbix example.test', '', false, ConnectorAddress::INVALID];
        yield 'underscore in the host' => ['zabbix_1.example.test', '', false, ConnectorAddress::INVALID];
        yield 'bad IPv4' => ['192.0.2.300', '', false, ConnectorAddress::INVALID];
        yield 'other scheme' => ['ftp://zabbix.example.test', '', false, ConnectorAddress::INVALID];
        yield 'double slash in the path' => ['zabbix.example.test//zabbix', '', false, ConnectorAddress::INVALID];
    }

    #[DataProvider('partsProvider')]
    public function testAddressIsRebuiltFromTheFields(string $host, string $port, bool $http, string $expected): void
    {
        $this->assertSame($expected, ConnectorAddress::fromParts($host, $port, $http));
    }

    public function testInvalidValueIsRefusedByTheConnectorRulesAndNeverEmpty(): void
    {
        $this->assertNotSame('', ConnectorAddress::INVALID);
        $scheme = strtolower((string) parse_url(ConnectorAddress::INVALID, PHP_URL_SCHEME));
        $this->assertNotContains($scheme, ['http', 'https']);
    }

    public function testSplitFieldsWinOverTheFullField(): void
    {
        $post = [
            'zabbix_url'      => 'https://old.example.test',
            'zabbix_url_host' => 'zabbix.example.test/zabbix',
            'zabbix_url_port' => '',
        ];
        $this->assertSame('https://zabbix.example.test/zabbix', ConnectorAddress::fromPost($post, 'zabbix_url'));

        $post['zabbix_url_http'] = '1';
        $this->assertSame('http://zabbix.example.test/zabbix', ConnectorAddress::fromPost($post, 'zabbix_url'));
    }

    public function testFullFieldStaysAcceptedForDirectCalls(): void
    {
        $this->assertSame(
            'https://bmc.example.test',
            ConnectorAddress::fromPost(['bmc_url' => ' https://bmc.example.test '], 'bmc_url')
        );
        $this->assertSame('', ConnectorAddress::fromPost([], 'bmc_url'));
        $this->assertSame('', ConnectorAddress::fromPost(['bmc_url' => ['x']], 'bmc_url'));
        $this->assertSame(
            ConnectorAddress::INVALID,
            ConnectorAddress::fromPost(['bmc_url_host' => ['x'], 'bmc_url_port' => '443'], 'bmc_url')
        );
    }

    public function testEmptyHostClearsTheAddress(): void
    {
        $post = ['veeam_url_host' => '', 'veeam_url_port' => ''];
        $this->assertSame('', ConnectorAddress::fromPost($post, 'veeam_url'));
    }

    /** @return iterable<string, array{string, array{host: string, port: string, http: bool}}> */
    public static function savedProvider(): iterable
    {
        yield 'empty' => ['', ['host' => '', 'port' => '', 'http' => false]];
        yield 'https with path' => [
            'https://zabbix.example.test/zabbix/',
            ['host' => 'zabbix.example.test/zabbix', 'port' => '', 'http' => false],
        ];
        yield 'http with port' => [
            'http://status.example.test:3001',
            ['host' => 'status.example.test', 'port' => '3001', 'http' => true],
        ];
        yield 'IPv6' => [
            'https://[2001:db8::10]:9419',
            ['host' => '[2001:db8::10]', 'port' => '9419', 'http' => false],
        ];
        yield 'no scheme' => ['192.0.2.10:8061', ['host' => '192.0.2.10', 'port' => '8061', 'http' => false]];
        yield 'unreadable' => ['https://', ['host' => '', 'port' => '', 'http' => false]];
    }

    /** @param array{host: string, port: string, http: bool} $expected */
    #[DataProvider('savedProvider')]
    public function testSavedAddressIsSplitForTheForm(string $url, array $expected): void
    {
        $parts = ConnectorAddress::parts($url);
        $this->assertSame($expected, $parts);
        $this->assertStringNotContainsString('://', $parts['host']);
    }

    /** @return iterable<string, array{string}> */
    public static function roundTripProvider(): iterable
    {
        yield ['https://zabbix.example.test/zabbix'];
        yield ['http://status.example.test:3001'];
        yield ['https://opmanager.example.test:8061'];
        yield ['https://[2001:db8::10]:9419'];
        yield ['https://192.0.2.10'];
    }

    #[DataProvider('roundTripProvider')]
    public function testSplitThenRebuildGivesTheSameAddress(string $url): void
    {
        $parts = ConnectorAddress::parts($url);
        $this->assertSame($url, ConnectorAddress::fromParts($parts['host'], $parts['port'], $parts['http']));
    }
}
