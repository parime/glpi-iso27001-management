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

use CommonDBTM;
use Config;
use CronTask;
use GlpiPlugin\Grcmanager\Install\BackupAlertTables;
use GlpiPlugin\Grcmanager\Services\Backup\BackupAlertRules as Rules;
use NotificationEvent;
use Session;

/**
 * Issue #1637 : alerte quand une sauvegarde attendue n'arrive pas (notification modifiable
 * « GRC Manager - Expected backup missing »). Aucune sauvegarde n'est lancée, rien n'est modifié.
 *
 * - Attendu : le profil de sauvegarde de l'actif (#1646), « une sauvegarde réussie au moins toutes
 *   les N heures ». Observé : la dernière sauvegarde réussie connue de la couverture des sauvegardes
 *   (imports CSV, dossier surveillé, Veeam). Un actif sans profil n'est pas suivi par l'alerte.
 * - Une alerte par entité des actifs en retard : GLPI choisit les destinataires de la notification
 *   dans cette entité (cibles réglables dans Configuration > Notifications), et chaque destinataire
 *   doit lire la rubrique Sécurité du parc et les ordinateurs dans cette entité.
 * - Anti-répétition (BackupAlertRules) : un retard est signalé une fois pour une même dernière
 *   sauvegarde réussie ; il l'est de nouveau s'il se résout puis revient. Les retards signalés sont
 *   gardés dans la table des états (STATES), les envois dans la table de cette classe.
 *
 * Activation : interrupteur dans la configuration du plugin (onglet Parc), qui suit l'action
 * automatique « backupalert » (désactivée par défaut). Aucun point d'entrée public ni sans session.
 */
class BackupAlert extends CommonDBTM
{
    public const EVENT = 'backup_overdue';
    public const CRON_NAME = 'backupalert';

    public const CONFIG_KEY = 'backup_alert_enabled';

    /** Durée de conservation des alertes envoyées (jours). */
    private const KEPT_DAYS = 365;

    public static function getTable($classname = null)
    {
        return BackupAlertTables::ALERTS;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Missing backup alert', 'Missing backup alerts', $nb, 'grcmanager');
    }

    // ------------------------------------------------------------------ Réglage.

