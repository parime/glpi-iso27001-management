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

namespace GlpiPlugin\Grcmanager\Navigation\Section;

use GlpiPlugin\Grcmanager\AccessReview;
use GlpiPlugin\Grcmanager\BusinessProcess;
use GlpiPlugin\Grcmanager\ContinuityPlan;
use GlpiPlugin\Grcmanager\CrisisContinuity;
use GlpiPlugin\Grcmanager\CrisisExercise;
use GlpiPlugin\Grcmanager\CrisisMessageTemplate;
use GlpiPlugin\Grcmanager\CrisisScenario;
use GlpiPlugin\Grcmanager\Navigation\AbstractSection;
use GlpiPlugin\Grcmanager\Services\Incident\SecurityIncidentModuleConfig;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #1041 : « Assistance > Crise et continuité », juste après les incidents de sécurité. On gère
 * une crise depuis l'Assistance, à côté des incidents : préparer (processus métier et BIA, scénarios
 * de crise), s'entraîner (exercices, programme des tests de reprise), communiquer (modèles de
 * messages de crise). Page d'accueil à cartes groupées (CrisisContinuity).
 *
 * Les exercices, processus et scénarios quittaient la rubrique « Opérations » du menu GRC (option
 * from) ; les modèles de messages, les liens de l'entrée Incidents de sécurité. Les plans de continuité
 * et de reprise (issue #1083) occupent la dernière place ; les données métier (issue #1329) partagent
 * l'onglet replié des processus métier.
 */
final class CrisisContinuitySection extends AbstractSection
{
    public static function sector(): string
    {
        return 'helpdesk';
    }

    public static function parent(): string
    {
        return CrisisContinuity::class;
    }

    /** Après les incidents de sécurité, ou après « Changements » si le module des incidents est désactivé. */
    public static function after(): string
    {
        return (bool) SecurityIncidentModuleConfig::load()['securityincident_enabled']
            ? PluginGrcmanagerSecurityIncident::class
            : \Change::class;
    }

    public static function pages(): array
    {
        $prepare = __('Prepare', 'grcmanager');
        $train = __('Train', 'grcmanager');
        // Issue #1329 : processus et données métier repliés sous un onglet « BIA » (barre de 7 onglets au plus).
        $bia = __('Business impact analysis', 'grcmanager');

        return [
            // Issue #377 : processus métier et analyses d'impact sur l'activité (BIA).
            BusinessProcess::class => [
                'from'           => AccessReview::class,
                'group'          => $prepare,
                'tab_group'      => $bia,
                'tab_group_icon' => 'ti ti-building',
            ],
            // Issue #776 : scénarios de crise sécurité de l'information du PCA (A.5.29).
            CrisisScenario::class  => ['from' => AccessReview::class, 'group' => $prepare],
            CrisisExercise::class  => ['from' => AccessReview::class, 'group' => $train],
            // Issue #733 : programme des tests de reprise des processus métier.
            CrisisContinuity::RECOVERY_PROGRAMME => [
                'title'     => __('Recovery test programme', 'grcmanager'),
                'page'      => '/plugins/grcmanager/front/recoveryprogramme.php',
                'icon'      => 'ti ti-calendar-repeat',
                'rights_of' => BusinessProcess::class,
                'group'     => $train,
            ],
            // Issue #616 : modèles de messages de crise et leurs listes de diffusion.
            // Issue #862 : modèles de messages et état des services repliés sous un onglet « Communication
            // de crise » (la barre, onglet « Vue d'ensemble » compris, garde 7 onglets au plus).
            CrisisMessageTemplate::class => [
                'group'          => __('Communicate', 'grcmanager'),
                'tab_group'      => __('Crisis communication', 'grcmanager'),
                'tab_group_icon' => 'ti ti-speakerphone',
            ],
        ];
    }

    /** Issue #1949 : la barre d'onglets tient sur une ligne à 1280 px de large. */
    public static function tabLabels(): array
    {
        return [
            __('Business impact analysis', 'grcmanager') => _x('tab', 'Business impact', 'grcmanager'),
            CrisisScenario::class                        => _x('tab', 'Scenarios', 'grcmanager'),
            ContinuityPlan::class                        => _x('tab', 'Continuity plans', 'grcmanager'),
            CrisisExercise::class                        => _x('tab', 'Exercises', 'grcmanager'),
            CrisisContinuity::RECOVERY_PROGRAMME         => _x('tab', 'Recovery tests', 'grcmanager'),
            __('Crisis communication', 'grcmanager')     => _x('tab', 'Communication', 'grcmanager'),
        ];
    }
}
