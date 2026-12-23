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
 * Issue #1783 (lot 1) : aide de la page « Mes politiques » (front/policylibrary.php).
 */
final class PolicyLibraryFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'policylibrary' => [
                'purpose'   => __(
                    'Lets you find and read again, at any time, the policies your organisation has sent you, '
                        . 'without needing any right on the plugin.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Search a policy by its code or by a word of its name, then open it to read the approved '
                        . 'version in force. Only the policies sent to you are listed; withdrawn policies no '
                        . 'longer appear.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.5.1 and A.6.3', 'grcmanager'),
            ],
        ];
    }
}
