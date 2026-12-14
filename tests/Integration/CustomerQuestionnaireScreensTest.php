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

use Entity;
use GlpiPlugin\Grcmanager\CustomerQuestionnaire;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Install\CustomerQuestionnaireTables as Tables;
use Supplier;

/**
 * Issue #1513 (couverture) : écrans des questionnaires des clients (#544). Onglet « Questionnaires
 * clients » d'une entité ou d'un fournisseur limité aux entités de la session, contrôle de la saisie
 * (client unique, entité hors session refusée), fiche préremplie, purge des questions, valeurs de
 * recherche. Aucune assertion sur un libellé traduit.
 */
final class CustomerQuestionnaireScreensTest extends GrcmanagerIntegrationTestCase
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
        $this->north = $this->createTestEntity(0, 'PHPU-1513-CQ-NORTH');
        $this->south = $this->createTestEntity(0, 'PHPU-1513-CQ-SOUTH');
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

    /**
     * @param array<string, mixed> $fields
     */
    private function questionnaire(string $name, int $entityId, array $fields = []): int
    {
        $id = (int) (new CustomerQuestionnaire())->add($fields + [
            'name' => $name, 'entities_id' => $entityId,
            'customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY, 'customer_entities_id' => $this->south,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    public function testTheCustomerTabOnlyListsQuestionnairesOfTheSession(): void
    {
        $this->questionnaire('PHPU-1513-CQ-N1', $this->north);
        $this->questionnaire('PHPU-1513-CQ-S1', $this->south);

        $customer = new Entity();
        $this->assertTrue($customer->getFromDB($this->south));
        $this->assertNotSame('', (string) (new CustomerQuestionnaire())->getTabNameForItem($customer));
        $this->assertCount(2, CustomerQuestionnaire::forCustomer('customer_entities_id', $this->south));
        ob_start();
        $this->assertTrue(CustomerQuestionnaire::displayTabContentForItem($customer));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-CQ-N1', $html);
        $this->assertStringContainsString('PHPU-1513-CQ-S1', $html);
        $this->assertStringContainsString('customer_entities_id=' . $this->south, $html, 'Ajout prérempli.');

        // Objet du cœur sans client possible, ou fournisseur zéro : pas d'onglet.
        $this->assertSame('', (string) (new CustomerQuestionnaire())->getTabNameForItem(new \Computer()));
        $this->assertSame([], CustomerQuestionnaire::forCustomer('suppliers_id', 0));
        $this->assertSame([], CustomerQuestionnaire::forCustomer('customer_entities_id', -1));

        // Session limitée au Sud : le questionnaire tenu par le Nord n'est plus nommé.
        $this->restrictTo($this->south);
        ob_start();
        $this->assertTrue(CustomerQuestionnaire::displayTabContentForItem($customer));
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('PHPU-1513-CQ-S1', $html);
        $this->assertStringNotContainsString('PHPU-1513-CQ-N1', $html);

        // Entité cliente hors de la session : onglet fermé.
        $other = new Entity();
        $this->assertTrue($other->getFromDB($this->north));
        $this->assertFalse(CustomerQuestionnaire::displayTabContentForItem($other));

        // Sans le droit du plugin : ni onglet ni liste.
        $_SESSION['glpiactiveprofile'][CustomerQuestionnaire::RIGHTNAME] = 0;
        $this->assertSame('', (string) (new CustomerQuestionnaire())->getTabNameForItem($customer));
        $this->assertFalse(CustomerQuestionnaire::displayTabContentForItem($customer));
        $this->assertSame([], CustomerQuestionnaire::forCustomer('customer_entities_id', $this->south));
    }

    public function testTheInputKeepsASingleCustomerOfTheSession(): void
    {
        $supplierId = (int) (new Supplier())->add(['name' => 'PHPU-1513-CQ-SUP', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $supplierId);

        // Client entité : le fournisseur envoyé avec est remis à zéro ; état et dates assainis.
        $id = $this->questionnaire('PHPU-1513-CQ-N2', $this->north, [
            'suppliers_id' => $supplierId, 'status' => 'PHPU-1513', 'date_due' => 'not-a-date',
        ]);
        $questionnaire = new CustomerQuestionnaire();
        $this->assertTrue($questionnaire->getFromDB($id));
        $this->assertSame(0, (int) $questionnaire->fields['suppliers_id']);
        $this->assertSame($this->south, (int) $questionnaire->fields['customer_entities_id']);
        $this->assertSame(CustomerQuestionnaire::STATUS_IN_PROGRESS, $questionnaire->fields['status']);
        $this->assertEmpty($questionnaire->fields['date_due']);

        // Passage à un client fournisseur : l'entité cliente est remise à zéro.
        $this->assertTrue($questionnaire->update([
            'id' => $id, 'customer_type' => CustomerQuestionnaire::CUSTOMER_SUPPLIER, 'suppliers_id' => $supplierId,
        ]));
        $this->assertTrue($questionnaire->getFromDB($id));
        $this->assertSame($supplierId, (int) $questionnaire->fields['suppliers_id']);
        $this->assertSame(0, (int) $questionnaire->fields['customer_entities_id']);

        // Fournisseur ou personne inconnus : refusés.
        $this->assertFalse($questionnaire->update(['id' => $id, 'suppliers_id' => 999999999]));
        $this->assertFalse($questionnaire->update(['id' => $id, 'users_id' => 999999999]));
        $this->assertFalse((bool) (new CustomerQuestionnaire())->add([
            'name' => 'PHPU-1513-CQ-N3', 'entities_id' => $this->north,
            'customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY, 'customer_entities_id' => 999999999,
        ]));

        // Session limitée au Nord : l'entité Sud ne peut pas être choisie comme cliente.
        $this->restrictTo($this->north);
        $this->assertFalse((bool) (new CustomerQuestionnaire())->add([
            'name' => 'PHPU-1513-CQ-N4', 'entities_id' => $this->north,
            'customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY, 'customer_entities_id' => $this->south,
        ]));
    }

    public function testTheFormTheQuestionsTabAndThePurge(): void
    {
        global $DB;

        $supplierId = (int) (new Supplier())->add(['name' => 'PHPU-1513-CQ-SUP2', 'entities_id' => 0]);
        $new = new CustomerQuestionnaire();
        ob_start();
        $this->assertTrue($new->showForm(-1, [
            'customer_type' => CustomerQuestionnaire::CUSTOMER_SUPPLIER, 'suppliers_id' => $supplierId,
        ]));
        ob_end_clean();
        $this->assertSame(CustomerQuestionnaire::CUSTOMER_SUPPLIER, $new->fields['customer_type']);
        $this->assertSame($supplierId, (int) $new->fields['suppliers_id']);
        $this->assertSame(date('Y-m-d'), $new->fields['date_received']);

        $id = $this->questionnaire('PHPU-1513-CQ-N5', $this->north);
        $DB->insert(Tables::QUESTIONS, [
            Tables::QUESTIONNAIRE_FK => $id, 'match_key' => 'c:1', 'question' => 'PHPU-1513-CQ-Q1', 'response' => '',
        ]);
        $questionnaire = new CustomerQuestionnaire();
        $this->assertTrue($questionnaire->getFromDB($id));
        $this->assertArrayHasKey(CustomerQuestionnaire::class . '$1', $questionnaire->defineTabs());
        $this->assertNotSame('', (string) $questionnaire->getTabNameForItem($questionnaire));
        ob_start();
        $this->assertTrue($questionnaire->showForm($id));
        $this->assertStringContainsString('PHPU-1513-CQ-N5', (string) ob_get_clean());
        ob_start();
        $this->assertTrue(CustomerQuestionnaire::displayTabContentForItem($questionnaire));
        $this->assertStringContainsString('PHPU-1513-CQ-Q1', (string) ob_get_clean());

        $this->assertTrue($questionnaire->delete(['id' => $id], true));
        $this->assertSame(0, countElementsInTable(Tables::QUESTIONS, [Tables::QUESTIONNAIRE_FK => $id]));
    }

    public function testBadgesAndSearchValues(): void
    {
        $sent = CustomerQuestionnaire::statusBadge(CustomerQuestionnaire::STATUS_SENT);
        $this->assertSame('bg-green-lt', $sent['class']);
        $this->assertSame('bg-blue-lt', CustomerQuestionnaire::statusBadge('PHPU-1513')['class']);
        $this->assertSame('', CustomerQuestionnaire::sanitizeCustomerType(['x']));
        $this->assertSame(CustomerQuestionnaire::STATUS_IN_PROGRESS, CustomerQuestionnaire::sanitizeStatus(3));

        $this->assertSame(
            htmlescape(CustomerQuestionnaire::customerTypeLabels()[CustomerQuestionnaire::CUSTOMER_ENTITY]),
            CustomerQuestionnaire::getSpecificValueToDisplay(
                'customer_type',
                ['customer_type' => CustomerQuestionnaire::CUSTOMER_ENTITY]
            )
        );
        $this->assertSame(
            htmlescape(CustomerQuestionnaire::statusLabels()[CustomerQuestionnaire::STATUS_IN_PROGRESS]),
            CustomerQuestionnaire::getSpecificValueToDisplay('status', ['status' => 'PHPU-1513'])
        );
        $this->assertStringContainsString(
            'phpu_type',
            (string) CustomerQuestionnaire::getSpecificValueToSelect('customer_type', 'phpu_type', '')
        );
        $this->assertStringContainsString(
            'phpu_status',
            (string) CustomerQuestionnaire::getSpecificValueToSelect('status', 'phpu_status', '')
        );
        $this->assertNotEmpty((new CustomerQuestionnaire())->rawSearchOptions());
    }
}
