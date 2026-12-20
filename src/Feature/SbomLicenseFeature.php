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

use GlpiPlugin\Grcmanager\SbomLicense;

/**
 * Issue #1446 : encadré des licences des composants des SBOM sur la mesure A.5.32 (droits de
 * propriété intellectuelle).
 */
final class SbomLicenseFeature implements ControlEvidenceProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Licences of SBOM components', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_sbom_license_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return SbomLicense::evidence($code);
    }
}
