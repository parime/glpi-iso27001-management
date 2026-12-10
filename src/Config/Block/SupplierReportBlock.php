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

use GlpiPlugin\Grcmanager\Config\ConfigBlock;
use GlpiPlugin\Grcmanager\Config\MovedSettings;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\SupplierReport;
use Session;

/**
 * Issue #1445 : signalement de risques et d'incidents par les fournisseurs (désactivé par défaut),
 * juste après le lien sécurisé des questionnaires dont il reprend les protections.
 */
final class SupplierReportBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-supplier-report-config';

    public static function tab(): string
    {
        return 'general';
    }

    public static function order(): int
    {
        return 41;
    }

    public static function after(): string
    {
        return 'SupplierPortal';
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_supplier_report.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function data(): array
    {
        return [
            'supplier_report' => [
                'enabled'   => SupplierReport::isEnabled(),
                'queue_url' => SupplierReport::getSearchURL(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_supplier_report_config'])) {
            return false;
        }
        // Réglage global qui ouvre une page publique : droit de configuration de GLPI exigé en plus
        // du droit du plugin, comme pour le lien des questionnaires (SupplierPortalBlock).
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight('config', UPDATE);
        SupplierReport::setEnabled(!empty($_POST['supplier_report_enabled']));
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved.', 'grcmanager')));
        MovedSettings::redirect(self::ANCHOR);

        return true;
    }
}
