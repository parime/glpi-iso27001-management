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

namespace GlpiPlugin\Grcmanager\Services\Whistleblowing;

use CronTask;
use GlpiPlugin\Grcmanager\Install\WhistleblowingTables as Tables;
use GlpiPlugin\Grcmanager\WhistleblowChannel;
use GlpiPlugin\Grcmanager\WhistleblowReport;
use NotificationEvent;
use Session;

/**
 * Avis groupé aux gestionnaires du canal d'alerte : une fois par jour, à partir d'une heure fixe, un
 * courriel par entité et par événement, qui ne compte que les jours déjà terminés.
 *
 * La file d'envoi de GLPI garde l'heure exacte et l'élément de chaque notification. L'avis ne désigne donc
 * aucun signalement, et son heure ne dépend que de la tâche planifiée : le jour de réception reste la
 * seule date connue.
 */
final class WhistleblowDigest
{
    public const CRON_NAME = 'whistleblowdigest';
    /** Option passée à la cible de notification (nombre, dont « à modérer », première échéance). */
    public const OPTION = 'whistleblow_digest';
    /** L'avis part au premier passage de la tâche (toutes les heures) à partir de cette heure. */
    public const HOUR = 8;

    /**
     * Efface les traces périmées, puis envoie l'avis des jours terminés. Les passages suivants de la même
     * journée n'ont plus rien à annoncer.
     *
     * @return int nombre de signalements et de messages annoncés
     */
    public static function run(?int $time = null): int
    {
        $time ??= time();
        self::purgeExpired($time);
        $today = WhistleblowRules::publicDate($time);
        if ((int) date('G', $time) < self::HOUR) {
            return 0;
        }

        return self::send(WhistleblowChannel::RECEIVED_EVENT, self::pendingReports($today), Tables::REPORTS)
            + self::send(WhistleblowChannel::MESSAGE_EVENT, self::pendingMessages($today), Tables::MESSAGES);
    }

    /**
     * Tâche planifiée de l'avis : arrêtée si elle est désactivée ou n'a pas tourné depuis un jour, les
     * gestionnaires ne seraient alors plus prévenus.
     *
     * @return array{stopped: bool, url: string, label: string}
     */
    public static function taskState(?int $time = null): array
    {
        $label = WhistleblowReport::cronInfo(self::CRON_NAME)['description'] ?? '';
        $task = new CronTask();
        if (!$task->getFromDBbyName(WhistleblowReport::class, self::CRON_NAME)) {
            return ['stopped' => true, 'url' => '', 'label' => $label];
        }
        $lastRun = (int) strtotime((string) ($task->fields['lastrun'] ?? ''));

        return [
            'label'   => $label,
            'stopped' => (int) $task->fields['state'] === CronTask::STATE_DISABLE
                || $lastRun < ($time ?? time()) - DAY_TIMESTAMP,
            'url'     => (bool) Session::haveRight('config', READ) ? CronTask::getFormURLWithID($task->getID()) : '',
        ];
    }

    /**
     * Compteurs de débit et sel des heures passées : effacés même sans nouvelle visite, un compteur dit à
     * l'heure près quand un code a servi.
     */
    private static function purgeExpired(int $time): void
    {
        global $DB;

        $before = ['window_start' => ['<', date('Y-m-d H:00:00', $time)]];
        foreach ([Tables::SALTS, Tables::THROTTLES] as $table) {
            if (countElementsInTable($table, $before) > 0) {
                $DB->delete($table, $before);
            }
        }
    }

    /**
     * Signalements à annoncer : reçus avant aujourd'hui, pour que l'heure de l'avis ne précise pas la leur.
     *
     * @return list<array<string, mixed>>
     */
    private static function pendingReports(string $today): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'SELECT' => ['id', 'entities_id', 'date_creation', 'is_to_moderate'],
            'FROM'   => Tables::REPORTS,
            'WHERE'  => ['notify_pending' => 1, 'date_creation' => ['<', $today]],
        ]), false);
    }

    /** @return list<array<string, mixed>> messages des auteurs, avec l'entité et la date de leur signalement */
    private static function pendingMessages(string $today): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'SELECT'     => [
                Tables::MESSAGES . '.id', Tables::REPORTS . '.entities_id', Tables::REPORTS . '.date_creation',
            ],
            'FROM'       => Tables::MESSAGES,
            'INNER JOIN' => [Tables::REPORTS => ['ON' => [
                Tables::MESSAGES => Tables::REPORT_FK, Tables::REPORTS => 'id',
            ]]],
            'WHERE'      => [
                Tables::MESSAGES . '.notify_pending' => 1, Tables::MESSAGES . '.date_creation' => ['<', $today],
            ],
        ]), false);
    }

    /**
     * Un avis par entité ; les lignes annoncées ne le seront plus. Écriture directe : `date_mod` et
     * l'historique restent vides.
     *
     * @param list<array<string, mixed>> $rows
     */
    private static function send(string $event, array $rows, string $table): int
    {
        global $DB;

        $groups = [];
        foreach ($rows as $row) {
            $groups[(int) $row['entities_id']][] = $row;
        }
        foreach ($groups as $entityId => $group) {
            $DB->update($table, ['notify_pending' => 0], ['id' => array_column($group, 'id')]);
            try {
                // Objet sans identifiant : la file d'envoi ne désigne aucun signalement.
                NotificationEvent::raiseEvent($event, new WhistleblowReport(), [
                    'entities_id' => $entityId,
                    self::OPTION  => [
                        'count'  => count($group),
                        // Dépassement de la limite commune : signalé une fois, dans l'avis du jour concerné.
                        'moderate' => (int) array_sum(array_column($group, 'is_to_moderate')),
                        'oldest' => min(array_map('strval', array_column($group, 'date_creation'))),
                    ],
                ]);
            } catch (\Throwable) {
                // Les signalements restent dans la liste : un envoi en échec ne bloque pas les autres entités.
            }
        }

        return count($rows);
    }
}
