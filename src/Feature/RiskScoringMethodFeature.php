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
 * Issue #1904 : méthodes de cotation d'un risque (CVSS, OWASP, DREAD). Aide de la page, ouverte
 * depuis la fiche du risque.
 */
final class RiskScoringMethodFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'riskscoringmethod' => [
                'purpose'   => __(
                    'Rates a technical or application risk with a recognised method (CVSS, OWASP Risk Rating or '
                        . 'DREAD), then proposes a probability and an impact on the scale of your organisation, with '
                        . 'the explanation of the calculation.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Choose a method, fill in the vector or the factors, then calculate. Read the explanation, '
                        . 'change the levels if your context requires it (with a reason) and apply them. Nothing '
                        . 'changes on the risk before that, and every calculation stays in the history.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clauses 6.1.2 and 8.2', 'grcmanager'),
            ],
        ];
    }
}
