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

use GlpiPlugin\Grcmanager\RiskResidualSuggestion;

/**
 * Issue #1444 : carte du tableau de bord « risques jugés acceptables avec une mesure en échec »,
 * placée après celles de l'efficacité du traitement (#1182). Son fournisseur refuse lui-même
 * sans la lecture du registre des risques (RiskResidualSuggestion::alertingRiskIds()).
 */
final class RiskResidualSuggestionFeature implements DashboardCardsProvider
{
    public static function dashboardCards(): array
    {
        return [
            'grcmanager_risks_failing_control' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Acceptable risks with a failing control', 'grcmanager'),
                'provider'   => RiskResidualSuggestion::class . '::failingControlCard',
                'after'      => 'grcmanager_risks_pending_review',
            ],
        ];
    }
}
