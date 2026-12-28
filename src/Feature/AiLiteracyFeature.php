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

use GlpiPlugin\Grcmanager\AiSystemLiteracy;

/**
 * Issue #1891 : formation des utilisateurs de chaque système d'IA (AI Act, article 4). Cadre de preuve
 * de la mesure A.6.3, à laquelle le plugin relie l'article 4 et le groupe A.4 d'ISO/IEC 42001, et carte
 * du tableau de bord. Des nombres seulement, refusés par AiSystemLiteracy sans droit sur le registre.
 */
final class AiLiteracyFeature implements ControlEvidenceProvider, DashboardCardsProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Training of AI system users', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_ai_literacy_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return AiSystemLiteracy::evidence($code);
    }

    public static function dashboardCards(): array
    {
        return [
            'grcmanager_ai_literacy' => [
                'widgettype' => ['multipleNumber', 'pie', 'donut', 'bar', 'hbar'],
                'label'      => __('Training of AI system users', 'grcmanager'),
                'provider'   => AiSystemLiteracy::class . '::statusCard',
                'after'      => 'grcmanager_ai_systems_not_approved',
            ],
        ];
    }
}
