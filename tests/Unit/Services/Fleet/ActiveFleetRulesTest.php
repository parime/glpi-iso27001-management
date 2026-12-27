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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Fleet;

use GlpiPlugin\Grcmanager\Services\Fleet\ActiveFleetRules as R;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1818 : parc actif selon les statuts GLPI, logique pure sur des données fictives.
 */
final class ActiveFleetRulesTest extends TestCase
{
    public function testIdsAreNormalized(): void
    {
        $this->assertSame([3, 7], R::normalizeIds(['7', 3, 'x', -2, 0, '3', null, '1.5', [4]]));
        $this->assertSame([], R::normalizeIds([]));
    }

    public function testParentStateBringsAllItsSubStates(): void
    {
        // 1 En service > 2 Prêt > 3 Prêt longue durée ; 4 Retiré > 5 Perdu ; 6 Stock.
        $parents = [1 => 0, 2 => 1, 3 => 2, 4 => 0, 5 => 4, 6 => 0];

        $this->assertSame([1, 2, 3], R::withDescendants([1], $parents));
        $this->assertSame([2, 3], R::withDescendants([2], $parents), 'Un sous-statut seul ne prend pas son parent.');
        $this->assertSame([1, 2, 3, 6], R::withDescendants([6, 1], $parents));
        $this->assertSame([], R::withDescendants([], $parents));
        $this->assertSame([99], R::withDescendants([99], $parents), 'Statut inconnu de l\'arbre : gardé seul.');
    }

    public function testInconsistentHierarchyDoesNotLoop(): void
    {
        // Boucle en base : 1 > 2 > 1, et un statut parent de lui-même.
        $this->assertSame([1, 2], R::withDescendants([1], [1 => 2, 2 => 1]));
        $this->assertSame([5], R::withDescendants([5], [5 => 5]));
    }

    public function testNoSettingMeansNoFilter(): void
    {
        $this->assertNull(R::allowedStates([], true));
        $this->assertNull(R::allowedStates([], false));
        $this->assertTrue(R::isActive(4, null));
        $this->assertTrue(R::isActive(R::NO_STATE, null));
    }

    public function testEquipmentWithoutStatus(): void
    {
        $with = R::allowedStates([1, 2], true);
        $without = R::allowedStates([1, 2], false);

        $this->assertSame([R::NO_STATE, 1, 2], $with);
        $this->assertSame([1, 2], $without);
        $this->assertTrue(R::isActive(R::NO_STATE, $with), 'Sans statut : compté par défaut.');
        $this->assertFalse(R::isActive(R::NO_STATE, $without));
        $this->assertTrue(R::isActive(2, $without));
        $this->assertFalse(R::isActive(4, $with));
        $this->assertTrue(R::isActive(-1, $with), 'Valeur négative lue comme sans statut.');
    }
}
