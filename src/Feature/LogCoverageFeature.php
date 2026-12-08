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

namespace GlpiPlugin\Grcmanager\Feature;

use GlpiPlugin\Grcmanager\LogCoverage;

/**
 * Issue #924 : couverture de la journalisation (#853), carte du tableau de bord « actifs critiques
 * sans journalisation », déclarée ici plutôt que dans les listes communes (voir FeatureRegistry).
 */
final class LogCoverageFeature implements DashboardCardsProvider
{
    public static function dashboardCards(): array
    {
        return [
            // Après les actifs critiques non supervisés (#945) : les deux écarts de A.8.16 côte à côte.
            'grcmanager_log_critical_without_logs' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Critical assets without logging', 'grcmanager'),
                'provider'   => LogCoverage::class . '::criticalWithoutLogsCard',
                'after'      => 'grcmanager_nms_unmonitored_critical',
            ],
        ];
    }
}
