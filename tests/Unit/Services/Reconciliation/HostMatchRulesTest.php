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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Reconciliation;

use GlpiPlugin\Grcmanager\Services\Logging\LogCoverageRules;
use GlpiPlugin\Grcmanager\Services\Monitoring\ZabbixRules;
use GlpiPlugin\Grcmanager\Services\Reconciliation\HostMatchRules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #945 : rapprochement d'hôtes commun à la supervision, à la journalisation et aux
 * sauvegardes. Données fictives.
 */
final class HostMatchRulesTest extends TestCase
{
    /**
     * @return array{serials: array<string, string>, names: array<string, string>, ips: array<string, string>}
     */
    private static function index(): array
    {
        return HostMatchRules::index(
            [
                'Computer:1' => ['name' => 'SRV-WEB01.example.test', 'serial' => 'SN-0001'],
                'Computer:2' => ['name' => 'srv-db01', 'serial' => 'To be filled by O.E.M.'],
                'Computer:3' => ['name' => 'pc-01', 'serial' => 'DUP-1'],
                'Computer:4' => ['name' => 'pc-02', 'serial' => 'dup-1'],
                'NetworkEquipment:5' => ['name' => 'fw01', 'serial' => 'abc'],
            ],
            ['192.0.2.30' => 'NetworkEquipment:5', '2001:DB8::1' => 'Computer:2']
        );
    }

    public function testIndexKeepsUniqueUsableSerialsAndBothNameForms(): void
    {
        $index = self::index();

        $this->assertSame(['sn-0001' => 'Computer:1'], $index['serials'], 'Série générique, courte ou en double.');
        $this->assertSame('Computer:1', $index['names']['srv-web01.example.test']);
        $this->assertSame('Computer:1', $index['names']['srv-web01']);
        $this->assertSame('Computer:2', $index['ips']['2001:db8::1']);
    }

    public function testMatchOrderSerialNamesShortNamesAddresses(): void
    {
        $index = self::index();
        $match = static fn (string $serial, array $names, array $addresses): ?string => HostMatchRules::match(
            $serial,
            $names,
            $addresses,
            $index['serials'],
            $index['names'],
            $index['ips']
        );

        $this->assertSame('Computer:1', $match('SN-0001', ['pc-01'], []), 'Le numéro de série prime.');
        $this->assertSame('Computer:3', $match('', ['other.example.test', 'PC-01'], []), 'Nom complet.');
        $this->assertSame('Computer:2', $match('', ['srv-db01.example.test'], []), 'Nom court.');
        $this->assertSame('NetworkEquipment:5', $match('', ['unknown'], [' 192.0.2.30 ']), 'Adresse.');
        $this->assertSame('Computer:2', $match('', [], ['2001:db8::1']), 'Adresse IPv6, casse ignorée.');
        $this->assertNull($match('', ['unknown'], ['198.51.100.9']));
        $this->assertSame('', HostMatchRules::usableSerial('n/a'));
        $this->assertSame('192.0.2.30', HostMatchRules::normalizeHost('192.0.2.30'));
        $this->assertTrue(HostMatchRules::isCritical('', '', '', true));
        $this->assertFalse(HostMatchRules::isCritical('medium', 'low', '', false));
    }

    /**
     * Issue #1969 : un hôte qui correspond à plusieurs actifs n'est rattaché à aucun.
     */
    public function testUniqueMatchRefusesAmbiguity(): void
    {
        $names = HostMatchRules::nameOwners([
            'Computer:1' => ['name' => 'SRV-WEB01.a.example.test'],
            'Computer:2' => ['name' => 'srv-web01.b.example.test'],
            'Computer:3' => ['name' => 'pc-01'],
            'Computer:4' => ['name' => 'PC-01'],
            'Computer:5' => ['name' => 'srv-db01'],
            'Computer:6' => ['name' => ''],
        ]);
        $addresses = ['192.0.2.1' => ['Computer:5'], '192.0.2.2' => ['Computer:1', 'Computer:5']];
        $match = static fn (array $hostNames, array $ips = []): ?string
            => HostMatchRules::uniqueMatch($hostNames, $ips, $names, $addresses);

        $this->assertSame('Computer:1', $match(['srv-web01.a.example.test']), 'Nom complet unique.');
        $this->assertNull($match(['srv-web01']), 'Nom court porté par deux actifs.');
        $this->assertNull($match(['pc-01']), 'Nom complet porté par deux actifs.');
        $this->assertNull($match(['pc-01'], ['192.0.2.1']), "L'adresse ne tranche pas entre deux noms.");
        $this->assertNull($match(['pc-01', 'srv-db01']), 'Deux noms, deux actifs.');
        $this->assertSame('Computer:5', $match(['srv-db01.example.test', 'SRV-DB01']), 'Même actif deux fois.');
        $this->assertSame('Computer:5', $match(['unknown'], ['192.0.2.1']));
        $this->assertNull($match(['unknown'], ['192.0.2.2']), 'Adresse portée par deux actifs.');
        $this->assertNull($match(['unknown', '']));
    }

    public function testModuleEntryPointsUseTheCommonRule(): void
    {
        $index = self::index();

        // Journalisation et sauvegardes : nom, nom court, adresse, et nom d'hôte donné comme adresse.
        $this->assertSame('Computer:1', LogCoverageRules::match('srv-web01', '', $index['names'], $index['ips']));
        $this->assertSame(
            'NetworkEquipment:5',
            LogCoverageRules::match('192.0.2.30', '', $index['names'], $index['ips'])
        );
        $this->assertSame(
            'NetworkEquipment:5',
            LogCoverageRules::match('unknown', '192.0.2.30', $index['names'], $index['ips'])
        );
        // Supervision : numéro de série de l'inventaire, puis noms DNS des interfaces.
        $this->assertSame('Computer:1', ZabbixRules::match(
            'sn-0001',
            ['x'],
            [],
            [],
            $index['serials'],
            $index['names'],
            $index['ips']
        ));
        $this->assertSame('Computer:3', ZabbixRules::match(
            '',
            ['zbx-host'],
            [],
            ['pc-01.example.test'],
            $index['serials'],
            $index['names'],
            $index['ips']
        ));
        $this->assertSame(LogCoverageRules::normalizeHost('A.B.C'), ZabbixRules::normalizeHost('A.B.C'));
    }
}
