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

use CommonITILObject;
use GlpiPlugin\Grcmanager\DataSubjectExecution;
use GlpiPlugin\Grcmanager\DataSubjectRequest;
use GlpiPlugin\Grcmanager\Install\DataSubjectExecutionTables;
use GlpiPlugin\Grcmanager\Install\RetentionTables;
use GlpiPlugin\Grcmanager\ProcessingActivity;
use GlpiPlugin\Grcmanager\RetentionRule;
use GlpiPlugin\Grcmanager\Services\Privacy\ProcessingActivityRules;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionDueItems as Due;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionExceptions;
use GlpiPlugin\Grcmanager\Services\Retention\RetentionStarterSet;
use User;

/**
 * Issue #1907 : référentiel des durées de conservation, traitements reliés, données GLPI à échéance et
 * exceptions. Données fictives ; aucun libellé traduit comparé.
 */
final class RetentionScheduleTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** @param array<string, mixed> $input */
    private function rule(array $input = []): RetentionRule
    {
        $rule = new RetentionRule();
        $id = (int) $rule->add($input + [
            'name' => 'PHPUNIT-1907', 'entities_id' => 0, 'is_recursive' => 1,
            'duration_value' => '1', 'duration_unit' => 'year', 'source' => 'ticket',
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($rule->getFromDB($id));

        return $rule;
    }

    private function closedTicket(string $closed, int $entity = 0, int $deleted = 0): int
    {
        global $DB;

        $DB->insert('glpi_tickets', [
            'name' => 'PHPUNIT-1907 ' . $closed, 'content' => 'fictif', 'entities_id' => $entity,
            'status' => CommonITILObject::CLOSED, 'date' => $closed, 'closedate' => $closed,
            'is_deleted' => $deleted,
        ]);

        return (int) $DB->insertId();
    }

    /** @return list<int> tickets du test présents dans toutes les pages de la liste */
    private function listed(RetentionRule $rule, string $view = Due::VIEW_DUE): array
    {
        $ids = [];
        $start = 0;
        do {
            $page = Due::page($rule, $view, $start);
            $this->assertLessThanOrEqual(Due::PAGE_SIZE, count($page['rows']));
            $ids = array_merge($ids, array_column($page['rows'], 'id'));
            $start = $page['next'];
        } while ($start !== null);

        return $ids;
    }

    public function testTheStarterSetIsLoadedOnceAndKeepsExistingLines(): void
    {
        $lines = RetentionStarterSet::lines();
        $this->assertSame(count($lines), RetentionRule::loadStarterSet());
        $this->assertSame(0, RetentionRule::loadStarterSet());

        $rule = new RetentionRule();
        $this->assertTrue($rule->getFromDBByCrit(['starter_key' => 'staff', 'entities_id' => 0]));
        $this->assertSame(5, (int) $rule->fields['duration_value']);
        $this->assertNull($rule->fields['last_review_date'], 'À valider par l\'organisme.');
        $days = ['id' => $rule->getID(), 'duration_value' => '3000', 'duration_unit' => 'day'];
        $this->assertTrue($rule->update($days));
        $this->assertSame(0, RetentionRule::loadStarterSet());
        $rule->getFromDB($rule->getID());
        $this->assertSame(3000, (int) $rule->fields['duration_value'], 'Une ligne modifiée le reste.');

        // Une durée proposée cite toujours sa source ; sans source vérifiée, la durée est à fixer.
        foreach ($lines as $key => $line) {
            $this->assertNotSame('', $line['reference'], $key);
            if ($line['duration_value'] !== null) {
                $this->assertStringStartsWith('https://', $line['reference_url'], $key);
            }
        }
    }

    public function testInvalidInputIsRefusedAndAnEmptyPeriodIsKeptEmpty(): void
    {
        $rule = $this->rule();
        $id = (int) $rule->getID();
        foreach (
            [
                ['name' => ' '], ['duration_value' => '0'], ['duration_value' => '1.5'],
                ['reference_url' => 'javascript:alert(1)'], ['source' => 'document', 'documentcategories_id' => 0],
            ] as $input
        ) {
            $this->assertFalse($rule->update(['id' => $id] + $input), json_encode($input));
        }
        $rule->getFromDB($id);
        $this->assertSame(1, (int) $rule->fields['duration_value']);

        $this->assertTrue($rule->update(['id' => $id, 'duration_value' => '', 'source' => 'inconnu']));
        $rule->getFromDB($id);
        $this->assertNull($rule->fields['duration_value']);
        $this->assertSame('', $rule->fields['source']);
        $this->assertSame(Due::NO_SOURCE, Due::unavailable($rule, Due::VIEW_DUE));
        $rule->update(['id' => $id, 'source' => 'ticket']);
        $rule->getFromDB($id);
        $this->assertSame(Due::NO_PERIOD, Due::unavailable($rule, Due::VIEW_DUE));
        $this->assertSame([], Due::page($rule, Due::VIEW_DUE, 0)['rows']);
    }

    public function testDueTicketsStopAtTheExactDayAndNothingIsModified(): void
    {
        global $DB;

        $rule = $this->rule();
        $due = $this->closedTicket(date('Y-m-d', strtotime('-2 years')) . ' 23:59:59');
        $recent = $this->closedTicket(date('Y-m-d', strtotime('-300 days')) . ' 00:00:00');
        $deleted = $this->closedTicket('2015-01-01 10:00:00', 0, 1);
        $rows = iterator_to_array($DB->request(['FROM' => 'glpi_tickets', 'WHERE' => ['id' => $due]]), false);

        $listed = $this->listed($rule);
        $this->assertContains($due, $listed);
        $this->assertNotContains($recent, $listed);
        $this->assertNotContains($deleted, $listed);
        $this->assertSame(
            $rows,
            iterator_to_array($DB->request(['FROM' => 'glpi_tickets', 'WHERE' => ['id' => $due]]), false)
        );

        // Un jour de conservation : clos hier, à échéance aujourd'hui ; clos aujourd'hui, pas encore.
        $rule->update(['id' => $rule->getID(), 'duration_value' => '1', 'duration_unit' => 'day']);
        $rule->getFromDB($rule->getID());
        $yesterday = $this->closedTicket(date('Y-m-d', strtotime('-1 day')) . ' 23:59:59');
        $today = $this->closedTicket(date('Y-m-d') . ' 00:00:00');
        $listed = $this->listed($rule);
        $this->assertContains($yesterday, $listed);
        $this->assertNotContains($today, $listed);
    }

    public function testTheListFollowsTheEntitiesAndTheRights(): void
    {
        $child = $this->createTestEntity(0, 'PHPUNIT-1907 entite');
        $own = $this->rule(['entities_id' => $child, 'is_recursive' => 0]);
        $inRoot = $this->closedTicket('2015-01-01 10:00:00');
        $inChild = $this->closedTicket('2015-01-01 10:00:00', $child);

        $listed = $this->listed($own);
        $this->assertContains($inChild, $listed);
        $this->assertNotContains($inRoot, $listed, 'Une ligne ne vaut que pour ses entités.');

        // Session limitée à la racine : plus rien de l'entité fille.
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertSame([], $this->listed($own));
        $this->assertArrayNotHasKey((int) $own->getID(), RetentionRule::readable());

        $root = $this->rule();
        $this->assertContains($inRoot, $this->listed($root));
        $_SESSION['glpiactiveprofile']['ticket'] = 0;
        $this->assertSame(Due::NO_RIGHT, Due::unavailable($root, Due::VIEW_DUE));
        $this->assertSame([], Due::page($root, Due::VIEW_DUE, 0)['rows']);
        $this->assertNotSame('', RetentionExceptions::save('Ticket', $inRoot, 'litigation', 'Motif fictif', ''));
    }

    public function testAJustifiedExceptionSuspendsTheDueDate(): void
    {
        global $DB;

        $rule = $this->rule();
        $id = $this->closedTicket('2015-01-01 10:00:00');
        $this->assertNotSame('', RetentionExceptions::save('Ticket', $id, 'litigation', '  ', ''));
        $this->assertNotSame('', RetentionExceptions::save('Ticket', $id, 'litigation', 'Motif', '2015-01-01'));
        $this->assertNotSame('', RetentionExceptions::save('Ticket', $id, 'litigation', 'Motif', 'demain'));
        $this->assertNotSame('', RetentionExceptions::save('Computer', $id, 'litigation', 'Motif', ''));
        $this->assertContains($id, $this->listed($rule));

        $this->assertSame('', RetentionExceptions::save('Ticket', $id, 'inconnu', 'Motif fictif', ''));
        $this->assertNotContains($id, $this->listed($rule));
        $this->assertContains($id, $this->listed($rule, Due::VIEW_EXCEPTIONS));
        $exception = RetentionExceptions::forItems('Ticket', [$id])[$id];
        $this->assertSame('other', $exception['type']);
        $this->assertTrue($exception['is_active']);

        // Terminée aujourd'hui : encore valable ; hier : l'échéance s'applique de nouveau.
        $DB->update(RetentionTables::EXCEPTIONS, ['date_end' => date('Y-m-d')], ['items_id' => $id]);
        $this->assertNotContains($id, $this->listed($rule));
        $DB->update(
            RetentionTables::EXCEPTIONS,
            ['date_end' => date('Y-m-d', strtotime('-1 day'))],
            ['items_id' => $id]
        );
        $this->assertContains($id, $this->listed($rule));

        $this->assertTrue(RetentionExceptions::remove('Ticket', $id));
        $this->assertFalse(RetentionExceptions::remove('Ticket', $id));
    }

    public function testDisabledAccountsAndTheErasureEngineStayConsistent(): void
    {
        global $DB;

        $rule = $this->rule(['source' => 'user']);
        $id = $this->createTestUser('Fictive', 'Phpunit1907');
        $DB->update('glpi_users', ['is_active' => 0, 'date_mod' => '2015-01-01 10:00:00'], ['id' => $id]);
        $this->assertContains($id, $this->listed($rule));

        // Une exception en cours bloque aussi l'anonymisation demandée par la personne (#1824).
        $request = new DataSubjectRequest();
        $request->add([
            'entities_id' => 0, 'requester' => 'Personne Fictive', 'date_received' => '2026-03-31',
            'request_type' => 'erasure',
        ]);
        $request->getFromDB($request->getID());
        $subject = User::getById($id);
        $before = count(DataSubjectExecution::erasureBlockers($request, $subject));
        $this->assertSame('', RetentionExceptions::save('User', $id, 'legal_hold', 'Motif fictif', ''));
        $this->assertCount($before + 1, DataSubjectExecution::erasureBlockers($request, $subject));
        RetentionExceptions::forgetItem($subject);
        $this->assertCount($before, DataSubjectExecution::erasureBlockers($request, $subject));

        // Un compte déjà anonymisé n'est plus à traiter.
        $DB->insert(DataSubjectExecutionTables::EXECUTIONS, [
            'users_id_subject' => $id, 'action' => DataSubjectExecution::ACTION_ERASURE,
        ]);
        $this->assertNotContains($id, $this->listed($rule));
    }

    public function testActivitiesKeepTheirFreeTextAndHiddenLinks(): void
    {
        $rule = $this->rule(['source' => '']);
        $child = $this->createTestEntity(0, 'PHPUNIT-1907 liens');
        $hidden = $this->rule(['entities_id' => $child, 'is_recursive' => 0, 'source' => '']);
        $ids = [(int) $rule->getID(), (int) $hidden->getID()];
        $activity = new ProcessingActivity();
        $id = (int) $activity->add([
            'name' => 'PHPUNIT-1907 traitement', 'entities_id' => 0, 'retention_period' => 'Texte libre fictif',
            RetentionRule::ACTIVITY_FIELD => array_merge($ids, [999999]),
        ]);
        $form = RetentionRule::activityForm($id);
        $this->assertEqualsCanonicalizing($ids, $form['values']);
        $activity->getFromDB($id);
        $this->assertSame('Texte libre fictif', $activity->fields['retention_period']);
        $text = RetentionRule::retentionText('Texte libre fictif', $id);
        $this->assertStringStartsWith("Texte libre fictif\n", $text);
        $this->assertStringContainsString('PHPUNIT-1907', $text);

        // Sans texte libre, la durée du référentiel suffit au contrôle de complétude.
        $activity->update(['id' => $id, 'retention_period' => '']);
        $activity->getFromDB($id);
        $this->assertNotContains(ProcessingActivityRules::CHECK_NO_RETENTION, $activity->getChecks());

        // Une ligne invisible reste reliée quand la personne vide la liste.
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertSame(1, RetentionRule::activityForm($id)['hidden']);
        $activity->update(['id' => $id, 'purpose' => 'x', ProcessingActivity::LISTS_MARKER => 1]);
        $form = RetentionRule::activityForm($id);
        $this->assertSame([], $form['values']);
        $this->assertSame(1, $form['hidden']);

        $activity->delete(['id' => $id], true);
        $this->assertSame(0, countElementsInTable(
            RetentionTables::ACTIVITIES,
            ['plugin_grcmanager_processingactivities_id' => $id]
        ));
    }

    public function testEvidenceNeedsTheRegisterRight(): void
    {
        $this->assertNull(RetentionRule::evidence('A.5.1'));
        $before = RetentionRule::evidence('A.5.34');
        $this->assertIsArray($before);
        $rule = $this->rule(['duration_value' => '', 'last_review_date' => date('Y-m-d')]);
        $activity = new ProcessingActivity();
        $activity->add([
            'name' => 'PHPUNIT-1907 preuve', 'entities_id' => 0,
            RetentionRule::ACTIVITY_FIELD => [(int) $rule->getID()],
        ]);
        $after = RetentionRule::evidence('A.5.34');
        $this->assertSame($before['total'] + 1, $after['total']);
        $this->assertSame($before['set'], $after['set']);
        $this->assertSame($before['reviewed'] + 1, $after['reviewed']);
        $this->assertSame($before['linked'] + 1, $after['linked']);

        $_SESSION['glpiactiveprofile'][RetentionRule::RIGHTNAME] = 0;
        $this->assertNull(RetentionRule::evidence('A.5.34'));
        $this->assertSame([], RetentionRule::readable());
    }
}
