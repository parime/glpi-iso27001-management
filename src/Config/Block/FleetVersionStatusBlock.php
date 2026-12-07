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

use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\ConfigTabs;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Cve\NvdConfig;
use GlpiPlugin\Grcmanager\Services\Cve\VersionCurrency;
use GlpiPlugin\Grcmanager\Services\Cve\VersionCurrencyRules;
use Html;
use Session;

/**
 * Issues #1350 et #1351 (partie de #1292) : statut des versions installées, versions de référence
 * de Google (Chrome) et de Microsoft (Edge) et délai de déploiement. Après les sources qui
 * affinent les vulnérabilités du parc.
 */
final class FleetVersionStatusBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-park-version-status';

    public static function tab(): string
    {
        return 'assets';
    }

    public static function after(): string
    {
        return 'FleetVulnerabilitySources';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_fleet_version_status.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'park_version_status' => VersionCurrency::settings() + [
                'max_delay'   => VersionCurrencyRules::MAX_DELAY_DAYS,
                'nvd_enabled' => NvdConfig::load()['enable_nvd_enrichment'],
                'last_check'  => VersionCurrency::status(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_park_version_status'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        $before = VersionCurrency::settings();
        $after = VersionCurrency::saveSettings([
            'vendor' => !empty($_POST['park_vendor_versions']),
            'delay'  => $_POST['park_update_delay_days'] ?? null,
        ]);
        if ($after !== $before) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [
                    VersionCurrency::CONFIG_VENDOR => $after['vendor'] ? 1 : 0,
                    VersionCurrency::CONFIG_DELAY  => $after['delay'],
                ],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Version status settings saved.', 'grcmanager')));
        Html::redirect(ConfigTabs::url('assets', self::ANCHOR));
    }
}
