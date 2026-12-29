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

use GlpiPlugin\Grcmanager\ProjectSecurityEvidence;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;
use Project;

/**
 * Issue #1868 : sécurité dans les projets GLPI. Cartes du tableau de bord, source de KRI et cadre de
 * preuve de la mesure A.5.8 (voir FeatureRegistry). L'écran est un onglet de la fiche Projet : aucune
 * entrée de menu.
 */
final class ProjectSecurityFeature implements
    DashboardCardsProvider,
    RiskIndicatorSourcesProvider,
    ControlEvidenceProvider
{
    public static function dashboardCards(): array
    {
        return [
            'grcmanager_project_security_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Projects qualified for security (%)', 'grcmanager'),
                'provider'   => ProjectSecurityEvidence::class . '::rateCard',
            ],
            'grcmanager_project_security_missing' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Projects finished without security sign-off', 'grcmanager'),
                'provider'   => ProjectSecurityEvidence::class . '::missingCard',
            ],
        ];
    }

    public static function riskIndicatorSources(): array
    {
        return [
            'projects_without_signoff' => [
                'label'     => __('Projects finished without security sign-off', 'grcmanager'),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => ['project' => Project::READALL],
                'global'    => false,
                'compute'   => [ProjectSecurityEvidence::class, 'missingCount'],
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Security in projects', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_project_security_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return ProjectSecurityEvidence::evidence($code);
    }
}
