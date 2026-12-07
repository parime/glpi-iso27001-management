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

use GlpiPlugin\Grcmanager\RiskFinancialEstimate;

/**
 * Issue #541 : estimation financière des risques. Cartes « Exposition annuelle estimée par
 * catégorie de risque », avant puis après traitement, juste après la perte annuelle attendue
 * d'après l'historique (#1183). Leur fournisseur ne renvoie rien sans la lecture du registre des
 * risques ni si l'estimation est désactivée (RiskFinancialEstimate::exposureByCategory()).
 */
final class RiskFinancialEstimateFeature implements DashboardCardsProvider
{
    public static function dashboardCards(): array
    {
        return [
            'grcmanager_estimated_exposure_before_treatment' => [
                'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
                'label'      => __('Estimated annual exposure by risk category, before treatment', 'grcmanager'),
                'provider'   => RiskFinancialEstimate::class . '::exposureBeforeCard',
                // Fonctionnalités lues par ordre alphabétique : LossEventFeature, qui déclare la
                // carte citée, passe avant celle-ci.
                'after'      => 'grcmanager_annual_loss_expectancy_by_category',
            ],
            'grcmanager_estimated_exposure_after_treatment' => [
                'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
                'label'      => __('Estimated annual exposure by risk category, after treatment', 'grcmanager'),
                'provider'   => RiskFinancialEstimate::class . '::exposureAfterCard',
                'after'      => 'grcmanager_estimated_exposure_before_treatment',
            ],
        ];
    }
}
