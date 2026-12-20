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

use GlpiPlugin\Grcmanager\BackupProfiles;

/**
 * Issue #1646 : profils de sauvegarde attendus, montrés comme preuve sur la fiche de la mesure
 * A.8.13 (politique de sauvegarde), après le cadre de la couverture des sauvegardes.
 */
final class BackupProfilesFeature implements ControlEvidenceProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Expected backup profiles', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_backup_profiles_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return BackupProfiles::evidence($code);
    }
}
