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

use CronTask;
use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditEvidenceRequest;
use GlpiPlugin\Grcmanager\Control;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Services\Audit\EvidenceRequestRules as Rules;
use Profile_User;

/**
 * Issue #1513 : onglet des demandes de preuves d'un audit (refusé hors des entités de la session),
 * page « Mes demandes de preuves » de la personne désignée, compteur d'attente, mesures proposées
 * et relance automatique avant l'échéance.
 */
final class AuditEvidenceScreensTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        $_SESSION['glpiactive_entity'] ??= 0;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        EntityPerimeter::reset();
        parent::tearDown();
    }

    private function controlId(string $code): int
    {
        $control = new Control();
        $this->assertTrue($control->getFromDBByCrit(['code' => $code]));

        return $control->getID();
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function audit(array $extra = []): Audit
    {
        $audit = new Audit();
        $id = (int) $audit->add($extra + [
            'title'           => 'PHPU-1513-AUDIT-EV',
            'users_id'        => 2,
            'status'          => 'in_progress',
            'planned_date'    => date('Y-m-d'),
            'linked_controls' => [$this->controlId('A.5.15')],
        ]);
        $this->assertGreaterThan(0, $id);
        $audit->getFromDB($id);

        return $audit;
    }

    private function request(Audit $audit, string $reference, int $usersId, string $due): int
    {
        $id = (int) (new AuditEvidenceRequest())->add([
            'plugin_grcmanager_audits_id'   => $audit->getID(),
            'plugin_grcmanager_controls_id' => $this->controlId('A.5.15'),
            'reference'                     => $reference,
            'description'                   => 'PHPU-1513-DESC',
            'users_id'                      => $usersId,
            'due_date'                      => $due,
        ]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    private function render(callable $display): string
    {
        ob_start();
        try {
            $result = $display();
        } finally {
            $output = (string) ob_get_clean();
        }

        return $result === false ? '__FALSE__' : $output;
    }

    private function onlyEntity(int $entityId): void
    {
        $_SESSION['glpiactive_entity'] = $entityId;
        $_SESSION['glpiactiveentities'] = [$entityId => $entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiparententities'] = [0];
        EntityPerimeter::reset();
    }

    public function testTheAuditTabListsItsRequestsAndIsRefusedOutsideTheSessionEntities(): void
    {
        $north = $this->createTestEntity(0, 'PHPU-1513-EV-N');
        $south = $this->createTestEntity(0, 'PHPU-1513-EV-S');
        $audit = $this->audit(['entities_id' => $north]);
        $user = $this->createTestUser('PHPU1513', 'EVTAB');
        $this->assertFalse(
            (new AuditEvidenceRequest())->add([
                'plugin_grcmanager_audits_id' => $audit->getID(),
                'reference'                   => 'PHPU-1513-REQ-REFUSED',
                'users_id'                    => $user,
            ]),
            'personne sans profil dans l\'entité de l\'audit : demande refusée'
        );
        $this->assertGreaterThan(0, (int) (new Profile_User())->add([
            'users_id'    => $user,
            'profiles_id' => 1,
            'entities_id' => $north,
        ]));
        $this->request($audit, 'PHPU-1513-REQ-TAB', $user, date('Y-m-d', strtotime('+20 days')));

        $this->onlyEntity($north);
        $html = $this->render(static fn () => AuditEvidenceRequest::displayTabContentForItem($audit));
        $this->assertStringContainsString('PHPU-1513-REQ-TAB', $html);
        $this->assertStringContainsString(htmlescape(AuditEvidenceRequest::getFormURL()), $html);
        $this->assertNotSame('', (new AuditEvidenceRequest())->getTabNameForItem($audit));
        $this->assertSame(
            '',
            (new AuditEvidenceRequest())->getTabNameForItem(new Audit()),
            'pas d\'onglet à la création'
        );

        $this->onlyEntity($south);
        $this->assertSame(
            '__FALSE__',
            $this->render(static fn () => AuditEvidenceRequest::displayTabContentForItem($audit)),
            'audit d\'une autre entité : rien n\'est affiché'
        );
        $this->assertSame([], AuditEvidenceRequest::getAssignedTo($user), 'demandes hors entité masquées');
    }

    public function testTheAssigneeSeesWaitingAndAnsweredRequestsAndTheCounterOnlyCountsWaiting(): void
    {
        $audit = $this->audit();
        $alice = $this->createTestUser('PHPU1513', 'EVMINE');
        $other = $this->createTestUser('PHPU1513', 'EVOTHER');
        $this->request($audit, 'PHPU-1513-REQ-WAIT', $alice, date('Y-m-d', strtotime('+20 days')));
        $done = $this->request($audit, 'PHPU-1513-REQ-DONE', $alice, date('Y-m-d', strtotime('+20 days')));
        $this->request($audit, 'PHPU-1513-REQ-OTHER', $other, date('Y-m-d', strtotime('+20 days')));
        global $DB;
        $DB->update(AuditEvidenceRequest::getTable(), ['status' => Rules::STATUS_ACCEPTED], ['id' => $done]);

        $this->assertSame(1, AuditEvidenceRequest::countWaiting($alice), 'la demande acceptée n\'attend plus');
        $this->assertSame(1, AuditEvidenceRequest::countWaiting($other));
        $this->assertSame(0, AuditEvidenceRequest::countWaiting(0), 'aucune personne, aucune demande');

        $html = $this->render(static function (): void {
            AuditEvidenceRequest::showMine(0);
        });
        $this->assertStringNotContainsString('PHPU-1513-REQ', $html, 'aucune demande sans personne');
        $html = $this->render(static function () use ($alice): void {
            AuditEvidenceRequest::showMine($alice);
        });
        $this->assertStringContainsString('PHPU-1513-REQ-WAIT', $html);
        $this->assertStringContainsString('PHPU-1513-REQ-DONE', $html);
        $this->assertStringNotContainsString('PHPU-1513-REQ-OTHER', $html, 'jamais les demandes d\'une autre personne');
        $this->assertStringContainsString('PHPU-1513-AUDIT-EV', $html, 'titre de l\'audit repris');

        // Audit annulé : plus rien n'attend la personne.
        $DB->update(Audit::getTable(), ['status' => 'cancelled'], ['id' => $audit->getID()]);
        $this->assertSame(0, AuditEvidenceRequest::countWaiting($alice));
    }

    public function testTheProposedControlsAreTheSoaControlsSortedByCode(): void
    {
        $choices = AuditEvidenceRequest::controlChoices();
        $this->assertArrayHasKey($this->controlId('A.5.15'), $choices);
        $this->assertStringStartsWith('A.5.15 - ', $choices[$this->controlId('A.5.15')]);
        $sorted = $choices;
        asort($sorted, SORT_NATURAL);
        $this->assertSame(array_keys($sorted), array_keys($choices), 'tri naturel par code');
    }

    public function testTheReminderTaskRemindsTheAssigneeBeforeTheDeadlineOnce(): void
    {
        $audit = $this->audit();
        $user = $this->createTestUser('PHPU1513', 'EVREMIND');
        $id = $this->request($audit, 'PHPU-1513-REQ-REMIND', $user, date('Y-m-d', strtotime('+3 days')));

        $this->assertSame(1, AuditEvidenceRequest::cronAuditevidencereminder(new CronTask()));
        $row = AuditEvidenceRequest::getRow($id);
        $this->assertNotEmpty($row['date_reminder'], 'date de relance enregistrée');
        $this->assertSame(
            0,
            AuditEvidenceRequest::sendReminders(date('Y-m-d')),
            'pas de deuxième relance le même jour'
        );
        $this->assertArrayHasKey('description', AuditEvidenceRequest::cronInfo('auditevidencereminder'));
    }
}
