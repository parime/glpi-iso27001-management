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

use GlpiPlugin\Grcmanager\AccessReviewContainerAccount;

/**
 * Issue #1269 : preuve de la revue des comptes des plateformes de conteneurs (Portainer,
 * Kubernetes) sur les mesures A.5.18 et A.8.2, déclarée ici plutôt que dans les listes communes
 * (voir FeatureRegistry).
 */
final class ContainerAccessReviewFeature implements ControlEvidenceProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Review of the container platform accounts', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_container_access_review_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return AccessReviewContainerAccount::evidence($code);
    }
}
