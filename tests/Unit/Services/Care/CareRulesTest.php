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
use GlpiPlugin\Grcmanager\Services\Care\CareRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1883 : règles du registre CaRE (forme et domaines, valeurs face aux cibles, synthèse, dates).
 */
final class CareRulesTest extends TestCase
{
    public function testCategoryKeepsKnownTypesAndDomains(): void
    {
        self::assertSame('ght+1+2', Rules::category('ght', ['2', '1', 'x']));
        self::assertSame('private+1b', Rules::category('private', ['1b', '']));
        self::assertSame('public+1+2', Rules::category('public', ['1', '1b', '2']), 'Domaine 1 ou 1 bis.');
        self::assertSame('', Rules::category('ght', []));
        self::assertSame('', Rules::category('clinic', ['1']));
        self::assertSame('', Rules::category(['ght'], [['1']]));
        foreach (['', 'ght', 'ght+9', 'x+1', null, 3, ['ght+1']] as $value) {
            self::assertSame('', Rules::normalizeCategory($value));
        }
        self::assertSame('ght+1b+2', Rules::normalizeCategory('ght+2+1b'));
        self::assertSame('private', Rules::typeOf('private+1b+2'));
        self::assertSame(['1b', '2'], Rules::domainsOf('private+1b+2'));
        self::assertSame([], Rules::domainsOf('bogus'));
        self::assertSame('', Rules::typeOf('bogus'));
        self::assertLessThanOrEqual(16, strlen('private+1b+2'), 'Tient dans la colonne.');
    }

    public function testObjectivesDependOnTheTypeAndTheDomains(): void
    {
        self::assertCount(23, Rules::codesFor('ght+1+2'));
        self::assertCount(21, Rules::codesFor('private+1+2'), 'Deux objectifs réservés aux GHT.');
        self::assertCount(8, Rules::codesFor('public+1b'));
        self::assertCount(13, Rules::codesFor('public+2'));
        self::assertSame([], Rules::codesFor(''));

        self::assertSame('1b', Rules::domainFor('D1.O3', 'ght+1b+2'));
        self::assertSame('2', Rules::domainFor('D2.O4', 'ght+1b+2'));
        self::assertSame('1', Rules::domainFor('D1.O3', 'ght+2'), 'Objectif non suivi : premier domaine.');
        self::assertSame('', Rules::domainFor('xx', 'ght+1'));
    }

    public function testValuesAreComparedToTheTargets(): void
    {
        self::assertSame(66.5, Rules::normalizeValue(' 66,5 '));
        self::assertSame(0.0, Rules::normalizeValue('0'));
        foreach (['', 'abc', '-1', null, ['1'], '10000000', 'NULL'] as $value) {
            self::assertNull(Rules::normalizeValue($value));
        }
        self::assertSame(Rules::VALUE_MET, Rules::valueState('D1.O1.B', 2.0));
        self::assertSame(Rules::VALUE_MISSED, Rules::valueState('D1.O1.B', 1.0));
        self::assertSame(Rules::VALUE_MET, Rules::valueState('D1.O1.A', 60.0));
        self::assertSame(Rules::VALUE_MISSED, Rules::valueState('D1.O1.A', 61.0));
        self::assertSame(Rules::VALUE_MET, Rules::valueState('D1.O2.B', 0.0));
        self::assertSame(Rules::VALUE_MISSED, Rules::valueState('D2.O3.B', 36.0), 'Moins de 36 mois.');
        self::assertSame(Rules::VALUE_MET, Rules::valueState('D2.O3.B', 35.5));
        self::assertSame(Rules::VALUE_MISSING, Rules::valueState('D1.O3', null));
        self::assertSame(Rules::VALUE_MET, Rules::valueState('D1.O5', 1.2), 'Sans seuil.');
        self::assertSame(Rules::VALUE_NONE, Rules::valueState('D2.P2', 5.0));
    }

    public function testAnObjectiveBelowItsTargetIsNotDone(): void
    {
        $rows = [
            ['code' => 'D1.O3', 'implementation_status' => 'implemented', 'achieved' => '80.00'],
            ['code' => 'D1.O1.B', 'implementation_status' => 'verified', 'achieved' => '3.00'],
            ['code' => 'D1.O4', 'implementation_status' => 'implemented', 'achieved' => null],
            ['code' => 'D1.O2.B', 'applicability' => 'no', 'achieved' => '4'],
            ['code' => 'D2.O4', 'implementation_status' => 'verified', 'achieved' => '1'],
        ];
        $kept = Rules::inCatalog($rows, 'public+1');
        self::assertSame(['D1.O1.B', 'D1.O2.B', 'D1.O3', 'D1.O4'], array_column($kept, 'code'), 'Ordre du texte.');
        self::assertSame('in_progress', $kept[2]['implementation_status']);
        self::assertSame('implemented', $kept[2]['recorded_status'], 'Saisie gardée.');
        self::assertSame('implemented', $kept[3]['implementation_status'], 'Valeur absente : pas un échec.');

        $summary = Rules::summary($kept, '2026-12-28');
        self::assertSame(3, $summary['applicable']);
        self::assertSame(2, $summary['done']);
        self::assertSame(1, $summary['missed'], 'Objectif non applicable écarté.');
        self::assertSame(1, $summary['missing']);
        self::assertSame([], Rules::inCatalog($rows, ''));
    }

    public function testRegisterIsCompletedAndInherited(): void
    {
        self::assertCount(22, Rules::missingCodes(['D1.P1']));
        self::assertSame([], Rules::missingCodes(Catalog::codes()));
        self::assertSame(3, Rules::registerEntity([7, 3, 0], [3 => 'ght+1', 0 => 'public+2']));
        self::assertNull(Rules::registerEntity([7], [7 => 'bogus']));
    }

    public function testCalendarTellsWhereADomainStands(): void
    {
        $states = static fn (string $domain, string $today): array
            => array_column(Rules::calendar($domain, $today), 'state', 'key');
        self::assertSame(
            ['application' => 'past', 'work' => 'open', 'declaration' => 'open', 'payment' => 'open'],
            $states('1b', '2026-12-28')
        );
        self::assertSame('open', $states('1b', '2027-03-31')['declaration'], 'Dernier jour compris.');
        self::assertSame('past', $states('1b', '2027-04-01')['declaration']);
        self::assertSame('coming', $states('1b', '2026-10-28')['declaration']);
        self::assertSame(['past'], array_values(array_unique($states('1', '2026-12-28'))));
        self::assertSame([], Rules::calendar('9', '2026-12-28'));
    }
}
