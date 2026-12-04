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

use Config;
use Glpi\Dashboard\Dashboard;
use Glpi\Dashboard\Item;
use GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService;

/**
 * Issue #1253 : après la mise à jour 2.93.0, le tableau de bord GRC ne s'affichait plus. L'écran
 * natif donne un nouvel identifiant à toute carte modifiée (card_id + "_" + uuid) ; la mise à jour
 * remettait la carte par défaut par-dessus, et gridstack refuse d'afficher une grille pleine où
 * deux cartes se chevauchent. Aucune carte ne doit en chevaucher une autre après seed().
 */
final class DashboardSeedEditedCardsTest extends GrcmanagerIntegrationTestCase
{
    private const CARD = 'grcmanager_risks_by_level';

    public function testCardEditedInTheNativeEditorIsNotAddedAgainOnFirstUpdate(): void
    {
        DefaultDashboardService::seed();
        $items = $this->items();
        foreach ($items as $index => $item) {
            if ($item['card_id'] === self::CARD) {
                // Ce que fait l'écran natif quand on passe la carte en barres horizontales.
                $items[$index]['gridstack_id'] = self::CARD . '_3f0c2a8e-5d1b-4c7a-9e2f-1a2b3c4d5e6f';
                $items[$index]['card_options']['widgettype'] = 'hbar';
            }
        }
        $this->save($items);
        // Mise à jour depuis une version d'avant le correctif #1241 : aucune carte encore notée.
        $this->forgetSeededCards();

        DefaultDashboardService::seed();

        $after = $this->items();
        $same = array_values(array_filter($after, static fn (array $item): bool => $item['card_id'] === self::CARD));
        $this->assertCount(1, $same, 'La carte modifiée n\'est pas remise en double.');
        $this->assertSame('hbar', $same[0]['card_options']['widgettype']);
        $this->assertNoOverlap($after);
    }

    public function testDuplicateLeftByVersion293IsRemoved(): void
    {
        DefaultDashboardService::seed();
        $items = $this->items();
        foreach ($items as $item) {
            if ($item['card_id'] === self::CARD) {
                $edited = $item;
                $edited['gridstack_id'] = self::CARD . '_3f0c2a8e-5d1b-4c7a-9e2f-1a2b3c4d5e6f';
                $edited['card_options']['widgettype'] = 'hbar';
                $items[] = $edited;
            }
        }
        $this->save($items);

        DefaultDashboardService::seed();

        $after = $this->items();
        $same = array_values(array_filter($after, static fn (array $item): bool => $item['card_id'] === self::CARD));
        $this->assertCount(1, $same);
        $this->assertSame('hbar', $same[0]['card_options']['widgettype'], 'La carte de l\'utilisateur est gardée.');
        $this->assertNoOverlap($after);
    }

    public function testNewDefaultCardGoesBelowWhenItsPlaceIsTaken(): void
    {
        DefaultDashboardService::seed();
        $items = $this->items();
        $new = 'grcmanager_open_risks_default';
        $items = array_values(array_filter($items, static fn (array $item): bool => $item['gridstack_id'] !== $new));
        foreach ($items as $index => $item) {
            if ($item['gridstack_id'] === 'grcmanager_risks_pending_review_default') {
                // L'utilisateur a élargi une carte sur la place de la future nouvelle carte.
                $items[$index]['x'] = 0;
                $items[$index]['width'] = 8;
            }
        }
        $this->save($items);
        // La carte n'a encore jamais été proposée : elle arrive avec une nouvelle version.
        $name = 'dashboard_seeded_' . str_replace('-', '_', DefaultDashboardService::KEY);
        $seeded = json_decode((string) Config::getConfigurationValues('plugin:grcmanager', [$name])[$name], true);
        Config::setConfigurationValues('plugin:grcmanager', [
            $name => json_encode(array_values(array_diff($seeded, [$new]))),
        ]);

        DefaultDashboardService::seed();

        $after = $this->items();
        $this->assertContains($new, array_column($after, 'gridstack_id'));
        $this->assertNoOverlap($after);
        $this->assertGreaterThan(48, DefaultDashboardService::rowsNeeded(DefaultDashboardService::KEY, 48));
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function assertNoOverlap(array $items): void
    {
        foreach ($items as $i => $a) {
            foreach ($items as $j => $b) {
                if ($j <= $i) {
                    continue;
                }
                $overlap = $a['x'] < $b['x'] + $b['width'] && $b['x'] < $a['x'] + $a['width']
                    && $a['y'] < $b['y'] + $b['height'] && $b['y'] < $a['y'] + $a['height'];
                $this->assertFalse($overlap, $a['gridstack_id'] . ' chevauche ' . $b['gridstack_id']);
            }
        }
    }

    private function forgetSeededCards(): void
    {
        $name = 'dashboard_seeded_' . str_replace('-', '_', DefaultDashboardService::KEY);
        Config::deleteConfigurationValues('plugin:grcmanager', [$name]);
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function save(array $items): void
    {
        $dashboard = new Dashboard();
        $this->assertTrue($dashboard->getFromDB(DefaultDashboardService::KEY));
        $dashboard->saveItems($items);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(): array
    {
        $dashboard = new Dashboard();
        if (!$dashboard->getFromDB(DefaultDashboardService::KEY)) {
            return [];
        }

        return Item::getForDashboard((int) $dashboard->fields['id']);
    }
}
