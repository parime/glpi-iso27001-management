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
 * Issue #1832 : page « Tableaux QRQC d'équipe » de la rubrique « Santé et sécurité au travail
 * (ISO 45001) » et aide de ses deux écrans (liste des tableaux, tableau d'une équipe), déclarées ici
 * plutôt que dans les listes centrales.
 */
final class QrqcFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            OccupationalRisk::class => [
                QrqcBoard::class => [
                    'card_title'       => __('Team QRQC boards', 'grcmanager'),
                    'card_description' => __(
                        'A short meeting of the team, every day or every week: safety, objectives, performance, '
                            . 'actions, from the data already recorded.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        $reference = __(
            'ISO 45001, clause 5.4 (consultation and participation of workers); ISO 9001, clauses 9.1 and 10.3 '
                . '(monitoring and continual improvement)',
            'grcmanager'
        );

        return [
            'qrqcboard'      => [
                'purpose'   => __(
                    'Gives each field team (production, logistics, maintenance, support) a board for its short '
                        . 'daily or weekly meeting: safety, objectives of the week, performance and actions, '
                        . 'without copying again what is already recorded elsewhere.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Create one board per team: its GLPI group, and the location or work unit used in the register '
                        . 'of accidents and incidents. Optionally choose the indicator followed every working day, '
                        . 'with its target. Then open the board with its button.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
            'qrqcboard.view' => [
                'purpose'   => __(
                    'The board of the team for the week, read aloud during the meeting: the safety cross of the '
                        . 'month, the objectives of the week, the indicator of each working day and the actions '
                        . 'still open.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Validate each safe day with one click, record an accident, a near miss or a dangerous '
                        . 'situation without any name, give up to three objectives, enter the value of the day '
                        . 'and follow the actions until their effectiveness is verified. Events go to the register '
                        . 'of accidents and incidents, actions are nonconformities: nothing is entered twice.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
        ];
    }
}
