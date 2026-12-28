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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Care;

use GlpiPlugin\Grcmanager\Services\Care\CareCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Nis2CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1883 : catalogue CaRE comparé aux annexes des arrêtés (codes, cibles et dates recopiés ici à part).
 */
final class CareCatalogTest extends TestCase
{
    /** Codes des annexes 1, avec la valeur demandée ('' : aucune valeur, ou calcul sans seuil). */
    private const TARGETS = [
        'D1.P1'   => '>=90 percent',
        'D1.O1.A' => '<=60 days',
        'D1.O1.B' => '>=2 level',
        'D1.O2.A' => '<=60 days',
        'D1.O2.B' => '<=0 vulnerabilities',
        'D1.O3'   => '>=100 percent',
        'D1.O4'   => '>=100 percent',
        'D1.O5'   => '',
        'D1.O6.A' => '',
        'D1.O6.B' => '',
        'D2.P1'   => '<=36 months',
        'D2.P2'   => '',
        'D2.O1.A' => '',
        'D2.O1.B' => '',
        'D2.O1.C' => '>=66 percent',
        'D2.O1.D' => '>=66 percent',
        'D2.O2.A' => '<=36 months',
        'D2.O2.B' => '',
        'D2.O3.A' => '>=3 level',
        'D2.O3.B' => '<36 months',
        'D2.O3.C' => '',
        'D2.O3.D' => '',
        'D2.O4'   => '>=1 trials',
    ];

    public function testCodesAndTargetsMatchTheOrders(): void
    {
        self::assertSame(array_keys(self::TARGETS), Catalog::codes());
        foreach (self::TARGETS as $code => $expected) {
            $target = Catalog::target($code);
            $found = $target === null || $target[0] === '' ? '' : $target[0] . $target[1] . ' ' . $target[2];
            self::assertSame($expected, $found, $code);
        }
        self::assertSame(['', 0, 'percent'], Catalog::target('D1.O5'), 'Part à calculer, sans seuil.');
        self::assertNull(Catalog::target('D9.O1'));
        self::assertTrue(Catalog::isKnown('D2.O4'));
        self::assertFalse(Catalog::isKnown('D3.O1'), 'Domaine sans arrêté publié : pas codé.');
    }

    public function testDomainsShareOrSplitTheObjectives(): void
    {
        self::assertSame(['1', '1b', '2'], array_map('strval', array_keys(Catalog::DOMAINS)));
        self::assertCount(10, Catalog::codesOf('1'));
        self::assertSame(Catalog::codesOf('1'), Catalog::codesOf('1b'));
        self::assertSame(Catalog::codes(), [...Catalog::codesOf('1'), ...Catalog::codesOf('2')]);
        self::assertSame([], Catalog::codesOf('3'));
        self::assertSame(
            ['D1.O6.A', 'D1.O6.B'],
            array_values(array_filter(Catalog::codes(), Catalog::isGroupOnly(...)))
        );
        foreach (Catalog::codes() as $code) {
            self::assertArrayHasKey(Catalog::groupOf($code), Catalog::GROUPS, $code);
        }
        self::assertSame('D1.P', Catalog::groupOf('D1.P1'));
        self::assertSame('D2.O4', Catalog::groupOf('D2.O4'));
        self::assertSame('', Catalog::groupOf('A.5.1'));
        self::assertSame('', Catalog::groupTitle('xx'));
        self::assertSame('', Catalog::domainTitle('9'));
    }

    public function testDatesMatchTheOrders(): void
    {
        self::assertSame([
            '1'  => ['2024-04-19', '2025-06-30', '2025-12-31'],
            '1b' => ['2026-03-13', '2027-03-31', '2027-11-15'],
            '2'  => ['2025-10-31', '2026-11-18', '2027-09-15'],
        ], array_map(static fn (array $domain): array => [
            $domain['calendar']['application'][1],
            $domain['calendar']['declaration'][1],
            $domain['calendar']['payment'][1],
        ], Catalog::DOMAINS));
        foreach (Catalog::DOMAINS as $key => $domain) {
            self::assertSame(['application', 'work', 'declaration', 'payment'], array_keys($domain['calendar']));
            foreach ($domain['calendar'] as $step => [$start, $end]) {
                self::assertMatchesRegularExpression('/^202\d-\d\d-\d\d$/', $start, "$key $step");
                self::assertLessThan($end, $start, "$key $step");
            }
            self::assertNotSame([], $domain['sources']);
            foreach ($domain['sources'] as $source) {
                self::assertMatchesRegularExpression(
                    '#^https://www\.(legifrance\.gouv\.fr/jorf/id/JORFTEXT\d{12}$|normandie\.ars\.sante\.fr/)#',
                    $source['url']
                );
            }
        }
    }

    public function testTextsAreWrittenInFrenchAndEnglish(): void
    {
        foreach (Catalog::OBJECTIVES as $code => $objective) {
            foreach (array_merge(['', 'evidence_'], $objective['target'] === null ? [] : ['measure_']) as $prefix) {
                $french = $objective[$prefix . 'fr'] ?? '';
                $english = $objective[$prefix . 'en'] ?? '';
                self::assertNotSame('', $french, "$code $prefix");
                self::assertNotSame('', $english, "$code $prefix");
                self::assertNotSame($french, $english, "$code $prefix");
            }
        }
        self::assertSame('', Catalog::text('xx'));
        self::assertNotSame('', Catalog::domainTitle('1b'));
        self::assertNotSame('', Catalog::groupTitle('D1.O1'));
    }

    public function testMappingsPointToExistingReferences(): void
    {
        $annexA = array_map('strval', array_keys(ControlCatalogDefaults::CONTROLS));
        $nis2 = array_map('strval', array_keys(Nis2CatalogDefaults::REQUIREMENTS));
        foreach (Catalog::OBJECTIVES as $code => $objective) {
            self::assertNotSame([], $objective['annex_a'], $code);
            self::assertSame([], array_diff($objective['annex_a'], $annexA), $code);
            self::assertNotSame([], $objective['nis2'], $code);
            self::assertSame([], array_diff($objective['nis2'], $nis2), $code);
        }
        self::assertContains('D2.O4', Catalog::objectivesForControl('A.8.13'));
        self::assertSame([], Catalog::objectivesForControl('A.0.0'));
        self::assertSame([], Catalog::annexAFor('xx'));
        self::assertSame(['ad_audit'], Catalog::modulesFor('D1.O1.A'));

        $related = Catalog::relatedFor('D2.O4');
        self::assertSame(
            [FrameworkSelection::NIS2, FrameworkSelection::RECYF, FrameworkSelection::HDS],
            array_keys($related)
        );
        self::assertSame(['21.2.c', '21.2.f'], $related[FrameworkSelection::NIS2]);
        self::assertNotSame([], $related[FrameworkSelection::RECYF]);
        self::assertSame(Catalog::codes(), FrameworkCodes::codes(FrameworkSelection::CARE));
        self::assertContains(FrameworkSelection::CARE, FrameworkSelection::OPTIONAL);
    }
}
