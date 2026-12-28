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

use GlpiPlugin\Grcmanager\CcmAnswer;
use GlpiPlugin\Grcmanager\CcmRegister;
use GlpiPlugin\Grcmanager\Policy;
use GlpiPlugin\Grcmanager\QuestionnaireAnswer;

/**
 * Issue #1875 : réponses CCM / CAIQ. Sous-page de « Politiques et procédures », juste après les réponses
 * aux questionnaires des clients, aide de page et carte du tableau de bord.
 *
 * Pas de cadre sur les mesures de l'Annexe A : le relier demanderait de livrer une table de numéros CCM.
 */
final class CcmFeature implements DashboardCardsProvider, MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [Policy::class => [CcmAnswer::class => [
            'after'            => QuestionnaireAnswer::class,
            'card_title'       => __('Cloud security self-assessment (CAIQ)', 'grcmanager'),
            'card_description' => __(
                'Your answers to the cloud questionnaire many customers ask for, and who does what between you '
                    . 'and them.',
                'grcmanager'
            ),
        ]]];
    }

    public static function pageHelp(): array
    {
        return ['ccmanswer' => [
            'purpose'   => __(
                'Prepares your answers to the CAIQ, the questionnaire of the Cloud Security Alliance (CSA) on cloud '
                    . 'services: for each question, your answer, who implements the measure and the evidence.',
                'grcmanager'
            ),
            'expected'  => __(
                'Go through the domains one by one: choose an answer and who implements the measure, then click '
                    . 'a number to explain it and attach the evidence. Export the CSV file and copy it into the '
                    . 'official questionnaire yourself: GRC sends nothing to the STAR registry and certifies nothing.',
                'grcmanager'
            ),
            'reference' => __('CSA Cloud Controls Matrix (CCM) and CAIQ, from the file you imported', 'grcmanager'),
        ]];
    }

    public static function dashboardCards(): array
    {
        return CcmAnswer::canView() ? [
            'grcmanager_ccm_rate' => [
                'widgettype' => ['bigNumber'],
                'label'      => __('CAIQ: questions answered (%)', 'grcmanager'),
                'provider'   => CcmRegister::class . '::dashboardCard',
            ],
        ] : [];
    }
}
