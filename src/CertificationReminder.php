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
use GlpiPlugin\Grcmanager\Install\CertificationReminderTables as Tables;
use GlpiPlugin\Grcmanager\Services\Audit\BodyResponseRules as Rules;
use GlpiPlugin\Grcmanager\Services\Audit\CertificationAuditRules;
use NotificationEvent;

/**
 * Issue #2005 : rappel avant le délai d'envoi du plan d'actions ou des preuves à l'organisme de
 * certification, BodyResponseRules::SOON_DAYS jours avant, tant qu'il reste quelque chose à envoyer.
 *
 * Notification native de GLPI, désactivée à l'installation : la tâche ne fait rien, et ne note aucun
 * rappel comme envoyé, tant qu'elle n'est pas activée. Un seul rappel par délai et par date : une date
 * repoussée par l'organisme donne un nouveau rappel. Rien n'est modifié sur l'audit ni les constats.
 */
class CertificationReminder extends CommonGLPI
{
    public const EVENT = 'certification_deadline';
    public const CRON_NAME = 'certificationdeadline';

    public const KIND_RESPONSE = 'response';
    public const KIND_EVIDENCE = 'evidence';

    /** Délai => champ de l'audit. */
    private const DUE_FIELDS = [
        self::KIND_RESPONSE => 'body_response_due_date',
        self::KIND_EVIDENCE => 'body_evidence_due_date',
    ];

    public static function getTypeName($nb = 0)
    {
        return __('Certification body deadlines', 'grcmanager');
    }

    /**
     * @return array<string, string>
     */
    public static function kindLabels(): array
    {
        return [
            self::KIND_RESPONSE => __('Action plan due to the certification body', 'grcmanager'),
            self::KIND_EVIDENCE => __('Evidence due to the certification body', 'grcmanager'),
        ];
    }

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __(
                'Reminds the deadlines set by the certification body (action plan, evidence)',
                'grcmanager'
            )]
            : [];
    }

    public static function cronCertificationdeadline(CronTask $task): int
    {
        $sent = self::run(date('Y-m-d'));
        $task->addVolume($sent);

        return $sent > 0 ? 1 : 0;
    }

    /** Notifications de GLPI actives, et au moins une notification active pour ce rappel. */
    public static function isEnabled(): bool
    {
        global $CFG_GLPI;

        return !empty($CFG_GLPI['use_notifications'])
            && countElementsInTable('glpi_notifications', [
                'itemtype' => Audit::class, 'event' => self::EVENT, 'is_active' => 1,
            ]) > 0;
    }

    /** @return int nombre de rappels envoyés */
    public static function run(string $today): int
    {
        global $DB;

        if (!self::isEnabled()) {
            return 0;
        }
        $limit = date('Y-m-d', (int) strtotime($today . ' +' . Rules::SOON_DAYS . ' days'));
        $window = [['>=', $today], ['<=', $limit]];
        $or = [];
        foreach (self::DUE_FIELDS as $field) {
            $or[] = ['AND' => [[$field => $window[0]], [$field => $window[1]]]];
        }
        $sent = 0;
        foreach (
            $DB->request([
                'FROM'  => Audit::getTable(),
                'WHERE' => [
                    'audit_type' => CertificationAuditRules::externalTypes(),
                    'NOT'        => ['status' => 'cancelled'],
                    'OR'         => $or,
                ],
            ]) as $row
        ) {
            $audit = new Audit();
            if (!$audit->getFromDB((int) $row['id'])) {
                continue;
            }
            foreach (array_keys(self::DUE_FIELDS) as $kind) {
                $sent += self::remind($audit, $kind, $today) ? 1 : 0;
            }
        }

        return $sent;
    }

    private static function remind(Audit $audit, string $kind, string $today): bool
    {
        global $DB;

        $due = Rules::normalizeDate($audit->fields[self::DUE_FIELDS[$kind]] ?? null);
        $pending = self::pending($audit, $kind, $today);
        // « soon » : dans les SOON_DAYS jours, avec quelque chose à envoyer.
        if ($due === null || Rules::deadlineState($due, count($pending), $today) !== 'soon') {
            return false;
        }
        $key = ['plugin_grcmanager_audits_id' => $audit->getID(), 'kind' => $kind, 'due_date' => $due];
        if (countElementsInTable(Tables::REMINDERS, $key) > 0) {
            return false;
        }
        $DB->insert(Tables::REMINDERS, $key + ['date_creation' => date('Y-m-d H:i:s')]);
        NotificationEvent::raiseEvent(self::EVENT, $audit, [
            'kind'     => $kind,
            'due_date' => $due,
            'days'     => Rules::daysLeft($due, $today),
            'count'    => count($pending),
            'owners'   => array_values(array_unique(array_filter($pending))),
        ]);

        return true;
    }

    /**
     * Constats de l'audit dont l'envoi est encore attendu, sans restriction de session (tâche
     * automatique) : constat => responsable.
     *
     * @return array<int, int>
     */
    private static function pending(Audit $audit, string $kind, string $today): array
    {
        global $DB;

        $due = (string) ($audit->fields[self::DUE_FIELDS[$kind]] ?? '');
        $pending = [];
        foreach (
            $DB->request([
                'FROM'  => Nonconformity::getTable(),
                'WHERE' => ['plugin_grcmanager_audits_id' => $audit->getID()],
            ]) as $row
        ) {
            $category = CertificationAuditRules::categoryOf((string) $row['finding_type'], (string) $row['severity']);
            $expected = $kind === self::KIND_RESPONSE
                ? Rules::responseNeedsAction(Rules::responseState(
                    $category,
                    $row['body_response_date'],
                    $due,
                    (string) ($row['body_decision'] ?? ''),
                    $today
                ))
                : Rules::evidenceNeedsAction(
                    Rules::evidenceState($category, $row['body_evidence_date'], $due, $today)
                );
            if ($expected) {
                $pending[(int) $row['id']] = (int) $row['users_id'];
            }
        }

        return $pending;
    }

    public static function purgeAudit(int $auditId): void
    {
        global $DB;

        $DB->delete(Tables::REMINDERS, ['plugin_grcmanager_audits_id' => $auditId]);
    }
}
