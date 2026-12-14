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

use GlpiPlugin\Grcmanager\CustomerQuestionnaire;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\FormPreset;
use GlpiPlugin\Grcmanager\PhysicalSecurityAssessment;
use GlpiPlugin\Grcmanager\SupplierRisk;
use Location;
use Supplier;

/**
 * Issue #1534 : un formulaire de création ne reprend un objet lié reçu dans l'URL (fournisseur,
 * entité cliente, lieu...) que s'il est lisible dans les entités de la session. Un fournisseur
 * d'une autre entité n'apparaît pas dans le formulaire. Aucune assertion sur un libellé traduit.
 */
final class FormPresetFromUrlTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    private int $north = 0;

    private int $south = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['glpiactive_entity'] = 0;
        $this->north = $this->createTestEntity(0, 'PHPU-1534-NORTH');
        $this->south = $this->createTestEntity(0, 'PHPU-1534-SOUTH');
        EntityPerimeter::reset();
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function restrictTo(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    private function supplier(string $name, int $entityId): int
    {
        $id = (int) (new Supplier())->add(['name' => $name, 'entities_id' => $entityId, 'is_recursive' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function newForm(
        CustomerQuestionnaire|SupplierRisk|PhysicalSecurityAssessment $item,
        array $options
    ): string
    {
        ob_start();
        $item->showForm(-1, $options);

        return (string) ob_get_clean();
    }

    public function testTheCustomerQuestionnaireIgnoresASupplierOfAnotherEntity(): void
    {
        $hidden = $this->supplier('PHPU-1534-SUP-NORTH', $this->north);
        $visible = $this->supplier('PHPU-1534-SUP-SOUTH', $this->south);
        $this->restrictTo($this->south);

        $form = new CustomerQuestionnaire();
        $html = $this->newForm($form, [
            'customer_type' => CustomerQuestionnaire::CUSTOMER_SUPPLIER, 'suppliers_id' => $hidden,
        ]);
        $this->assertStringNotContainsString('PHPU-1534-SUP-NORTH', $html);
        $this->assertSame(0, (int) ($form->fields['suppliers_id'] ?? 0));
        $this->assertNotSame(CustomerQuestionnaire::CUSTOMER_SUPPLIER, $form->fields['customer_type'] ?? '');

        // Fournisseur de la session : prérempli.
        $form = new CustomerQuestionnaire();
        $html = $this->newForm($form, [
            'customer_type' => CustomerQuestionnaire::CUSTOMER_SUPPLIER, 'suppliers_id' => $visible,
        ]);
        $this->assertSame($visible, (int) $form->fields['suppliers_id']);
        $this->assertStringContainsString('PHPU-1534-SUP-SOUTH', $html);

        // Sans le droit de lecture des fournisseurs : rien n'est repris.
        $_SESSION['glpiactiveprofile'][Supplier::$rightname] = 0;
        $form = new CustomerQuestionnaire();
        $this->newForm($form, [
            'customer_type' => CustomerQuestionnaire::CUSTOMER_SUPPLIER, 'suppliers_id' => $visible,
        ]);
        $this->assertSame(0, (int) ($form->fields['suppliers_id'] ?? 0));
    }

    public function testTheCustomerQuestionnaireIgnoresAnEntityOutOfTheSession(): void
    {
        $this->restrictTo($this->south);

        $form = new CustomerQuestionnaire();
        $html = $this->newForm($form, [
            'customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY, 'customer_entities_id' => $this->north,
        ]);
        $this->assertStringNotContainsString('PHPU-1534-NORTH', $html);
        $this->assertSame(0, (int) ($form->fields['customer_entities_id'] ?? 0));

        $form = new CustomerQuestionnaire();
        $this->newForm($form, [
            'customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY, 'customer_entities_id' => $this->south,
        ]);
        $this->assertSame($this->south, (int) $form->fields['customer_entities_id']);

        // Entité inexistante : ignorée.
        $form = new CustomerQuestionnaire();
        $this->newForm($form, [
            'customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY, 'customer_entities_id' => 999999999,
        ]);
        $this->assertSame(0, (int) ($form->fields['customer_entities_id'] ?? 0));
    }

    public function testTheSupplierRiskIgnoresASupplierOfAnotherEntity(): void
    {
        $hidden = $this->supplier('PHPU-1534-SR-NORTH', $this->north);
        $visible = $this->supplier('PHPU-1534-SR-SOUTH', $this->south);
        $this->restrictTo($this->south);

        $form = new SupplierRisk();
        $html = $this->newForm($form, ['suppliers_id' => $hidden]);
        $this->assertStringNotContainsString('PHPU-1534-SR-NORTH', $html);
        $this->assertSame(0, (int) ($form->fields['suppliers_id'] ?? 0));

        $form = new SupplierRisk();
        $this->newForm($form, ['suppliers_id' => $visible]);
        $this->assertSame($visible, (int) $form->fields['suppliers_id']);
    }

    public function testThePhysicalAssessmentIgnoresALocationOfAnotherEntity(): void
    {
        $hidden = (int) (new Location())->add([
            'name' => 'PHPU-1534-LOC-NORTH', 'entities_id' => $this->north, 'is_recursive' => 0,
        ]);
        $visible = (int) (new Location())->add([
            'name' => 'PHPU-1534-LOC-SOUTH', 'entities_id' => $this->south, 'is_recursive' => 0,
        ]);
        $this->assertGreaterThan(0, $hidden);
        $this->restrictTo($this->south);

        $form = new PhysicalSecurityAssessment();
        $html = $this->newForm($form, ['locations_id' => $hidden]);
        $this->assertStringNotContainsString('PHPU-1534-LOC-NORTH', $html);
        $this->assertSame(0, (int) ($form->fields['locations_id'] ?? 0));

        $form = new PhysicalSecurityAssessment();
        $this->newForm($form, ['locations_id' => $visible]);
        $this->assertSame($visible, (int) $form->fields['locations_id']);
    }

    public function testTheHelperRejectsInvalidValues(): void
    {
        $this->assertSame(0, FormPreset::readableId(Supplier::class, 0));
        $this->assertSame(0, FormPreset::readableId(Supplier::class, -3));
        $this->assertSame(0, FormPreset::readableId(Supplier::class, 999999999));
        $this->assertSame(0, FormPreset::readableId(\stdClass::class, 1));
        $this->assertFalse(FormPreset::isSessionEntity(-1));
        $this->assertTrue(FormPreset::isSessionEntity($this->north));
    }
}
