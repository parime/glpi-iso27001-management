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

/** Issue #1901 : aides des pages des accords, des rapports et des revues de service. */
final class ServiceAgreementFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        $reference = __('ISO/IEC 20000-1, clauses 8.3.2, 8.3.3 and 9.4', 'grcmanager');

        return [
            'serviceagreement' => [
                'purpose'   => __(
                    'Lists what has been agreed with each customer: the services covered, the service levels '
                        . 'promised (SLAs of GLPI), the contacts, the contract and how often you report and meet.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Create one agreement per customer, then add the services and the SLAs in its second tab. '
                        . 'Choose the GLPI entity of the customer whenever it has one: the figures of the reports '
                        . 'come from the tickets of that entity.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
            'servicereport' => [
                'purpose'   => __(
                    'Lists the service reports: for a customer and a period, tickets, compliance with the agreed '
                        . 'SLAs, major incidents, changes, satisfaction and complaints.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Create a report from the Reports tab of an agreement, read the figures, write your analysis, '
                        . 'then issue it. An issued report can no longer change. Nothing is sent to the customer: '
                        . 'download the PDF and send it yourself. A figure that cannot be measured is shown as '
                        . 'unknown.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
            'servicereview' => [
                'purpose'   => __(
                    'Lists the service reviews held with the customers: participants, performance, complaints, '
                        . 'upcoming changes, decisions and the actions that follow.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Plan a review from the Reviews tab of an agreement, fill in the minutes, create a '
                        . 'nonconformity for each action to follow, then close the review. Closed minutes can no '
                        . 'longer change.',
                    'grcmanager'
                ),
                'reference' => $reference,
            ],
        ];
    }
}
