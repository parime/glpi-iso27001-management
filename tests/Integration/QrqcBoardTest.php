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
use GlpiPlugin\Grcmanager\Feature\QrqcBoardFeature;
use GlpiPlugin\Grcmanager\Install\QrqcBoardTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\OccupationalRisk;
use GlpiPlugin\Grcmanager\QrqcActions;
use GlpiPlugin\Grcmanager\QrqcBoard;
use GlpiPlugin\Grcmanager\QrqcSafety;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules;
use GlpiPlugin\Grcmanager\Services\Hse\WorkIncidentRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use GlpiPlugin\Grcmanager\WorkIncident;
use Group;
use Location;

/**
 * Issue #1832 (lot 1) : tableau QRQC d'équipe. Droits (rubrique, norme, entité du tableau, droits du
 * registre des accidents et des non-conformités), saisie du tableau, croix de sécurité alimentée par le
 * registre sans aucun nom, jour sûr, fiches créées dans le registre, actions (non-conformités) liées au
 * seul tableau qui les suit, isolement des entités et des équipes, purge. Données fictives ; aucun libellé
 * comparé.
 */
final class QrqcBoardTest extends GrcmanagerIntegrationTestCase
{
    private const TODAY = '2026-12-24';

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
        $this->freezeClock((int) strtotime(self::TODAY . ' 09:00:00'));
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [];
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
        $id = (int) $board->add($input + ['name' => 'Equipe fictive 1832', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($board->getFromDB($id));

        return $board;
    }

    /** @param array<string, mixed> $input */
    private function newIncident(array $input): int
    {
        $id = (int) (new WorkIncident())->add($input + ['name' => 'Evenement fictif 1832', 'entities_id' => 0]);
        $this->assertGreaterThan(0, $id);

        return $id;
    }

    /** @param array<string, mixed> $post */
    private function assertRefused(QrqcBoard $board, array $post): void
    {
        try {
            $board->handleBoardPost($post);
            $this->fail('Envoi refusé attendu.');
        } catch (AccessDeniedHttpException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testRightsOfTheSectionStandardAndPage(): void
    {
        $this->assertTrue(QrqcBoard::canView());
        $this->assertArrayHasKey(QrqcBoard::class, QrqcBoardFeature::menuPages()[OccupationalRisk::class]);
        $this->assertArrayHasKey('qrqcboard', QrqcBoardFeature::pageHelp());
        $this->assertArrayHasKey(QrqcBoard::class, OccupationalRisk::getMenuContent()['options']);
        ActiveStandards::checkFor(QrqcBoard::class);
        $this->newBoard();
        $this->assertNotSame([], QrqcBoard::readableBoards());

        $this->grant([SectionRights::HSE => 0]);
        $this->assertFalse(QrqcBoard::canView());
        $this->assertSame([], QrqcBoard::readableBoards());

        $this->grant([StandardRights::ISO45001 => 0]);
        $this->assertFalse(QrqcBoard::canView());
        $this->assertFalse(QrqcBoard::canCreate());

        $this->grant([]);
        $this->assertTrue(ActiveStandards::save([StandardRules::ISO27001]));
        $this->assertFalse(QrqcBoard::canView());
        $this->expectException(AccessDeniedHttpException::class);
        ActiveStandards::checkFor(QrqcBoard::class);
    }

    public function testBoardInputFormAndList(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1832 A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1832 B ' . bin2hex(random_bytes(3)));
        $groupA = (int) (new Group())->add(['name' => 'Groupe fictif 1832 A', 'entities_id' => $entityA]);
        $groupB = (int) (new Group())->add(['name' => 'Groupe fictif 1832 B', 'entities_id' => $entityB]);
        $location = (int) (new Location())->add(['name' => 'Atelier fictif 1832', 'entities_id' => $entityA]);
        $this->onlyEntity($entityA);

        $board = new QrqcBoard();
        $this->assertFalse($board->add(['name' => '  ', 'entities_id' => $entityA]), 'Nom obligatoire.');
        $this->assertFalse(
            $board->add(['name' => 'X', 'entities_id' => $entityA, 'groups_id' => $groupB]),
            'Groupe d\'une autre entité.'
        );
        $this->assertFalse($board->add(['name' => 'X', 'entities_id' => $entityA, 'locations_id' => 999999999]));
        $this->assertFalse(QrqcBoard::inSessionEntities(Group::class, 0));

        $board = $this->newBoard([
            'name' => ' Ligne fictive 2 ', 'entities_id' => $entityA, 'groups_id' => $groupA,
            'locations_id' => $location, 'start_date' => '2026-02-30', 'users_id' => 999999,
        ]);
        $this->assertSame('Ligne fictive 2', $board->fields['name']);
        $this->assertNull($board->fields['start_date'], 'Date impossible ignorée.');
        $this->assertSame((int) $_SESSION['glpiID'], (int) $board->fields['users_id']);
        $this->assertStringContainsString('Atelier fictif 1832', $board->teamLabel());
        $this->assertStringContainsString('Groupe fictif 1832 A', $board->teamLabel());

        $id = (int) $board->getID();
        $this->assertTrue($board->update([
            'id' => $id, 'start_date' => '2026-12-01', 'users_id' => 999999, 'groups_id' => $groupA,
        ]));
        $this->assertTrue($board->getFromDB($id));
        $this->assertSame('2026-12-01', $board->fields['start_date']);
        $this->assertNotSame(999999, (int) $board->fields['users_id']);
        $this->assertFalse($board->update(['id' => $id, 'groups_id' => $groupB]));

        ob_start();
        $board->showForm($id);
        (new QrqcBoard())->showForm(-1);
        QrqcBoard::showBoardLinks();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('qrqcboard.board.php?id=' . $id, $html);
        $this->assertStringContainsString('grc-qrqc-boards', $html);
        $this->assertContains(5, array_column($board->rawSearchOptions(), 'id'));
        $this->assertNotSame('', QrqcBoard::getMenuName());
        $this->assertNotSame('', QrqcBoard::getIcon());
    }

    public function testWeekLabels(): void
    {
        $week = QrqcBoard::week('2026-12-27', self::TODAY);
        $this->assertSame('2026-12-21', $week['monday']);
        $this->assertSame(52, $week['number']);
        $this->assertTrue($week['is_current']);
        $this->assertSame('2026-12-28', $week['next']);
        $this->assertFalse(QrqcBoard::week($week['next'], self::TODAY)['is_current']);
        $this->assertStringStartsWith('21 ', $week['from']);
        $this->assertStringEndsWith(' 2026', QrqcBoard::monthLabel(2026, 12));
    }

    public function testSafetyCrossComesFromTheRegisterWithoutAnyName(): void
    {
        $entityA = $this->createTestEntity(0, 'PHPUnit 1832 S A ' . bin2hex(random_bytes(3)));
        $entityB = $this->createTestEntity(0, 'PHPUnit 1832 S B ' . bin2hex(random_bytes(3)));
        $location = (int) (new Location())->add([
            'name' => 'Quai fictif 1832', 'entities_id' => 0, 'is_recursive' => 1,
        ]);
        $board = $this->newBoard([
            'entities_id' => $entityA, 'locations_id' => $location, 'start_date' => '2026-01-01',
        ]);
        $other = $this->newBoard(['name' => 'Autre equipe fictive', 'entities_id' => $entityA]);
        $boardId = (int) $board->getID();

        // Au lieu de l'équipe : montré ; dans l'entité B : jamais pour une session limitée à A.
        $this->newIncident([
            'entities_id' => $entityA, 'locations_id' => $location, 'event_type' => WorkIncidentRules::TYPE_LOST_TIME,
            'event_date' => '2026-12-15', 'description' => 'Nom fictif de victime 1832',
        ]);
        $this->newIncident([
            'entities_id' => $entityB, 'locations_id' => $location, 'event_type' => WorkIncidentRules::TYPE_LOST_TIME,
            'event_date' => '2026-12-20',
        ]);
        $this->onlyEntity($entityA);
        $board->handleBoardPost([
            'event' => 'near_miss', 'event_day' => '2026-12-10', 'event_name' => 'Palette fictive',
        ]);
        $board->handleBoardPost(['safe_day' => '2026-12-01']);
        $board->handleBoardPost(['safe_day' => '2026-12-02']);
        $board->handleBoardPost(['safe_day' => '2026-12-02']);
        $board->handleBoardPost(['safe_day' => '2026-12-31']);

        $data = QrqcSafety::data($board, '2026-12-21', self::TODAY);
        $this->assertSame(
            [QrqcRules::DAY_SAFE => 1, QrqcRules::DAY_ALERT => 1, QrqcRules::DAY_ACCIDENT => 1],
            $data['counts'],
            'Jour sûr validé puis retiré, jour futur refusé, accident de B ignoré.'
        );
        $this->assertSame(9, $data['streak']['days']);
        $this->assertTrue($data['streak']['accident']);
        $this->assertTrue($data['can_validate']);
        $this->assertTrue($data['can_report']);
        $this->assertSame('2026-12-24', $data['default_day']);

        $linked = QrqcBoard::linkedIds($boardId, WorkIncident::class);
        $this->assertCount(1, $linked);
        $incident = new WorkIncident();
        $this->assertTrue($incident->getFromDB($linked[0]));
        $this->assertSame(WorkIncidentRules::TYPE_NEAR_MISS, $incident->fields['event_type']);
        $this->assertSame($entityA, (int) $incident->fields['entities_id']);
        $this->assertSame($location, (int) $incident->fields['locations_id']);

        // Autre équipe, sans lieu ni fiche liée : croix vide, jours sans accident depuis sa création.
        $empty = QrqcSafety::data($other, '2026-12-21', self::TODAY);
        $this->assertSame(0, $empty['counts'][QrqcRules::DAY_ALERT] + $empty['counts'][QrqcRules::DAY_ACCIDENT]);
        $this->assertSame(0, $empty['streak']['days']);
        $this->assertSame([], QrqcSafety::eventDays($other, '2026-01-01', '2026-12-31')['alerts']);

        ob_start();
        $board->showBoard('2026-12-21');
        $board->showBoard('bogus');
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('grc-qrqc-zone-safety', $html);
        $this->assertStringContainsString('value="2026-12-24"', $html);
        $this->assertStringNotContainsString('Nom fictif de victime 1832', $html);
        $this->assertStringNotContainsString('Palette fictive', $html, 'Aucune description sur le tableau.');

        // Un mois sans événement, avant la date de départ : rien à valider dans le futur.
        $future = QrqcSafety::data($board, '2027-03-01', self::TODAY);
        $this->assertSame('2027-03-01', $future['max_day']);
    }

    public function testSafetyWritesRequireTheirRights(): void
    {
        $board = $this->newBoard();
        $this->assertRefused($board, ['event' => 'lost_time']);
        $this->assertRefused($board, ['bogus' => 1]);

        $this->grant([SectionRights::HSE => READ]);
        $this->assertRefused($board, ['safe_day' => '2026-12-01']);
        $this->assertRefused($board, ['event' => 'accident']);
        $this->assertSame([], QrqcSafety::safeDays((int) $board->getID(), '2026-12-01', '2026-12-31'));
        $this->assertSame([], QrqcBoard::linkedIds((int) $board->getID(), WorkIncident::class));
        $data = QrqcSafety::data($board, '2026-12-21', self::TODAY);
        $this->assertFalse($data['can_validate']);
        $this->assertFalse($data['can_report']);

        // Tableau d'une entité hors de la session : refusé même avec tous les droits.
        $this->grant([]);
        $entityB = $this->createTestEntity(0, 'PHPUnit 1832 R B ' . bin2hex(random_bytes(3)));
        $boardB = $this->newBoard(['entities_id' => $entityB]);
        $this->onlyEntity(0);
        $_SESSION['glpiactiveentities'] = [0];
        $_SESSION['glpiactiveentities_string'] = self::entitiesString([0]);
        $this->assertFalse((bool) $boardB->can((int) $boardB->getID(), READ));
        $this->assertRefused($boardB, ['safe_day' => '2026-12-01']);
    }

    public function testActionsAreNonconformitiesFollowedByOneBoardOnly(): void
    {
        $board = $this->newBoard(['name' => 'Equipe fictive A']);
        $other = $this->newBoard(['name' => 'Equipe fictive B']);
        $boardId = (int) $board->getID();

        $board->handleBoardPost(['add_action' => 1, 'problem' => ' ', 'corrective_action' => 'X']);
        $this->assertSame([], QrqcBoard::linkedIds($boardId, Nonconformity::class), 'Problème obligatoire.');
        $board->handleBoardPost([
            'add_action' => 1, 'problem' => 'Allee fictive encombree', 'corrective_action' => 'Marquage fictif',
            'users_id' => 2, 'due_date' => '2026-12-20',
        ]);
        $ids = QrqcBoard::linkedIds($boardId, Nonconformity::class);
        $this->assertCount(1, $ids);
        $nc = new Nonconformity();
        $this->assertTrue($nc->getFromDB($ids[0]));
        $this->assertSame(QrqcRules::ACTION_TODO, $nc->fields['status']);
        $this->assertSame(QrqcActions::CLAUSE, $nc->fields['requirement_reference']);
        $this->assertSame([StandardRules::ISO45001], ItemStandard::of(Nonconformity::class, $ids[0]));

        $data = QrqcActions::data($board, '2026-12-21', self::TODAY);
        $this->assertTrue($data['allowed']);
        $this->assertCount(1, $data['items']);
        $this->assertTrue($data['items'][0]['overdue']);
        $this->assertSame(1, $data['overdue']);
        $this->assertSame(QrqcRules::ACTION_DOING, $data['items'][0]['next']);
        $otherItems = QrqcActions::data($other, '2026-12-21', self::TODAY)['items'];
        $this->assertSame([], $otherItems, 'Aucune fuite entre équipes.');

        // L'autre équipe ne peut ni faire avancer, ni retirer l'action d'une autre.
        $this->assertRefused($other, ['action_status' => QrqcRules::ACTION_DONE, 'nonconformities_id' => $ids[0]]);
        $this->assertRefused($other, ['unlink_action' => 1, 'nonconformities_id' => $ids[0]]);
        $this->assertRefused($board, ['action_status' => 'bogus', 'nonconformities_id' => $ids[0]]);

        foreach ([QrqcRules::ACTION_DOING, QrqcRules::ACTION_DONE, QrqcRules::ACTION_VERIFIED] as $status) {
            $board->handleBoardPost(['action_status' => $status, 'nonconformities_id' => $ids[0]]);
            $this->assertTrue($nc->getFromDB($ids[0]));
            $this->assertSame($status, $nc->fields['status']);
        }
        $this->assertNotEmpty($nc->fields['closure_verification_date']);
        $done = QrqcActions::data($board, '2026-12-21', self::TODAY);
        $this->assertSame(1, $done['counts'][QrqcRules::ACTION_VERIFIED]);
        $this->assertSame('', $done['items'][0]['next']);
        $later = QrqcActions::data($board, '2027-01-04', '2027-01-05')['items'];
        $this->assertSame([], $later, 'Terminée : ne suit plus.');

        // Suivre une non-conformité existante, la retirer.
        $existing = (int) (new Nonconformity())->add(['title' => 'Ecart fictif 1832', 'entities_id' => 0]);
        $this->assertArrayHasKey($existing, QrqcActions::linkChoices($other));
        $other->handleBoardPost(['link_action' => 1, 'nonconformities_id' => $existing]);
        $other->handleBoardPost(['link_action' => 1, 'nonconformities_id' => 999999999]);
        $this->assertSame([$existing], QrqcBoard::linkedIds((int) $other->getID(), Nonconformity::class));
        $this->assertArrayNotHasKey($existing, QrqcActions::linkChoices($other));
        $other->handleBoardPost(['unlink_action' => 1, 'nonconformities_id' => $existing]);
        $this->assertSame([], QrqcBoard::linkedIds((int) $other->getID(), Nonconformity::class));
        $this->assertTrue($nc->getFromDB($existing), 'La non-conformité reste au registre.');

        // Sans les droits des non-conformités : zone vide, création refusée.
        $this->grant([SectionRights::IMPROVEMENT => 0]);
        $hidden = QrqcActions::data($board, '2026-12-21', self::TODAY);
        $this->assertFalse($hidden['allowed']);
        $this->assertSame([], $hidden['items']);
        $this->assertSame([], QrqcActions::linkChoices($board));
        $this->assertRefused($board, ['add_action' => 1, 'problem' => 'P', 'corrective_action' => 'A']);
        $this->assertRefused($board, ['action_status' => QrqcRules::ACTION_DOING, 'nonconformities_id' => $ids[0]]);
        ob_start();
        $board->showBoard(null);
        $this->assertStringNotContainsString('Allee fictive encombree', (string) ob_get_clean());
    }

    public function testPurgeRemovesLinksAndSafeDays(): void
    {
        global $DB;

        $board = $this->newBoard();
        $boardId = (int) $board->getID();
        $incidentId = $this->newIncident(['event_date' => '2026-12-01']);
        QrqcBoard::link($boardId, WorkIncident::class, $incidentId);
        QrqcBoard::link($boardId, WorkIncident::class, $incidentId);
        QrqcBoard::link(0, WorkIncident::class, $incidentId);
        $ncId = (int) (new Nonconformity())->add(['title' => 'Ecart fictif purge', 'entities_id' => 0]);
        QrqcBoard::link($boardId, Nonconformity::class, $ncId);
        $board->handleBoardPost(['safe_day' => '2026-12-02']);
        $this->assertSame([$incidentId], QrqcBoard::linkedIds($boardId, WorkIncident::class));

        $this->assertTrue((new WorkIncident())->delete(['id' => $incidentId], true));
        $this->assertSame([], QrqcBoard::linkedIds($boardId, WorkIncident::class));
        $this->assertTrue((new Nonconformity())->delete(['id' => $ncId], true));
        $this->assertSame([], QrqcBoard::linkedIds($boardId, Nonconformity::class));

        QrqcBoard::link($boardId, Nonconformity::class, 123456789);
        $this->assertTrue($board->delete(['id' => $boardId], true));
        foreach ([QrqcBoardTables::ITEMS, QrqcBoardTables::SAFE_DAYS] as $table) {
            $this->assertSame(0, countElementsInTable($table, [QrqcBoardTables::FK => $boardId]));
        }
        $this->assertTrue($DB->tableExists(QrqcBoardTables::TABLE));
    }

    public function testInstallIsReplayable(): void
    {
        global $DB;

        QrqcBoardTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        foreach ([QrqcBoardTables::TABLE, QrqcBoardTables::ITEMS, QrqcBoardTables::SAFE_DAYS] as $table) {
            $this->assertTrue($DB->tableExists($table));
        }
        $this->assertFalse($DB->fieldExists(QrqcBoardTables::SAFE_DAYS, 'ip'));
        $this->assertSame([QrqcBoard::class], QrqcBoardTables::pluginClasses());
    }
}
