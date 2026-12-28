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

namespace GlpiPlugin\Grcmanager\Tests\Services\Control;

use GlpiPlugin\Grcmanager\Services\Compliance\FrameworkCatalogMeasures;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\Iso23894CatalogDefaults as Catalog;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use GlpiPlugin\Grcmanager\Services\Risk\InfrastructureRiskCatalog;
use PHPUnit\Framework\TestCase;

/** Issue #1878 : catalogue ISO/IEC 23894 (numéros vérifiés, textes du projet, correspondances). */
final class Iso23894CatalogDefaultsTest extends TestCase
{
    /** Numéros des sommaires publics cités par le catalogue, sans les articles « généralités ». */
    private const CLAUSES = [
        '4', '5.2', '5.3', '5.4.1', '5.4.2', '5.4.3', '5.4.4', '5.4.5', '5.5', '5.6', '5.7.1', '5.7.2',
        '6.2', '6.3.2', '6.3.3', '6.3.4', '6.4.2', '6.4.3', '6.4.4', '6.5.2', '6.5.3', '6.6', '6.7',
    ];

    public function testOnlyVerifiedNumbersAreUsed(): void
    {
        self::assertSame(self::CLAUSES, array_map('strval', array_keys(Catalog::OBJECTIVES)));
        self::assertSame(self::CLAUSES, FrameworkCodes::codes(FrameworkSelection::ISO23894));
        $annexes = array_merge(
            array_map(static fn (int $n): string => 'B.' . $n, range(2, 8)),
            array_map(static fn (int $n): string => 'A.' . $n, range(2, 12))
        );
        self::assertSame($annexes, array_keys(Catalog::TOPICS));
    }

    public function testClausesAreCompleteAndMappedToExistingControls(): void
    {
        $controls = FrameworkCodes::codes(FrameworkSelection::ISO27001);
        self::assertNotNull($controls);
        foreach (Catalog::OBJECTIVES as $code => $objective) {
            self::assertArrayHasKey($objective['theme'], Catalog::THEMES, (string) $code);
            self::assertNotSame('', trim($objective['fr']));
            self::assertNotSame('', trim($objective['en']));
            self::assertNotSame([], $objective['annex_a'], (string) $code);
            self::assertSame([], array_diff($objective['annex_a'], $controls), (string) $code);
            self::assertSame([], array_diff($objective['modules'], Catalog::MODULES), (string) $code);
        }
        self::assertCount(count(self::CLAUSES), FrameworkCatalogMeasures::measures(FrameworkSelection::ISO23894));
        self::assertContains('6.6', Catalog::objectivesForControl('A.8.16'));
        self::assertSame(['4', '5.2', '5.4.2'], Catalog::objectivesForControl('A.5.1'));
        self::assertSame([], Catalog::objectivesForControl('A.7.12'));
    }

    public function testTopicsOnlyCiteKnownScenariosAndReferences(): void
    {
        foreach (Catalog::TOPICS as $code => $topic) {
            foreach (['title_fr', 'title_en', 'fr', 'en'] as $field) {
                self::assertNotSame('', trim($topic[$field]), $code);
            }
            self::assertSame(
                str_starts_with($code, 'B.') ? Catalog::GROUP_SOURCE : Catalog::GROUP_STAKE,
                $topic['group']
            );
            foreach ($topic['scenarios'] as $scenario) {
                self::assertSame(InfrastructureRiskCatalog::GROUP_AI, InfrastructureRiskCatalog::group($scenario));
                self::assertTrue(InfrastructureRiskCatalog::isKey($scenario), $scenario);
            }
            foreach ($topic['related'] as $framework => $codes) {
                self::assertSame([], array_diff($codes, FrameworkCodes::codes($framework) ?? []), $code);
            }
        }
        $used = array_merge(...array_column(Catalog::TOPICS, 'scenarios'));
        $known = array_filter(
            InfrastructureRiskCatalog::keys(),
            static fn (string $key): bool => InfrastructureRiskCatalog::GROUP_AI
                === InfrastructureRiskCatalog::group($key)
        );
        self::assertSame([], array_diff($known, $used), 'Chaque risque type d\'IA est proposé quelque part.');
    }

    public function testTheFrameworkIsOptional(): void
    {
        self::assertContains(FrameworkSelection::ISO23894, FrameworkSelection::OPTIONAL);
        self::assertArrayHasKey(FrameworkSelection::ISO23894, FrameworkSelection::FRAMEWORKS);
    }
}
