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

use GlpiPlugin\Grcmanager\SupplierQuestionnaireTemplate;
use GlpiPlugin\Grcmanager\SupplierReport;
use GlpiPlugin\Grcmanager\SupplierRisk;

/**
 * Issue #1445 : signalements des fournisseurs. Sous-page de « Gestion > Sécurité des fournisseurs »
 * (classe parente SupplierRisk), après les questionnaires, montrée seulement quand la fonction est
 * activée ; aide de la page.
 */
final class SupplierReportFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            SupplierRisk::class => [
                SupplierReport::class => [
                    'after'            => SupplierQuestionnaireTemplate::class,
                    'active'           => SupplierReport::isEnabled(),
                    'card_title'       => SupplierReport::getTypeName(2),
                    'card_description' => __(
                        'Risks and incidents reported by your suppliers through their secure link, to triage.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'supplierreport' => [
                'purpose'   => __(
                    'Triage of the risks and incidents reported by your suppliers and partners through their '
                        . 'secure link. A report is a statement to check: it is never evidence and nothing is '
                        . 'created or changed until you decide.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each new report, create a supplier risk or a security incident (both linked to the '
                        . 'supplier, to be completed), link it to an existing risk of this supplier, or reject it '
                        . 'with a reason. Links are created on the supplier record, tab "Supplier reports".',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, clause 6.1.2 and controls A.5.19 to A.5.22', 'grcmanager'),
            ],
        ];
    }
}
