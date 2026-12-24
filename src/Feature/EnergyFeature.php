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

use GlpiPlugin\Grcmanager\EnergyAction;
use GlpiPlugin\Grcmanager\EnergyConsumption;
use GlpiPlugin\Grcmanager\EnergyIndicator;
use GlpiPlugin\Grcmanager\EnergyUse;

/**
 * Issue #1812 : aide des pages et cartes du tableau de bord de la rubrique « Énergie (ISO 50001) ».
 * Les sous-pages sont déclarées par la rubrique (EnergySection). Aucun texte de norme n'est repris :
 * seuls les numéros des exigences sont cités ; directive (UE) 2023/1791 citée par son lien officiel.
 */
final class EnergyFeature implements PageHelpProvider, DashboardCardsProvider
{
    public static function pageHelp(): array
    {
        return [
            'energyuse'           => [
                'purpose'   => __(
                    'Records the energy review: where energy is used, how much, and which uses are significant '
                        . 'because they weigh heavily in the consumption or can be clearly improved.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each use (server room, heating, lighting, process, vehicles...), give the energy, an '
                        . 'estimate of the yearly consumption in kWh, whether it is significant and why, the '
                        . 'variables that make it change (weather, production, occupancy), the people whose work '
                        . 'affects it and the ideas for improvement. Review it at least once a year.',
                    'grcmanager'
                ),
                'reference' => __('ISO 50001, clauses 6.3 (energy review) and 8.1 (operational control)', 'grcmanager'),
            ],
            'energyindicator'     => [
                'purpose'   => __(
                    'Shows with figures whether energy performance improves: each indicator is compared with its '
                        . 'baseline and its target.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each indicator, give the energy use it follows, its unit (kWh, kWh per m2, kWh per '
                        . 'unit produced...), the baseline value and its period, how it is normalised, the target '
                        . 'and its date, and where the data comes from. At each measurement, replace the last value '
                        . 'and its date: the previous value is kept for the trend.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 50001, clauses 6.4 (energy performance indicators), 6.5 (energy baseline), 6.6 '
                        . '(collection of energy data) and 9.1.1 (monitoring and measurement)',
                    'grcmanager'
                ),
            ],
            'energyconsumption'   => [
                'purpose'   => __(
                    'Keeps the energy actually consumed, period by period, to measure the indicators and to know '
                        . 'where the organisation stands against the EU thresholds.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Enter each invoice or meter reading with its period, its energy and its quantity, or import '
                        . 'them from a CSV file (export of the supplier portal or of a spreadsheet). Link the '
                        . 'reading to its energy use and, if useful, to a GLPI location or an item such as a '
                        . 'server room PDU. Units that are not an energy (m3, litres) need the kWh of the invoice.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 50001, clauses 6.6 (collection of energy data) and 9.1.1 (monitoring and measurement)',
                    'grcmanager'
                ),
            ],
            'energyaction'        => [
                'purpose'   => __(
                    'Follows the actions planned to improve energy performance, up to the check of the savings '
                        . 'really obtained.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'For each action, give the energy use or indicator concerned, the owner, the deadline, the '
                        . 'expected savings and how the result will be checked. Once done, record the savings '
                        . 'observed.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 50001, clauses 6.2 (objectives, energy targets and action plans) and 10.2 (continual '
                        . 'improvement)',
                    'grcmanager'
                ),
            ],
            'iso50001requirement' => [
                'purpose'   => __(
                    'Lists the requirements of ISO 50001 in short, in our own words, with the screen of GRC '
                        . 'Manager that helps answer each one, and recalls the EU energy efficiency obligation.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Nothing to fill in: open the screen of a requirement to work on it. Requirements without a '
                        . 'screen are handled with your own documents.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 50001:2018, clauses 4 to 10 (numbers only); Directive (EU) 2023/1791, Article 11',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        $cards = [];
        if (EnergyUse::canView()) {
            $cards['grcmanager_energy_significant_uses'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('Significant energy uses', 'grcmanager'),
                'provider'   => EnergyUse::class . '::significantCard',
            ];
        }
        if (EnergyIndicator::canView()) {
            $cards['grcmanager_energy_measures_due'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('Energy indicators to measure', 'grcmanager'),
                'provider'   => EnergyIndicator::class . '::measuresDueCard',
            ];
        }
        if (EnergyConsumption::canView()) {
            $cards['grcmanager_energy_uses_without_reading'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('Significant energy uses without a reading for 12 months', 'grcmanager'),
                'provider'   => EnergyConsumption::class . '::missingReadingsCard',
            ];
        }
        if (EnergyAction::canView()) {
            $cards['grcmanager_energy_actions_overdue'] = [
                'widgettype' => ['bigNumber'],
                'label'      => __('Overdue energy actions', 'grcmanager'),
                'provider'   => EnergyAction::class . '::overdueCard',
            ];
        }

        return $cards;
    }
}
