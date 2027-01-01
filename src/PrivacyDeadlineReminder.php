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
use GlpiPlugin\Grcmanager\Services\Privacy\DataBreachRules;
use GlpiPlugin\Grcmanager\Services\Privacy\DataSubjectRequestRules;
use GlpiPlugin\Grcmanager\Services\Standard\StandardRules;
use NotificationEvent;

/**
 * Issue #2026 : rappel des échéances du RGPD, proches ou dépassées : réponse à une demande de droits
 * (article 12.3) et décision de notifier une violation de données (72 h, article 33.1).
 *
 * Notifications natives de GLPI, désactivées à l'installation : la tâche ne fait rien, et ne note aucun
 * rappel comme envoyé, tant qu'elles ne sont pas activées. Un seul rappel par état et par échéance. Rien
 * ne change dans la fiche.
 */
class PrivacyDeadlineReminder extends CommonGLPI
{
    public const CRON_NAME = 'privacydeadline';

    public static function getTypeName($nb = 0)
    {
        return __('Privacy deadlines', 'grcmanager');
    }

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Reminds the deadlines of data subject requests and data breaches (GDPR)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronPrivacydeadline(CronTask $task): int
    {
        $sent = self::run(date('Y-m-d H:i:s'));
        $task->addVolume($sent);

        return $sent > 0 ? 1 : 0;
    }

    /** @return int nombre de rappels envoyés */
    public static function run(string $now): int
    {
        if (!ActiveStandards::isActive(StandardRules::GDPR)) {
            return 0;
        }
        $today = substr($now, 0, 10);

        return self::remind(
            DataSubjectRequest::class,
            DataSubjectRequest::DEADLINE_EVENT,
            ['status' => array_keys(array_filter(
                DataSubjectRequest::getStatuses(),
                static fn (string $status): bool => !DataSubjectRequestRules::isClosed($status),
                ARRAY_FILTER_USE_KEY
            ))],
            static function (array $row) use ($today): array {
                $due = DataSubjectRequestRules::normalizeDate($row['date_due'] ?? null);

                return [DataSubjectRequestRules::state((string) $row['status'], $due, null, $today), (string) $due];
            }
        ) + self::remind(
            DataBreach::class,
            DataBreach::DEADLINE_EVENT,
            ['authority_decision' => DataBreachRules::DEFAULT_DECISION],
            static function (array $row) use ($now): array {
                $awareness = DataBreachRules::normalizeDateTime($row['date_awareness'] ?? null);

                return [
                    DataBreachRules::state($row, $now),
                    $awareness === null ? '' : DataBreachRules::deadline($awareness),
                ];
            }
        );
    }

    /**
     * @param class-string<DataSubjectRequest|DataBreach> $itemtype
     * @param array<string, mixed> $open critère des fiches encore ouvertes
     * @param \Closure(array<string, mixed>): array{0: string, 1: string} $deadline état et échéance
     */
    private static function remind(string $itemtype, string $event, array $open, \Closure $deadline): int
    {
        global $DB;

        if (!NotificationSupport::isActive($itemtype, $event)) {
            return 0;
        }
        // Mêmes noms d'états pour les demandes et les violations.
        $alerts = [DataBreachRules::STATE_SOON, DataBreachRules::STATE_OVERDUE];
        $sent = 0;
        foreach ($DB->request(['FROM' => $itemtype::getTable(), 'WHERE' => ['is_deleted' => 0] + $open]) as $row) {
            [$state, $due] = $deadline($row);
            $key = $due !== '' && in_array($state, $alerts, true) ? $state . ':' . $due : '';
            if ($key === (string) $row['reminder_key']) {
                continue;
            }
            // Écriture directe : un rappel n'est pas une modification de la fiche (ni historique, ni date).
            $DB->update($itemtype::getTable(), ['reminder_key' => $key], ['id' => (int) $row['id']]);
            if ($key !== '') {
                // Issue #2042 : ligne déjà lue en entier.
                NotificationEvent::raiseEvent(
                    $event,
                    LinkedItems::fromRow($itemtype, ['reminder_key' => $key] + $row)
                );
                $sent++;
            }
        }

        return $sent;
    }
}
