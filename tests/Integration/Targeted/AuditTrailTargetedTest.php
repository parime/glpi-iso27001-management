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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Targeted;

use Document;
use Document_Item;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\Evidence;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Services\Audit\EvidenceRequestRules;
use GlpiPlugin\Grcmanager\Services\Waiver\WaiverRules;
use GlpiPlugin\Grcmanager\Tests\Integration\GrcmanagerIntegrationTestCase;
use GlpiPlugin\Grcmanager\Waiver;

/**
 * Issue #1685 : chaîne d'audit (audit, constats et actions correctives, demandes de preuves,
 * preuves, dérogations), objets que le balayage des formulaires laisse de côté. Pour chacun : un
 * élément valide, son formulaire enregistré, et une règle métier. Données fictives, dates fixes,
 * aucun libellé comparé.
 */
final class AuditTrailTargetedTest extends GrcmanagerIntegrationTestCase
{
    use TargetedHelpers;

    private function audit(int $entityId = 0): Audit
    {
        $audit = new Audit();
        $this->create($audit, [
            'title' => 'PHPUnit 1685 audit', 'entities_id' => $entityId, 'date_begin' => '2026-04-07',
        ]);

        return $audit;
    }

    public function testAuditStaysInTheSessionEntities(): void
    {
        $outside = $this->entityOutsideSession();
        $this->assertRefused(
            static fn () => (new Audit())->add([
                'title' => 'PHPUnit 1685 audit hors session', 'entities_id' => $outside,
            ]),
            'Audit outside the session entities'
        );
        $this->assertSavedFormRenders($this->audit());
    }

    public function testNonconformityFollowsItsAuditAndNeedsACorrectiveActionToClose(): void
    {
        $child = $this->createTestEntity(0, 'PHPUnit 1685 filiale ' . mt_rand());
        $audit = $this->audit($child);

        $this->assertRefused(
            static fn () => (new Nonconformity())->add([
                'title' => 'PHPUnit 1685 constat', 'plugin_grcmanager_audits_id' => 99999999,
            ]),
            'Finding of an unknown audit'
        );
        $finding = new Nonconformity();
        $findingId = $this->create($finding, [
            'title' => 'PHPUnit 1685 constat', 'plugin_grcmanager_audits_id' => $audit->getID(), 'entities_id' => 0,
        ]);
        $this->assertSame(
            $child,
            (int) $finding->fields['entities_id'],
            'A finding belongs to the entity of its audit'
        );
        $this->assertSavedFormRenders($finding);

        foreach (Nonconformity::CLOSED_STATUSES as $status) {
            $this->assertRefused(
                static fn () => $finding->update(['id' => $findingId, 'status' => $status]),
                'Closing (' . $status . ') without a corrective action'
            );
        }
        $this->assertTrue($finding->update([
            'id' => $findingId, 'status' => Nonconformity::CLOSED_STATUSES[0],
            'corrective_action' => 'PHPUnit 1685 correction',
        ]));
    }

    public function testEvidenceRequestNeedsAnAuditAndAContent(): void
    {
        $audit = $this->audit();
        $this->assertRefused(
            static fn () => (new AuditEvidenceRequest())->add([
                'reference' => 'PHPU-1', 'plugin_grcmanager_audits_id' => 0,
            ]),
            'Request without an audit'
        );
        $this->assertRefused(
            static fn () => (new AuditEvidenceRequest())->add([
                'plugin_grcmanager_audits_id' => $audit->getID(), 'reference' => '', 'description' => ' ',
            ]),
            'Request without a reference nor a description'
        );
        $request = new AuditEvidenceRequest();
        $this->create($request, [
            'plugin_grcmanager_audits_id' => $audit->getID(), 'reference' => 'PHPU-1685',
            'status' => 'phpunit-forced',
        ]);
        $this->assertSame(
            EvidenceRequestRules::STATUS_REQUESTED,
            $request->fields['status'],
            'Status set by the workflow'
        );
        $this->assertSame((int) $_SESSION['glpiID'], (int) $request->fields['users_id_requester']);
        $this->assertSavedFormRenders($request);
    }

    public function testEvidenceNeedsADocumentLinkedToItsItem(): void
    {
        global $DB;

        $row = $DB->request(['SELECT' => 'id', 'FROM' => Control::getTable(), 'LIMIT' => 1])->current();
        $this->assertNotNull($row);
        $control = new Control();
        $this->assertTrue($control->getFromDB((int) $row['id']));
        $documentId = (int) (new Document())->add(['name' => 'PHPUnit 1685 preuve', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $documentId);

        $input = [
            'itemtype' => Control::class, 'items_id' => $control->getID(), 'documents_id' => $documentId,
            'valid_until' => '2027-12-31',
        ];
        $this->assertRefused(static fn () => (new Evidence())->add($input), 'Document not attached to the control');
        $this->assertRefused(
            static fn () => (new Evidence())->add(['itemtype' => \Computer::class] + $input),
            'Not an item that carries evidence'
        );

        $this->assertGreaterThan(0, (int) (new Document_Item())->add([
            'documents_id' => $documentId, 'itemtype' => Control::class, 'items_id' => $control->getID(),
        ]));
        $evidence = new Evidence();
        $evidenceId = $this->create($evidence, $input);
        $this->assertSame('2027-12-31', $evidence->fields['valid_until']);
        $this->assertTrue($evidence->update(['id' => $evidenceId, 'valid_until' => '31/12/2027', 'items_id' => 1]));
        $this->assertTrue($evidence->getFromDB($evidenceId));
        $this->assertNull($evidence->fields['valid_until'], 'An invalid date is not kept');
        $this->assertSame((int) $control->getID(), (int) $evidence->fields['items_id'], 'The item never changes');

        ob_start();
        Evidence::displayTabContentForItem($control);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString((string) $documentId, $html, 'The evidence tab lists the document');
    }

    public function testWaiverIsTemporaryAndNotApprovedByItsRequester(): void
    {
        $this->assertRefused(
            static fn () => (new Waiver())->add(['name' => 'PHPUnit 1685 dérogation', 'date_begin' => '2026-01-01']),
            'A waiver needs an end date'
        );
        $this->assertRefused(
            static fn () => (new Waiver())->add([
                'name' => 'PHPUnit 1685 dérogation', 'date_begin' => '2026-06-01', 'date_end' => '2026-01-01',
            ]),
            'End date before the start date'
        );
        $waiver = new Waiver();
        $waiverId = $this->create($waiver, [
            'name' => 'PHPUnit 1685 dérogation', 'date_begin' => '2026-01-01', 'date_end' => '2026-12-31',
            'users_id_requester' => 9999,
        ]);
        $this->assertSame((int) $_SESSION['glpiID'], (int) $waiver->fields['users_id_requester']);
        $this->assertSavedFormRenders($waiver);
        $this->assertRefused(
            static fn () => $waiver->update(['id' => $waiverId, 'status' => WaiverRules::STATUS_APPROVED]),
            'Segregation of duties: the requester cannot approve'
        );
    }
}
