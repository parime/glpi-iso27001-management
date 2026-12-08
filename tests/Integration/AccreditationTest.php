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

use Appliance;
use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\Risk;
use Ticket;

/**
 * Issue #547 : dossiers d'homologation sur des données fictives. Indépendant de la langue : seuls les
 * codes, les identifiants et les valeurs enregistrées sont comparés.
 */
final class AccreditationTest extends GrcmanagerIntegrationTestCase
{
    protected function tearDown(): void
    {
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];

        parent::tearDown();
    }

    private function appliance(): int
    {
        $id = (int) (new Appliance())->add(['name' => 'PHPUNIT-ACC-APPLIANCE', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function dossier(array $fields): int
    {
        return (int) (new Accreditation())->add($fields + ['entities_id' => 0]);
    }

    public function testRefusesInvalidInputAndKeepsTheWorkflowFields(): void
    {
        $this->assertSame(0, $this->dossier(['name' => ' ']));
        $this->assertSame(0, $this->dossier(['name' => 'PHPUNIT-ACC-0', 'appliances_id' => 99999999]));

        $id = $this->dossier([
            'name' => 'PHPUNIT-ACC-1', 'framework' => 'bogus', 'status' => 'accredited',
            'expiry_date' => '2099-01-01', 'documents_id' => 42, 'reminder_tickets_id' => 7,
        ]);
        $this->assertGreaterThan(0, $id);
        $item = new Accreditation();
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame('rgs', $item->fields['framework']);
        $this->assertSame('draft', $item->fields['status']);
        $this->assertNull($item->fields['expiry_date']);
        $this->assertSame(0, (int) $item->fields['documents_id']);
        $this->assertSame(0, (int) $item->fields['reminder_tickets_id']);

        // Le formulaire ne change pas le statut.
        $this->assertTrue($item->update(['id' => $id, 'status' => 'accredited', 'name' => 'PHPUNIT-ACC-1b']));
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame('draft', $item->fields['status']);
    }

    public function testDossierGathersRisksAndTheApplianceTab(): void
    {
        $applianceId = $this->appliance();
        $riskId = (int) (new Risk())->add([
            'title' => 'PHPUNIT-ACC-RISK', 'entities_id' => 0, 'treatment' => 'accept',
        ]);
        $this->assertGreaterThan(0, $riskId);
        $id = $this->dossier([
            'name' => 'PHPUNIT-ACC-2', 'appliances_id' => $applianceId,
            Accreditation::LINKS_MARKER => 1, '_risks' => [$riskId],
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertSame([$riskId], Accreditation::linkedIds($id, Risk::class));

        $item = new Accreditation();
        $this->assertTrue($item->getFromDB($id));
        $dossier = $item->dossier();
        $this->assertSame([$riskId], array_column($dossier['risks'], 'id'));
        $this->assertSame([$riskId], array_column($dossier['accepted'], 'id'));
        $this->assertNotNull($dossier['appliance']);

        $appliance = new Appliance();
        $this->assertTrue($appliance->getFromDB($applianceId));
        $this->assertNotSame('', (new Accreditation())->getTabNameForItem($appliance));
        $this->assertSame([$id], array_map(
            static fn(array $row): int => (int) $row['id'],
            Accreditation::dossiers(['appliances_id' => $applianceId])
        ));

        // Une saisie sans le marqueur ne touche pas aux liens ; avec le marqueur, la liste les remplace.
        $this->assertTrue($item->update(['id' => $id, 'comment' => 'x']));
        $this->assertSame([$riskId], Accreditation::linkedIds($id, Risk::class));
        $this->assertTrue($item->update(['id' => $id, Accreditation::LINKS_MARKER => 1]));
        $this->assertSame([], Accreditation::linkedIds($id, Risk::class));
    }

    public function testSubmissionFreezesThePdfAndTheDecisionSetsTheExpiry(): void
    {
        $applianceId = $this->appliance();
        $riskId = (int) (new Risk())->add(['title' => 'PHPUNIT-ACC-RISK-2', 'entities_id' => 0]);
        $id = $this->dossier([
            'name' => 'PHPUNIT-ACC-3', 'appliances_id' => $applianceId, 'scope' => 'Portail fictif',
            'users_id_authority' => 2, Accreditation::LINKS_MARKER => 1, '_risks' => [$riskId],
        ]);
        $this->assertGreaterThan(0, $id);
        $item = new Accreditation();
        $this->assertTrue($item->getFromDB($id));

        // Décision impossible avant la soumission.
        $this->assertFalse($item->recordDecision([
            'decision' => 'accredited', 'decision_date' => '2099-03-15', 'validity_months' => 36,
        ]));

        $this->assertTrue($item->submitDossier());
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame('submitted', $item->fields['status']);
        $this->assertSame(64, strlen((string) $item->fields['dossier_sha256']));
        $documentId = (int) $item->fields['documents_id'];
        $this->assertGreaterThan(0, $documentId);
        $this->assertTrue((new Document())->getFromDB($documentId));
        $this->assertFalse($item->submitDossier(), 'Une seule soumission.');

        // Celui qui a soumis le dossier ne le signe pas comme autorité.
        $this->assertFalse($item->recordDecision([
            'decision' => 'accredited', 'decision_date' => '2099-03-15', 'validity_months' => 36,
        ]));

        // Décision signée sur papier : enregistrée une fois le document signé joint.
        $this->assertTrue($item->update(['id' => $id, 'users_id_authority' => 0]));
        $this->assertTrue($item->getFromDB($id));
        $this->assertFalse($item->recordDecision([
            'decision' => 'accredited', 'decision_date' => '2099-03-15', 'validity_months' => 36,
        ]));
        $signed = (int) (new Document())->add(['name' => 'PHPUNIT-ACC-SIGNED', 'entities_id' => 0]);
        $this->assertGreaterThan(0, (int) (new Document_Item())->add([
            'documents_id' => $signed, 'itemtype' => Accreditation::class, 'items_id' => $id,
        ]));
        $this->assertTrue($item->recordDecision([
            'decision' => 'accredited', 'decision_date' => '2099-03-15', 'validity_months' => 36,
            'decision_conditions' => 'Mesure fictive a terminer',
        ]));
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame('accredited', $item->fields['status']);
        $this->assertSame('2102-03-15', $item->fields['expiry_date']);
        $this->assertSame('recorded', $item->fields['signature_method']);
    }

    public function testRenewalTicketOpenedOnceBeforeTheExpiry(): void
    {
        global $DB;

        $applianceId = $this->appliance();
        $id = $this->dossier(['name' => 'PHPUNIT-ACC-4', 'appliances_id' => $applianceId, 'users_id' => 2]);
        $this->assertGreaterThan(0, $id);
        // Dossier homologué dont l'échéance est dans dix jours (écrit directement : la décision a ses tests).
        $DB->update(Accreditation::getTable(), [
            'status' => 'accredited', 'decision_date' => date('Y-m-d', strtotime('-3 years')),
            'expiry_date' => date('Y-m-d', strtotime('+10 days')), 'validity_months' => 36,
        ], ['id' => $id]);

        Accreditation::openReminderTickets(date('Y-m-d'));
        $item = new Accreditation();
        $this->assertTrue($item->getFromDB($id));
        $ticketId = (int) $item->fields['reminder_tickets_id'];
        $this->assertGreaterThan(0, $ticketId);
        $this->assertTrue((new Ticket())->getFromDB($ticketId));

        Accreditation::openReminderTickets(date('Y-m-d'));
        $this->assertTrue($item->getFromDB($id));
        $this->assertSame($ticketId, (int) $item->fields['reminder_tickets_id']);
    }
}
