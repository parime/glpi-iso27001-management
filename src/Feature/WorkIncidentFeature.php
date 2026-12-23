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

use GlpiPlugin\Grcmanager\OccupationalRisk;
use GlpiPlugin\Grcmanager\WorkIncident;

/**
 * Issue #1508 (lot 2) : page « Accidents, incidents et presque-accidents » de la rubrique « Santé et
 * sécurité au travail (ISO 45001) », aide de la page et carte du tableau de bord, déclarées ici plutôt
 * que dans les listes centrales. Formules des taux : WorkIncidentRules (INRS).
 */
final class WorkIncidentFeature implements MenuPagesProvider, PageHelpProvider, DashboardCardsProvider
{
    public static function menuPages(): array
    {
        return [
            OccupationalRisk::class => [
                WorkIncident::class => [
                    'card_title'       => __('Accidents, incidents and near misses', 'grcmanager'),
                    'card_description' => __(
                        'Work accidents, incidents, near misses and dangerous situations, with the analysis of '
                            . 'their causes and the frequency and severity rates.',
                        'grcmanager'
                    ),
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'workincident' => [
                'purpose'   => __(
                    'Keeps track of the work accidents, incidents without injury, near misses and dangerous '
                        . 'situations of your entities, so that their causes are analysed and actions prevent '
                        . 'them from happening again. Near misses and dangerous situations are early warnings: '
                        . 'record them too.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'Record each event with its date, work unit and the facts, without names or health '
                        . 'information: keep those in the file of the human resources and occupational health '
                        . 'service, and give its reference here. Analyse the causes, decide the actions, link '
                        . 'the risk of the register to update its assessment, and create a nonconformity when a '
                        . 'corrective action is needed. Give the hours worked to compute the frequency and '
                        . 'severity rates. Nothing is changed automatically.',
                    'grcmanager'
                ),
                'reference' => __(
                    'ISO 45001, clause 10.2 (incident, nonconformity and corrective action); frequency and '
                        . 'severity rates as defined by INRS',
                    'grcmanager'
                ),
            ],
        ];
    }

    public static function dashboardCards(): array
    {
        if (!WorkIncident::canView()) {
            return [];
        }

        return [
            'grcmanager_work_incidents_to_analyse' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('Work accidents and incidents to analyse', 'grcmanager'),
                'provider'   => WorkIncident::class . '::toAnalyseCard',
            ],
        ];
    }
}
