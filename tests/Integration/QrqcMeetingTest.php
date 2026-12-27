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

use GlpiPlugin\Grcmanager\ActiveStandards;
use GlpiPlugin\Grcmanager\Install\QrqcTables;
use GlpiPlugin\Grcmanager\ItemStandard;
use GlpiPlugin\Grcmanager\Navigation\Sections;
use GlpiPlugin\Grcmanager\QrqcBoard;
use GlpiPlugin\Grcmanager\QrqcBoardView;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Hse\QrqcRules as Rules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use GlpiPlugin\Grcmanager\StandardRights;
use Migration;

/**
 * Issue #1832, lot 2 : durées du chronomètre réglées sur la fiche, vote d'état d'esprit anonyme (semaine en
 * cours seulement), moyenne et tendance, clôture de la réunion, compte rendu, migration rejouable, purge.
 * Données fictives ; aucun libellé comparé.
 */
final class QrqcMeetingTest extends GrcmanagerIntegrationTestCase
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
        $_SESSION['glpiactiveprofile'] = [
            SectionRights::HSE       => ALLSTANDARDRIGHT,
            StandardRights::ISO45001 => READ,
            StandardRights::ISO27001 => READ,
        ] + $_SESSION['glpiactiveprofile'];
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

    /** @param array<string, mixed> $post */
    private function post(QrqcBoard $board, array $post, string $week = self::WEEK): string
    {
        return QrqcBoardView::handle($board, $post + ['id' => (int) $board->getID(), 'week' => $week]);
    }

    public function testZoneDurationsAreSetOnTheBoard(): void
    {
        $board = $this->newBoard();
        $this->assertSame('4,3,3,3,2', $board->fields['zone_minutes']);
        $id = (int) $board->getID();
        $this->assertTrue($board->update(['id' => $id, 'zone_minutes' => ['5', '0', '2', '99', '1']]));
        $this->assertTrue($board->getFromDB($id));
        $this->assertSame('5,3,2,3,1', $board->fields['zone_minutes']);

        $zones = QrqcBoardView::data($board, self::WEEK)['zones'];
        $this->assertSame(Rules::ZONES, array_column($zones, 'key'));
        $this->assertSame([300, 180, 120, 180, 60], array_column($zones, 'seconds'));
    }

    public function testMoodVoteIsAnonymousAndLimitedToTheCurrentWeek(): void
    {
        $board = $this->newBoard();
        $boardId = (int) $board->getID();
        foreach (['4', '5', '3', '9', ''] as $score) {
            $this->post($board, ['vote_mood' => 1, 'score' => $score]);
        }
        $this->assertSame([3, 4, 5], self::sorted(QrqcBoardView::moodScores($boardId, self::WEEK)));

        // Aucune colonne ne garde la personne ni l'heure du vote.
        $row = getAllDataFromTable(QrqcTables::MOODS, [QrqcTables::BOARD_FK => $boardId]);
        $this->assertNotSame([], $row);
        foreach (array_keys((array) reset($row)) as $column) {
            $this->assertStringNotContainsString('users_id', (string) $column);
            $this->assertStringNotContainsString('date', (string) $column);
        }

        // Semaine passée : vote refusé ; tendance calculée par rapport à elle.
        $this->post($board, ['vote_mood' => 1, 'score' => 1], '2026-W51');
        $this->assertSame([], QrqcBoardView::moodScores($boardId, '2026-W51'));

        global $DB;
        $DB->insert(QrqcTables::MOODS, [QrqcTables::BOARD_FK => $boardId, 'week' => '2026-W51', 'score' => 2]);
        $mood = QrqcBoardView::data($board, self::WEEK)['mood'];
        $this->assertSame(3, $mood['votes']);
        $this->assertSame(4.0, $mood['average']);
        $this->assertSame(2.0, $mood['previous']);
        $this->assertSame(Rules::TREND_UP, $mood['trend']);
        $this->assertTrue($mood['can_vote']);
        $this->assertCount(5, $mood['faces']);
        $this->assertSame(1, $mood['faces'][2]['count']);
        $this->assertFalse(QrqcBoardView::data($board, '2026-W51')['mood']['can_vote']);

        // Lecture seule : pas de vote.
        $_SESSION['glpiactiveprofile'][SectionRights::HSE] = READ;
        $this->post($board, ['vote_mood' => 1, 'score' => 5]);
        $this->assertCount(3, QrqcBoardView::moodScores($boardId, self::WEEK));
    }

    public function testCloseMeetingAndReport(): void
    {
        $board = $this->newBoard();
        $boardId = (int) $board->getID();
        $this->post($board, [
            'close_meeting' => 1, 'duration_minutes' => '16', 'attendees' => '9999', 'comment' => '  Point fictif  ',
        ]);
        $this->post($board, ['close_meeting' => 1, 'duration_minutes' => '10'], '2026-W51');

        $meetings = QrqcBoardView::meetings($board, self::WEEK);
        $this->assertCount(1, $meetings);
        $this->assertSame(16, $meetings[0]['duration']);
        $this->assertSame(Rules::MAX_ATTENDEES, $meetings[0]['attendees']);
        $this->assertSame('Point fictif', $meetings[0]['comment']);
        $this->assertNotSame('', $meetings[0]['leader']);
        $this->assertSame([], QrqcBoardView::meetings($board, '2026-W51'));

        $this->post($board, ['vote_mood' => 1, 'score' => 4]);
        ob_start();
        QrqcBoardView::report($board, self::WEEK);
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('Point fictif', $html);
        $this->assertStringNotContainsString('<link', $html, 'No external resource.');
        $this->assertStringNotContainsString('src="http', $html);
        $this->assertStringContainsString(htmlspecialchars(QrqcBoard::boardUrl($boardId, self::WEEK)), $html);

        // Purge : votes et réunions supprimés avec le tableau.
        $this->assertTrue($board->delete(['id' => $boardId], true));
        $this->assertSame(0, countElementsInTable(QrqcTables::MOODS, [QrqcTables::BOARD_FK => $boardId]));
        $this->assertSame(0, countElementsInTable(QrqcTables::MEETINGS, [QrqcTables::BOARD_FK => $boardId]));
    }

    public function testInstallAndMigrationCanBeReplayed(): void
    {
        global $DB;

        QrqcTables::install('unsigned', 'utf8mb4', 'utf8mb4_unicode_ci');
        QrqcTables::migrate(new Migration('1.0.0'));
        foreach ([QrqcTables::MOODS, QrqcTables::MEETINGS] as $table) {
            $this->assertTrue($DB->tableExists($table));
        }
        $this->assertTrue($DB->fieldExists(QrqcTables::BOARDS, 'zone_minutes'));
        $this->assertCount(count(Rules::ZONES), QrqcBoard::zoneLabels());
    }

    /**
     * @param list<int> $values
     * @return list<int>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
