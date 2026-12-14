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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Standard;

use GlpiPlugin\Grcmanager\Services\Standard\ItemStandardRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules as S;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1529 (lot C) : le champ « Normes » n'élargit jamais l'accès.
 */
final class ItemStandardRulesTest extends TestCase
{
    public function testOnlyGrantedStandardsChangeAndOthersAreKept(): void
    {
        // Profil qualité : ajoute la 9001 à un audit du SMSI, sans pouvoir toucher au SMSI.
        $this->assertSame(
            [S::ISO27001, S::ISO9001],
            ItemStandardRules::merge([S::ISO27001], [S::ISO9001], [S::ISO9001])
        );
        // Une norme non accordée cochée dans la requête est ignorée.
        $this->assertSame([S::ISO9001], ItemStandardRules::merge([], [S::ISO9001, S::ISO27001], [S::ISO9001]));
        // Décocher la 9001 garde le SMSI, que le profil ne voit pas.
        $this->assertSame([S::ISO27001], ItemStandardRules::merge([S::ISO27001, S::ISO9001], [], [S::ISO9001]));
        // Clés inconnues et doublons écartés.
        $this->assertSame([S::ISO9001], ItemStandardRules::merge([], ['x', S::ISO9001, S::ISO9001], [S::ISO9001]));
    }

    public function testRemovingTheLastStandardIsRefused(): void
    {
        $this->assertNull(ItemStandardRules::merge([S::ISO27001], [], [S::ISO27001]));
        // Un objet sans rattachement reste sans rattachement.
        $this->assertSame([], ItemStandardRules::merge([], [], [S::ISO27001]));
    }

    public function testChoicesSplitEditableAndReadOnlyStandards(): void
    {
        $this->assertSame(
            ['editable' => [S::ISO9001], 'readonly' => [S::ISO27001]],
            ItemStandardRules::choices([S::ISO27001, S::ISO9001], [S::ISO9001])
        );
        $this->assertSame(
            ['editable' => [S::ISO27001, S::GDPR], 'readonly' => []],
            ItemStandardRules::choices([], [S::GDPR, S::ISO27001])
        );
    }
}
