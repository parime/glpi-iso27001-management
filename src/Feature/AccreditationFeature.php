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

use GlpiPlugin\Grcmanager\Accreditation;
use GlpiPlugin\Grcmanager\AiSystem;
use GlpiPlugin\Grcmanager\FrameworkAssessment;
use GlpiPlugin\Grcmanager\Referentials;

/**
 * Issue #547 : homologations de sécurité (RGS, PSSIE). Sous-page de la rubrique « Réglementations »
 * (classe parente Referentials), dans l'onglet « Évaluations », et aide de la page. Le dossier
 * lui-même s'ouvre aussi depuis l'onglet « Homologation » de l'application de GLPI.
 */
final class AccreditationFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            Referentials::class => [
                Accreditation::class => [
                    'after'            => AiSystem::class,
                    'tab_group'        => FrameworkAssessment::tabGroup(),
                    'tab_group_icon'   => FrameworkAssessment::getIcon(),
                    'card_title'       => Accreditation::getTypeName(2),
                    'card_description' => __(
                        'The formal decision to put an information system into service knowing its residual '
                            . 'risks (RGS, PSSIE): dossier, signature and renewal.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'accreditation' => [
                'purpose'   => __(
                    'Lists the security accreditations of your information systems: accredited, awaiting a '
                        . 'decision, expiring soon or expired. An accreditation is the decision, by a manager, to '
                        . 'put a system into service after reading its risk analysis, its security measures, its '
                        . 'accepted residual risks and its waivers.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open a dossier from the Accreditation tab of the appliance (Management > Appliances), choose '
                        . 'the EBIOS RM study or the risks, check the contents and the PDF, then submit it to the '
                        . 'authority, who signs the decision. A renewal ticket is opened before the expiry date.',
                    'grcmanager'
                ),
                'reference' => __(
                    'RGS (decree 2010-112), PSSIE (circular 5725/SG), ANSSI accreditation guide; ISO/IEC 27001 '
                        . 'clauses 6.1.3 and 8.3',
                    'grcmanager'
                ),
            ],
        ];
    }
}
