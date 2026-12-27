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
 * Issue #1824 : exécution d'une demande d'exercice des droits dans GLPI. Aide de la page d'aperçu de
 * l'anonymisation, déclarée ici plutôt que dans PageHelp.
 */
final class DataSubjectExecutionFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'datasubjecterasure' => [
                'purpose'   => __(
                    'Shows what the anonymization of the account of the person will change in GLPI and what it '
                        . 'will keep, with the reason. This page changes nothing.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Read the two lists, remove the person from your directory first if the account comes from '
                        . 'it, then tick the confirmation box and click the button. The account is anonymized, a '
                        . 'report is attached to the request and the action is recorded in the audit log. If the '
                        . 'data changed in the meantime, nothing is done and a new preview is shown.',
                    'grcmanager'
                ),
                'reference' => __('GDPR, articles 17 and 5.2', 'grcmanager'),
            ],
        ];
    }
}
