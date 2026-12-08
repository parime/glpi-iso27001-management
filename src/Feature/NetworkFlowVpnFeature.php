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

use GlpiPlugin\Grcmanager\NetworkFlowVpn;

/**
 * Issue #832 : VPN de la matrice des flux. Cadre de preuve des mesures A.8.24 (cryptographie) et
 * A.8.21 (sécurité des services réseau) sur la fiche de la mesure, déclaré ici plutôt que dans
 * Control.php : VPN décrits, paramètres renseignés, écarts à la politique de cryptographie, VPN
 * d'accès à distance sans MFA.
 */
final class NetworkFlowVpnFeature implements ControlEvidenceProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('VPN cryptography', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_network_flow_vpn_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return NetworkFlowVpn::evidence($code);
    }
}
