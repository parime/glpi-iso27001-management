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

/** Issue #2057 : aide de la page « Sites TAPA ». */
final class TapaSitesFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'tapasites' => [
                'purpose'   => __(
                    'Gathers the sites that aim for a TAPA FSR level: level, certificate, end of validity and '
                        . 'next audit.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Click a site to open the TAPA FSR tab of its physical security assessment, and choose '
                        . 'its level there. A site without an assessment is added with "Assess a site".',
                    'grcmanager'
                ),
                'reference' => __('TAPA FSR (the requirements themselves are reserved to TAPA members)', 'grcmanager'),
            ],
        ];
    }
}
