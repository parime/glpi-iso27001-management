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

use Glpi\Exception\Http\AccessDeniedHttpException;
use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Feature\QrqcFeature;
use GlpiPlugin\Grcmanager\Install\QrqcTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\Objective;
use GlpiPlugin\Grcmanager\OccupationalRisk;
use GlpiPlugin\Grcmanager\QrqcBoard;
use GlpiPlugin\Grcmanager\QrqcBoardView;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules as Rules;
use GlpiPlugin\Grcmanager\Services\Hse\WorkIncidentRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\WorkIncident;
use Location;

/**
 * Issue #1832 : tableau QRQC d'équipe. Droit de la rubrique, accès à ISO 45001 et norme active exigés
 * ensemble ; réglages vérifiés ; croix de sécurité alimentée par le registre des accidents (lieu ou unité
 * de travail du tableau seulement), jours sans accident, jour sûr validé, déclaration rapide sans nom ;
 * objectifs de la semaine (trois au plus) ; valeurs de l'indicateur ; actions réutilisant les
 * non-conformités ; entités ; purges. Données fictives ; aucun libellé comparé.
 */
final class QrqcBoardTest extends GrcmanagerIntegrationTestCase
{
    private const WEEK = '2026-W52';

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = $_SESSION;
        ActiveStandards::reset();
        Sections::reset();
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001, StandardRules::ISO45001]));
        $this->grant([]);
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
        $this->freezeClock((int) strtotime('2026-12-24 09:00:00'));
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
        parent::tearDown();
        ActiveStandards::reset();
        ItemStandard::reset();
        Sections::reset();
    }

    /** @param array<string, int> $override */
    private function grant(array $override): void
    {
        $_SESSION['glpiactiveprofile'] = $override + [
            SectionRights::HSE         => ALLSTANDARDRIGHT,
            StandardRights::ISO45001   => READ,
            StandardRights::ISO27001   => READ,
            SectionRights::IMPROVEMENT => ALLSTANDARDRIGHT,
            Location::$rightname       => ALLSTANDARDRIGHT,
        ] + $_SESSION['glpiactiveprofile'];
    }

    private function onlyEntity(int $entityId): void
    {
        $_SESSION['glpiactiveentities'] = [$entityId];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([$entityId]);
        $_SESSION['glpiactive_entity'] = $entityId;
    }

    /** @param array<string, mixed> $input */
    private function newBoard(array $input = []): QrqcBoard
    {
        $board = new QrqcBoard();
        $id = (int) $board->add($input + [
            'name' => 'Equipe fictive 1832', 'work_unit' => 'Quai fictif 1832 ' . bin2hex(random_bytes(3)),
            'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($board->getFromDB($id));

        return $board;
    }

    /** @param array<string, mixed> $input */
    private function newEvent(array $input): int
    {
        $id = (int) (new WorkIncident())->add($input + ['name' => 'Evenement fictif 1832', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param array<string, mixed> $post */
    private function post(QrqcBoard $board, array $post): string
    {
        return QrqcBoardView::handle($board, $post + ['id' => (int) $board->getID(), 'week' => self::WEEK]);
    }

    public function testSectionRightStandardAccessAndActiveStandardAreAllRequired(): void
    {
        $this->assertTrue(QrqcBoard::canView());
        $this->assertArrayHasKey(QrqcBoard::class, QrqcFeature::menuPages()[OccupationalRisk::class]);
        $this->assertArrayHasKey('qrqcboard', QrqcFeature::pageHelp());
        $this->assertArrayHasKey('qrqcboard_view', QrqcFeature::pageHelp());
        $menu = OccupationalRisk::getMenuContent();
        $this->assertIsArray($menu);
        $this->assertArrayHasKey(QrqcBoard::class, $menu['options']);
        ActiveStandards::checkFor(QrqcBoard::class);

        $this->grant([SectionRights::HSE => 0]);
        $this->assertFalse(QrqcBoard::canView());
        $this->assertSame([], QrqcBoard::readableBoards());

        $this->grant([StandardRights::ISO45001 => 0]);
        $this->assertFalse(QrqcBoard::canView());

        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(QrqcBoard::canView());
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(QrqcBoard::class);
    }

    public function testSettingsAreChecked(): void
    {
        $board = new QrqcBoard();
        $this->assertFalse($board->add(['name' => ' ', 'work_unit' => 'Quai fictif', 'entities_id' => 0]));
        $this->assertFalse($board->add(['name' => 'Sans lieu', 'entities_id' => 0]), 'Location or work unit.');
        $this->assertFalse($board->add([
            'name' => 'Objectif illisible', 'work_unit' => 'Quai fictif', 'entities_id' => 0,
            QrqcBoard::OBJECTIVE_FK => 99999999,
        ]));

        $created = $this->newBoard([
            'perf_direction' => 'sideways', 'perf_target' => '95,5', 'perf_name' => '  Commandes fictives  ',
            'users_id' => 999999,
        ]);
        $this->assertSame(Rules::DIRECTION_ABOVE, $created->fields['perf_direction']);
        $this->assertSame(95.5, (float) $created->fields['perf_target']);
        $this->assertSame('Commandes fictives', $created->fields['perf_name']);
        $this->assertNotSame(999999, (int) $created->fields['users_id']);
        $id = (int) $created->getID();
        $this->assertFalse($created->update(['id' => $id, 'work_unit' => '', 'locations_id' => 0]));
        $this->assertTrue($created->update(['id' => $id, 'perf_direction' => Rules::DIRECTION_BELOW]));
        $this->assertTrue($created->getFromDB($id));
        $this->assertSame(Rules::DIRECTION_BELOW, $created->fields['perf_direction']);

        ob_start();
        $created->showForm($id);
        (new QrqcBoard())->showForm(-1);
        QrqcBoard::showOverview();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('qrqcboard.view.php?id=' . $id, $html);
        $this->assertStringContainsString('perf_target', $html);
        $this->assertStringContainsString('grc-qrqc-boards', $html);
    }

    public function testSafetyCrossUsesTheRegisterOfTheBoardOnly(): void
    {
        $location = (int) (new Location())->add([
            'name' => 'Lieu fictif 1832 ' . bin2hex(random_bytes(3)), 'entities_id' => 0,
        ]);
        $this->assertGreaterThan(0, $location);
        $board = $this->newBoard(['locations_id' => $location]);
        $unit = (string) $board->fields['work_unit'];
        $this->newEvent([
            'event_type' => WorkIncidentRules::TYPE_NEAR_MISS, 'event_date' => '2026-12-03', 'work_unit' => $unit,
        ]);
        $this->newEvent([
            'event_type' => WorkIncidentRules::TYPE_NO_LOST_TIME, 'event_date' => '2026-12-10',
            'locations_id' => $location,
        ]);
        $this->newEvent([
            'event_type' => WorkIncidentRules::TYPE_LOST_TIME, 'event_date' => '2026-12-20',
            'work_unit' => 'Autre fictif',
        ]);

        $data = QrqcBoardView::data($board, self::WEEK);
        $states = array_column($data['safety']['cells'], 'state', 'date');
        $this->assertCount(31, $states);
        $this->assertSame(Rules::STATE_ALERT, $states['2026-12-03']);
        $this->assertSame(Rules::STATE_ACCIDENT, $states['2026-12-10']);
        $this->assertSame(Rules::STATE_TO_VALIDATE, $states['2026-12-20'], 'Another work unit is not counted.');
        $this->assertSame(Rules::STATE_FUTURE, $states['2026-12-28']);
        $this->assertSame(14, $data['safety']['days_without']);
        $this->assertCount(2, $data['safety']['events']);

        // Jour sûr validé en un clic, annulé, jamais dans le futur.
        $this->post($board, ['validate_day' => 1, 'day' => '2026-12-21', 'is_safe' => 1]);
        $this->post($board, ['validate_day' => 1, 'day' => '2026-12-30', 'is_safe' => 1]);
        $states = array_column(QrqcBoardView::data($board, self::WEEK)['safety']['cells'], 'state', 'date');
        $this->assertSame(Rules::STATE_SAFE, $states['2026-12-21']);
        $this->assertSame(Rules::STATE_FUTURE, $states['2026-12-30']);
        $this->post($board, ['validate_day' => 1, 'day' => '2026-12-21', 'is_safe' => 0]);
        $states = array_column(QrqcBoardView::data($board, self::WEEK)['safety']['cells'], 'state', 'date');
        $this->assertSame(Rules::STATE_TO_VALIDATE, $states['2026-12-21']);

        // Déclaration rapide : l'événement entre au registre avec le lieu et l'unité du tableau.
        $back = $this->post($board, [
            'declare_event' => 1, 'event_type' => WorkIncidentRules::TYPE_DANGEROUS_SITUATION,
            'name' => 'Palette fictive en travers', 'event_date' => '2026-12-22',
        ]);
        $this->assertStringContainsString('week=' . self::WEEK, $back);
        $events = QrqcBoardView::events($board, '2026-12-22', '2026-12-22');
        $this->assertCount(1, $events);
        $event = new WorkIncident();
        $this->assertTrue($event->getFromDB((int) $events[0]['id']));
        $this->assertSame($location, (int) $event->fields['locations_id']);
        $this->assertSame($unit, $event->fields['work_unit']);
        $this->assertSame(WorkIncidentRules::STATUS_REPORTED, $event->fields['status']);
        // Événement dans le futur : refusé par les règles du registre.
        $this->post($board, ['declare_event' => 1, 'name' => 'Futur fictif', 'event_date' => '2026-12-31']);
        $this->assertCount(0, QrqcBoardView::events($board, '2026-12-31', '2026-12-31'));

        ob_start();
        QrqcBoardView::show($board, self::WEEK);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-qrqc-cross', $html);
        $this->assertStringContainsString('Palette fictive en travers', $html);
        $this->assertStringContainsString('_glpi_csrf_token', $html);
    }

    public function testGoalsOfTheWeek(): void
    {
        $board = $this->newBoard();
        $other = $this->newBoard();
        $objectiveId = (int) (new Objective())->add(['title' => 'Objectif fictif 1832', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $objectiveId);
        $this->post($board, [
            'add_goal' => 1, 'name' => 'Ranger le quai fictif', QrqcBoard::OBJECTIVE_FK => $objectiveId,
        ]);
        $this->post($board, ['add_goal' => 1, 'name' => ' ']);
        $this->post($board, ['add_goal' => 1, 'name' => 'Deuxieme fictif']);
        $this->post($board, ['add_goal' => 1, 'name' => 'Troisieme fictif']);
        $this->post($board, ['add_goal' => 1, 'name' => 'Quatrieme fictif']);
        $goals = QrqcBoardView::weekGoals((int) $board->getID(), self::WEEK);
        $this->assertCount(Rules::MAX_GOALS, $goals);
        $this->assertSame($objectiveId, (int) $goals[0][QrqcBoard::OBJECTIVE_FK]);
        $this->assertSame([], QrqcBoardView::weekGoals((int) $board->getID(), '2026-W51'));

        $goalId = (int) $goals[0]['id'];
        $this->post($board, ['goal_status' => 1, 'goal' => $goalId, 'status' => Rules::GOAL_DONE]);
        // Un autre tableau ne touche pas aux objectifs de celui-ci.
        $this->post($other, ['goal_status' => 1, 'goal' => (int) $goals[1]['id'], 'status' => Rules::GOAL_DONE]);
        $this->post($other, ['delete_goal' => 1, 'goal' => (int) $goals[2]['id']]);
        $goals = QrqcBoardView::weekGoals((int) $board->getID(), self::WEEK);
        $this->assertCount(3, $goals);
        $this->assertSame(Rules::GOAL_DONE, $goals[0]['status']);
        $this->assertSame(Rules::GOAL_TODO, $goals[1]['status']);

        $this->post($board, ['delete_goal' => 1, 'goal' => (int) $goals[2]['id']]);
        $this->assertCount(2, QrqcBoardView::weekGoals((int) $board->getID(), self::WEEK));

        // Objectif purgé : l'objectif de la semaine reste, sans lien.
        $this->assertTrue((new Objective())->delete(['id' => $objectiveId], true));
        $goals = QrqcBoardView::weekGoals((int) $board->getID(), self::WEEK);
        $this->assertSame(0, (int) $goals[0][QrqcBoard::OBJECTIVE_FK]);
    }

    public function testPerformanceValues(): void
    {
        $board = $this->newBoard([
            'perf_name' => 'Commandes fictives', 'perf_target' => 90, 'perf_direction' => 'above',
        ]);
        $this->post($board, ['save_values' => 1, 'values' => [
            '2026-12-21' => '95', '2026-12-22' => '80,5', '2026-12-25' => '100', '2026-12-26' => '1',
        ]]);
        $rows = QrqcBoardView::dayRows((int) $board->getID(), '2026-12-21', '2026-12-27');
        $this->assertSame(95.0, $rows['2026-12-21']['perf_value']);
        $this->assertSame(80.5, $rows['2026-12-22']['perf_value']);
        $this->assertArrayNotHasKey('2026-12-25', $rows, 'A day to come is not saved.');
        $this->assertArrayNotHasKey('2026-12-26', $rows, 'Saturday is not a working day.');

        $bars = QrqcBoardView::data($board, self::WEEK)['performance']['bars'];
        $this->assertCount(Rules::WORKING_DAYS, $bars);
        $this->assertSame('green', $bars[0]['color']);
        $this->assertSame('red', $bars[1]['color']);
        $this->assertFalse($bars[4]['editable']);

        // Valeur vidée : effacée.
        $this->post($board, ['save_values' => 1, 'values' => ['2026-12-22' => '']]);
        $rows = QrqcBoardView::dayRows((int) $board->getID(), '2026-12-21', '2026-12-27');
        $this->assertNull($rows['2026-12-22']['perf_value']);
    }

    public function testActionsReuseNonconformities(): void
    {
        $board = $this->newBoard();
        $this->post($board, [
            'add_action' => 1, 'title' => 'Eclairage fictif insuffisant',
            'corrective_action' => 'Changer les tubes fictifs',
            'due_date' => '2026-12-20',
        ]);
        $this->post($board, ['add_action' => 1, 'title' => ' ']);
        $rows = QrqcBoardView::linkedNonconformities((int) $board->getID());
        $this->assertCount(1, $rows);
        $ncId = (int) $rows[0]['id'];
        $this->assertSame([StandardRules::ISO45001], ItemStandard::of(Nonconformity::class, $ncId));
        $actions = QrqcBoardView::data($board, self::WEEK)['actions'];
        $this->assertTrue($actions['rows'][0]['overdue']);
        $this->assertSame(1, $actions['overdue']);
        $this->assertArrayNotHasKey($ncId, $actions['choices'], 'Already followed.');

        $this->post($board, ['action_status' => 1, 'nonconformities_id' => $ncId, 'status' => 'closed']);
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame('closed', $nc->fields['status']);
        $this->post($board, ['action_status' => 1, 'nonconformities_id' => $ncId, 'status' => 'bogus']);
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame('closed', $nc->fields['status']);
        $this->assertFalse(QrqcBoardView::data($board, self::WEEK)['actions']['rows'][0]['overdue']);

        // Une autre non-conformité, suivie puis plus suivie ; une non-conformité inconnue est refusée.
        $otherNc = (int) (new Nonconformity())->add(['title' => 'Constat fictif 1832', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $otherNc);
        $this->post($board, ['link_action' => 1, 'nonconformities_id' => $otherNc]);
        $this->post($board, ['link_action' => 1, 'nonconformities_id' => $otherNc]);
        $this->post($board, ['link_action' => 1, 'nonconformities_id' => 99999999]);
        $this->assertCount(2, QrqcBoardView::linkedNonconformities((int) $board->getID()));
        $this->post($board, ['unlink_action' => 1, 'nonconformities_id' => $otherNc]);
        $this->assertCount(1, QrqcBoardView::linkedNonconformities((int) $board->getID()));
        $this->assertTrue((new Nonconformity())->getFromDB($otherNc), 'The nonconformity is kept.');

        // Une autre équipe ne change pas le statut d'une action qu'elle ne suit pas.
        $other = $this->newBoard();
        $this->post($other, ['action_status' => 1, 'nonconformities_id' => $ncId, 'status' => 'open']);
        $this->assertTrue($nc->getFromDB($ncId));
        $this->assertSame('closed', $nc->fields['status']);

        // Non-conformité purgée : le lien disparaît.
        $this->assertTrue($nc->delete(['id' => $ncId], true));
        $this->assertSame(0, countElementsInTable(QrqcTables::ACTIONS, ['nonconformities_id' => $ncId]));
    }

    public function testEntitiesReadOnlyAndPurge(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1832 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1832 B ' . bin2hex(random_bytes(3)));
        $boardA = $this->newBoard(['entities_id' => $entityA, 'name' => 'Equipe fictive A']);
        $boardB = $this->newBoard(['entities_id' => $entityB, 'name' => 'Equipe fictive B']);
        $this->post($boardB, ['add_goal' => 1, 'name' => 'Objectif fictif B']);

        $this->onlyEntity($entityA);
        $names = array_column(QrqcBoard::readableBoards(), 'name');
        $this->assertContains('Equipe fictive A', $names);
        $this->assertNotContains('Equipe fictive B', $names);
        $this->assertFalse((bool) (new QrqcBoard())->can((int) $boardB->getID(), READ));

        // Lecture seule : aucune écriture.
        $this->grant([SectionRights::HSE => READ]);
        $this->assertFalse(QrqcBoardView::data($boardA, self::WEEK)['can_edit']);
        $this->post($boardA, ['add_goal' => 1, 'name' => 'Interdit fictif']);
        $this->assertSame([], QrqcBoardView::weekGoals((int) $boardA->getID(), self::WEEK));

        // Purge : jours, objectifs et liens du tableau supprimés avec lui.
        $this->grant([]);
        $_SESSION['glpiactiveentities'] = [0, $entityA, $entityB];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0, $entityA, $entityB]);
        $boardId = (int) $boardB->getID();
        $this->assertTrue($boardB->delete(['id' => $boardId], true));
        $this->assertSame(0, countElementsInTable(QrqcTables::GOALS, [QrqcTables::BOARD_FK => $boardId]));
    }

    public function testSearchOptionsAndInstall(): void
    {
        global $DB;

        $ids = array_column((new QrqcBoard())->rawSearchOptions(), 'id');
        foreach ([1, 2, 3, 4, 5, 6, 7, 80] as $option) {
            $this->assertContains($option, $ids);
        }
        foreach ([QrqcTables::BOARDS, QrqcTables::DAYS, QrqcTables::GOALS, QrqcTables::ACTIONS] as $table) {
            $this->assertTrue($DB->tableExists($table));
        }
        QrqcTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        $this->assertSame([QrqcBoard::class], QrqcTables::pluginClasses());
        $this->assertNotSame('', QrqcBoard::getMenuName());
        $this->assertSame(count(Rules::DIRECTIONS), count(QrqcBoard::directionLabels()));
    }
}
