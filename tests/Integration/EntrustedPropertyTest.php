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
use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\EntrustedProperty;
use GlpiPlugin\Grcmanager\Feature\EntrustedPropertyFeature;
use GlpiPlugin\Grcmanager\Install\EntrustedPropertyTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Quality\EntrustedPropertyRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Supplier;

/**
 * Issue #1691 : registre des biens confiés par les clients ou les prestataires externes (ISO 9001,
 * 8.5.3). Droit de la rubrique « Qualité », accès à ISO 9001 et norme active exigés ensemble ;
 * propriétaire, dates et statut contrôlés ; événements (perte, dommage, bien inutilisable) et
 * propriétaire prévenu ; élément du parc et fournisseur lisibles, onglets et oubli à la purge ;
 * non-conformité créée une seule fois et rattachée à ISO 9001 ; entités ; purge des événements.
 * Données fictives ; aucun libellé comparé.
 */
final class EntrustedPropertyTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO9001]));
        $this->grant([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
    }

    /**
     * Session : droits complets de la rubrique, de la norme, des non-conformités, des ordinateurs et des
     * fournisseurs, modifiés par $override.
     *
     * @param array<string, int> $override
     */
    private function grant(array $override): void
    {
        $_SESSION['glpiactiveprofile'] = $override + [
            SectionRights::QUALITY     => ALLSTANDARDRIGHT,
            StandardRights::ISO9001    => READ,
            StandardRights::ISO27001   => READ,
            SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT,
            Computer::$rightname       => ALLSTANDARDRIGHT,
            Supplier::$rightname       => ALLSTANDARDRIGHT,
        ] + $_SESSION['glpiactiveprofile'];
    }

    /** @param array<string, mixed> $input */
    private function newProperty(array $input = []): EntrustedProperty
    {
        $item = new EntrustedProperty();
        $id = (int) $item->add($input + [
            'name' => 'Serveur de test prete 1691', 'owner_name' => 'Client fictif 1691', 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($item->getFromDB($id));

        return $item;
    }

    /** @param array<string, mixed> $input */
    private function event(EntrustedProperty $property, string $kind, array $input = []): int
    {
        return EntrustedProperty::addRecord($property, $input + [
            'kind' => $kind, 'event_date' => CalibrationPlan::today(), 'description' => 'Constat fictif',
        ]);
    }

    public function testQualityRightStandardAccessAndActiveStandardAreAllRequired(): void
    {
        $property = $this->newProperty();
        $computer = new Computer();
        $computerId = (int) $computer->add(['name' => 'Poste fictif 1691', 'entities_id' => 0]);
        $this->assertTrue($computer->getFromDB($computerId));
        $this->assertTrue(EntrustedProperty::canView());
        $this->assertNotSame('', (new EntrustedProperty())->getTabNameForItem($computer));
        $this->assertNotSame('', (new EntrustedProperty())->getTabNameForItem($property));
        $this->assertArrayHasKey('grcmanager_entrusted_property_held', EntrustedPropertyFeature::dashboardCards());
        $this->assertGreaterThanOrEqual(1, EntrustedProperty::heldCard()['number']);
        ActiveStandards::checkFor(EntrustedProperty::class);
        $menu = CalibrationPlan::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertArrayHasKey(EntrustedProperty::class, $menu['options']);
        $this->assertArrayHasKey(
            EntrustedProperty::class,
            EntrustedPropertyFeature::menuPages()[CalibrationPlan::class]
        );

        // Sans le droit de la rubrique.
        $this->grant([SectionRights::QUALITY => 0]);
        $this->assertFalse(EntrustedProperty::canView());
        $this->assertSame('', (new EntrustedProperty())->getTabNameForItem($computer));
        $this->assertFalse(EntrustedProperty::displayTabContentForItem($computer));
        $this->assertSame([], EntrustedPropertyFeature::dashboardCards());
        $this->assertSame(0, EntrustedProperty::heldCard()['number']);

        // Sans l'accès à ISO 9001.
        $this->grant([StandardRights::ISO9001 => 0]);
        $this->assertFalse(EntrustedProperty::canView());
        $this->assertEmpty(EntrustedProperty::getMenuContent());
        try {
            ActiveStandards::checkFor(EntrustedProperty::class);
            $this->fail('Sans accès à la norme, la page doit être refusée.');
        } catch (AccessDeniedHttpException $exception) {
            $this->assertNotEmpty($exception->getMessageToDisplay());
        }

        // Norme ISO 9001 inactive : rien n'apparaît, même avec tous les droits.
        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(EntrustedProperty::canView());
        $this->assertSame('', (new EntrustedProperty())->getTabNameForItem($computer));
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(EntrustedProperty::class);
    }

    public function testOwnerDatesEventsAndStatusAreChecked(): void
    {
        $item = new EntrustedProperty();
        $this->assertFalse($item->add(['name' => '  ', 'owner_name' => 'X']), 'Désignation obligatoire.');
        $this->assertFalse($item->add(['name' => 'Sans proprietaire']), 'Propriétaire obligatoire.');
        $this->assertFalse($item->add([
            'name' => 'Dates inversees', 'owner_name' => 'X', 'received_date' => '2026-03-01',
            'return_date' => '2026-02-01',
        ]));
        $this->assertFalse($item->add(['name' => 'Rendu sans date', 'owner_name' => 'X', 'status' => 'returned']));

        $property = $this->newProperty(['status' => 'bogus', 'owner_type' => 'bank', 'received_date' => 'x']);
        $this->assertSame(Rules::STATUS_HELD, $property->fields['status']);
        $this->assertSame(Rules::OWNER_CUSTOMER, $property->fields['owner_type']);
        $this->assertNull($property->fields['received_date']);
        $id = (int) $property->getID();
        $lost = ['id' => $id, 'status' => Rules::STATUS_LOST];
        $this->assertFalse($property->update($lost), 'Perte non enregistrée.');

        // Événements contrôlés.
        $this->assertSame(0, EntrustedProperty::addRecord($property, ['kind' => 'theft', 'description' => 'x']));
        $this->assertSame(0, $this->event($property, Rules::EVENT_DAMAGE, ['description' => ' ']));
        $this->assertSame(0, $this->event($property, Rules::EVENT_DAMAGE, ['event_date' => '2999-01-01']));
        $damage = $this->event($property, Rules::EVENT_DAMAGE, ['description' => 'Coque fissuree fictive']);
        $this->assertGreaterThan(0, $damage);
        $this->assertGreaterThan(0, $this->event($property, Rules::EVENT_LOSS, [
            'owner_informed_date' => CalibrationPlan::today(),
        ]));
        $this->assertCount(2, EntrustedProperty::records($id));
        $this->assertFalse($property->update($lost), 'Propriétaire non prévenu du dommage.');

        // Propriétaire prévenu : date contrôlée, limitée au bien.
        $other = $this->newProperty(['name' => 'Autre bien fictif']);
        $this->assertFalse(EntrustedProperty::informOwner($other, $damage, CalibrationPlan::today()));
        $this->assertFalse(EntrustedProperty::informOwner($property, $damage, '2999-01-01'));
        $this->assertFalse(EntrustedProperty::informOwner($property, $damage, ''));
        $this->assertTrue(EntrustedProperty::informOwner($property, $damage, CalibrationPlan::today()));
        $this->assertTrue($property->update($lost));

        // L'onglet des événements s'affiche (gabarit compilé).
        ob_start();
        $this->assertTrue(EntrustedProperty::displayTabContentForItem($property));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-entrusted-events', $html);
        $this->assertStringContainsString('Coque fissuree fictive', $html);
        $this->assertStringContainsString('add_record', $html);

        // Suppression d'un événement, limitée au bien ; purge : les événements partent avec le bien.
        EntrustedProperty::deleteRecord($other, $damage);
        $this->assertCount(2, EntrustedProperty::records($id));
        $this->assertTrue(EntrustedProperty::deleteRecord($property, $damage));
        $this->assertCount(1, EntrustedProperty::records($id));
        $this->assertTrue($property->delete(['id' => $id], true));
        global $DB;
        $left = $DB->request(['FROM' => EntrustedPropertyTables::EVENTS, 'WHERE' => [EntrustedProperty::FK => $id]]);
        $this->assertSame(0, count($left));
    }

    public function testInventoryItemsAndSuppliersAreCheckedShownAndForgotten(): void
    {
        $computer = new Computer();
        $computerId = (int) $computer->add(['name' => 'Poste prete fictif 1691', 'entities_id' => 0]);
        $this->assertTrue($computer->getFromDB($computerId));
        $supplier = new Supplier();
        $supplierId = (int) $supplier->add(['name' => 'Prestataire fictif 1691', 'entities_id' => 0]);
        $this->assertTrue($supplier->getFromDB($supplierId));

        $property = $this->newProperty([
            'itemtype' => Computer::class, 'items_id' => $computerId, 'suppliers_id' => $supplierId,
            'owner_name' => '', 'owner_type' => Rules::OWNER_PROVIDER,
        ]);
        $this->assertSame(Computer::class, $property->fields['itemtype']);
        $this->assertSame('Prestataire fictif 1691', EntrustedProperty::ownerName($property->fields));
        $this->assertSame(
            [(int) $property->getID()],
            array_column(EntrustedProperty::linkedTo(['itemtype' => Computer::class, 'items_id' => $computerId]), 'id')
        );
        $this->assertContains(Computer::class, EntrustedProperty::readableItemtypes());

        // Onglets de l'ordinateur et du fournisseur, avec le bouton d'enregistrement prérempli.
        foreach ([$computer, $supplier] as $glpiItem) {
            ob_start();
            $this->assertTrue(EntrustedProperty::displayTabContentForItem($glpiItem));
            $html = (string) ob_get_clean();
            $this->assertStringContainsString('grc-entrusted-property-tab', $html);
            $this->assertStringContainsString('Serveur de test prete 1691', $html);
        }

        // Fiche nouvelle préremplie depuis l'ordinateur (gabarit compilé).
        ob_start();
        (new EntrustedProperty())->showForm(-1, ['itemtype' => Computer::class, 'items_id' => $computerId]);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-entrusted-owner', $html);
        $this->assertStringContainsString('Poste prete fictif 1691', $html);

        // Élément non lisible : lien ignoré ; fournisseur non lisible : refusé.
        $this->grant([Computer::$rightname => 0]);
        $hidden = $this->newProperty(['itemtype' => Computer::class, 'items_id' => $computerId]);
        $this->assertSame(0, (int) $hidden->fields['items_id']);
        $this->grant([Supplier::$rightname => 0]);
        $this->assertFalse((new EntrustedProperty())->add(['name' => 'Sans droit', 'suppliers_id' => $supplierId]));
        $this->grant([]);

        // Ordinateur et fournisseur supprimés définitivement : le bien reste, sans lien, nom gardé.
        $this->assertTrue($computer->delete(['id' => $computerId], true));
        EntrustedProperty::forgetItem($computer);
        $this->assertTrue($supplier->delete(['id' => $supplierId], true));
        EntrustedProperty::forgetItem($supplier);
        $this->assertTrue($property->getFromDB((int) $property->getID()));
        $this->assertSame('', $property->fields['itemtype']);
        $this->assertSame(0, (int) $property->fields['suppliers_id']);
        $this->assertSame('Prestataire fictif 1691', $property->fields['owner_name']);
        EntrustedProperty::forgetItem(new Nonconformity());
    }

    public function testANonconformityIsCreatedOnceAndAttachedToIso9001(): void
    {
        $property = $this->newProperty(['users_id_manager' => 2]);
        $this->assertGreaterThan(0, $this->event($property, Rules::EVENT_DAMAGE, ['description' => 'Chute fictive']));
        $this->assertTrue($property->canCreateNonconformity());
        $ncId = $property->createNonconformity();
        $this->assertGreaterThan(0, $ncId);
        $this->assertSame($ncId, (int) $property->fields['nonconformities_id']);
        $this->assertSame([StandardRules::ISO9001], ItemStandard::of(Nonconformity::class, $ncId));
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame(EntrustedProperty::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertSame(0, $property->createNonconformity(), 'Une seule non-conformité.');

        ob_start();
        $property->showForm((int) $property->getID());
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('nonconformities_id', $html);
        $this->assertStringContainsString('grc-entrusted-alerts', $html, 'Propriétaire pas encore prévenu.');

        $other = $this->newProperty();
        $this->grant([SectionRights::IMPROVEMENT => READ]);
        $this->assertFalse($other->canCreateNonconformity());
        $this->assertSame(0, $other->createNonconformity());
    }

    public function testTheListIsLimitedToTheEntitiesOfTheSession(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1691 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1691 B ' . bin2hex(random_bytes(3)));
        $this->newProperty(['name' => 'Bien A', 'entities_id' => $entityA]);
        $this->newProperty(['name' => 'Bien B', 'entities_id' => $entityB]);

        $both = EntrustedProperty::counts()[Rules::STATUS_HELD];
        $_SESSION['glpiactiveentities'] = [$entityA];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityA]);
        $this->assertSame(1, EntrustedProperty::counts()[Rules::STATUS_HELD]);
        $this->assertLessThan($both, EntrustedProperty::counts()[Rules::STATUS_HELD]);

        ob_start();
        EntrustedProperty::showOverview();
        $this->assertStringContainsString('grc-entrusted-properties', (string) ob_get_clean());
    }

    public function testSearchOptionsAndDisplayValues(): void
    {
        $ids = array_column((new EntrustedProperty())->rawSearchOptions(), 'id');
        foreach ([1, 2, EntrustedProperty::SEARCH_STATUS, 4, 5, 6, 8, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        $status = EntrustedProperty::getSpecificValueToDisplay('status', ['status' => Rules::STATUS_RETURNED]);
        $this->assertStringContainsString('bg-green-subtle', $status);
        $this->assertSame(
            EntrustedProperty::ownerLabels()[Rules::OWNER_PROVIDER],
            EntrustedProperty::getSpecificValueToDisplay('owner_type', ['owner_type' => 'provider'])
        );
        $this->assertSame(count(Rules::STATUSES), count(EntrustedProperty::statusLabels()));
        $this->assertSame(count(Rules::EVENTS), count(EntrustedProperty::eventLabels()));
        $this->assertArrayHasKey('entrustedproperty', EntrustedPropertyFeature::pageHelp());
        $this->assertContains(EntrustedProperty::class, EntrustedPropertyTables::pluginClasses());
    }
}
