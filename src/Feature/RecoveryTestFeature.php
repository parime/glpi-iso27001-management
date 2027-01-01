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

use GlpiPlugin\Grcmanager\Services\Dashboard\SecuredDashboardCards;

/**
 * Issue #834 : carte « dernier test de reprise au-delà du RPO », à côté de celle du RTO. Proposée dans le
 * catalogue des cartes, sans être ajoutée aux tableaux de bord existants.
 */
final class RecoveryTestFeature implements DashboardCardsProvider
{
    public static function dashboardCards(): array
    {
        return [
            'grcmanager_business_processes_recovery_above_rpo' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Business processes whose last recovery test exceeded the RPO', 'grcmanager'),
                'provider'   => SecuredDashboardCards::class . '::businessProcessesRecoveryAboveRpoCount',
                'after'      => 'grcmanager_business_processes_recovery_above_rto',
            ],
        ];
    }
}
