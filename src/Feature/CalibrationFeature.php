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

/**
 * Issue #1507 (lot 4) : équipements de surveillance et de mesure (ISO 9001, 7.1.5). Aide de la page
 * de la rubrique « Qualité (ISO 9001) », déclarée ici plutôt que dans PageHelp.
 */
final class CalibrationFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'calibrationplan' => [
                'purpose'   => __(
                    'Lists the measuring equipment of your entities with the due date of its next calibration or '
                        . 'verification: overdue, due soon, up to date. An asset of the inventory becomes measuring '
                        . 'equipment when it has a calibration plan, set on its Calibration tab.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Open the Calibration tab of a peripheral, network device, computer or passive equipment, set '
                        . 'the periodicity and the alert delay, then record each calibration with its result and '
                        . 'certificate (a document of the asset). A result not conforming offers to create a '
                        . 'nonconformity. The automatic task warns the responsible person before the due date. '
                        . 'Nothing is changed automatically in the inventory.',
                    'grcmanager'
                ),
                'reference' => __('ISO 9001, clause 7.1.5 (monitoring and measuring resources)', 'grcmanager'),
            ],
        ];
    }
}
