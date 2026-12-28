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
 * Issue #1902 : aide de l'onglet « Référence normalisée » d'un indicateur énergétique. Aucun texte de
 * norme n'est repris : seuls des numéros d'exigences déjà cités par la page « Exigences d'ISO 50001 ».
 */
final class EnergyNormalisationFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'energynormalisation' => [
                'purpose'   => __(
                    'Tells a real improvement from a mild winter or a drop in activity: the consumption of each '
                        . 'month is compared with the one expected from the weather, the production or any other '
                        . 'variable that makes it change.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Add one to three variables, enter or import their monthly values, read the calculated '
                        . 'equations and validate the one that makes sense for the site. A validated baseline is '
                        . 'frozen: a new validation creates a new version. The simple baseline of the indicator '
                        . 'stays as it is.',
                    'grcmanager'
                ),
                'reference' => __('ISO 50001, clauses 6.4, 6.5 and 9.1.1', 'grcmanager'),
            ],
        ];
    }
}
