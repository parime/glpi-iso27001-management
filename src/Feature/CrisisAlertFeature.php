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
 * Issue #1897 : aide de la page d'alerte de crise.
 */
final class CrisisAlertFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'crisisalert' => [
                'purpose'   => __(
                    'Alert the crisis team and see who has confirmed. Each person receives a GLPI e-mail with a link, '
                        . 'signs in, then answers Received, Available or Unavailable. If nobody confirms in time, '
                        . 'the deputy is called, one level at a time.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose a message and the people, check the text, then confirm. Follow the answers, call by phone '
                        . 'those who stay silent, and end the alert when it is no longer needed. GLPI sends no SMS '
                        . 'and makes no phone calls: the numbers shown come from the GLPI user records, for you to '
                        . 'dial.',
                    'grcmanager'
                ),
                'reference' => __('ISO 22301, clause 8.4.3; ISO/IEC 27001, control A.5.29', 'grcmanager'),
            ],
        ];
    }
}
