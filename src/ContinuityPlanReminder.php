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

use CommonGLPI;
use CronTask;
use GlpiPlugin\Grcmanager\Services\Continuity\ContinuityPlanRules as Rules;
use NotificationEvent;

/**
 * Issue #2026 : rappel de la revue d'un plan de continuité ou de reprise, avant sa date (délai réglé
 * dans la configuration) puis quand elle est dépassée.
 *
 * Notification native de GLPI, désactivée à l'installation : la tâche ne fait rien, et ne note aucun
 * rappel comme envoyé, tant qu'elle n'est pas activée. Un seul rappel par état et par date : une
 * nouvelle approbation change la date et réarme le rappel. Le plan lui-même n'est jamais modifié.
 */
class ContinuityPlanReminder extends CommonGLPI
{
    public const EVENT = 'continuityplan_review';
    public const CRON_NAME = 'continuityplanreview';

    public static function getTypeName($nb = 0)
    {
        return __('Continuity plan reviews', 'grcmanager');
    }

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Reminds the reviews of continuity and recovery plans that are due soon or overdue',
                'grcmanager'
            )]
            : [];
    }

    public static function cronContinuityplanreview(CronTask $task): int
    {
        $sent = self::run(date('Y-m-d'));
        $task->addVolume($sent);

        return $sent > 0 ? 1 : 0;
    }

    /** @return int nombre de rappels envoyés */
    public static function run(string $today): int
    {
        global $DB;

        if (!NotificationSupport::isActive(ContinuityPlan::class, self::EVENT)) {
            return 0;
        }
        $days = ContinuityPlan::settings()['reminder_days'];
        $table = ContinuityPlan::getTable();
        $sent = 0;
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => $table, 'WHERE' => ['is_deleted' => 0]]) as $row) {
            $plan = new ContinuityPlan();
            if (!$plan->getFromDB((int) $row['id'])) {
                continue;
            }
            $due = (string) ($plan->fields['next_review_date'] ?? '');
            $state = Rules::reviewStatus($due, $today, $days);
            $key = in_array($state, [Rules::REVIEW_SOON, Rules::REVIEW_OVERDUE], true) ? $state . ':' . $due : '';
            if ($key === (string) $plan->fields['review_reminder_key']) {
                continue;
            }
            // Écriture directe : un rappel n'est pas une modification du plan (ni historique, ni date).
            $DB->update($table, ['review_reminder_key' => $key], ['id' => (int) $plan->getID()]);
            if ($key !== '') {
                NotificationEvent::raiseEvent(self::EVENT, $plan, ['review_state' => $state, 'due_date' => $due]);
                $sent++;
            }
        }

        return $sent;
    }
}
