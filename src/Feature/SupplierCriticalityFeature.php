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

use GlpiPlugin\Grcmanager\SupplierCriticality;
use GlpiPlugin\Grcmanager\SupplierRisk;

/**
 * Issue #1867 : criticité inhérente des fournisseurs. Page « Fournisseurs par niveau » parmi les
 * sous-pages de « Gestion > Sécurité des fournisseurs », aide de la page et preuve automatique sur
 * les mesures A.5.19 et A.5.22.
 */
final class SupplierCriticalityFeature implements ControlEvidenceProvider, MenuPagesProvider, PageHelpProvider
{
    public static function controlEvidenceTitle(): string
    {
        return __('Suppliers by tier', 'grcmanager');
    }

    public static function controlEvidenceTemplate(): string
    {
        return '@grcmanager/_supplier_criticality_evidence.html.twig';
    }

    public static function controlEvidence(string $code): ?array
    {
        return SupplierCriticality::evidence($code);
    }

    public static function menuPages(): array
    {
        return [
            SupplierRisk::class => [
                SupplierCriticality::class => [
                    'card_title'       => SupplierCriticality::getTypeName(2),
                    'card_description' => __(
                        'Suppliers ranked by inherent criticality, overdue reassessments and documents to request.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'suppliercriticality' => [
                'purpose'   => __(
                    'Ranks your suppliers by inherent criticality: what they could cost you before any evaluation. '
                        . 'The tier sets the questionnaire, the documents to ask for and how often to reassess.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Classify the suppliers not classified yet from their Security tab, then handle the overdue '
                        . 'reassessments and the documents to request. No date and no tier changes without your '
                        . 'action.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.5.19 to A.5.22', 'grcmanager'),
            ],
        ];
    }
}
