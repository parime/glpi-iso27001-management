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

namespace GlpiPlugin\Grcmanager\Services\Training;

use Glpi\DBAL\QueryExpression;
use NotificationEvent;
use GlpiPlugin\Grcmanager\Training;

/**
 * Finds trainings that currently have at least one participant overdue for renewal (a completed
 * participation whose `completion_date` + the training's own `renewal_period_months` has passed,
 * see \GlpiPlugin\Grcmanager\Training::getOverdueParticipants() for the shared definition), and raises
 * GLPI's native NotificationEvent once per such training (see
 * inc/notificationtargettraining.class.php for the NotificationTarget, which resolves the actual
 * per-training recipient list from the same getOverdueParticipants() helper, and
 * src/Install/Installer.php for the seeded Notification/NotificationTemplate rows). Driven by the
 * daily Cron task \GlpiPlugin\Grcmanager\Training::cronRenewaldue() (Sprint 6). Mirrors
 * GlpiPlugin\Grcmanager\Services\Capa\OverdueCapaService's own structure.
 *
 * NOTE: depends on GLPI's legacy global-namespace CommonDBTM class (\GlpiPlugin\Grcmanager\Training), its
 * runtime global $DB, and the NotificationEvent core class, not unit-tested in isolation, same
 * exclusion rationale as the sibling ReviewReminderService/OverdueCapaService, see
 * phpstan.neon.dist.
 */
final class TrainingRenewalService
{
    public const EVENT = 'training_renewal_due';

    public function notify(): TrainingRenewalResult
    {
        global $DB;

        $trainingsTable    = \GlpiPlugin\Grcmanager\Training::getTable();
        $participantsTable = 'glpi_plugin_grcmanager_trainings_users';

        $rows = $DB->request([
            'SELECT'     => [new QueryExpression('DISTINCT t.id AS id')],
            'FROM'       => $trainingsTable . ' AS t',
            'INNER JOIN' => [
                $participantsTable . ' AS links' => [
                    'FKEY' => ['t' => 'id', 'links' => 'plugin_grcmanager_trainings_id'],
                ],
            ],
            'WHERE'      => [
                'links.completion_status'  => 'completed',
                't.renewal_period_months'  => ['>', 0],
                new QueryExpression(
                    'DATE_ADD(links.completion_date, INTERVAL t.renewal_period_months MONTH) < CURDATE()'
                ),
            ],
        ]);

        $due      = 0;
        $notified = 0;
        $ids      = array_column(iterator_to_array($rows, false), 'id');
        // Issue #2042 : formations lues ensemble.
        $linked   = (new \GlpiPlugin\Grcmanager\LinkedItems())->load(\GlpiPlugin\Grcmanager\Training::class, $ids);

        foreach ($ids as $id) {
            $due++;

            $item = $linked->get(\GlpiPlugin\Grcmanager\Training::class, (int) $id);
            if ($item === null) {
                continue;
            }

            if (NotificationEvent::raiseEvent(self::EVENT, $item)) {
                $notified++;
            }
        }

        return new TrainingRenewalResult($due, $notified);
    }
}
