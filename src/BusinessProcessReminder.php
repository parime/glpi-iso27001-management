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

use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryExerciseRules;
use GlpiPlugin\Grcmanager\Services\Continuity\RecoveryStrategyRules;
use GlpiPlugin\Grcmanager\Services\Control\ControlTestRules;
use GlpiPlugin\Grcmanager\Services\Review\PeriodicReviewCatalog;
use NotificationEvent;

/**
 * Issue #377, quatrième étape : échéances de la continuité d'un processus métier, et tâche
 * planifiée qui les rappelle (BusinessProcess::cronBusinessprocessreminder()).
 *
 * - BIA à revoir : date de la dernière BIA plus la fréquence de la revue périodique « Revue de
 *   l'analyse d'impact sur l'activité » (catalogue PeriodicReviewCatalog, annuelle par défaut).
 * - Test de reprise à refaire : date du dernier test mesuré plus la fréquence de la revue
 *   périodique « Test du plan de continuité et de reprise ».
 * - Issue #733 (programme de tests) : la fréquence peut être propre au processus (colonne
 *   `recovery_test_months`) ; un processus jamais testé est signalé une période après sa création.
 *   Le rappel ne modifie jamais le processus.
 *
 * Mêmes règles d'échéance que les tests d'efficacité (ControlTestRules : à venir dans les 30 jours,
 * puis en retard) et même mécanisme de notification (NotificationSupport) : un seul rappel par
 * échéance et par état (colonnes `bia_reminder_key` et `recovery_reminder_key` du processus), au
 * responsable du processus et au groupe RSSI (AuditTeam::getCisoGroupId(), fourni aussi par
 * Configuration GLPI Auto), seulement s'ils ont le droit de la continuité dans l'entité du processus.
 */
final class BusinessProcessReminder
{
    public const EVENT_BIA = 'businessprocess_bia_review';
    public const EVENT_RECOVERY = 'businessprocess_recovery_test';
    public const CRON_NAME = 'businessprocessreminder';

    /** Revues périodiques dont la fréquence fixe chaque échéance. */
    public const BIA_REVIEW = 'business_impact';
    public const RECOVERY_REVIEW = 'continuity_test';

    /** Colonne du processus qui garde le dernier rappel envoyé, par événement. */
    public const KEY_FIELDS = [
        self::EVENT_BIA      => 'bia_reminder_key',
        self::EVENT_RECOVERY => 'recovery_reminder_key',
    ];

    /**
     * Fréquence d'une revue périodique du catalogue, en mois : celle réglée dans Revues périodiques
     * (même si la revue n'est pas activée), sinon celle du catalogue.
     */
    public static function frequency(string $reviewKey): int
    {
        $review = PeriodicReview::getByKey($reviewKey);
        $months = $review !== null ? (int) $review->fields['frequency_months'] : 0;
        if ($months <= 0) {
            $months = PeriodicReviewCatalog::defaultMonths($reviewKey);
        }

        return PeriodicReviewCatalog::normalizeMonths($months);
    }

    /**
     * BIA à revoir le : dernière BIA plus la fréquence de la revue, ou null sans BIA.
     *
     * @param array<string, mixed> $fields champs du processus
     */
    public static function biaDueDate(array $fields, ?int $months = null): ?string
    {
        return ControlTestRules::nextTestDate(
            (string) ($fields['bia_date'] ?? ''),
            null,
            $months ?? self::frequency(self::BIA_REVIEW)
        );
    }

    /**
     * Prochain test de reprise dû le : dernier test plus la fréquence, ou null sans test.
     *
     * Issue #733 : sans test, la date de création du processus (si elle est donnée) sert de départ.
     */
    public static function recoveryDueDate(
        ?string $lastTestDate,
        ?int $months = null,
        ?string $creationDate = null
    ): ?string {
        return ControlTestRules::nextTestDate(
            (string) RecoveryExerciseRules::dueBaseDate($lastTestDate, $creationDate),
            null,
            $months ?? self::frequency(self::RECOVERY_REVIEW)
        );
    }

    /**
     * Issue #733 : fréquence de test applicable à un processus, en mois.
     *
     * @param array<string, mixed> $fields champs du processus
     */
    public static function recoveryMonths(array $fields, ?int $defaultMonths = null): int
    {
        return RecoveryExerciseRules::effectiveMonths(
            RecoveryExerciseRules::sanitizeFrequencyMonths($fields['recovery_test_months'] ?? 0),
            $defaultMonths ?? self::frequency(self::RECOVERY_REVIEW)
        );
    }

    /**
     * Dernier test de reprise de chaque processus (date, temps et perte de données mesurés), en une
     * requête.
     *
     * @return array<int, array{test_date: string, measured_minutes: int, measured_rpo_minutes: int|null}>
     */
    public static function lastTests(): array
    {
        global $DB;

        $latest = [];
        foreach (
            $DB->request([
                'SELECT' => [
                    'id', 'plugin_grcmanager_businessprocesses_id', 'test_date', 'measured_minutes',
                    'measured_rpo_minutes',
                ],
                'FROM'   => BusinessProcessRecovery::getTable(),
                'ORDER'  => ['test_date DESC', 'id DESC'],
            ]) as $row
        ) {
            $latest[(int) $row['plugin_grcmanager_businessprocesses_id']] ??= [
                'test_date'        => (string) $row['test_date'],
                'measured_minutes' => (int) $row['measured_minutes'],
                'measured_rpo_minutes' => RecoveryExerciseRules::sanitizeRpoMinutes($row['measured_rpo_minutes']),
            ];
        }

        return $latest;
    }

