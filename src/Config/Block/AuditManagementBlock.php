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

use GlpiPlugin\Grcmanager\Audit;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\AuditManagement;
use GlpiPlugin\Grcmanager\AuditProgramme;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use Html;
use Notification;
use Session;

/**
 * Issue #2013 : direction qui reçoit les rapports d'audit interne, après les réglages du programme
 * d'audit. Lecture avec le droit de lire les audits ; enregistrement avec celui de les modifier et celui
 * de modifier la configuration du plugin.
 */
final class AuditManagementBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-audit-management';

    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 41;
    }

    public static function after(): string
    {
        return 'AuditProgramme';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_audit_management.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return AuditProgramme::canView();
    }

    private static function canEdit(): bool
    {
        return (bool) AuditProgramme::canUpdate() && (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE);
    }

    public static function data(): array
    {
        $notification = new Notification();
        $found = $notification->getFromDBByCrit(['itemtype' => Audit::class, 'event' => AuditManagement::EVENT]);

        return ['audit_management' => [
            'groups'              => AuditManagement::ids('Group'),
            'users'               => AuditManagement::ids('User'),
            'can_edit'            => self::canEdit(),
            'notification_active' => $found && !empty($notification->fields['is_active']),
            'notification_url'    => $found && (bool) Notification::canView()
                ? Notification::getFormURLWithID($notification->getID())
                : '',
        ]];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_audit_management'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(AuditProgramme::RIGHTNAME, UPDATE);
        AuditManagement::save(
            (array) ($_POST['audit_management_groups'] ?? []),
            (array) ($_POST['audit_management_users'] ?? [])
        );
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => ['audit_management' => [
            'groups' => AuditManagement::ids('Group'),
            'users'  => AuditManagement::ids('User'),
        ]]]);
        Session::addMessageAfterRedirect(
            htmlescape(__('Management receiving the audit reports saved.', 'grcmanager'))
        );
        Html::redirect(ConfigTabs::url('controls', self::ANCHOR));
    }
}
