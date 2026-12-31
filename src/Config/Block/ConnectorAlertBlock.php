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

namespace GlpiPlugin\Grcmanager\Config\Block;

use CronTask;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\ConnectorAlert;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\NotificationSupport;
use Notification;
use Session;

/**
 * Onglet Connecteurs, sous l'état des connecteurs : interrupteur de la notification au premier échec d'une
 * lecture automatique. Destinataires et modèles : dans les notifications de GLPI, dont les liens sont donnés.
 */
final class ConnectorAlertBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-connector-alert';

    public static function tab(): string
    {
        return 'connectors';
    }

    public static function after(): string
    {
        return 'ConnectorHealth';
    }

    public static function order(): int
    {
        return 2;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_connector_alert.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        global $CFG_GLPI;

        $links = [];
        if (Notification::canView()) {
            foreach (
                [
                    ConnectorAlert::EVENT_FAILURE   => __('Failure', 'grcmanager'),
                    ConnectorAlert::EVENT_RECOVERED => __('Reading restored', 'grcmanager'),
                ] as $event => $label
            ) {
                $notification = new Notification();
                $found = $notification->getFromDBByCrit(['itemtype' => ConnectorAlert::class, 'event' => $event]);
                if ($found) {
                    $links[] = [
                        'label' => $label, 'url' => Notification::getFormURLWithID((int) $notification->getID()),
                    ];
                }
            }
        }
        $task = new CronTask();

        return ['connector_alert' => [
            'enabled'          => ConnectorAlert::isEnabled(),
            'notifications_on' => !empty($CFG_GLPI['use_notifications']),
            'active'           => NotificationSupport::isActive(ConnectorAlert::class, ConnectorAlert::EVENT_FAILURE),
            'has_group'        => AuditTeam::getCisoGroupId() > 0,
            'links'            => $links,
            'cron_url'         => (bool) Session::haveRight('config', READ)
                && $task->getFromDBbyName(ConnectorAlert::class, ConnectorAlert::CRON_NAME)
                ? CronTask::getFormURLWithID((int) $task->getID()) : '',
        ]];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_connector_alert'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $enabled = !empty($_POST['connector_alert_enabled']);
        if (ConnectorAlert::setEnabled($enabled)) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [ConnectorAlert::CONFIG_KEY => $enabled ? '1' : '0'],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Connector failure alert settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
