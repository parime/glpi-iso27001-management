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

use GlpiPlugin\Grcmanager\CodeSecurity;

/**
 * Issue #1447 : analyses d'infrastructure as code importées (Checkov, KICS, Trivy, SARIF), affichées
 * avec la sécurité du code. Cadre de preuve des mesures A.8.9, A.8.27 et A.8.32, déclaré ici plutôt
 * que dans les listes communes (voir FeatureRegistry).
 */
final class IacScanFeature implements ControlEvidenceProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Infrastructure as code analyses (Checkov, KICS, Trivy)', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_iac_scan_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return CodeSecurity::iacEvidence($code);
    }
}
