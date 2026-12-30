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

use GlpiPlugin\Grcmanager\Services\Cve\ParkCveTicketRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1266, étapes 2 et 3 : règles des tickets par CVE (identifiants CVE fictifs).
 */
final class ParkCveTicketRulesTest extends TestCase
{
    /** @return iterable<string, array{mixed, string}> */
    public static function groupingProvider(): iterable
    {
        yield 'par CVE' => ['cve', ParkCveTicketRules::GROUPING_CVE];
        yield 'par CVE et par entité' => ['cve_entity', ParkCveTicketRules::GROUPING_CVE_ENTITY];
        yield 'par logiciel' => ['software', ParkCveTicketRules::GROUPING_SOFTWARE];
        yield 'jamais enregistré' => [null, ParkCveTicketRules::GROUPING_SOFTWARE];
        yield 'valeur inconnue' => ['product', ParkCveTicketRules::GROUPING_SOFTWARE];
        yield 'casse différente' => ['CVE', ParkCveTicketRules::GROUPING_SOFTWARE];
    }

    #[DataProvider('groupingProvider')]
    public function testUnknownGroupingFallsBackToPerSoftware(mixed $value, string $expected): void
    {
        $this->assertSame($expected, ParkCveTicketRules::grouping($value));
    }

    public function testPairKeyKeepsProductAndCveApart(): void
    {
        $this->assertSame(
            ParkCveTicketRules::pairKey(12, 'CVE-2099-0001'),
            ParkCveTicketRules::pairKey(12, 'CVE-2099-0001')
        );
        $this->assertNotSame(
            ParkCveTicketRules::pairKey(1, '2CVE-2099-0001'),
            ParkCveTicketRules::pairKey(12, 'CVE-2099-0001')
        );
    }

    public function testPairsToCreateSkipsOpenTicketsAndKeepsTheOrder(): void
    {
        $due = [
            ['canonical_id' => 1, 'cve_id' => 'CVE-2099-0003'],
            ['canonical_id' => 1, 'cve_id' => 'CVE-2099-0001'],
            ['canonical_id' => 2, 'cve_id' => 'CVE-2099-0001'],
            ['canonical_id' => 3, 'cve_id' => 'CVE-2099-0002'],
        ];
        $open = [ParkCveTicketRules::pairKey(1, 'CVE-2099-0001') => 501];

        $pairs = ParkCveTicketRules::pairsToCreate($due, $open, [], 10);

        $this->assertSame([$due[0], $due[2], $due[3]], $pairs, 'Même CVE sur un autre produit : son propre ticket.');
    }

    public function testPairsToCreateRespectsTheLimit(): void
    {
        $due = [
            ['canonical_id' => 1, 'cve_id' => 'CVE-2099-0001'],
            ['canonical_id' => 1, 'cve_id' => 'CVE-2099-0002'],
            ['canonical_id' => 1, 'cve_id' => 'CVE-2099-0003'],
        ];

        $this->assertSame([$due[0], $due[1]], ParkCveTicketRules::pairsToCreate($due, [], [], 2));
        $this->assertSame([], ParkCveTicketRules::pairsToCreate($due, [], [], 0));
    }

    public function testCveAlreadyInAnOpenSoftwareTicketGetsNoSecondTicket(): void
    {
        $due = [
            ['canonical_id' => 1, 'cve_id' => 'CVE-2099-0001'],
            ['canonical_id' => 1, 'cve_id' => 'CVE-2099-0002'],
            ['canonical_id' => 2, 'cve_id' => 'CVE-2099-0003'],
            ['canonical_id' => 3, 'cve_id' => 'CVE-2099-0004'],
        ];
        $softwareTickets = [
            1 => ['CVE-2099-0001'],
            // Ticket par logiciel d'avant la liste des CVE signalées : il couvre tout le produit.
            2 => null,
        ];

        $pairs = ParkCveTicketRules::pairsToCreate($due, [], $softwareTickets, 10);

        $this->assertSame([$due[1], $due[3]], $pairs);
    }

    public function testCoveredBySoftwareTicket(): void
    {
        $softwareTickets = [1 => ['CVE-2099-0001'], 2 => null];

        $this->assertTrue(ParkCveTicketRules::coveredBySoftwareTicket($softwareTickets, 1, 'CVE-2099-0001'));
        $this->assertFalse(ParkCveTicketRules::coveredBySoftwareTicket($softwareTickets, 1, 'CVE-2099-0002'));
        $this->assertTrue(
            ParkCveTicketRules::coveredBySoftwareTicket($softwareTickets, 2, 'CVE-2099-0002'),
            'Ticket d\'avant la liste des CVE signalées : il couvre tout le produit.'
        );
        $this->assertFalse(ParkCveTicketRules::coveredBySoftwareTicket($softwareTickets, 3, 'CVE-2099-0001'));
    }

    public function testCheckIdentifiersNormalisesAndDeduplicates(): void
    {
        $parsed = ParkCveTicketRules::checkIdentifiers(" cve-2099-0001,CVE-2099-12345\n\tCVE-2099-0001 ; ", 5);

        $this->assertSame(['CVE-2099-0001', 'CVE-2099-12345'], $parsed['ids']);
        $this->assertSame([], $parsed['invalid']);
        $this->assertFalse($parsed['truncated']);
    }

