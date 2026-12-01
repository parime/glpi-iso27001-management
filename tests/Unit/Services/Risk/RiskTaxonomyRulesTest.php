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

use GlpiPlugin\Grcmanager\Services\Risk\RiskTaxonomyRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1181 : taxonomie hiérarchique, héritage de l'appétence, garde-fous de l'arbre.
 */
final class RiskTaxonomyRulesTest extends TestCase
{
    /**
     * Famille ajoutée 1 > 2 > 3, et 4 directement sous une famille d'origine.
     *
     * @return array<int, array{parent: int, name: string, is_family: bool, appetite_level: string,
     *     tolerance_level: string, statement: string}>
     */
    private function nodes(): array
    {
        $node = static fn (
            int $parent,
            string $name,
            bool $family = false,
            string $appetite = '',
            string $tolerance = ''
        ): array => [
            'parent' => $parent, 'name' => $name, 'is_family' => $family,
            'appetite_level' => $appetite, 'tolerance_level' => $tolerance,
            'statement' => $appetite === '' ? '' : 'S-' . $name,
        ];

        return [
            1 => $node(0, 'PHPUNIT-TAXO-FAM', true),
            2 => $node(1, 'PHPUNIT-TAXO-B', false, 'low', 'medium'),
            3 => $node(2, 'PHPUNIT-TAXO-C'),
            4 => $node(0, 'PHPUNIT-TAXO-D'),
        ];
    }

    public function testFamilyKeyRoundTrip(): void
    {
        self::assertSame('tx12', Rules::familyKey(12));
        self::assertSame(12, Rules::familyNodeId('tx12'));
        self::assertSame(0, Rules::familyNodeId('technical'));
        self::assertSame(0, Rules::familyNodeId('tx0'));
        self::assertSame(0, Rules::familyNodeId('tx12x'));
    }

    public function testChainStopsOnLoopsAndUnknownParents(): void
    {
        self::assertSame([3, 2, 1], Rules::chain($this->nodes(), 3));
        self::assertSame([], Rules::chain($this->nodes(), 99));
        $loop = [1 => ['parent' => 2], 2 => ['parent' => 1]];
        self::assertSame([1, 2], Rules::chain($loop, 1));
    }

    public function testCycleDetection(): void
    {
        self::assertTrue(Rules::wouldCycle($this->nodes(), 2, 3));
        self::assertTrue(Rules::wouldCycle($this->nodes(), 2, 2));
        self::assertFalse(Rules::wouldCycle($this->nodes(), 3, 4));
        self::assertFalse(Rules::wouldCycle($this->nodes(), 0, 3));
    }

    public function testDepthIgnoresTheFamilyRow(): void
    {
        self::assertSame(0, Rules::depth($this->nodes(), 1));
        self::assertSame(2, Rules::depth($this->nodes(), 3));
        self::assertSame(1, Rules::depth($this->nodes(), 4));
    }

    public function testAppetiteIsInheritedFromTheClosestAncestor(): void
    {
        $family = ['appetite_level' => 'high', 'tolerance_level' => 'critical', 'statement' => 'F'];
        $own = Rules::effective($this->nodes(), 2, $family);
        self::assertSame(
            ['low', 'medium', 2, true],
            [$own['appetite'], $own['tolerance'], $own['source'], $own['defined']]
        );
        self::assertSame('S-PHPUNIT-TAXO-B', $own['statement']);

        $inherited = Rules::effective($this->nodes(), 3, $family);
        self::assertSame(['low', 'medium', 2], [$inherited['appetite'], $inherited['tolerance'], $inherited['source']]);

        $fromFamily = Rules::effective($this->nodes(), 4, $family);
        self::assertSame(['high', 'critical', 0, true], [
            $fromFamily['appetite'], $fromFamily['tolerance'], $fromFamily['source'], $fromFamily['defined'],
        ]);

        $nothing = Rules::effective($this->nodes(), 4, null);
        self::assertFalse($nothing['defined']);
        self::assertSame('', $nothing['appetite']);
    }

    public function testPathAndTreeOrder(): void
    {
        self::assertSame(
            'PHPUNIT-TAXO-FAM > PHPUNIT-TAXO-B > PHPUNIT-TAXO-C',
            Rules::path($this->nodes(), 3, 'PHPUNIT-TAXO-FAM')
        );
        self::assertSame('Family/PHPUNIT-TAXO-D', Rules::path($this->nodes(), 4, 'Family', '/'));
        self::assertSame([2 => 0, 3 => 1], Rules::treeOrder($this->nodes(), 1));
        self::assertSame([4 => 0, 1 => 0, 2 => 1, 3 => 2], Rules::treeOrder($this->nodes()));
    }

    public function testVelocityAndTrendAreClosedLists(): void
    {
        self::assertSame('weeks', Rules::normalizeVelocity('weeks'));
        self::assertSame('', Rules::normalizeVelocity('tomorrow'));
        self::assertSame('', Rules::normalizeVelocity(['weeks']));
        self::assertSame('decreasing', Rules::normalizeTrend('decreasing'));
        self::assertSame('', Rules::normalizeTrend(null));
    }
}
