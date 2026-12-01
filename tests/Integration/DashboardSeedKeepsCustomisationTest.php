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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Glpi\Dashboard\Dashboard;
use Glpi\Dashboard\Item;
use GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService;

/**
 * Issue #1241 : une mise à jour du plugin (seed()) garde les cartes personnalisées.
 */
final class DashboardSeedKeepsCustomisationTest extends GrcmanagerIntegrationTestCase
{
    /** @var list<array<string, mixed>> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->saved = $this->items();
    }

    protected function tearDown(): void
    {
        $dashboard = new Dashboard();
        if ($dashboard->getFromDB(DefaultDashboardService::DIRECTION_KEY)) {
            $dashboard->saveItems($this->saved);
        }
        parent::tearDown();
    }

    public function testChartTypeSizeAndRemovedCardSurviveAnUpdate(): void
    {
        DefaultDashboardService::seed();
        $items = $this->items();
        $this->assertGreaterThan(2, count($items));

        // L'utilisateur passe une carte en barres horizontales, l'agrandit, et en retire une autre.
        $changedId = (string) $items[0]['gridstack_id'];
        $removedId = (string) $items[1]['gridstack_id'];
        $items[0]['card_options']['widgettype'] = 'hbar';
        $items[0]['width'] = 11;
        unset($items[1]);
        $dashboard = new Dashboard();
        $this->assertTrue($dashboard->getFromDB(DefaultDashboardService::DIRECTION_KEY));
        $dashboard->saveItems(array_values($items));

        DefaultDashboardService::seed();

        $after = [];
        foreach ($this->items() as $item) {
            $after[(string) $item['gridstack_id']] = $item;
        }
        $this->assertArrayHasKey($changedId, $after);
        $this->assertSame('hbar', $after[$changedId]['card_options']['widgettype']);
        $this->assertSame(11, $after[$changedId]['width']);
        $this->assertArrayNotHasKey($removedId, $after);
        $this->assertCount(count($items), $after);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(): array
    {
        $dashboard = new Dashboard();
        if (!$dashboard->getFromDB(DefaultDashboardService::DIRECTION_KEY)) {
            return [];
        }

        return Item::getForDashboard((int) $dashboard->fields['id']);
    }
}
