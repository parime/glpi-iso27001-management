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
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Dashboard\DashboardCardService;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;

/**
 * Issue #1529 (lot B) : objets communs filtrés par norme. Un objet rattaché n'est visible que d'un
 * profil qui a accès à une de ses normes ; un objet sans rattachement est visible de tout profil qui
 * a accès à au moins une norme ; le droit de la rubrique reste exigé.
 */
final class ItemStandardTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $profileBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->profileBackup = $_SESSION['glpiactiveprofile'];
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveprofile'] = $this->profileBackup;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /** @param array<string, int> $rights */
    private function session(array $rights): void
    {
        $_SESSION['glpiactiveprofile'] = ['interface' => 'central'] + $rights;
    }

    private function audit(string $title): Audit
    {
        $audit = new Audit();
        $id = (int) $audit->add([
            'title' => $title, 'status' => 'planned', 'planned_date' => '2026-03-10', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($audit->getFromDB($id));

        return $audit;
    }

    /** @return list<int> identifiants d'audits visibles par les critères de recherche */
    private function searchable(array $ids): array
    {
        global $DB;

        $rows = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => Audit::getTable(),
            'WHERE'  => [Audit::getTable() . '.id' => $ids, ItemStandard::criteria(Audit::class, Audit::getTable())],
        ]);

        return array_map('intval', array_column(iterator_to_array($rows, false), 'id'));
    }

    public function testIso9001AloneShowsUnattachedCommonItemsToTheQualityProfile(): void
    {
        $audit = $this->audit('Audit qualite sans rattachement');
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        $this->session([SectionRights::AUDIT => READ | UPDATE, StandardRights::ISO9001 => READ]);

        $this->assertTrue((bool) Audit::canView());
        $this->assertTrue($audit->canViewItem());
        $this->assertTrue($audit->canUpdateItem());
        $this->assertSame([(int) $audit->getID()], $this->searchable([(int) $audit->getID()]));
    }

    public function testAttachedItemsFollowTheStandardsOfTheSession(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $isms = $this->audit('Audit SMSI');
        $quality = $this->audit('Audit qualite');
        $both = $this->audit('Audit integre');
        $free = $this->audit('Audit commun');
        ItemStandard::set(Audit::class, (int) $isms->getID(), [StandardRules::ISO27001]);
        ItemStandard::set(Audit::class, (int) $quality->getID(), [StandardRules::ISO9001, 'unknown']);
        ItemStandard::set(Audit::class, (int) $both->getID(), [StandardRules::ISO9001, StandardRules::ISO27001]);
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(Audit::class, (int) $quality->getID()));
        $this->assertSame(
            [StandardRules::ISO27001, StandardRules::ISO9001],
            ItemStandard::of(Audit::class, (int) $both->getID())
        );
        $ids = array_map(static fn (Audit $a): int => (int) $a->getID(), [$isms, $quality, $both, $free]);

        $this->session([SectionRights::AUDIT => ALLSTANDARDRIGHT, StandardRights::ISO9001 => READ]);
        $this->assertFalse($isms->canViewItem());
        $this->assertFalse($isms->canUpdateItem());
        $this->assertFalse($isms->canDeleteItem());
        $this->assertFalse($isms->canPurgeItem());
        $this->assertTrue($quality->canViewItem());
        $this->assertTrue($both->canViewItem());
        $this->assertTrue($free->canViewItem());
        $this->assertEqualsCanonicalizing([$ids[1], $ids[2], $ids[3]], $this->searchable($ids));

        $this->session([SectionRights::AUDIT => ALLSTANDARDRIGHT, StandardRights::ISO27001 => READ]);
        $this->assertTrue($isms->canViewItem());
        $this->assertFalse($quality->canViewItem());
        $this->assertEqualsCanonicalizing([$ids[0], $ids[2], $ids[3]], $this->searchable($ids));

        // Sans accès à une norme : rien, même avec la rubrique complète.
        $this->session([SectionRights::AUDIT => ALLSTANDARDRIGHT]);
        $this->assertFalse((bool) Audit::canView());
        $this->assertFalse((bool) Audit::canCreate());
        $this->assertFalse($free->canViewItem());
        $this->assertSame([], $this->searchable($ids));

        // Norme sans la rubrique : rien non plus.
        $this->session([StandardRights::ISO9001 => READ]);
        $this->assertFalse((bool) Audit::canView());
        $this->assertFalse($quality->can((int) $quality->getID(), READ));

        // Rattachement à une norme inactive : invisible, même avec son droit.
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO9001]));
        $this->session([SectionRights::AUDIT => ALLSTANDARDRIGHT, StandardRights::ISO27001 => READ]);
        $this->assertFalse($isms->canViewItem());
    }

    public function testSearchHookAndCardsAreFiltered(): void
    {
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $this->session([SectionRights::AUDIT => READ, StandardRights::ISO9001 => READ]);
        $criteria = ItemStandard::restrictSearch(Audit::class, []);
        $this->assertCount(1, $criteria);
        $this->assertSame([], ItemStandard::restrictSearch('Computer', []));
        [$itemtype, $where] = plugin_grcmanager_restricted_documents_where([Nonconformity::class, []]);
        $this->assertSame(Nonconformity::class, $itemtype);
        $this->assertCount(1, $where);

        $before = array_sum(array_column(DashboardCardService::auditsByStatus()['data'], 'number'));
        $isms = $this->audit('Audit SMSI carte');
        ItemStandard::set(Audit::class, (int) $isms->getID(), [StandardRules::ISO27001]);
        $this->audit('Audit commun carte');
        $after = array_sum(array_column(DashboardCardService::auditsByStatus()['data'], 'number'));
        $this->assertSame($before + 1, $after);
        $this->assertIsInt(DashboardCardService::openNonconformitiesCount()['number']);
        $this->assertIsInt(DashboardCardService::overdueCapaCount()['number']);
    }

    public function testPurgeForgetsTheLinks(): void
    {
        global $DB;

        $audit = $this->audit('Audit a supprimer');
        $id = (int) $audit->getID();
        ItemStandard::set(Audit::class, $id, [StandardRules::ISO27001]);
        $this->assertTrue($audit->delete(['id' => $id], true));
        $this->assertSame(0, $DB->request([
            'COUNT' => 'c', 'FROM' => ItemStandard::TABLE, 'WHERE' => ['itemtype' => Audit::class, 'items_id' => $id],
        ])->current()['c']);
        ItemStandard::set(Audit::class, $id, []);
        $this->assertSame([], ItemStandard::of(Audit::class, $id));
    }

    public function testVisibilityRule(): void
    {
        $this->assertFalse(ItemStandard::visibleWith([], []));
        $this->assertTrue(ItemStandard::visibleWith([], [StandardRules::ISO9001]));
        $this->assertFalse(ItemStandard::visibleWith([StandardRules::ISO27001], [StandardRules::ISO9001]));
        $this->assertTrue(ItemStandard::visibleWith(
            [StandardRules::ISO27001, StandardRules::ISO9001],
            [StandardRules::ISO9001]
        ));
    }
}
