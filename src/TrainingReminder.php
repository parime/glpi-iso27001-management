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

namespace GlpiPlugin\Grcmanager;

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Grcmanager\Install\TrainingProgrammeTables;
use GlpiPlugin\Grcmanager\Services\Training\EnrolmentRules;
use Html;
use Preference;
use Session;

/**
 * Issue #1956 : rappel des formations en attente sur la page d'accueil, interface standard et
 * interface simplifiée. La personne ne voit que ses propres inscriptions, sans droit sur le plugin ;
 * le lien mène à « Mes formations » de ses préférences, jamais à une fiche. Rien n'est affiché sans
 * formation en attente. L'accueil est affiché souvent : une seule requête, par l'index users_id.
 */
final class TrainingReminder
{
    /** Formations citées dans l'encart, les autres sont comptées. */
    public const MAX_ROWS = 3;

    /**
     * Formations à suivre d'une personne, la plus proche d'abord, celles sans date à la fin. Une
     * formation donnée par cycles n'y figure que par la session de son cycle. Une séance en
     * présentiel déjà passée n'est plus à suivre, sauf s'il reste son quiz en ligne.
     *
     * @return list<array{id: int, title: string, due: string, is_cycle: bool}>
     */
    public static function pending(int $usersId, ?string $today = null): array
    {
        global $DB;

        if ($usersId <= 0) {
            return [];
        }
        $today ??= date('Y-m-d');
        $rows = [];
        foreach (
            $DB->request([
                'SELECT'     => [
                    't.id', 't.title', 't.format', 't.date_delivered', 'c.date_due', 'p.cycle_months',
                    'own.id AS own_cycle',
                ],
                'FROM'       => TrainingQuiz::TABLE . ' AS links',
                'INNER JOIN' => [
                    Training::getTable() . ' AS t' => [
                        'FKEY' => ['links' => 'plugin_grcmanager_trainings_id', 't' => 'id'],
                    ],
                ],
                'LEFT JOIN'  => [
                    // Cycle dont cette formation est la session (échéance).
                    TrainingProgrammeTables::CYCLES . ' AS c' => ['FKEY' => ['c' => 'sessions_id', 't' => 'id']],
                    // Cycles et réglages de cette formation, si c'est un programme.
                    TrainingProgrammeTables::CYCLES . ' AS own' => [
                        'FKEY' => ['own' => 'plugin_grcmanager_trainings_id', 't' => 'id'],
                    ],
                    TrainingProgrammeTables::PROGRAMMES . ' AS p' => [
                        'FKEY' => ['p' => 'plugin_grcmanager_trainings_id', 't' => 'id'],
                    ],
                ],
                'WHERE'      => ['links.users_id' => $usersId, 'links.completion_status' => 'pending'],
            ]) as $row
        ) {
            $id = (int) $row['id'];
            if ($row['own_cycle'] !== null || (int) $row['cycle_months'] > 0) {
                continue;
            }
            $date = (string) $row['date_delivered'];
            if (
                EnrolmentRules::isMissedSession((string) $row['format'], $date, $today)
                && !TrainingAttempt::hasQuiz($id)
            ) {
                continue;
            }
            $rows[$id] = [
                'id'       => $id,
                'title'    => (string) $row['title'],
                'due'      => $row['date_due'] !== null ? (string) $row['date_due'] : $date,
                'is_cycle' => $row['date_due'] !== null,
            ];
        }
        usort($rows, static fn (array $a, array $b): int => [$a['due'] === '', $a['due'], $a['id']]
            <=> [$b['due'] === '', $b['due'], $b['id']]);

        return $rows;
    }

    public static function display(): void
    {
        $pending = self::pending((int) Session::getLoginUserID());
        if ($pending === []) {
            return;
        }
        $rows = [];
        foreach (array_slice($pending, 0, self::MAX_ROWS) as $row) {
            $rows[] = ['date' => $row['due'] !== '' ? (string) Html::convDate($row['due']) : ''] + $row;
        }

        TemplateRenderer::getInstance()->display('@grcmanager/_training_reminder.html.twig', [
            'rows'  => $rows,
            'count' => count($pending),
            'more'  => count($pending) - count($rows),
            'url'   => TabLink::url(Preference::getSearchURL(), TrainingQuiz::class),
        ]);
    }
}
