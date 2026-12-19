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
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Dashboard\DefaultDashboardService;
use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;
use GlpiPlugin\Grcmanager\Services\Dashboard\StandardCards;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;

/**
 * Issue #1563 : cartes du tableau de bord par norme. Seules celles des normes actives sont proposées
 * et placées ; les cartes communes restent ; une carte déjà placée n'est jamais retirée. Aucun
 * libellé comparé.
 */
final class StandardCardsTest extends GrcmanagerIntegrationTestCase
{
    private const SOA = 'grcmanager_soa_by_applicability';
    private const COMMON = 'grcmanager_open_nonconformities';

    protected function setUp(): void
    {
        parent::setUp();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /** @param list<string> $standards */
    private function activate(array $standards): void
    {
        $this->assertTrue(ActiveStandards::save($standards));
    }

    /** @return list<string> cartes placées sur la vue d'ensemble, après un nouveau seed */
    private function seededCards(bool $fresh = false): array
    {
        if ($fresh) {
            // Installation neuve : aucun tableau de bord encore placé.
            DefaultDashboardService::remove();
        }
        DefaultDashboardService::seed();
        $dashboard = new Dashboard();
        $this->assertTrue($dashboard->getFromDB(DefaultDashboardService::KEY));

        return array_map('strval', array_column(Item::getForDashboard((int) $dashboard->fields['id']), 'card_id'));
    }

    /** @return list<string> cartes par norme du catalogue */
    private function catalogStandards(): array
    {
        $standards = array_map(
            static fn (string $card): ?string => StandardCards::standardOf($card),
            array_keys(StandardCards::catalog())
        );

        return array_values(array_unique(array_filter($standards)));
    }

    public function testCardsBelongToTheirStandard(): void
    {
        $this->assertSame(StandardRules::ISO27001, StandardCards::standardOf(self::SOA));
        $this->assertNull(StandardCards::standardOf(self::COMMON));
        $id = StandardCards::cardId(StandardRules::TAPA, 'audits_by_status');
        $this->assertSame(StandardRules::TAPA, StandardCards::standardOf($id));
        $items = [['card_id' => self::SOA], ['card_id' => self::COMMON], ['card_id' => $id]];
        $this->assertSame([['card_id' => self::COMMON]], StandardCards::offered($items, [StandardRules::ISO9001]));
        $this->assertCount(3, StandardCards::offered($items, [StandardRules::ISO27001, StandardRules::TAPA]));
    }

    public function testIso27001AloneKeepsTheIsmsCardsOnly(): void
    {
        $this->activate([StandardRules::ISO27001]);

        $this->assertSame([], StandardCards::defaultItems(ActiveStandards::all()));
        $this->assertSame([], $this->catalogStandards());
        $cards = $this->seededCards(true);
        $this->assertContains(self::SOA, $cards);
        $this->assertContains(self::COMMON, $cards);
    }

    public function testIso9001AloneOffersItsOwnCardsAndNoSoa(): void
    {
        $this->activate([StandardRules::ISO9001]);

        $this->assertSame([StandardRules::ISO9001], $this->catalogStandards());
        $items = StandardCards::defaultItems(ActiveStandards::all());
        $this->assertCount(3, $items);
        $this->assertSame(StandardCards::FIRST_ROW, $items[0]['y']);
        $this->assertSame(
            [],
            array_filter($items, static fn (array $item): bool => $item['x'] + $item['width'] > 24)
        );
        $cards = $this->seededCards(true);
        $this->assertContains(self::COMMON, $cards);
        $this->assertContains(StandardCards::cardId(StandardRules::ISO9001, 'open_nonconformities'), $cards);
        foreach ($cards as $card) {
            $this->assertNotSame(StandardRules::ISO27001, StandardCards::standardOf($card), $card);
        }
    }

    public function testIso27001AndGdprAddTheirCardsWithoutRemovingPlacedOnes(): void
    {
        $this->activate([StandardRules::ISO9001]);
        $before = $this->seededCards(true);
        $this->assertNotContains(self::SOA, $before);

        $this->activate([StandardRules::ISO27001, StandardRules::GDPR]);
        $this->assertSame([StandardRules::GDPR], $this->catalogStandards());
        $after = $this->seededCards();
        $this->assertContains(self::SOA, $after);
        $this->assertContains(StandardCards::cardId(StandardRules::GDPR, 'objectives_by_status'), $after);
        // Rien de ce qui était placé n'est retiré (ISO 9001 reste, masquée tant qu'inactive).
        $this->assertSame([], array_values(array_diff($before, $after)));
    }

    public function testStandardCardCountsOnlyItemsLinkedToTheStandard(): void
    {
        $this->activate([StandardRules::ISO27001, StandardRules::ISO9001]);
        $fields = ['entities_id' => 0, 'status' => 'open', 'finding_type' => 'nonconformity'];
        foreach ([[StandardRules::ISO9001], [StandardRules::ISO27001], []] as $i => $standards) {
            $id = (int) (new Nonconformity())->add($fields + ['title' => 'PHPUnit 1563 ' . $i]);
            $this->assertGreaterThan(0, $id);
            ItemStandard::set(Nonconformity::class, $id, $standards);
        }

        $all = SecuredDashboardCards::openNonconformitiesCount([])['number'];
        $quality = SecuredDashboardCards::openNonconformitiesCount([
            'grcmanager_standard' => StandardRules::ISO9001,
        ])['number'];
        $this->assertGreaterThanOrEqual(3, $all);
        $this->assertSame(1, $quality);
        $audits = SecuredDashboardCards::auditsByStatus(['grcmanager_standard' => StandardRules::ISO9001]);
        $this->assertSame(0, array_sum(array_column($audits['data'], 'number')));
        $objectives = SecuredDashboardCards::objectivesByStatus(['grcmanager_standard' => StandardRules::ISO9001]);
        $this->assertSame(0, array_sum(array_column($objectives['data'], 'number')));
    }
}
