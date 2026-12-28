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

use GlpiPlugin\Grcmanager\CgaAuditEvidence;

/**
 * Issue #1908 : preuve tirée du dernier audit de configuration de GLPI fait par le plugin
 * Configuration GLPI Auto, sur les mesures réglées dans l'onglet Connecteurs.
 */
final class CgaAuditFeature implements ControlEvidenceProvider
{
    public static function controlEvidenceTitle(): string
    {
        return CgaAuditEvidence::title();
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_cga_audit_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return CgaAuditEvidence::evidence($code);
    }
}
