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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\ItemStandardTab;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;

/**
 * Issue #1529 (lot C) : onglet « Normes » des objets communs. Une personne ne coche que ses normes,
 * garde celles qu'elle ne voit pas, et ne peut pas retirer la dernière norme d'un objet.
 */
final class ItemStandardTabTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $profileBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
        ActiveStandards::reset();
        ItemStandard::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profileBackup;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    private function audit(): Audit
    {
        $audit = new Audit();
        $id = (int) $audit->add(['title' => 'Audit onglet normes', 'status' => 'planned', 'entities_id' => 0]);
        $this->assertTrue($audit->getFromDB($id));

        return $audit;
    }

    /** @param array<string, int> $rights */
    private function session(array $rights): void
    {
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central'] + $rights;
    }

    public function testQualityProfileTicksOnlyItsStandardAndKeepsTheOthers(): void
    {
        $audit = $this->audit();
        $id = (int) $audit->getID();
        ItemStandard::set(Audit::class, $id, [StandardRules::ISO27001]);
        $this->session([
            SectionRights::AUDIT => ALLSTANDARDRIGHT,
            StandardRights::ISO27001 => READ,
            StandardRights::ISO9001 => READ,
        ]);
        $this->assertTrue(ItemStandardTab::save($audit, [StandardRules::ISO9001, StandardRules::ISO27001]));

        $this->session([SectionRights::AUDIT => ALLSTANDARDRIGHT, StandardRights::ISO9001 => READ]);
        $data = ItemStandardTab::tabData($audit);
        $this->assertSame([StandardRules::ISO9001], array_column($data['editable'], 'key'));
        $this->assertSame([StandardRules::ISO27001], array_column($data['readonly'], 'key'));
        $this->assertTrue($data['linked']);
        $this->assertTrue($data['can_edit']);

        // Décocher la 9001 garde le SMSI ; cocher le SMSI dans la requête ne l'ajoute pas.
        $this->assertTrue(ItemStandardTab::save($audit, ['tapa', 'unknown']));
        $this->assertSame([StandardRules::ISO27001], ItemStandard::of(Audit::class, $id));
        $this->assertFalse($audit->canViewItem());

        // Le profil SMSI ne peut pas retirer la dernière norme.
        $this->session([SectionRights::AUDIT => ALLSTANDARDRIGHT, StandardRights::ISO27001 => READ]);
        $this->assertFalse(ItemStandardTab::save($audit, []));
        $this->assertSame([StandardRules::ISO27001], ItemStandard::of(Audit::class, $id));
    }

    public function testTabIsOfferedOnCommonItemsWithAStandardOnly(): void
    {
        $audit = $this->audit();
        $tab = new ItemStandardTab();
        $this->session([SectionRights::AUDIT => ALLSTANDARDRIGHT, StandardRights::ISO9001 => READ]);
        $this->assertNotSame('', $tab->getTabNameForItem($audit));
        $this->assertSame('', $tab->getTabNameForItem(new Audit()));
        $this->assertSame('', $tab->getTabNameForItem(new Risk()));

        ob_start();
        $shown = ItemStandardTab::displayTabContentForItem($audit);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('name="standards[]"', $html);
        $this->assertStringContainsString('value="' . StandardRules::ISO9001 . '"', $html);
        $this->assertStringNotContainsString('value="' . StandardRules::ISO27001 . '"', $html);
        $this->assertStringContainsString('itemstandard.form.php', $html);

        $this->session([SectionRights::AUDIT => ALLSTANDARDRIGHT]);
        $this->assertSame('', $tab->getTabNameForItem($audit));
        $this->assertFalse(ItemStandardTab::displayTabContentForItem($audit));
    }
}
