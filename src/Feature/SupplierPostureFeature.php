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

use GlpiPlugin\Grcmanager\SupplierPosture;

/**
 * Issue #875 : posture externe passive des fournisseurs. Preuve sur les mesures A.5.19 à A.5.22
 * (relations, accords, chaîne d'approvisionnement et suivi des services des fournisseurs).
 */
final class SupplierPostureFeature implements ControlEvidenceProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('External posture of suppliers', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_supplier_posture_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return SupplierPosture::evidence($code);
    }
}
