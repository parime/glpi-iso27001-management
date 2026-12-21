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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Mapping;

use GlpiPlugin\Grcmanager\Services\Mapping\MappingLookup;
use GlpiPlugin\Grcmanager\Services\Mapping\MappingRelationship;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1448 : correspondances d'une exigence lues dans les deux sens, relation donnée du point de
 * vue de l'exigence cherchée.
 */
final class MappingLookupTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private static function tables(): array
    {
        return [
            [
                'id' => 1, 'name' => 'NIS2 vers groupe', 'source_framework' => 'nis2', 'target_framework' => 'custom_7',
                'entries' => [
                    self::entry('21.2.a', 'GRP-01', MappingRelationship::SOURCE_IN_TARGET),
                    self::entry('21.2.b', 'GRP-02', MappingRelationship::EQUIVALENT),
                ],
            ],
            [
                'id' => 2, 'name' => 'Qualité vers groupe', 'source_framework' => 'standard_iso9001',
                'target_framework' => 'custom_7',
                'entries' => [
                    ['source_code' => '7.5', 'target_code' => 'grp-01', 'relationship' => MappingRelationship::PARTIAL],
                ],
            ],
            [
                'id' => 3, 'name' => 'Sans rapport', 'source_framework' => 'dora', 'target_framework' => 'pci_dss',
                'entries' => [self::entry('GRP-01', '1', MappingRelationship::RELATED)],
            ],
        ];
    }

    public function testRequirementIsFoundAsSourceAndAsTargetWithTheRelationshipFromItsSide(): void
    {
        $found = MappingLookup::find(self::tables(), 'custom_7', 'GRP-01');

        $this->assertSame(
            [
                [1, 'nis2', '21.2.a', MappingRelationship::TARGET_IN_SOURCE],
                [2, 'standard_iso9001', '7.5', MappingRelationship::PARTIAL],
            ],
            array_map(
                static fn (array $m): array => [$m['mapping_id'], $m['framework'], $m['code'], $m['relationship']],
                $found
            ),
            'GRP-01 couvre 21.2.a (inverse de « incluse »), casse ignorée, table d\'autres référentiels écartée.'
        );
    }

    public function testFromTheSourceSideTheStoredRelationshipIsKept(): void
    {
        $found = MappingLookup::find(self::tables(), 'nis2', '21.2.a');

        $this->assertSame([['custom_7', 'GRP-01', MappingRelationship::SOURCE_IN_TARGET]], array_map(
            static fn (array $m): array => [$m['framework'], $m['code'], $m['relationship']],
            $found
        ));
        $this->assertSame([], MappingLookup::find(self::tables(), 'nis2', '  '));
        $this->assertSame([], MappingLookup::find(self::tables(), 'nis2', '23.1'));
    }

    public function testInverseRelationshipsAndFullCoverage(): void
    {
        $subset   = MappingRelationship::SOURCE_IN_TARGET;
        $superset = MappingRelationship::TARGET_IN_SOURCE;
        $this->assertSame($superset, MappingRelationship::inverse($subset));
        $this->assertSame($subset, MappingRelationship::inverse($superset));
        $symmetrics = [MappingRelationship::EQUIVALENT, MappingRelationship::PARTIAL, MappingRelationship::RELATED];
        foreach ($symmetrics as $symmetric) {
            $this->assertSame($symmetric, MappingRelationship::inverse($symmetric));
        }
        $this->assertTrue(MappingRelationship::coversFully(MappingRelationship::EQUIVALENT));
        $this->assertSame($subset, MappingRelationship::known($subset));
        $this->assertSame(MappingRelationship::RELATED, MappingRelationship::known('inconnue'));
        $this->assertSame(MappingRelationship::RELATED, MappingRelationship::known(null));
        $this->assertTrue(MappingRelationship::coversFully(MappingRelationship::SOURCE_IN_TARGET));
        $this->assertFalse(MappingRelationship::coversFully(MappingRelationship::PARTIAL));
        $this->assertFalse(MappingRelationship::coversFully(MappingRelationship::TARGET_IN_SOURCE));
    }

    public function testRelationshipCellsInEnglishFrenchOrSymbols(): void
    {
        $this->assertSame(MappingRelationship::EQUIVALENT, MappingRelationship::fromCell('Equal'));
        $this->assertSame(MappingRelationship::EQUIVALENT, MappingRelationship::fromCell('='));
        $this->assertSame(MappingRelationship::SOURCE_IN_TARGET, MappingRelationship::fromCell('subset of'));
        $this->assertSame(MappingRelationship::SOURCE_IN_TARGET, MappingRelationship::fromCell('Incluse dans'));
        $this->assertSame(MappingRelationship::TARGET_IN_SOURCE, MappingRelationship::fromCell('superset-of'));
        $this->assertSame(MappingRelationship::PARTIAL, MappingRelationship::fromCell('intersects with'));
        $this->assertSame(MappingRelationship::RELATED, MappingRelationship::fromCell(''));
        $this->assertSame('', MappingRelationship::fromCell('peut-être'));
    }

    public function testCountByRelationshipListsEveryRelationship(): void
    {
        $counts = MappingLookup::countByRelationship([
            ['relationship' => MappingRelationship::EQUIVALENT],
            ['relationship' => MappingRelationship::EQUIVALENT],
            ['relationship' => MappingRelationship::PARTIAL],
            ['relationship' => 'inconnue'],
        ]);

        $this->assertSame(MappingRelationship::ALL, array_keys($counts));
        $this->assertSame(2, $counts[MappingRelationship::EQUIVALENT]);
        $this->assertSame(1, $counts[MappingRelationship::PARTIAL]);
        $this->assertSame(0, $counts[MappingRelationship::RELATED]);
    }

    /**
     * @return array{source_code: string, target_code: string, relationship: string}
     */
    private static function entry(string $source, string $target, string $relationship): array
    {
        return ['source_code' => $source, 'target_code' => $target, 'relationship' => $relationship];
    }
}
