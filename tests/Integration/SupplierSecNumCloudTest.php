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

use GlpiPlugin\Grcmanager\Install\SupplierSecNumCloudTables;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Control\SecNumCloudQualificationRules as Rules;
use GlpiPlugin\Grcmanager\SupplierRisk;
use GlpiPlugin\Grcmanager\SupplierSecNumCloud;
use Supplier;
use Ticket;

/**
 * Issue #1813 : qualification SecNumCloud d'un fournisseur (saisie, droits, entités, états) et ticket
 * d'alerte avant la fin. Assertions sur des codes et des identifiants, jamais sur des textes traduits.
 */
final class SupplierSecNumCloudTest extends GrcmanagerIntegrationTestCase
{
    private int $entity;

    /** @var list<string> */
    private array $savedFrameworks;

    /** @var array<string, mixed> */
    private array $savedSession;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = [
            'glpiactiveentities'        => $_SESSION['glpiactiveentities'],
            'glpiactiveentities_string' => $_SESSION['glpiactiveentities_string'],
            'glpiactive_entity'         => $_SESSION['glpiactive_entity'],
            'rights'                    => $_SESSION['glpiactiveprofile'][SupplierRisk::RIGHTNAME] ?? 0,
        ];
        FrameworkConfig::reset();
        $this->savedFrameworks = FrameworkConfig::storedEnabled();
        FrameworkConfig::setEnabled(FrameworkSelection::SECNUMCLOUD, true);
        $this->entity = $this->createTestEntity(0, 'PhpUnitDemo SecNumCloud ' . random_int(1000, 9999));
        $this->useEntity($this->entity);
    }

    protected function tearDown(): void
    {
        $_SESSION['glpiactiveentities'] = $this->savedSession['glpiactiveentities'];
        $_SESSION['glpiactiveentities_string'] = $this->savedSession['glpiactiveentities_string'];
        $_SESSION['glpiactive_entity'] = $this->savedSession['glpiactive_entity'];
        $_SESSION['glpiactiveprofile'][SupplierRisk::RIGHTNAME] = $this->savedSession['rights'];
        FrameworkConfig::save($this->savedFrameworks);
        FrameworkConfig::reset();
        parent::tearDown();
    }

    private function useEntity(int $entity): void
    {
        $_SESSION['glpiactiveentities'] = [$entity];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entity]);
        $_SESSION['glpiactive_entity'] = $entity;
    }

    private function createSupplier(string $name, ?int $entity = null): int
    {
        $id = (int) (new Supplier())->add(['name' => $name, 'entities_id' => $entity ?? $this->entity]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @return array<string, mixed> */
    private function row(int $suppliersId): array
    {
        global $DB;

        $rows = $DB->request([
            'FROM'  => SupplierSecNumCloudTables::QUALIFICATIONS,
            'WHERE' => ['suppliers_id' => $suppliersId],
        ]);
        foreach ($rows as $row) {
            return $row;
        }

        return [];
    }

    public function testSaveAndViewStates(): void
    {
        $supplier = $this->createSupplier('PhpUnitDemo cloud qualifie');
        $view = SupplierSecNumCloud::view($supplier, '2027-01-01');
        $this->assertNotNull($view);
        $this->assertSame(Rules::STATE_NONE, $view['state']);

        $this->assertSame('', SupplierSecNumCloud::save($supplier, true, '2027-03-01', 'IaaS demo'));
        $view = SupplierSecNumCloud::view($supplier, '2027-01-01');
        $this->assertSame(Rules::STATE_EXPIRING, $view['state']);
        $this->assertSame('2027-03-01', $view['end']);
        $this->assertSame(59, $view['days_left']);
        $this->assertSame('IaaS demo', $view['service']);
        $this->assertSame(Rules::STATE_VALID, SupplierSecNumCloud::view($supplier, '2026-06-01')['state']);

        // Date illisible refusée, rien ne change.
        $this->assertSame('date', SupplierSecNumCloud::save($supplier, true, '31/12/2027', ''));
        $this->assertSame('2027-03-01', $this->row($supplier)['qualification_end']);

        // Case décochée : date et service effacés.
        $this->assertSame('', SupplierSecNumCloud::save($supplier, false, '2027-03-01', 'IaaS demo'));
        $row = $this->row($supplier);
        $this->assertSame(0, (int) $row['is_qualified']);
        $this->assertNull($row['qualification_end']);
        $this->assertSame('', $row['service']);
    }

    public function testRightsEntitiesAndFramework(): void
    {
        $supplier = $this->createSupplier('PhpUnitDemo cloud droits');
        $other = $this->createSupplier('PhpUnitDemo cloud autre entite', 0);

        $this->assertSame('not_found', SupplierSecNumCloud::save($other, true, '2027-03-01', ''));
        $this->assertNull(SupplierSecNumCloud::view($other));

        $_SESSION['glpiactiveprofile'][SupplierRisk::RIGHTNAME] = READ;
        $this->assertSame('rights', SupplierSecNumCloud::save($supplier, true, '2027-03-01', ''));
        $this->assertFalse(SupplierSecNumCloud::view($supplier)['can_manage']);
        $_SESSION['glpiactiveprofile'][SupplierRisk::RIGHTNAME] = 0;
        $this->assertNull(SupplierSecNumCloud::view($supplier));
        $_SESSION['glpiactiveprofile'][SupplierRisk::RIGHTNAME] = $this->savedSession['rights'];

        FrameworkConfig::setEnabled(FrameworkSelection::SECNUMCLOUD, false);
        $this->assertNull(SupplierSecNumCloud::view($supplier), 'Référentiel désactivé : rien affiché.');
        $this->assertSame('rights', SupplierSecNumCloud::save($supplier, true, '2027-03-01', ''));
    }

    public function testAlertTicketOpenedOnceBeforeTheEnd(): void
    {
        $soon = $this->createSupplier('PhpUnitDemo cloud bientot');
        $later = $this->createSupplier('PhpUnitDemo cloud plus tard');
        $this->assertSame('', SupplierSecNumCloud::save($soon, true, '2027-02-15', ''));
        $this->assertSame('', SupplierSecNumCloud::save($later, true, '2028-01-01', ''));

        $this->assertSame(1, SupplierSecNumCloud::openAlertTickets('2027-01-01'));
        $ticketId = (int) $this->row($soon)['alert_tickets_id'];
        $this->assertGreaterThan(0, $ticketId);
        $this->assertSame(0, (int) $this->row($later)['alert_tickets_id']);
        $ticket = new Ticket();
        $this->assertTrue($ticket->getFromDB($ticketId));
        $this->assertSame($this->entity, (int) $ticket->fields['entities_id']);

        // Ticket encore ouvert : pas de doublon.
        $this->assertSame(0, SupplierSecNumCloud::openAlertTickets('2027-01-02'));
        // Nouvelle date de fin : l'alerte repart à zéro.
        $this->assertSame('', SupplierSecNumCloud::save($soon, true, '2027-12-31', ''));
        $this->assertSame(0, (int) $this->row($soon)['alert_tickets_id']);
        $this->assertSame(0, SupplierSecNumCloud::openAlertTickets('2027-01-02'));

        FrameworkConfig::setEnabled(FrameworkSelection::SECNUMCLOUD, false);
        $this->assertSame(0, SupplierSecNumCloud::openAlertTickets('2028-06-01'), 'Référentiel désactivé.');
    }

    public function testPurgedSupplierForgetsItsQualification(): void
    {
        $supplier = $this->createSupplier('PhpUnitDemo cloud purge');
        $this->assertSame('', SupplierSecNumCloud::save($supplier, true, '2027-03-01', ''));
        $this->assertNotSame([], $this->row($supplier));

        $this->assertTrue((new Supplier())->delete(['id' => $supplier], true));
        $this->assertSame([], $this->row($supplier));
    }
}
