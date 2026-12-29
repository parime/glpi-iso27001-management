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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Swift;

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\DoraCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\NistCsfCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\PciDssCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCampaign as Campaign;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftCatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Swift\SwiftRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1886 : identifiants, règles et campagne d'attestation Swift. Totaux de la version 2026 donnés par
 * les sources publiques citées dans SwiftCatalogDefaults : 26 mesures obligatoires et 6 recommandées.
 */
final class SwiftCatalogTest extends TestCase
{
    private const DATES = ['opening' => Campaign::DEFAULT_OPENING, 'closing' => Campaign::DEFAULT_CLOSING];

    public function testIdentifiersAndLevelsMatchThePublicSources(): void
    {
        self::assertSame(
            [1 => 5, 2 => 11, 3 => 1, 4 => 2, 5 => 4, 6 => 5, 7 => 4],
            array_count_values(array_map([Catalog::class, 'themeOf'], Catalog::codes()))
        );
        self::assertSame(
            ['mandatory' => 26, 'advisory' => 6],
            array_count_values(array_map([Catalog::class, 'levelFor'], Catalog::codes()))
        );
        self::assertSame(
            ['2.5A', '2.11A', '5.3A', '6.5A', '7.3A', '7.4A'],
            array_values(array_filter(
                Catalog::codes(),
                static fn (string $code): bool => Catalog::levelFor($code) === Catalog::ADVISORY
            ))
        );
        self::assertSame(['1', '2', '3', '4', '5', '6', '7'], Catalog::themes());
        self::assertSame('', Catalog::themeTitle('9'));
        self::assertSame('', Catalog::title('9.9'));
    }

    public function testEveryRequirementIsBilingualAndMapped(): void
    {
        $known = [
            'nist_csf' => array_map('strval', array_keys(NistCsfCatalogDefaults::SUBCATEGORIES)),
            'dora'     => array_map('strval', array_keys(DoraCatalogDefaults::REQUIREMENTS)),
            'pci_dss'  => array_map('strval', array_keys(PciDssCatalogDefaults::REQUIREMENTS)),
        ];
        $annexA = array_map('strval', array_keys(ControlCatalogDefaults::CONTROLS));
        foreach (Catalog::codes() as $code) {
            self::assertMatchesRegularExpression('/^[1-7]\.\d{1,2}A?$/', $code);
            self::assertNotSame('', Catalog::title($code, 'fr'), $code);
            self::assertNotSame(Catalog::title($code, 'fr'), Catalog::title($code, 'en'), $code);
            self::assertNotSame([], Catalog::annexAFor($code), $code);
            self::assertSame([], array_diff(Catalog::annexAFor($code), $annexA), $code);
            foreach ($known as $framework => $codes) {
                self::assertSame([], array_diff(Catalog::relatedFor($code, $framework), $codes), "$code, $framework");
            }
        }
        self::assertSame(Catalog::codes(), FrameworkCodes::codes(FrameworkSelection::SWIFT_CSCF));
        self::assertContains(FrameworkSelection::SWIFT_CSCF, FrameworkSelection::OPTIONAL);
    }

    /** L'architecture ne retire aucune mesure : rien de public ne dit lesquelles s'appliquent. */
    public function testArchitectureKeepsEveryRequirement(): void
    {
        self::assertSame('A4', Rules::normalizeCategory('A4'));
        self::assertSame('', Rules::normalizeCategory('a4'));
        self::assertSame('', Rules::normalizeCategory(['B']));
        $rows = [['code' => '2.10'], ['code' => '9.9'], ['code' => '2.2'], ['code' => '1.1']];
        foreach (Catalog::ARCHITECTURES as $architecture) {
            self::assertSame(['1.1', '2.2', '2.10'], array_column(Rules::inCatalog($rows, $architecture), 'code'));
        }
        self::assertSame([], Rules::inCatalog($rows, ''));
        self::assertCount(31, Rules::missingCodes(['2.10']));
        self::assertSame(3, Rules::registerEntity([7, 3, 0], [3 => 'B', 0 => 'A1']));
        self::assertNull(Rules::registerEntity([7], [7 => 'C']));
    }