    /**
     * Échéances d'un processus.
     *
     * @param array<string, mixed>                                   $fields champs du processus
     * @param array{test_date: string, measured_minutes: int}|null $last   dernier test de reprise
     * @param int                                                    $recoveryMonths fréquence par
     *     défaut des tests de reprise (celle du processus prime)
     * @return array<string, string|null> événement => échéance
     */
    public static function dueDates(array $fields, ?array $last, int $biaMonths, int $recoveryMonths): array
    {
        return [
            self::EVENT_BIA      => self::biaDueDate($fields, $biaMonths),
            self::EVENT_RECOVERY => self::recoveryDueDate(
                $last['test_date'] ?? null,
                self::recoveryMonths($fields, $recoveryMonths),
                (string) ($fields['date_creation'] ?? '')
            ),
        ];
    }

    /**
     * Le compte GLPI peut-il recevoir le rappel de ce processus ? Il lui faut le droit de lecture de
     * la continuité sur un profil valable dans l'entité du processus (mêmes critères que GLPI). Une
     * adresse sans compte GLPI ne reçoit rien.
     */
    public static function canReceive(int $usersId, BusinessProcess $process): bool
    {
        return NotificationSupport::canReceive(
            $usersId,
            (int) ($process->fields['entities_id'] ?? 0),
            (bool) ($process->fields['is_recursive'] ?? false),
            [BusinessProcess::RIGHTNAME => READ]
        );
    }

    /**
     * Rappelle chaque échéance proche ou dépassée, une fois par échéance et par état.
     *
     * Issue #2042 : plafond de rappels par passage ; les échéances encore tenables d'abord, puis les
     * dépassées, des plus proches aux plus lointaines. Un rappel remis garde son ancienne clé : le passage
     * suivant le retrouve.
     *
     * @param bool $notify faux : enregistre seulement l'état actuel (mise à jour du plugin, pour ne
     *                     pas envoyer d'un coup les rappels d'échéances déjà passées)
     * @return array<string, int> événement => nombre de rappels
     */
    public static function run(string $today, bool $notify = true, ?TaskQuota $quota = null): array
    {
        global $DB;

        $result = array_fill_keys(array_keys(self::KEY_FIELDS), 0);
        $biaMonths = self::frequency(self::BIA_REVIEW);
        $recoveryMonths = self::frequency(self::RECOVERY_REVIEW);
        $lastTests = self::lastTests();
        $reminders = $silent = [];
        foreach ($DB->request(['FROM' => BusinessProcess::getTable()]) as $row) {
            $processId = (int) $row['id'];
            $dueDates = self::dueDates($row, $lastTests[$processId] ?? null, $biaMonths, $recoveryMonths);
            foreach ($dueDates as $event => $due) {
                $field = self::KEY_FIELDS[$event];
                $key = ControlTestRules::reminderKey($due, $today) ?? '';
                if ($key === (string) ($row[$field] ?? '')) {
                    continue;
                }
                if ($key === '' || !$notify) {
                    $silent[$field][$key][] = $processId;
                    continue;
                }
                $status = ControlTestRules::dueStatus($due, $today);
                $reminders[] = [
                    $status === ControlTestRules::DUE_OVERDUE ? 1 : 0, (string) $due, $processId, $event, $status, $key,
                    $row,
                ];
            }
        }
        // Écriture directe : un rappel n'est pas une modification du processus (ni historique, ni date de
        // modification). Une échéance repoussée (nouvelle BIA, nouveau test) vide la clé et réarme le
        // rappel suivant.
        foreach ($silent as $field => $keys) {
            foreach ($keys as $key => $ids) {
                $DB->update(BusinessProcess::getTable(), [$field => (string) $key], ['id' => $ids]);
            }
        }
        $quota ??= new TaskQuota();
        sort($reminders);
        foreach ($reminders as [$overdue, $due, $processId, $event, $status, $key, $row]) {
            // Dernier jour avant l'échéance : au passage suivant, le rappel « à venir » n'existerait plus.
            if (!$quota->take($overdue === 0 && $due <= $today)) {
                continue;
            }
            NotificationEvent::raiseEvent($event, LinkedItems::fromRow(BusinessProcess::class, $row), [
                'due_status' => $status,
                'due_date'   => $due,
            ]);
            $result[$event]++;
            $DB->update(BusinessProcess::getTable(), [self::KEY_FIELDS[$event] => $key], ['id' => $processId]);
        }

        return $result;
    }

    /**
     * Indicateurs du tableau de bord, sur les processus des entités de la personne : sans BIA ou
     * BIA à revoir dépassée, et dernier test de reprise au-delà du RTO, ou du RPO (issue #834).
     *
     * @return array{bia_due: int, recovery_above_rto: int, recovery_above_rpo: int}
     */
    public static function dashboardCounts(string $today): array
    {
        $counts = ['bia_due' => 0, 'recovery_above_rto' => 0, 'recovery_above_rpo' => 0];
        if (!BusinessProcess::canView()) {
            return $counts;
        }
        $biaMonths = self::frequency(self::BIA_REVIEW);
        $lastTests = self::lastTests();
        $criteria = getEntitiesRestrictCriteria(BusinessProcess::getTable(), '', '', true);
        foreach ((new BusinessProcess())->find($criteria) as $row) {
            $due = self::biaDueDate($row, $biaMonths);
            if ($due === null || $due < $today) {
                $counts['bia_due']++;
            }
            $last = $lastTests[(int) $row['id']] ?? null;
            if (
                $last !== null
                && RecoveryStrategyRules::exceedsRto((int) $row['rto_hours'], $last['measured_minutes'])
            ) {
                $counts['recovery_above_rto']++;
            }
            if (
                $last !== null
                && RecoveryExerciseRules::exceedsRpo((int) $row['rpo_hours'], $last['measured_rpo_minutes'])
            ) {
                $counts['recovery_above_rpo']++;
            }
        }

        return $counts;
    }
}
