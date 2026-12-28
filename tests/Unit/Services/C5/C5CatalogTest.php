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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\C5;

use GlpiPlugin\Grcmanager\Services\C5\C5CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\C5\C5Rules as Rules;
use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Iso27017CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\Iso27018CatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1872 : catalogue et règles BSI C5:2026. Les nombres attendus sont ceux du catalogue officiel
 * (version 1.0.2) : 168 critères, dont 79 avec une part complémentaire et 60 avec une part du client.
 */
final class C5CatalogTest extends TestCase
{
    public function testCriteriaPerDomainMatchTheOfficialCatalogue(): void
    {
        $counts = array_count_values(array_map([Catalog::class, 'domainOf'], array_keys(Catalog::criteria())));
        self::assertSame([
            'OIS' => 10, 'SP' => 3, 'HR' => 8, 'AM' => 12, 'PS' => 8, 'OPS' => 35, 'IAM' => 9, 'CRY' => 19,
            'COS' => 8, 'PI' => 3, 'DEV' => 15, 'SSO' => 8, 'SIM' => 6, 'BCM' => 4, 'COM' => 4, 'INQ' => 4,
            'PSS' => 12,
        ], $counts);
        self::assertSame(array_keys(Catalog::DOMAINS), array_keys($counts));
        self::assertCount(168, Catalog::criteria());
    }

    public function testSubcriteriaMatchTheOfficialCatalogue(): void
    {
        $basic = $sharpen = $complement = 0;
        foreach (Catalog::criteria() as $number => $criterion) {
            self::assertGreaterThan(0, $criterion['basic'], $number);
            $basic += $criterion['basic'];
            foreach ($criterion['additional'] as $id) {
                self::assertMatchesRegularExpression('/^\d{2}A[SC]$/', $id, $number);
                str_ends_with($id, 'AS') ? $sharpen++ : $complement++;
            }
            self::assertSame($criterion['additional'] !== [], $criterion['additional_text'] !== [], $number);
        }
        self::assertSame([462, 29, 132], [$basic, $sharpen, $complement]);
        self::assertSame(['AM-07.01B', 'AM-07.02B'], Catalog::subcriteria('AM-07'));
        self::assertSame(['AM-07.01AS', 'AM-07.01AC'], Catalog::subcriteria('AM-07-ADD'));
        self::assertSame([], Catalog::subcriteria('AM-09-CUST'));
        self::assertSame([], Catalog::subcriteria('XX-99'));
    }

    public function testEveryItemIsBilingual(): void
    {
        foreach (Catalog::items() as $code => $item) {
            self::assertNotSame('', $item['fr'], $code);
            self::assertNotSame('', $item['en'], $code);
            self::assertNotSame($item['fr'], $item['en'], $code);
        }
        self::assertNotSame('', Catalog::title('AM-01', 'fr'));
        self::assertSame('', Catalog::title('XX-99'));
    }

    public function testRolesSeparateBasicAdditionalAndCustomerCriteria(): void
    {
        self::assertCount(168, Catalog::codesFor(Catalog::ROLE_PROVIDER));
        self::assertCount(168 + 79, Catalog::codesFor(Catalog::ROLE_PROVIDER_PLUS));
        self::assertCount(60, Catalog::codesFor(Catalog::ROLE_CUSTOMER));
        self::assertSame([], Catalog::codesFor('bogus'));
        self::assertCount(168 + 79 + 60, Catalog::codes());

        self::assertTrue(Catalog::inScope('AM-01', Catalog::ROLE_PROVIDER));
        self::assertFalse(Catalog::inScope('AM-01-ADD', Catalog::ROLE_PROVIDER));
        self::assertTrue(Catalog::inScope('AM-01-ADD', Catalog::ROLE_PROVIDER_PLUS));
        self::assertFalse(Catalog::inScope('AM-09', Catalog::ROLE_CUSTOMER));
        self::assertSame('AM-09', Catalog::numberOf('AM-09-CUST'));
    }

    public function testMappingsPointToExistingReferences(): void
    {
        $annexA = array_map('strval', array_keys(ControlCatalogDefaults::CONTROLS));
        foreach (Catalog::criteria() as $number => $criterion) {
            self::assertSame([], array_diff($criterion['annex_a'], $annexA), $number);
            self::assertSame(array_unique($criterion['annex_a']), $criterion['annex_a'], $number);
            self::assertSame([], array_diff($criterion['iso27017'], array_keys(Iso27017CatalogDefaults::OBJECTIVES)));
            self::assertSame([], array_diff($criterion['iso27018'], array_keys(Iso27018CatalogDefaults::OBJECTIVES)));
        }
        self::assertSame(Catalog::annexAFor('CRY-05'), Catalog::annexAFor('CRY-05-ADD'));
        self::assertContains('CRY-05', Catalog::criteriaForControl('A.8.24'));
        self::assertSame([], Catalog::criteriaForControl('A.0.0'));
        self::assertSame(array_keys(Catalog::criteria()), FrameworkCodes::codes(FrameworkSelection::BSI_C5));
    }

    public function testFrameworkIsOptional(): void
    {
        self::assertContains(FrameworkSelection::BSI_C5, FrameworkSelection::OPTIONAL);
    }

    public function testRulesFilterSortAndCompleteTheRegister(): void
    {
        self::assertSame('customer', Rules::normalizeCategory('customer'));
        self::assertSame('', Rules::normalizeCategory('admin'));
        self::assertSame('', Rules::normalizeCategory(['provider']));

        $rows = [['code' => 'AM-01-ADD'], ['code' => 'OIS-01'], ['code' => 'AM-09-CUST'], ['code' => 'AM-01']];
        self::assertSame(['OIS-01', 'AM-01'], array_column(Rules::inCatalog($rows, 'provider'), 'code'));
        self::assertSame(
            ['OIS-01', 'AM-01', 'AM-01-ADD'],
            array_column(Rules::inCatalog($rows, 'provider_plus'), 'code')
        );
        self::assertSame(['AM-09-CUST'], array_column(Rules::inCatalog($rows, 'customer'), 'code'));
        self::assertSame([], Rules::inCatalog($rows, ''));

        self::assertCount(306, Rules::missingCodes(['AM-01']));
        self::assertSame([], Rules::missingCodes(Catalog::codes()));
        self::assertSame(3, Rules::registerEntity([7, 3, 0], [3 => 'provider', 0 => 'customer']));
        self::assertNull(Rules::registerEntity([7], [7 => 'bogus']));
    }

    public function testSummaryIgnoresCriteriaThatDoNotApply(): void
    {
        $summary = Rules::summary([
            ['applicability' => 'yes', 'implementation_status' => 'implemented', 'users_id' => 2],
            ['applicability' => 'no', 'implementation_status' => 'not_started'],
            ['applicability' => 'yes', 'implementation_status' => 'not_started', 'due_date' => '2020-01-01'],
        ], '2026-01-01');
        self::assertSame([3, 2, 1, 1, 1, 1], [
            $summary['total'], $summary['applicable'], $summary['not_applicable'], $summary['done'],
            $summary['overdue'], $summary['unassigned'],
        ]);
    }
}