    public static function isEnabled(): bool
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::CONFIG_KEY]);

        return (string) ($values[self::CONFIG_KEY] ?? '0') === '1';
    }

    /**
     * Enregistre l'interrupteur et aligne l'action automatique sur lui.
     *
     * @return bool true si la valeur a changé
     */
    public static function setEnabled(bool $enabled): bool
    {
        $changed = self::isEnabled() !== $enabled;
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::CONFIG_KEY => $enabled ? '1' : '0']);
        self::syncCronState($enabled);

        return $changed;
    }

    /** L'action automatique suit l'interrupteur (désactivée par défaut). */
    public static function syncCronState(bool $enabled): void
    {
        $task = new CronTask();
        if ($task->getFromDBByCrit(['itemtype' => self::class, 'name' => self::CRON_NAME])) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    // ------------------------------------------------------------------ Contenu d'une alerte.

    /**
     * Actifs signalés dans l'alerte.
     *
     * @return list<array{itemtype: string, id: int, name: string, critical: bool, gap: string,
     *     last_success: string, max_age_hours: int, profile: string}>
     */
    public function assets(): array
    {
        $assets = json_decode((string) ($this->fields['assets'] ?? ''), true);
        if (!is_array($assets)) {
            return [];
        }
        $list = [];
        foreach ($assets as $asset) {
            if (!is_array($asset) || !isset($asset['itemtype'], $asset['id'], $asset['gap'])) {
                continue;
            }
            $list[] = [
                'itemtype'      => (string) $asset['itemtype'],
                'id'            => (int) $asset['id'],
                'name'          => (string) ($asset['name'] ?? ''),
                'critical'      => (bool) ($asset['critical'] ?? false),
                'gap'           => (string) $asset['gap'],
                'last_success'  => (string) ($asset['last_success'] ?? ''),
                'max_age_hours' => (int) ($asset['max_age_hours'] ?? 0),
                'profile'       => (string) ($asset['profile'] ?? ''),
            ];
        }

        return $list;
    }

    // ------------------------------------------------------------------ Action automatique.

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? [
                'description' => __(
                    'Backup coverage: warns when an expected backup has not arrived (backup profiles)',
                    'grcmanager'
                ),
            ]
            : [];
    }

    public static function cronBackupalert(CronTask $task): int
    {
        if (!self::isEnabled()) {
            return 0;
        }
        $alerted = self::runAlerts();
        $task->addVolume($alerted);
        $task->log(sprintf(__('%d late backup(s) reported.', 'grcmanager'), $alerted));

        return $alerted > 0 ? 1 : 0;
    }

    /**
     * Signale les actifs dont la sauvegarde attendue n'est pas arrivée et qui ne l'ont pas encore
     * été, une alerte par entité ; oublie les retards résolus.
     *
     * @return int nombre d'actifs signalés
     */
    public static function runAlerts(?string $now = null): int
    {
        global $DB;

        if (!$DB->tableExists(BackupAlertTables::ALERTS) || !$DB->tableExists(BackupAlertTables::STATES)) {
            return 0;
        }
        $profiles = BackupProfiles::getProfiles();
        $rows = $profiles === [] ? null : BackupCoverage::rowsForPerimeter(self::allEntities());
        if ($rows === null) {
            // Aucun profil ou aucun outil importé : rien n'est attendu ni observé ; les états restent.
            return 0;
        }
        $now ??= Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        $overdue = Rules::overdue(BackupProfiles::annotate($rows, $profiles, $now));
        $signaled = self::signaled();
        $plan = Rules::plan($overdue, $signaled);
        $resolved = [];
        foreach ($plan['resolved'] as $key) {
            [$itemtype, $id] = self::splitKey($key);
            $resolved[$itemtype][] = $id;
        }
        foreach ($resolved as $itemtype => $ids) {
            $DB->delete(BackupAlertTables::STATES, ['itemtype' => $itemtype, 'items_id' => $ids]);
        }
        if ($plan['new'] === []) {
            return 0;
        }

        $totals = Rules::countByEntity($overdue);
        $alerted = 0;
        foreach (Rules::byEntity($overdue, $plan['new']) as $entity => $assets) {
            $alert = new self();
            $id = (int) $alert->add([
                'entities_id'   => $entity,
                'assets'        => json_encode(array_map(
                    static fn (array $a): array => array_intersect_key($a, array_flip([
                        'itemtype', 'id', 'name', 'critical', 'gap', 'last_success', 'max_age_hours', 'profile',
                    ])),
                    $assets
                )),
                'total'         => $totals[$entity] ?? count($assets),
                'is_sent'       => 0,
                'date_creation' => $now,
            ]);
            if ($id <= 0 || !$alert->getFromDB($id)) {
                continue;
            }
            $raised = NotificationEvent::raiseEvent(self::EVENT, $alert);
            $DB->update(self::getTable(), ['is_sent' => (int) $raised], ['id' => $id]);
            foreach ($assets as $asset) {
                $key = ['itemtype' => $asset['itemtype'], 'items_id' => $asset['id']];
                $state = [
                    'entities_id'  => $entity,
                    'last_success' => $asset['last_success'] !== '' ? $asset['last_success'] : null,
                    'gap'          => $asset['gap'],
                    'date_alerted' => $now,
                ];
                if (isset($signaled[$asset['itemtype'] . ':' . (int) $asset['id']])) {
                    $DB->update(BackupAlertTables::STATES, $state, $key);
                } else {
                    $DB->insert(BackupAlertTables::STATES, $state + $key);
                }
            }
            $alerted += count($assets);
        }
        self::prune($now);

        return $alerted;
    }

    /**
     * Retards déjà signalés : clé d'actif => dernière sauvegarde réussie signalée ('' si aucune).
     *
     * @return array<string, string>
     */
    private static function signaled(): array
    {
        global $DB;

        $signaled = [];
        foreach ($DB->request(['FROM' => BackupAlertTables::STATES]) as $row) {
            $signaled[$row['itemtype'] . ':' . (int) $row['items_id']] = (string) ($row['last_success'] ?? '');
        }

        return $signaled;
    }

    /**
     * @return array{0: string, 1: int}
     */
    private static function splitKey(string $key): array
    {
        $position = strrpos($key, ':');

        return $position === false
            ? [$key, 0]
            : [substr($key, 0, $position), (int) substr($key, $position + 1)];
    }

    /**
     * @return list<int>
     */
    private static function allEntities(): array
    {
        global $DB;

        // Lecture directe : le cache des sous-entités de GLPI peut ignorer une entité toute neuve.
        $entities = [0];
        foreach ($DB->request(['SELECT' => ['id'], 'FROM' => 'glpi_entities']) as $row) {
            $entities[] = (int) $row['id'];
        }

        return array_values(array_unique($entities));
    }

    /**
     * Historique des envois borné à KEPT_DAYS jours ; les états (anti-répétition) ne sont pas concernés.
     */
    private static function prune(string $now): void
    {
        global $DB;

        $limit = date('Y-m-d H:i:s', (int) strtotime($now) - self::KEPT_DAYS * DAY_TIMESTAMP);
        $DB->delete(self::getTable(), ['date_creation' => ['<', $limit]]);
    }

    /**
     * Dernier envoi dans les entités de la session (bloc de réglage) : date et nombre d'actifs, null si aucun.
     *
     * @return array{date: string, assets: int}|null
     */
    public static function lastAlert(): ?array
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return null;
        }
        foreach (
            $DB->request([
                'SELECT' => ['date_creation', 'assets'],
                'FROM'   => self::getTable(),
                'WHERE'  => getEntitiesRestrictCriteria(self::getTable()),
                'ORDER'  => ['id DESC'],
                'LIMIT'  => 1,
            ]) as $row
        ) {
            $alert = new self();
            $alert->fields = $row;

            return ['date' => (string) $row['date_creation'], 'assets' => count($alert->assets())];
        }

        return null;
    }
}
