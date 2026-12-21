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
use GlpiPlugin\Grcmanager\EntrustedProperty;

/**
 * Issue #1691 : biens appartenant aux clients ou aux prestataires externes (ISO 9001, 8.5.3). Sous-page
 * de la rubrique « Qualité (ISO 9001) », aide de la page et carte du tableau de bord, déclarées ici plutôt
 * que dans les listes communes.
 *
 * La carte n'est proposée qu'avec le droit de la rubrique, l'accès à ISO 9001 et la norme active
 * (EntrustedProperty::canView()) ; son fournisseur refuse aussi lui-même (compteurs vides).
 */
final class EntrustedPropertyFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            CalibrationPlan::class => [
                EntrustedProperty::class => [
                    'card_title'       => EntrustedProperty::getTypeName(2),
                    'card_description' => __(
                        'Equipment, software, documents or data lent by customers or external providers: '
                            . 'condition on reception, protection, losses and damage, return.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'entrustedproperty' => [
                'purpose'   => __(
                    'Lists the property that customers or external providers entrust to the organisation '
                        . '(equipment, software, documents, data), so that it is identified, checked on '
                        . 'reception, protected while it is in your care and returned, and so that the owner '
                        . 'is informed of any loss or damage.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record each property received, with its owner (a GLPI supplier, or the name of the '
                        . 'customer) and, when it is in the GLPI inventory, the item concerned. Note its '
                        . 'condition on reception, the protection agreed and the planned return. Record any '
                        . 'loss, damage or unusable property in the dedicated tab with the date the owner was '
                        . 'informed, attach the evidence as documents and create or link a nonconformity. '
                        . 'Personal data entrusted by a customer is also described in the record of '
                        . 'processing activities. Nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 9001, clause 8.5.3 (property belonging to customers or external providers)',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!EntrustedProperty::canView()) {
            return [];
        }

        return [
            'grcmanager_entrusted_property_held' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Entrusted property held', 'grcmanager'),
                'provider'   => EntrustedProperty::class . '::heldCard',
            ],
        ];
    }
}
