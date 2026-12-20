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
use GlpiPlugin\Grcmanager\AssetSecurity;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\BackupProfiles;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Services\Backup\BackupProfileRules as Rules;
use Session;

/**
 * Issue #1646 : profils de sauvegarde attendus par type d'actif (onglet Parc, après les réglages de
 * la couverture des sauvegardes). Mêmes droits que ces réglages.
 */
final class BackupProfilesBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-backup-profiles-config';

    public static function tab(): string
    {
        return 'assets';
    }

    public static function order(): int
    {
        return 40;
    }

    public static function after(): string
    {
        return 'BackupSettings';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_backup_profiles.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return BackupCoverage::canView();
    }

    public static function data(): array
    {
        $types = BackupProfiles::computerTypes();
        $profiles = BackupProfiles::getProfiles();

        return [
            'backup_profiles' => [
                'profiles'     => $profiles,
                'described'    => array_map(
                    static fn (array $profile): array => BackupProfiles::describe($profile, $types),
                    $profiles
                ),
                'targets'      => BackupProfiles::targetLabels(),
                'types'        => $types,
                'can_manage'   => BackupCoverage::canManage(),
                'can_add'      => count($profiles) < Rules::MAX_PROFILES,
                'max_age'      => Rules::MAX_AGE_HOURS,
                'max_restore'  => Rules::MAX_RESTORE_MONTHS,
                'max_retention' => Rules::MAX_RETENTION_DAYS,
                'max_copies'   => Rules::MAX_COPIES,
                'max_name'     => Rules::MAX_NAME,
                'default_age'  => Rules::DEFAULT_MAX_AGE_HOURS,
                'page_path'    => AssetSecurity::menuPath(BackupCoverage::getTypeName(2)),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_backup_profiles'])) {
            return false;
        }
        Session::checkRight(BackupCoverage::RIGHTNAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        $before = BackupProfiles::getProfiles();
        $submitted = $_POST['backup_profiles'] ?? [];
        $after = BackupProfiles::setProfiles(is_array($submitted) ? $submitted : []);
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [BackupProfiles::CONFIG_KEY => $after],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Backup profiles saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
