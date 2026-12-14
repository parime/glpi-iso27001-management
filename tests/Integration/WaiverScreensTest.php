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

use Computer;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Services\Waiver\WaiverRules;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Issue #1513 (couverture) : dérogations de sécurité (issue #170), preuve d'un risque accepté
 * temporairement. Un actif d'une autre entité n'est ni lié, ni nommé, ni retiré ; l'onglet d'un
 * actif ne montre que les dérogations du périmètre et n'existe pas sans le droit ; l'état affiché
 * suit l'échéance. Codes et classes seulement, aucun libellé traduit.
 */
final class WaiverScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function render(callable $display): string
    {
        ob_start();
        $display();

        return (string) ob_get_clean();
    }

    /** @param array<string, mixed> $fields */
    private function waiver(array $fields): int
    {
        $id = (int) (new Waiver())->add($fields + [
            'date_begin' => date('Y-m-d'), 'date_end' => date('Y-m-d', strtotime('+200 days')), 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testTheDisplayedStateFollowsTheEndDate(): void
    {
        $classes = [
            [WaiverRules::STATUS_APPROVED, date('Y-m-d', strtotime('+200 days')), 'bg-green-lt'],
            [WaiverRules::STATUS_APPROVED, date('Y-m-d', strtotime('+3 days')), 'bg-orange-lt'],
            [WaiverRules::STATUS_APPROVED, date('Y-m-d', strtotime('-1 day')), 'bg-red-lt'],
            [WaiverRules::STATUS_REJECTED, null, 'bg-secondary-lt'],
            [WaiverRules::STATUS_CLOSED, null, 'bg-secondary-lt'],
            [WaiverRules::STATUS_REQUESTED, null, 'bg-blue-lt'],
        ];
        foreach ($classes as [$status, $end, $class]) {
            $this->assertSame($class, Waiver::stateBadge($status, $end)['class'], $status . ' ' . $end);
        }
        $labels = array_map(
            static fn (array $case): string => Waiver::stateBadge($case[0], $case[1])['label'],
            array_slice($classes, 0, 4)
        );
        $this->assertCount(4, array_unique($labels), 'un libellé par état');

        $this->assertSame(
            htmlescape(Waiver::getStatuses()[WaiverRules::STATUS_APPROVED]),
            Waiver::getSpecificValueToDisplay('status', ['status' => WaiverRules::STATUS_APPROVED])
        );
        $this->assertSame('', Waiver::getSpecificValueToDisplay('status', ['status' => 'bogus']));
        $select = (string) Waiver::getSpecificValueToSelect('status', 'status', '');
        foreach (WaiverRules::STATUSES as $status) {
            $this->assertMatchesRegularExpression('/value=[\'"]' . $status . '[\'"]/', $select);
        }
        $this->assertArrayHasKey('description', Waiver::cronInfo('waiverreminder'));
        $this->assertSame([], Waiver::cronInfo('other'));
    }

    public function testAnAssetOfAnotherEntityIsNeitherLinkedNorNamed(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-WAIVER-NORTH');
        $south = $this->createTestEntity(0, 'PHPU-1513-WAIVER-SOUTH');
        EntityPerimeter::reset();
        $northPc = (int) (new Computer())->add(['name' => 'PHPU-1513-PC-NORTH', 'entities_id' => $north]);
        $southPc = (int) (new Computer())->add(['name' => 'PHPU-1513-PC-SOUTH', 'entities_id' => $south]);
        $field = Waiver::linkedFieldName(Computer::class);
        $id = $this->waiver([
            'name' => 'PHPU-1513-LEGACY-OS', 'entities_id' => $north,
            '_' . $field . '_defined' => 1, $field => [$northPc, $southPc],
        ]);
        $this->assertCount(2, Waiver::getWaiverItems($id), 'administrateur : les deux postes');

        $_SESSION['glpiactive_entity'] = $north;
        $_SESSION['glpiactiveentities'] = [$north];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$north]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
        $this->assertFalse(Waiver::canSeeLinkedItem(Computer::class, $southPc));
        $this->assertFalse(Waiver::canSeeLinkedItem('User', 2), 'type hors liste');

        // La fiche ne nomme pas le poste du Sud.
        $waiver = new Waiver();
        $waiver->getFromDB($id);
        $html = $this->render(fn () => $waiver->showForm($id));
        $this->assertStringContainsString('PHPU-1513-LEGACY-OS', $html);
        $this->assertStringNotContainsString('PHPU-1513-PC-SOUTH', $html);

        // Une saisie du Nord vide sa liste : le lien invisible reste, aucun nouveau lien vers le Sud.
        $this->assertTrue($waiver->update(['id' => $id, '_' . $field . '_defined' => 1, $field => [$southPc]]));
        $this->assertSame(
            [['itemtype' => Computer::class, 'items_id' => $southPc]],
            Waiver::getWaiverItems($id)
        );

        // Nouvelle dérogation depuis un poste du Nord : présélectionné ; du Sud : ignoré.
        $html = $this->render(fn () => (new Waiver())->showForm(0, [
            'link_itemtype' => Computer::class, 'link_items_id' => $northPc, 'cve_ids' => 'CVE-2024-3094, bogus',
        ]));
        $this->assertStringContainsString('PHPU-1513-PC-NORTH', $html);
        $this->assertStringContainsString('CVE-2024-3094', $html);
        $html = $this->render(fn () => (new Waiver())->showForm(0, [
            'link_itemtype' => Computer::class, 'link_items_id' => $southPc,
        ]));
        $this->assertStringNotContainsString('PHPU-1513-PC-SOUTH', $html);
    }

    public function testTheAssetTabListsWaiversOfThePerimeterOnly(): void
    {
        $pc = (int) (new Computer())->add(['name' => 'PHPU-1513-PC', 'entities_id' => 0]);
        $computer = new Computer();
        $computer->getFromDB($pc);
        $field = Waiver::linkedFieldName(Computer::class);
        $this->waiver(['name' => 'PHPU-1513-OLD-TLS', '_' . $field . '_defined' => 1, $field => [$pc]]);

        $this->assertNotSame('', (new Waiver())->getTabNameForItem($computer));
        $html = $this->render(fn () => Waiver::displayTabContentForItem($computer));
        $this->assertStringContainsString('PHPU-1513-OLD-TLS', $html);
        $this->assertStringContainsString('link_items_id=' . $pc, $html, 'nouvelle dérogation préremplie');
        $this->assertSame('', (new Waiver())->getTabNameForItem(new \Profile()), 'type sans onglet');

        // Droit de lecture seul : liste sans bouton de création.
        $_SESSION['glpiactiveprofile'][Waiver::RIGHTNAME] = READ;
        $html = $this->render(fn () => Waiver::displayTabContentForItem($computer));
        $this->assertStringContainsString('PHPU-1513-OLD-TLS', $html);
        $this->assertStringNotContainsString('link_items_id=' . $pc, $html);

        // Sans droit : ni onglet ni contenu.
        $_SESSION['glpiactiveprofile'][Waiver::RIGHTNAME] = 0;
        $this->assertSame('', (new Waiver())->getTabNameForItem($computer));
        $this->assertFalse(Waiver::displayTabContentForItem($computer));
    }
}
