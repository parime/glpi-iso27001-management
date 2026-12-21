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

use GlpiPlugin\Grcmanager\Services\Control\CustomFrameworkCatalog;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Mapping\FrameworkCodes;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1448 : exigences connues de chaque référentiel, pour vérifier les codes d'une table.
 */
final class FrameworkCodesTest extends TestCase
{
    protected function tearDown(): void
    {
        CustomFrameworkCatalog::reset();
        parent::tearDown();
    }

    public function testEveryBuiltInFrameworkWithACatalogHasItsCodes(): void
    {
        foreach (array_keys(FrameworkSelection::FRAMEWORKS) as $key) {
            $codes = FrameworkCodes::codes($key);
            if ($codes === null) {
                continue;
            }
            $this->assertNotSame([], $codes, $key);
            $this->assertSame(count($codes), count(array_unique($codes)), $key . ' : codes uniques');
        }
        $this->assertContains('A.5.1', FrameworkCodes::codes(FrameworkSelection::ISO27001) ?? []);
        $this->assertContains('21.2.a', FrameworkCodes::codes(FrameworkSelection::NIS2) ?? []);
        $this->assertContains('GV.OC-01', FrameworkCodes::codes(FrameworkSelection::NIST_CSF) ?? []);
        $mss = FrameworkCodes::codes(FrameworkSelection::MSS) ?? [];
        $this->assertContains('RECENSEMENT.1', $mss, 'Mesures, pas thèmes.');
    }

    public function testCatalogTitlesAreGivenWhenTheCatalogHasThem(): void
    {
        $titles = FrameworkCodes::titles(FrameworkSelection::NIST_CSF) ?? [];
        $this->assertNotSame('', $titles['GV.OC-01'] ?? '');
        $titles = FrameworkCodes::titles(FrameworkSelection::NIS2_2690) ?? [];
        $this->assertNotSame('', $titles['1.1'] ?? '');
    }

    public function testCustomFrameworkCodesComeFromItsActiveRequirements(): void
    {
        CustomFrameworkCatalog::set([[
            'id' => 7, 'name' => 'Exigences du groupe fictif', 'version' => '2026',
            'requirements' => [
                [
                    'code' => 'GRP-01', 'theme' => 'Gouvernance',
                    'title' => 'Politique approuvée', 'annex_a' => ['A.5.1'],
                ],
                ['code' => 'GRP-02', 'theme' => 'Accès', 'title' => 'Double authentification', 'annex_a' => []],
            ],
        ]]);

        $this->assertSame(['GRP-01', 'GRP-02'], FrameworkCodes::codes(CustomFrameworkCatalog::key(7)));
        $titles = FrameworkCodes::titles(CustomFrameworkCatalog::key(7)) ?? [];
        $this->assertSame('Double authentification', $titles['GRP-02'] ?? '');
        $this->assertNull(FrameworkCodes::codes(CustomFrameworkCatalog::key(8)), 'Référentiel personnalisé inconnu.');
    }

    public function testStandardsAndOwnRegistersHaveNoKnownList(): void
    {
        $this->assertNull(FrameworkCodes::codes(FrameworkCodes::standardKey('iso9001')));
        $this->assertNull(FrameworkCodes::codes(FrameworkSelection::RECYF));
        $this->assertNull(FrameworkCodes::codes('inconnu'));
        $this->assertSame('standard_iso9001', FrameworkCodes::standardKey('iso9001'));
    }
}
