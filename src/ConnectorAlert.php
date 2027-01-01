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
use GlpiPlugin\Grcmanager\Install\ConnectorAlertTables as Tables;
use NotificationEvent;
use Session;

/**
 * Notification au premier échec de la lecture automatique d'un connecteur, puis à son retour à la normale : un
 * message par panne, jamais un par passage. Les dossiers surveillés des rapports de tests d'intrusion ont déjà
 * leur propre notification (ScanFolder) et ne sont pas suivis ici.
 *
 * - Rien n'est appelé : l'action automatique « connectoralert » relit les bilans que chaque connecteur garde
 *   (ConnectorHealth::automaticReadings()).
 * - Une ligne par connecteur en panne ou déjà signalé ; « is_failing » : panne signalée, pas encore finie. Une
 *   ligne n'est écrite que si la notification est active : une panne en cours est signalée dès qu'on l'active.
 * - Un connecteur retiré, ou dont la lecture automatique est arrêtée, est oublié sans message.
 * - Droits : contrôlés pour chaque destinataire (NotificationTargetConnectorAlert), ceux de la page du
 *   connecteur dans son entité. Un connecteur sans entité est signalé dans l'entité racine.
 *
 * Activation : interrupteur de l'onglet Connecteurs, que suit l'action automatique (désactivée par défaut).
 */
class ConnectorAlert extends CommonDBTM
{
    public const EVENT_FAILURE = 'connector_failure';
    public const EVENT_RECOVERED = 'connector_recovered';
    public const CRON_NAME = 'connectoralert';
    public const CONFIG_KEY = 'connector_alert_enabled';

    public static function getTable($classname = null)
    {
        return Tables::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Connector failure alert', 'Connector failure alerts', $nb, 'grcmanager');
    }

    // ------------------------------------------------------------------ Réglage.

    public static function isEnabled(): bool
    {
        $values = Config::getConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::CONFIG_KEY]);

        return (string) ($values[self::CONFIG_KEY] ?? '0') === '1';
    }

    /**
     * Enregistre l'interrupteur et aligne l'action automatique. À l'arrêt, les pannes signalées sont oubliées :
     * celles qui durent encore seront signalées à la réactivation.
     *
     * @return bool true si la valeur a changé
     */
    public static function setEnabled(bool $enabled): bool
    {
        global $DB;

        $changed = self::isEnabled() !== $enabled;
        Config::setConfigurationValues(AuditTeam::CONFIG_CONTEXT, [self::CONFIG_KEY => $enabled ? '1' : '0']);
        if (!$enabled) {
            $DB->delete(Tables::TABLE, ['id' => ['>', 0]]);
        }
        $task = new CronTask();
        if ($task->getFromDBbyName(self::class, self::CRON_NAME)) {
            $disabled = (int) $task->fields['state'] === CronTask::STATE_DISABLE;
            if ($enabled === $disabled) {
                $task->update([
                    'id'    => $task->getID(),
                    'state' => $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE,
                ]);
            }
        }

        return $changed;
    }

    // ------------------------------------------------------------------ Action automatique.

    /**
     * @return array{description: string}|array{}
     */
    public static function cronInfo($name)
    {
        return $name === self::CRON_NAME
            ? ['description' => __('Connectors: warns once when an automatic reading fails', 'grcmanager')]
            : [];
    }

    public static function cronConnectoralert(CronTask $task): int
    {
        if (!self::isEnabled()) {
            return 0;
        }
        $result = self::checkReadings();
        $count = count($result['failed']) + count($result['recovered']);
        foreach ($result['failed'] as $name) {
            $task->log(sprintf(__('%1$s: %2$s', 'grcmanager'), $name, __('Failure', 'grcmanager')));
        }
        foreach ($result['recovered'] as $name) {
            $task->log(sprintf(__('%1$s: %2$s', 'grcmanager'), $name, __('Success', 'grcmanager')));
        }
        $task->addVolume($count);

        return $count > 0 ? 1 : 0;
    }

    /**
     * Compare les bilans aux pannes déjà signalées et envoie les messages dus.
     *
     * @return array{failed: list<string>, recovered: list<string>} noms des connecteurs signalés
     */
    public static function checkReadings(): array
    {
        global $DB;

        $done = ['failed' => [], 'recovered' => []];
        if (!$DB->tableExists(Tables::TABLE)) {
            return $done;
        }
        $known = [];
        foreach ($DB->request(['FROM' => Tables::TABLE]) as $line) {
            $known[(string) $line['source_key']] = $line;
        }
        $readings = ConnectorHealth::automaticReadings();
        foreach (array_diff(array_map('strval', array_keys($known)), array_keys($readings)) as $gone) {
            $DB->delete(Tables::TABLE, ['source_key' => $gone]);
        }
        $now = Session::getCurrentTime() ?? date('Y-m-d H:i:s');
        foreach ($readings as $key => $reading) {
            $line = $known[$key] ?? null;
            $failing = (int) ($line['is_failing'] ?? 0) === 1;
            $values = [
                'entities_id'  => $reading['entity'] ?? 0,
                'source_key'   => $key,
                'source_group' => $reading['group'],
                'name'         => $reading['name'],
            ];
            if ($reading['state'] === ConnectorHealth::STATE_ERROR && !$failing) {
                if (!NotificationSupport::isActive(self::class, self::EVENT_FAILURE)) {
                    continue;
                }
                $values += [
                    'is_failing'   => 1,
                    'reasons'      => implode("\n", $reading['reasons']),
                    'date_failure' => $now,
                    'date_success' => $reading['success'] !== '' ? $reading['success'] : null,
                    'date_recovery' => null,
                ];
                self::store($line, $values, self::EVENT_FAILURE);
                $done['failed'][] = $reading['name'];
            } elseif ($reading['state'] === ConnectorHealth::STATE_OK && $failing) {
                $values += ['is_failing' => 0, 'date_recovery' => $now];
                self::store($line, $values, self::EVENT_RECOVERED);
                $done['recovered'][] = $reading['name'];
            }
        }

        return $done;
    }

    /**
     * L'état est écrit avant l'envoi : un passage interrompu ne répète pas le message.
     *
     * @param array<string, mixed>|null $line
     * @param array<string, mixed> $values
     */
    private static function store(?array $line, array $values, string $event): void
    {
        $alert = new self();
        $saved = $line === null
            ? (int) $alert->add($values) > 0
            : $alert->update(['id' => (int) $line['id']] + $values);
        if ($saved && $alert->getFromDB((int) $alert->getID())) {
            NotificationEvent::raiseEvent($event, $alert);
        }
    }

    /** Pannes signalées et pas encore finies, par clé de connecteur => date du message. @return array<string, string> */
    public static function ongoing(): array
    {
        global $DB;

        $dates = [];
        if ($DB->tableExists(Tables::TABLE)) {
            foreach ($DB->request(['FROM' => Tables::TABLE, 'WHERE' => ['is_failing' => 1]]) as $line) {
                $dates[(string) $line['source_key']] = (string) $line['date_failure'];
            }
        }

        return $dates;
    }
}
