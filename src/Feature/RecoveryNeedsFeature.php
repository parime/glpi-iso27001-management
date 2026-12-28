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

use GlpiPlugin\Grcmanager\RecoveryNeeds;

/**
 * Issue #1896 : besoins de reprise des processus métier : aide de l'onglet « Ressources de reprise »
 * et cadre de preuve de la mesure A.5.30.
 */
final class RecoveryNeedsFeature implements PageHelpProvider, ControlEvidenceProvider
{
    public static function pageHelp(): array
    {
        return [
            'recoveryneeds' => [
                'purpose'   => __(
                    'What the process must still be able to do during a disruption (minimum business continuity '
                        . 'objective, MBCO), step by step, and what it needs to restart: people, teams, fallback '
                        . 'site, items, suppliers and documents.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each step, give the share of the usual activity to restore and the minimum staff. Then '
                        . 'list the resources and the step from which each one is needed. Inconsistencies are '
                        . 'shown, never corrected for you.',
                    'grcmanager'
                ),
                'reference' => __('ISO 22301, clauses 8.2.2 and 8.3; ISO/IEC 27001, control A.5.30', 'grcmanager'),
            ],
        ];
    }

    public static function controlEvidenceTitle(): string
    {
        return __('Minimum activity levels and recovery resources', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_recovery_needs_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return RecoveryNeeds::evidence($code);
    }
}
