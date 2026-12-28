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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Incident;

use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Catalog;
use GlpiPlugin\Grcmanager\Services\Incident\Iso27035Rules;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/** Issue #1877 : catalogue ISO/IEC 27035 et règles de son registre. */
final class Iso27035CatalogTest extends TestCase
{
    /** Indicateurs calculés par Itsm\Iso27035IncidentEvidence (classe dépendante de GLPI). */
    private const INDICATORS = [
        'reporting', 'qualification', 'response', 'notifications', 'action_log', 'lessons', 'improvements',
        'exercises', 'playbooks', 'contacts',
    ];

    public function testEveryPointIsCompleteAndWellNumbered(): void
    {
        $codes = Iso27035Catalog::codes();
        self::assertCount(40, $codes);
        foreach ($codes as $code) {
            // Parties 1 et 2 seulement, articles 4 à 12.
            self::assertMatchesRegularExpression('/^[12]-([4-9]|1[0-2])(\.\d+)*$/', $code);
            self::assertLessThanOrEqual(16, strlen($code), 'Taille de la colonne.');
            self::assertContains(Iso27035Catalog::phaseOf($code), Iso27035Catalog::PHASES, $code);
            self::assertNotSame('', Iso27035Catalog::title($code, 'fr'), $code);
            self::assertNotSame(
                Iso27035Catalog::title($code, 'fr'),
                Iso27035Catalog::title($code, 'en'),
                $code
            );
            self::assertNotSame([], Iso27035Catalog::listOf($code, 'annex_a'), $code);
            self::assertSame(
                [],
                array_diff(Iso27035Catalog::listOf($code, 'modules'), Iso27035Catalog::MODULES),
                $code
            );
        }
        self::assertSame(
            Iso27035Catalog::PHASES,
            array_values(array_unique(array_map(Iso27035Catalog::phaseOf(...), $codes))),
            'Rangés par phase, dans l\'ordre.'
        );
    }

    /** Les cinq phases du processus de l'édition 2023 : articles 5.2 à 5.6 de la partie 1. */
    public function testThePhasesOfThe2023EditionAreThere(): void
    {
        $phases = array_combine(['1-5.2', '1-5.3', '1-5.4', '1-5.5', '1-5.6'], Iso27035Catalog::PHASES);
        foreach ($phases as $code => $phase) {
            self::assertSame($phase, Iso27035Catalog::phaseOf($code));
        }
    }

    public function testMappingsCiteKnownRequirements(): void
    {
        $lists = array_combine(Iso27035Catalog::RELATED, Iso27035Catalog::RELATED)
            + ['annex_a' => FrameworkSelection::ISO27001];
        foreach ($lists as $list => $framework) {
            $known = FrameworkCodes::codes($framework) ?? [];
            self::assertNotSame([], $known, $framework);
            foreach (Iso27035Catalog::codes() as $code) {
                self::assertSame([], array_diff(Iso27035Catalog::listOf($code, $list), $known), "$code, $list");
            }
        }
        // Mesures de l'Annexe A sur les incidents : chacune est reliée à au moins un point.
        foreach (['A.5.24', 'A.5.25', 'A.5.26', 'A.5.27', 'A.5.28', 'A.6.8'] as $control) {
            self::assertNotSame([], Iso27035Catalog::codesCiting('annex_a', $control), $control);
        }
        self::assertSame(Iso27035Catalog::codes(), FrameworkCodes::codes(FrameworkSelection::ISO27035));
    }

    public function testIndicatorsAndPointsMatch(): void
    {
        $cited = [];
        foreach (Iso27035Catalog::codes() as $code) {
            $cited = array_merge($cited, Iso27035Catalog::listOf($code, 'evidence'));
        }
        self::assertEqualsCanonicalizing(self::INDICATORS, array_values(array_unique($cited)));
    }

    public function testUnknownValuesGiveNothing(): void
    {
        self::assertSame('27035-1, 5.4', Iso27035Catalog::reference('1-5.4'));
        self::assertSame('bogus', Iso27035Catalog::reference('bogus'));
        self::assertSame('', Iso27035Catalog::phaseOf('9-9'));
        self::assertSame('', Iso27035Catalog::title('9-9'));
        self::assertSame([], Iso27035Catalog::listOf('1-5.4', 'fr'));
        self::assertSame([], Iso27035Catalog::codesCiting('annex_a', 'A.99'));
    }

    public function testRegisterRules(): void
    {
        self::assertSame('followed', Iso27035Rules::normalizeCategory('followed'));
        foreach (['', 'bogus', null, 1, ['followed']] as $value) {
            self::assertSame('', Iso27035Rules::normalizeCategory($value));
        }
        self::assertCount(39, Iso27035Rules::missingCodes(['1-5.4', 'bogus']));

        // Ordre du catalogue, codes inconnus écartés, rien sans registre.
        $rows = [['code' => '1-5.6'], ['code' => 'bogus'], ['code' => '1-5.2']];
        self::assertSame(
            ['1-5.2', '1-5.6'],
            array_column(Iso27035Rules::inCatalog($rows, Iso27035Rules::FOLLOWED), 'code')
        );
        self::assertSame([], Iso27035Rules::inCatalog($rows, ''));

        // Registre de l'entité, sinon du premier parent suivi.
        self::assertSame(3, Iso27035Rules::registerEntity([3, 2, 0], [3 => 'followed', 0 => 'followed']));
        self::assertSame(0, Iso27035Rules::registerEntity([3, 2, 0], [2 => 'bogus', 0 => 'followed']));
        self::assertNull(Iso27035Rules::registerEntity([3, 2, 0], [4 => 'followed']));

        $summary = Iso27035Rules::summary([
            ['applicability' => 'yes', 'implementation_status' => 'verified', 'users_id' => 2],
            ['applicability' => 'yes', 'implementation_status' => 'not_started', 'due_date' => '2020-01-01'],
            ['applicability' => 'no', 'implementation_status' => 'not_started'],
        ], '2026-12-28');
        self::assertSame([3, 2, 1, 1], [
            $summary['total'], $summary['applicable'], $summary['done'], $summary['overdue'],
        ]);
    }
}
