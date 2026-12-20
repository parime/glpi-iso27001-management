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

use Dropdown;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\AuditTeam;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use Group;
use Session;

/**
 * Issue #140 : groupe RSSI des audits internes. Issue #1054 : le groupe se choisit dans le bloc
 * « Rôles du SMSI » (onglet Personnes et politiques) ; ce bloc rappelle le groupe et y mène.
 * Issue #1671 : quand le rôle RSSI n'y est pas proposé (ISO 27001 inactive), le groupe se choisit
 * ici même, sur la même clé de configuration.
 */
final class AuditTeamBlock extends ConfigBlock
{
    public static function tab(): string
    {
        return 'controls';
    }

    public static function order(): int
    {
        return 10;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_audit_team.html.twig';
    }

    public const ANCHOR = 'grc-audit-config';

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        $groupsId = AuditTeam::getCisoGroupId();

        return [
            'ciso_groups_id'  => $groupsId,
            'ciso_group_name' => $groupsId > 0 ? (string) Dropdown::getDropdownName(Group::getTable(), $groupsId) : '',
            'isms_roles_url'  => ConfigTabs::anchorUrl(IsmsRolesBlock::ANCHOR),
            'group_in_isms_roles' => AuditTeam::groupChosenInIsmsRoles(),
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_audit_access_group'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);

        if (AuditTeam::saveGroupFromAuditBlock($_POST[AuditTeam::CISO_GROUP_KEY] ?? 0)) {
            $changes = [AuditTeam::CISO_GROUP_KEY => true];
            AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $changes]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
