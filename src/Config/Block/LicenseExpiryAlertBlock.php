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
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\LicenseExpiryAlert;
use GlpiPlugin\Grcmanager\Services\License\LicenseInventory;
use GlpiPlugin\Grcmanager\SoftwareLicenseCompliance;
use Html;
use Notification;
use Session;

/**
 * Issue #2007 : interrupteur de l'alerte des licences logicielles arrivant à échéance (onglet Parc,
 * après les éditeurs surveillés, dont le bloc porte l'horizon d'alerte). Mêmes droits que ce bloc.
 */
final class LicenseExpiryAlertBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-license-expiry-alert';

    public static function tab(): string
    {
        return 'assets';
    }

    public static function order(): int
    {
        return 51;
    }

    public static function after(): string
    {
        return 'LicenseWatch';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_license_expiry_alert.html.twig';
    }

    public static function canView(): bool
    {
        return SoftwareLicenseCompliance::canView();
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        global $CFG_GLPI;

        $task = LicenseExpiryAlert::cronTask();
        $lastRun = (string) ($task->fields['lastrun'] ?? '');
        $notification = new Notification();
        $event = ['itemtype' => LicenseExpiryAlert::class, 'event' => LicenseExpiryAlert::EVENT];

        return ['license_alert' => [
            'enabled'          => LicenseExpiryAlert::isEnabled(),
            'task_label'       => LicenseExpiryAlert::cronInfo(LicenseExpiryAlert::CRON_NAME)['description'] ?? '',
            'can_manage'       => SoftwareLicenseCompliance::canConfigure(),
            'expiring_days'    => LicenseInventory::settings()['expiring_days'],
            'watch_anchor'     => '#' . LicenseWatchBlock::ANCHOR,
            'notifications_on' => (bool) ($CFG_GLPI['use_notifications'] ?? false),
            'last_run'         => $lastRun !== '' ? (string) Html::convDateTime($lastRun) : '',
            'cron_url'         => $task !== null && (bool) Session::haveRight('config', READ)
                ? CronTask::getFormURLWithID($task->getID()) : '',
            'notification_url' => (bool) Notification::canView() && $notification->getFromDBByCrit($event)
                ? Notification::getFormURLWithID($notification->getID()) : '',
        ]];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_license_expiry_alert'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        if (!SoftwareLicenseCompliance::canView()) {
            throw new \Glpi\Exception\Http\AccessDeniedHttpException();
        }
        $enabled = !empty($_POST['license_expiry_alert_enabled']);
        if (LicenseExpiryAlert::setEnabled($enabled)) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [LicenseExpiryAlert::CONFIG_KEY => $enabled ? '1' : '0'],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('License expiration alert saved.', 'grcmanager')));
        Html::redirect(ConfigTabs::url('assets', self::ANCHOR));
    }
}
