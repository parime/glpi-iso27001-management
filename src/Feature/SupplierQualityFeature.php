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

use GlpiPlugin\Grcmanager\CalibrationPlan;
use GlpiPlugin\Grcmanager\SupplierQualityEvaluation;

/**
 * Issue #1507 (lot 7) : maîtrise des prestataires externes (ISO 9001, 8.4). Sous-page « Évaluations
 * qualité des fournisseurs » de la rubrique « Qualité (ISO 9001) » et aide de la page, déclarées ici
 * plutôt que dans les listes communes. La saisie se fait dans l'onglet « Qualité » des fournisseurs.
 */
final class SupplierQualityFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            CalibrationPlan::class => [
                SupplierQualityEvaluation::class => [
                    'card_title'       => SupplierQualityEvaluation::getTypeName(2),
                    'card_description' => __(
                        'Suppliers evaluated on quality criteria: last decision and re-evaluations due.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'supplierqualityevaluation' => [
                'purpose'   => __(
                    'Shows how the external providers are controlled on quality: each supplier evaluated on '
                        . 'quality criteria, the decision taken (approved, approved with conditions, not approved) '
                        . 'and the date of its next re-evaluation.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Evaluate a supplier from its Quality tab before choosing it, then re-evaluate it before the '
                        . 'date shown. Give the conditions or the reason when it is not fully approved. The '
                        . 'security evaluation of suppliers stays in their Security tab. Nothing is changed '
                        . 'automatically.',
                    'grcmanager'
                ),
                'reference' => __('ISO 9001, clause 8.4 (suppliers and outsourced services)', 'grcmanager'),
            ],
        ];
    }
}
