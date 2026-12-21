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

use GlpiPlugin\Grcmanager\ThreatModel;

/**
 * Issue #1688 : analyse des menaces (STRIDE) des applications développées en interne, en onglet de
 * l'application. Cadre de preuve des mesures A.8.25 à A.8.27, déclaré ici plutôt que dans les listes
 * communes (voir FeatureRegistry).
 */
final class ThreatModelFeature implements ControlEvidenceProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Threat analysis of the applications (STRIDE)', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_threat_model_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return ThreatModel::controlEvidence($code);
    }
}
