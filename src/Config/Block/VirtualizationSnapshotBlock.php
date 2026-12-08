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
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationConfig;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;
use GlpiPlugin\Grcmanager\Virtualization;
use Session;

/**
 * Issue #840 : âge maximal d'un instantané de VM (onglet Parc), au-delà duquel l'instantané est
 * signalé. Droits : lecture du plugin et des ordinateurs pour voir, modification du plugin pour
 * enregistrer.
 */
final class VirtualizationSnapshotBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-virtualization-snapshots-config';

    public static function tab(): string
    {
        return 'assets';
    }

    public static function order(): int
    {
        return 45;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_virtualization_snapshots.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return Virtualization::canView();
    }

    public static function data(): array
    {
        return [
            'virtualization_snapshots' => [
                'settings'  => VirtualizationConfig::settings(),
                'max_days'  => Rules::MAX_SNAPSHOT_DAYS,
                'page_path' => AssetSecurity::menuPath(Virtualization::getTypeName(2)),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['save_virtualization_settings'])) {
            return false;
        }
        Session::checkRight(Virtualization::RIGHTNAME, UPDATE);
        Session::checkRight(Computer::$rightname, READ);
        $before = VirtualizationConfig::settings();
        $after = VirtualizationConfig::saveSettings([
            'snapshot_days' => $_POST['virtualization_snapshot_days'] ?? '',
        ]);
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [VirtualizationConfig::SETTINGS_KEY => $after],
            ]);
        }
        Virtualization::reset();
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
