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

namespace GlpiPlugin\Grcmanager\Services\Capa;

use GlpiPlugin\Grcmanager\EffectivenessReview;
use GlpiPlugin\Grcmanager\LinkedItems;
use GlpiPlugin\Grcmanager\Nonconformity;
use GlpiPlugin\Grcmanager\NonconformityAction;
use GlpiPlugin\Grcmanager\Services\Risk\TreatmentPlanRules;
use GlpiPlugin\Grcmanager\TaskQuota;
use NotificationEvent;

/**
 * Finds non-conformities whose due date has passed and that are not yet closed/verified, and
 * raises GLPI's native NotificationEvent for each one (see
 * inc/notificationtargetnonconformity.class.php for the NotificationTarget, and
 * src/Install/Installer.php for the seeded Notification/NotificationTemplate rows). Driven by the
 * daily Cron task \GlpiPlugin\Grcmanager\Nonconformity::cronOverduecapa() (Sprint 4). Mirrors
 * GlpiPlugin\Grcmanager\Services\Risk\ReviewReminderService's own structure exactly.
 *
 * NOTE: depends on GLPI's legacy global-namespace CommonDBTM class (\GlpiPlugin\Grcmanager\Nonconformity)
 * and the NotificationEvent core class, not unit-tested in isolation, same exclusion rationale as
 * ReviewReminderService, see phpstan.neon.dist.
 */
final class OverdueCapaService
{
    public const EVENT = 'capa_overdue';

    public function notify(): OverdueCapaResult
    {
        $nonconformity = new \GlpiPlugin\Grcmanager\Nonconformity();

        $overdue = $nonconformity->find([
            'status'   => ['NOT IN', \GlpiPlugin\Grcmanager\Nonconformity::CLOSED_STATUSES],
            'due_date' => ['<', date('Y-m-d')],
            ['NOT' => ['due_date' => null]],
        ]);

        $notified = 0;

        foreach ($overdue as $row) {
            // Issue #2042 : ligne déjà lue en entier par find().
            $item = \GlpiPlugin\Grcmanager\LinkedItems::fromRow(\GlpiPlugin\Grcmanager\Nonconformity::class, $row);

            if (NotificationEvent::raiseEvent(self::EVENT, $item)) {
                $notified++;
            }
        }

        return new OverdueCapaResult(count($overdue), $notified);
    }

    /**
     * Issue #2060 : prévient le responsable d'une action en retard et la personne attendue pour une
     * vérification d'efficacité, une fois par échéance, avec la notification des fiches en retard : mêmes
     * modèle et réglages, le titre dit ce qui est attendu. Une personne reçoit un message par fiche.
     *
     * @return int messages demandés
     */
    public function notifyActions(TaskQuota $quota): int
    {
        global $DB;

        $today = date('Y-m-d');
        $waiting = [];
        $sources = [
            NonconformityAction::TABLE => [
                'due_date', 'users_id', 'description', ['action_status' => ['<>', TreatmentPlanRules::STATUS_DONE]],
                ['<', $today],
            ],
            EffectivenessReview::TABLE => ['planned_date', 'users_id_reviewer', 'criterion', ['result' => ''],
                ['<=', $today]],
        ];
        foreach ($sources as $table => [$date, $person, $text, $where, $due]) {
            $criteria = $where + [$date => $due, $person => ['>', 0], 'reminder_date' => null];
            foreach ($DB->request(['FROM' => $table, 'WHERE' => $criteria, 'ORDER' => [$date, 'id']]) as $row) {
                $waiting[$row[NonconformityAction::FK] . '#' . $row[$person]][] = [
                    'table' => $table, 'date' => $row[$date], 'text' => (string) $row[$text],
                ] + $row;
            }
        }
        $linked = (new LinkedItems())->load(Nonconformity::class, array_map('intval', array_keys($waiting)));
        $sent = 0;
        foreach ($waiting as $key => $rows) {
            [$findingId, $usersId] = array_map('intval', explode('#', $key));
            $finding = $linked->get(Nonconformity::class, $findingId);
            $rows = $finding === null ? [] : self::toRemind($finding, $usersId, $rows, $today);
            if ($finding === null || $rows === [] || !$quota->take()) {
                continue;
            }
            // Copie en mémoire : destinataire, échéance et titre du message, rien n'est enregistré.
            $item = clone $finding;
            $item->fields['users_id'] = $usersId;
            $item->fields['due_date'] = $rows[0]['date'];
            $item->fields['title'] .= ' - ' . implode(' ; ', array_map(self::expected(...), $rows));
            if (!NotificationEvent::raiseEvent(self::EVENT, $item)) {
                continue;
            }
            $sent++;
            foreach (array_keys($sources) as $table) {
                $ids = array_column(array_filter($rows, static fn (array $r): bool => $r['table'] === $table), 'id');
                if ($ids !== []) {
                    $DB->update($table, ['reminder_date' => $today], ['id' => $ids]);
                }
            }
        }

        return $sent;
    }

    /**
     * Rien pour une action d'une fiche close, ni quand la fiche en retard est déjà rappelée à la même
     * personne : GLPI ne garde qu'un message en attente par fiche et par destinataire.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function toRemind(Nonconformity $finding, int $usersId, array $rows, string $today): array
    {
        $open = !in_array($finding->fields['status'], Nonconformity::CLOSED_STATUSES, true);
        $due = (string) ($finding->fields['due_date'] ?? '');
        if ($open && $due !== '' && $due < $today && (int) $finding->fields['users_id'] === $usersId) {
            return [];
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => $open || $row['table'] === EffectivenessReview::TABLE
        ));
    }

    /** @param array<string, mixed> $row */
    private static function expected(array $row): string
    {
        return sprintf(
            $row['table'] === EffectivenessReview::TABLE
                ? __('effectiveness to check: %s', 'grcmanager') : __('action to finish: %s', 'grcmanager'),
            NonconformityAction::excerpt($row['text'])
        );
    }
}
