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

use Computer;
use CronTask;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\BackupAlert;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BackupProfiles;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use Html;
use Notification;
use Session;

/**
 * Issue #1637 : alerte quand une sauvegarde attendue n'arrive pas (onglet Parc, après les profils
 * de sauvegarde attendus). Interrupteur de l'action automatique « backupalert » ; les destinataires
 * se règlent dans la notification de GLPI, dont le lien est donné. Mêmes droits que les profils :
 * voir avec la rubrique Sécurité du parc et la lecture des ordinateurs, modifier la rubrique pour
 * enregistrer.
 */
final class BackupAlertBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-backup-alert-config';

    public static function canView(): bool
    {
        return BackupCoverage::canView();
    }

    public static function data(): array
    {
        global $CFG_GLPI;

        $task = new CronTask();
        $cron = $task->getFromDBByCrit(['itemtype' => BackupAlert::class, 'name' => BackupAlert::CRON_NAME])
            ? $task->fields : null;
        $last = BackupAlert::lastAlert();
        $notification = new Notification();
        $notificationId = (bool) Notification::canView()
            && $notification->getFromDBByCrit(['itemtype' => BackupAlert::class, 'event' => BackupAlert::EVENT])
            ? (int) $notification->getID() : 0;

        return [
            'backup_alert' => [
                'enabled'           => BackupAlert::isEnabled(),
                'task_label'        => BackupAlert::cronInfo(BackupAlert::CRON_NAME)['description'] ?? '',
                'can_manage'        => BackupCoverage::canManage(),
                'profiles'          => count(BackupProfiles::getProfiles()),
                'notifications_on'  => (bool) ($CFG_GLPI['use_notifications'] ?? false),
                'cron_last_run'     => $cron !== null && !empty($cron['lastrun'])
                    ? (string) Html::convDateTime((string) $cron['lastrun']) : '',
                'cron_url'          => $cron !== null && (bool) Session::haveRight('config', READ)
                    ? CronTask::getFormURLWithID((int) $cron['id']) : '',
                'notification_url'  => $notificationId > 0 ? Notification::getFormURLWithID($notificationId) : '',
                'last_date'         => $last !== null && $last['date'] !== ''
                    ? (string) Html::convDateTime($last['date']) : '',
                'last_assets'       => $last['assets'] ?? 0,
                'profiles_anchor'   => '#' . BackupProfilesBlock::ANCHOR,
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_backup_alert'])) {
            return false;
        }
        Session::checkRight(BackupCoverage::RIGHTNAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        $enabled = !empty($_POST['backup_alert_enabled']);
        if (BackupAlert::setEnabled($enabled)) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [BackupAlert::CONFIG_KEY => $enabled ? '1' : '0'],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Missing backup alert settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_backup_alert.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function tab(): string
    {
        return 'assets';
    }

    public static function after(): string
    {
        return 'BackupProfiles';
    }

    public static function order(): int
    {
        return 41;
    }
}