    public function testCheckIdentifiersSetsAsideMalformedOnes(): void
    {
        $parsed = ParkCveTicketRules::checkIdentifiers('CVE-2099-001 GHSA-xxxx CVE-2099-0002 CVE-99-0001 ghsa-xxxx', 5);

        $this->assertSame(['CVE-2099-0002'], $parsed['ids']);
        $this->assertSame(['CVE-2099-001', 'GHSA-XXXX', 'CVE-99-0001'], $parsed['invalid']);
    }

    public function testCheckIdentifiersStopsAtTheMaximum(): void
    {
        $raw = 'CVE-2099-0001 CVE-2099-0002 CVE-2099-0003 CVE-2099-0001 CVE-2099-0004';

        $parsed = ParkCveTicketRules::checkIdentifiers($raw, 2);

        $this->assertSame(['CVE-2099-0001', 'CVE-2099-0002'], $parsed['ids']);
        $this->assertTrue($parsed['truncated']);
        $this->assertSame(
            ['ids' => [], 'invalid' => [], 'truncated' => false],
            ParkCveTicketRules::checkIdentifiers("  \n ", ParkCveTicketRules::MAX_CHECK)
        );
    }

    public function testCheckIdentifiersShortensLongJunk(): void
    {
        $parsed = ParkCveTicketRules::checkIdentifiers(str_repeat('a', 300), 5);

        $this->assertSame([str_repeat('A', 40)], $parsed['invalid']);
    }

    /** @return iterable<string, array{?float, bool, string}> */
    public static function titleProvider(): iterable
    {
        yield 'CVSS et KEV' => [9.8, true, 'CVSS 9.8, KEV'];
        yield 'CVSS seul, arrondi à une décimale' => [7.45, false, 'CVSS 7.5'];
        yield 'CVSS entier' => [10.0, false, 'CVSS 10.0'];
        yield 'KEV sans CVSS' => [null, true, 'KEV'];
        yield 'ni l\'un ni l\'autre' => [null, false, ''];
    }

    #[DataProvider('titleProvider')]
    public function testTitleDetails(?float $cvss, bool $isKev, string $expected): void
    {
        $this->assertSame($expected, ParkCveTicketRules::titleDetails($cvss, $isKev));
    }

    public function testOriginFallsBackToAuto(): void
    {
        $this->assertSame(ParkCveTicketRules::ORIGIN_MANUAL, ParkCveTicketRules::origin('manual'));
        $this->assertSame(ParkCveTicketRules::ORIGIN_AUTO, ParkCveTicketRules::origin('auto'));
        $this->assertSame(ParkCveTicketRules::ORIGIN_AUTO, ParkCveTicketRules::origin(null));
        $this->assertSame(ParkCveTicketRules::ORIGIN_AUTO, ParkCveTicketRules::origin('MANUAL'));
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function resolvedNoticeProvider(): iterable
    {
        yield 'automatique, vu' => [ParkCveTicketRules::ORIGIN_AUTO, true, true];
        yield 'automatique, jamais vu (ligne d\'avant la colonne)' => [ParkCveTicketRules::ORIGIN_AUTO, false, true];
        yield 'à la main, vu par la tâche planifiée' => [ParkCveTicketRules::ORIGIN_MANUAL, true, true];
        yield 'à la main, jamais vu' => [ParkCveTicketRules::ORIGIN_MANUAL, false, false];
        yield 'origine inconnue = automatique' => ['other', false, true];
    }

    #[DataProvider('resolvedNoticeProvider')]
    public function testResolvedNoticeWaitsForTheSyncOnManualTickets(string $origin, bool $seen, bool $due): void
    {
        $this->assertSame($due, ParkCveTicketRules::resolvedNoticeDue($origin, $seen));
    }

    /**
     * Issue #1492 : « aucun logiciel touché » seulement avec des versions touchées connues.
     */
    public function testCheckVerdictNeverReassuresWithoutVersionData(): void
    {
        $verdict = static fn (bool $products, bool $assets, bool $known, bool $versions): string
            => ParkCveTicketRules::checkVerdict($products, $assets, $known, $versions);
        $this->assertSame(ParkCveTicketRules::VERDICT_AFFECTED, $verdict(true, true, true, true));
        $this->assertSame(ParkCveTicketRules::VERDICT_ASSETS, $verdict(false, true, true, true));
        $this->assertSame(ParkCveTicketRules::VERDICT_CLEAR, $verdict(false, false, true, true));
        // Enregistrement du CNA sans fiche NVD : versions connues, conclusion possible.
        $this->assertSame(ParkCveTicketRules::VERDICT_CLEAR, $verdict(false, false, false, true));
        $this->assertSame(ParkCveTicketRules::VERDICT_NO_VERSIONS, $verdict(false, false, true, false));
        $this->assertSame(ParkCveTicketRules::VERDICT_ABSENT, $verdict(false, false, false, false));
    }
}
