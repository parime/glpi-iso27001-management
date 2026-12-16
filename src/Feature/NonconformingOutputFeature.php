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
use GlpiPlugin\Grcmanager\NonconformingOutput;

/**
 * Issue #1507 (lot 5) : éléments de sortie non conformes (ISO 9001, 8.7). Sous-page de la rubrique
 * « Qualité (ISO 9001) », aide de la page et carte du tableau de bord, déclarées ici plutôt que dans
 * les listes communes.
 *
 * La carte n'est proposée qu'avec le droit de la rubrique, l'accès à ISO 9001 et la norme active
 * (NonconformingOutput::canView()) ; son fournisseur refuse aussi lui-même (compteurs vides).
 */
final class NonconformingOutputFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            CalibrationPlan::class => [
                NonconformingOutput::class => [
                    'card_title'       => NonconformingOutput::getTypeName(2),
                    'card_description' => __(
                        'Products and services that do not conform: what was decided, by whom, and the follow-up.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'nonconformingoutput' => [
                'purpose'   => __(
                    'Records the products and services delivered or about to be delivered that do not conform '
                        . 'to the requirements, so that they are not used or delivered unintentionally: what was '
                        . 'detected, the quantity or batch, the decision taken by an authorised person and its '
                        . 'justification, and whether the customer was informed.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record each nonconforming output as soon as it is detected and name the person authorised '
                        . 'to decide: they are notified. Record the decision (rework, concession, scrap, recall or '
                        . 'other), then close the output once it is treated. Create or link a nonconformity when a '
                        . 'corrective action is needed. A calibration not conforming offers to open an output to '
                        . 'check the measurements already made. Nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __('ISO 9001, clause 8.7 (control of nonconforming outputs)', 'grcmanager'),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!NonconformingOutput::canView()) {
            return [];
        }

        return [
            'grcmanager_nonconforming_outputs_open' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Open nonconforming outputs', 'grcmanager'),
                'provider'   => NonconformingOutput::class . '::openCard',
            ],
        ];
    }
}
