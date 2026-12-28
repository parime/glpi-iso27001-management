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
use GlpiPlugin\Grcmanager\DataDisclosure;
use GlpiPlugin\Grcmanager\Install\Installer;
use GlpiPlugin\Grcmanager\Services\Privacy\DataDisclosureRules;
use Html;
use Session;

/**
 * Issue #1899 : durée de conservation du registre des communications de données. Lue par qui voit ce
 * registre, modifiée avec le droit de modifier la configuration et le registre.
 */
final class DataDisclosureRetentionBlock extends ConfigBlock
{
    public const ANCHOR = 'grc-data-disclosure-retention-config';

    public static function tab(): string
    {
        return 'people';
    }

    public static function order(): int
    {
        return 95;
    }

    public static function template(): string
    {
        return '@grcmanager/config/blocks/_data_disclosure_retention.html.twig';
    }

    public static function anchors(): array
    {
        return [self::ANCHOR];
    }

    public static function canView(): bool
    {
        return parent::canView() && DataDisclosure::canView();
    }

    public static function data(): array
    {
        return [
            'data_disclosure_retention' => [
                'years'    => DataDisclosure::retentionYears(),
                'max'      => DataDisclosureRules::MAX_RETENTION_YEARS,
                'can_edit' => (bool) Session::haveRight(Installer::RIGHT_NAME, UPDATE)
                    && DataDisclosure::canUpdate(),
            ],
        ];
    }

    public static function handle(): bool
    {
        if (!isset($_POST['update_data_disclosure_retention'])) {
            return false;
        }
        Session::checkRight(Installer::RIGHT_NAME, UPDATE);
        Session::checkRight(DataDisclosure::RIGHTNAME, UPDATE);

        if (DataDisclosure::saveRetention($_POST['data_disclosure_retention_years'] ?? 0)) {
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                'changes' => [DataDisclosure::RETENTION_KEY => DataDisclosure::retentionYears()],
            ]);
        }
        Session::addMessageAfterRedirect(htmlescape(__('Retention period saved.', 'grcmanager')));
        Html::redirect(ConfigTabs::url('people', self::ANCHOR));
    }
}
