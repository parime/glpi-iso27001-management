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

/** Aide de la page d'annulation d'un import, commune à tous les imports (ImportJournal). */
final class ImportJournalFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'importjournal' => [
                'purpose'   => __(
                    'Take back an import made with the wrong file: what it added is deleted, and the values it changed '
                        . 'are put back as before.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Read the three lists, then confirm. An item that someone has changed, assessed or linked since '
                        . 'the import is always kept, with the reason.',
                    'grcmanager'
                ),
                'reference' => '',
            ],
        ];
    }
}
