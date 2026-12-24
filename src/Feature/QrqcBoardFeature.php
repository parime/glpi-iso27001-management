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

use GlpiPlugin\Grcmanager\OccupationalRisk;
use GlpiPlugin\Grcmanager\QrqcBoard;

/**
 * Issue #1832 : tableau QRQC d'équipe, page de la rubrique « Santé et sécurité au travail
 * (ISO 45001) », et son aide « À quoi sert cette page ? ».
 */
final class QrqcBoardFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            OccupationalRisk::class => [
                QrqcBoard::class => [
                    'card_title'       => __('Team QRQC boards', 'grcmanager'),
                    'card_description' => __(
                        'A short weekly meeting of each team in front of one board: safety cross, actions and '
                            . 'their progress, fed by the existing registers.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'qrqcboard' => [
                'purpose'   => __(
                    'Gives each field team (production, logistics, maintenance, support) one board for its '
                        . 'short QRQC meeting: safety, then the open actions, week after week, without copying '
                        . 'data onto paper or into a separate file.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Create one board per team, for a GLPI group or a location. On the board, validate each '
                        . 'safe day in one click, and report an accident, a near miss or a dangerous situation: '
                        . 'it is recorded in the register of work accidents and incidents, without any name, '
                        . 'to be completed there. Follow the actions of the team (nonconformities) up to the '
                        . 'verification of their effectiveness. Nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 45001, clauses 5.4 (consultation and participation of workers) and 10.2 (incident, '
                        . 'nonconformity and corrective action)',
                    'grcmanager'
                ),
            ],
        ];
    }
}
