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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Ii901;

use GlpiPlugin\Grcmanager\Services\Control\ControlCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudCatalogDefaults;
use GlpiPlugin\Grcmanager\Services\Ii901\Ii901Catalog as Catalog;
use GlpiPlugin\Grcmanager\Services\Ii901\Ii901Rules as Rules;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1882 : catalogue et règles de l'II 901 (texte signé du 28 janvier 2015).
 */
final class Ii901CatalogTest extends TestCase
{
    /** Nombre de règles de l'annexe 1 par préfixe et objectifs couverts, relevés sur le texte. */
    private const ANNEX = [
        'ORG' => [8, 1, 1], 'RH' => [6, 2, 2], 'GDB' => [4, 3, 4], 'INT' => [10, 5, 8], 'PHY' => [16, 9, 11],
        'RES' => [16, 12, 17], 'ARCHI' => [3, 18, 18], 'EXP' => [71, 19, 24], 'PDT' => [26, 25, 28],
        'DEV' => [9, 29, 31], 'TI' => [4, 32, 32], 'PCA' => [8, 33, 33], 'CONTR' => [1, 34, 34],
    ];

    public function testCatalogFollowsTheOfficialText(): void
    {
        $articles = [];
        $annex = [];
        foreach (array_keys(Catalog::rules()) as $code) {
            if (Catalog::part($code) === Catalog::PART_ANNEX) {
                $annex[Catalog::themeOf($code)][] = Catalog::objective($code);
            } else {
                $articles[$code] = Catalog::part($code);
                $this->assertSame(0, Catalog::objective($code));
            }
        }
        $this->assertSame(array_map(static fn (int $n): string => 'Art. ' . $n, range(5, 18)), array_keys($articles));
        $this->assertSame(Catalog::PART_SENSITIVE, $articles['Art. 12']);
        $this->assertSame(Catalog::PART_RESTRICTED, $articles['Art. 13']);
        $this->assertSame(array_keys(self::ANNEX), array_keys($annex), 'Ordre du texte.');
        foreach (self::ANNEX as $prefix => [$count, $first, $last]) {
            $this->assertCount($count, $annex[$prefix], $prefix);
            $this->assertSame(range($first, $last), array_values(array_unique($annex[$prefix])), $prefix);
        }
        $this->assertSame(182, array_sum(array_map('count', $annex)));
        $this->assertSame(22, Catalog::objective('EXP-DOM-SERV'));
    }

    public function testEveryRuleHasItsOwnTitleAndKnownControls(): void
    {
        $titles = [];
        foreach (Catalog::rules() as $code => $rule) {
            foreach (['fr', 'en'] as $language) {
                $title = Catalog::title($code, $language);
                $this->assertNotSame('', $title, $code);
                $this->assertStringNotContainsString("\u{2014}", $title, $code);
                $titles[] = $title;
            }
            $this->assertNotSame([], $rule['annex_a'], $code);
            foreach ($rule['annex_a'] as $control) {
                $this->assertArrayHasKey($control, ControlCatalogDefaults::CONTROLS, $code);
                $this->assertContains($code, Catalog::rulesForControl($control));
            }
            $this->assertNotSame('', Catalog::themeTitle(Catalog::themeOf($code), 'fr'), $code);
            $this->assertLessThanOrEqual(32, strlen($code), 'Largeur de la colonne code.');
        }
        $this->assertSame($titles, array_values(array_unique($titles)));
        $this->assertSame(array_keys(Catalog::rules()), FrameworkCodes::codes(FrameworkSelection::II901));
        $this->assertSame('', Catalog::title('ZZ-1'));
        $this->assertSame([], Catalog::annexAFor('ZZ-1'));
    }

    public function testProfilesFollowArticle4(): void
    {
        $this->assertCount(196, Rules::codes(Rules::PROFILE_RESTRICTED));
        $this->assertCount(190, Rules::codes(Rules::PROFILE_SENSITIVE));
        $this->assertNotContains('Art. 14', Rules::codes(Rules::PROFILE_SENSITIVE));
        $this->assertSame(
            ['Art. 13', 'Art. 14', 'Art. 15', 'Art. 16', 'Art. 17', 'Art. 18'],
            Rules::codes(Rules::PROFILE_STATE_RESTRICTED)
        );
        $this->assertSame([], Rules::codes('bogus'));
        $this->assertSame(Rules::PROFILE_SENSITIVE, Rules::normalizeProfile('sensitive'));
        foreach (['bogus', '', null, 1, ['sensitive']] as $value) {
            $this->assertSame('', Rules::normalizeProfile($value));
        }
        foreach (array_keys(Rules::PROFILES) as $profile) {
            $this->assertLessThanOrEqual(16, strlen($profile), 'Largeur de la colonne profile.');
        }
    }

    public function testRowsAreSortedLimitedToTheProfileAndCounted(): void
    {
        $rows = Rules::inProfile([
            ['code' => 'RH-SSI', 'implementation_status' => 'bogus', 'due_date' => '2020-01-01', 'users_id' => 0],
            ['code' => 'Art. 14', 'implementation_status' => 'verified'],
            ['code' => 'Art. 5', 'implementation_status' => 'implemented', 'users_id' => 3],
            ['code' => 'ORG-SSI', 'applicability' => 'no', 'justification' => 'x'],
            ['code' => 'ZZ-1'],
        ], Rules::PROFILE_SENSITIVE);
        $this->assertSame(['Art. 5', 'ORG-SSI', 'RH-SSI'], array_column($rows, 'code'));
        $this->assertSame('not_started', $rows[2]['implementation_status']);

        $summary = Rules::summary($rows, '2020-06-01');
        $this->assertSame([3, 2, 1, 1, 1, 1], [
            $summary['total'], $summary['applicable'], $summary['not_applicable'], $summary['done'],
            $summary['overdue'], $summary['unassigned'],
        ]);
    }

    public function testNeighboursShareAnAnnexAControl(): void
    {
        $perspective = SecNumCloudCatalogDefaults::PERSPECTIVE_PROVIDER;
        $related = Catalog::neighbours('EXP-PROT-MALV', $perspective);
        $this->assertSame([
            FrameworkSelection::ANSSI, FrameworkSelection::MSS, FrameworkSelection::NIS2,
            FrameworkSelection::SECNUMCLOUD,
        ], array_keys($related));
        $this->assertSame(
            SecNumCloudCatalogDefaults::requirementsForControl('A.8.7', $perspective),
            $related[FrameworkSelection::SECNUMCLOUD]
        );
        $this->assertSame([], Catalog::neighbours('ZZ-1', $perspective));
    }
}
