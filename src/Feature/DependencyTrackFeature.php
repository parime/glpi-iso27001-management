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

use GlpiPlugin\Grcmanager\DependencyTrack;
use GlpiPlugin\Grcmanager\SectionRights;
use GlpiPlugin\Grcmanager\Services\Risk\KriRules;

/**
 * Issue #1442 : cadre de preuve du connecteur Dependency-Track sur les mesures A.8.28 (codage
 * sécurisé) et A.8.30 (développement externalisé), source de KRI et carte du tableau de bord (constats
 * critiques ou élevés ouverts), déclarés ici (voir FeatureRegistry). Lecture des
 * données déjà lues : aucun appel à Dependency-Track à l'affichage.
 */
final class DependencyTrackFeature implements
    ControlEvidenceProvider,
    DashboardCardsProvider,
    RiskIndicatorSourcesProvider
{
    public static function dashboardCards(): array
    {
        if (!DependencyTrack::hasProjects()) {
            return [];
        }

        return [
            'grcmanager_dependencytrack_severe' => [
                'widgettype' => ['bigNumber'],
                'label'      => DependencyTrack::severeFindingsLabel(),
                'provider'   => DependencyTrack::class . '::severeFindingsCard',
                'after'      => 'grcmanager_vulnerability_remediation_trend',
            ],
        ];
    }

    public static function riskIndicatorSources(): array
    {
        return [
            'dependencytrack_severe' => [
                'label'     => DependencyTrack::severeFindingsLabel(),
                'unit'      => '',
                'direction' => KriRules::HIGHER_IS_WORSE,
                'rights'    => ['appliance' => READ, SectionRights::ASSET => READ],
                'global'    => false,
                'compute'   => [DependencyTrack::class, 'severeFindings'],
                'after'     => 'codesecurity_overdue',
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Software composition analysis (Dependency-Track)', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_dependency_track_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        try {
            return DependencyTrack::evidence($code);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