    public function testOwnLevelReplacesTheOneOfTheCatalogue(): void
    {
        self::assertSame(Catalog::MANDATORY, Rules::levelOf(['code' => '2.7']));
        self::assertSame(Catalog::ADVISORY, Rules::levelOf(['code' => '2.7', 'level' => 'advisory']));
        self::assertSame(Catalog::MANDATORY, Rules::levelOf(['code' => '2.7', 'level' => '<b>']));
        self::assertSame('', Rules::normalizeLevel(['advisory']));
        $row = ['applicability' => 'yes', 'implementation_status' => 'verified'];
        $summary = Rules::summaryByLevel([
            ['code' => '1.1'] + $row, ['code' => '2.7', 'level' => 'advisory'] + $row, ['code' => '6.5A'] + $row,
        ], '2026-01-01');
        self::assertSame(['mandatory' => 1, 'advisory' => 2], array_map(
            static fn (array $level): int => $level['done'],
            $summary
        ));
    }

    public function testCampaignFollowsTheCalendar(): void
    {
        $open = Campaign::state(self::DATES, null, '2030-07-01');
        self::assertSame([2030, Campaign::OPEN, 183], [$open['year'], $open['state'], $open['days_left']]);
        self::assertSame(0, Campaign::state(self::DATES, null, '2030-12-31')['days_left']);

        // Avant l'ouverture : la campagne précédente compte encore.
        $before = Campaign::state(self::DATES, null, '2030-06-30');
        self::assertSame([2029, Campaign::MISSED], [$before['year'], $before['state']]);
        self::assertSame(Campaign::DONE, Campaign::state(self::DATES, '2029-09-15', '2030-06-30')['state']);
        self::assertSame(Campaign::OPEN, Campaign::state(self::DATES, '2029-09-15', '2030-07-01')['state']);

        $early = Campaign::state(['opening' => '03-01', 'closing' => '04-30'], null, '2030-05-02');
        self::assertSame(['2030-04-30', Campaign::MISSED], [$early['closes'], $early['state']]);
    }

    public function testInvalidDatesFallBackToTheDefaults(): void
    {
        self::assertSame('03-09', Campaign::dayOfYear('3', '9'));
        foreach ([['2', '29'], ['13', '1'], [null, '1'], [['1'], '1'], ['x', '1']] as [$month, $day]) {
            self::assertNull(Campaign::dayOfYear($month, $day));
        }
        self::assertSame(['opening' => '03-01', 'closing' => '04-30'], Campaign::settings('03-01', '04-30'));
        foreach ([['12-31', '07-01'], [null, null], ['07-01', 'x'], ['07-01-2', '12-31']] as [$opening, $closing]) {
            self::assertSame(self::DATES, Campaign::settings($opening, $closing));
        }
        self::assertSame('2030-02-28', Campaign::date('2030-02-28'));
        foreach (['2030-02-30', '28/02/2030', '', null, ['2030-02-28']] as $value) {
            self::assertNull(Campaign::date($value));
        }
    }

    public function testLevelsFingerprintFollowsTheClassificationOnly(): void
    {
        $rows = [['code' => '1.1', 'level' => ''], ['code' => '2.5A', 'level' => '', 'comment' => 'x']];
        $hash = Rules::levelsFingerprint('A1', $rows);
        self::assertSame($hash, Rules::levelsFingerprint('A1', array_reverse($rows)));
        self::assertSame($hash, Rules::levelsFingerprint('A1', [['code' => '1.1', 'level' => 'mandatory'], $rows[1]]));
        $changed = [['code' => '1.1', 'level' => 'advisory'], $rows[1]];
        self::assertNotSame($hash, Rules::levelsFingerprint('A1', $changed));
        self::assertNotSame($hash, Rules::levelsFingerprint('B', $rows));
    }
}
