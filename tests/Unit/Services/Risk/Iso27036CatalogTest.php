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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Risk;

use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Risk\Iso27036Catalog;
use PHPUnit\Framework\TestCase;

/** Issue #1876 : catalogue ISO/IEC 27036-2. */
final class Iso27036CatalogTest extends TestCase
{
    /** Processus numérotés au sommaire public de l'édition 2022 (articles 6 et 7). */
    private const CLAUSES = [
        '6.1.1', '6.1.2',
        '6.2.1', '6.2.2', '6.2.3', '6.2.4', '6.2.5', '6.2.6',
        '6.3.1', '6.3.2', '6.3.3', '6.3.4', '6.3.5', '6.3.6', '6.3.7', '6.3.8',
        '6.4.1', '6.4.2',
        '7.1', '7.2', '7.3', '7.4', '7.5',
    ];

    public function testThePointsAreTheProcessesOfThePublicTableOfContents(): void
    {
        self::assertSame(
            array_map(static fn (string $clause): string => '2-' . $clause, self::CLAUSES),
            Iso27036Catalog::codes()
        );
        self::assertSame(['2-7.1', '2-7.2', '2-7.3', '2-7.4', '2-7.5'], Iso27036Catalog::steps());
    }

    public function testEveryPointIsComplete(): void
    {
        $themes = [];
        foreach (Iso27036Catalog::codes() as $code) {
            $themes[Iso27036Catalog::themeOf($code)] = true;
            $titles = [Iso27036Catalog::title($code, 'fr'), Iso27036Catalog::title($code, 'en')];
            self::assertNotContains('', $titles, $code);
            self::assertNotSame($titles[0], $titles[1], $code);
            self::assertNotSame([], Iso27036Catalog::listOf($code, 'annex_a'), $code);
            self::assertSame(
                [],
                array_diff(Iso27036Catalog::listOf($code, 'modules'), Iso27036Catalog::MODULES),
                $code
            );
        }
        self::assertSame(Iso27036Catalog::THEMES, array_keys($themes));
    }

    public function testMappingsCiteKnownRequirements(): void
    {
        $lists = ['annex_a' => FrameworkSelection::ISO27001]
            + array_combine(Iso27036Catalog::RELATED, Iso27036Catalog::RELATED);
        foreach ($lists as $list => $framework) {
            $known = FrameworkCodes::codes($framework) ?? [];
            self::assertNotSame([], $known, $framework);
            foreach (Iso27036Catalog::codes() as $code) {
                self::assertSame([], array_diff(Iso27036Catalog::listOf($code, $list), $known), "$code, $list");
            }
        }
        // Mesures de l'Annexe A sur les fournisseurs : chacune est reliée à au moins un point.
        foreach (['A.5.19', 'A.5.20', 'A.5.21', 'A.5.22', 'A.5.23'] as $control) {
            self::assertNotSame([], Iso27036Catalog::codesForControl($control), $control);
        }
        self::assertSame(Iso27036Catalog::codes(), FrameworkCodes::codes(FrameworkSelection::ISO27036));
    }

    public function testUnknownValuesGiveNothing(): void
    {
        self::assertSame('27036-2, 7.3', Iso27036Catalog::reference('2-7.3'));
        self::assertSame('bogus', Iso27036Catalog::reference('bogus'));
        self::assertSame('', Iso27036Catalog::themeOf('2-9'));
        self::assertSame('', Iso27036Catalog::title('2-9'));
        self::assertSame([], Iso27036Catalog::listOf('2-7.3', 'fr'));
        self::assertSame([], Iso27036Catalog::codesForControl('A.99'));
    }
}
