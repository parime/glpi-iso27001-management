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

use GlpiPlugin\Grcmanager\ComplianceObligation;
use GlpiPlugin\Grcmanager\ContextItem;
use GlpiPlugin\Grcmanager\TrustCenter;

/**
 * Issue #874 : page de confiance. Onglet « Page de confiance » de la rubrique « Organisation du
 * SMSI » (gouvernance), affiché seulement quand la page est activée dans la configuration du
 * plugin (onglet Général). Aide de la page d'exploitation.
 */
final class TrustCenterFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            ContextItem::class => [
                TrustCenter::class => [
                    'after'  => ComplianceObligation::class,
                    'active' => TrustCenter::isEnabled(),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'trustcenter' => [
                'purpose'   => __(
                    'Chooses, one by one, what your customers and prospects can read on the public trust center '
                        . 'page: certificates, summary of the statement of applicability, approved policies, '
                        . 'validated answers of the questionnaire library and documents. Elements reserved for '
                        . 'a non-disclosure agreement are only opened with a personal access link.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Add the elements, check that each one is marked "Public" or "Under NDA", then publish them: a '
                        . 'new element is never published. Give an access link to each customer who signed a '
                        . 'non-disclosure agreement, revoke it when it is no longer needed and check the '
                        . 'consultations.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clause 4.2 and control A.5.14', 'grcmanager'),
            ],
        ];
    }
}
