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

use GlpiPlugin\Grcmanager\CrisisContinuity;
use GlpiPlugin\Grcmanager\CrisisMessageTemplate;
use GlpiPlugin\Grcmanager\ServiceStatus;

/**
 * Issue #862 : état des services (« météo des services »). Onglet « État des services » de la
 * rubrique « Assistance > Crise et continuité » (groupe « Communiquer », après les modèles de
 * messages), affiché seulement quand la fonction est activée ; aide de la page.
 */
final class ServiceStatusFeature implements MenuPagesProvider, PageHelpProvider
{
    public static function menuPages(): array
    {
        return [
            CrisisContinuity::class => [
                ServiceStatus::class => [
                    'group'          => __('Communicate', 'grcmanager'),
                    'after'          => CrisisMessageTemplate::class,
                    'active'         => ServiceStatus::isEnabled(),
                    // Même onglet replié que les modèles de messages (CrisisContinuitySection).
                    'tab_group'      => __('Crisis communication', 'grcmanager'),
                    'tab_group_icon' => 'ti ti-speakerphone',
                ],
            ],
        ];
    }

    public static function pageHelp(): array
    {
        return [
            'servicestatus' => [
                'purpose'   => __(
                    'The "weather" of the services during an outage: for each service shown to the users, its '
                        . 'state (operational, degraded, outage, maintenance), a short message and the time of the '
                        . 'last change. The users see a banner on the home page of the simplified interface, so '
                        . 'that they do not all open the same ticket.',
                    'grcmanager'
                ),
                'expected'  => __(
                    'As soon as an outage is confirmed, set the state of the service, write a short message and '
                        . 'link the GLPI problem that follows the outage. When the problem is solved, the page '
                        . 'proposes to set the service back to operational, or does it alone and warns the '
                        . 'subscribers if the automatic return is enabled in the settings. The availability '
                        . 'measured by Uptime Kuma or Zabbix only suggests a state: nothing is changed without you.',
                    'grcmanager'
                ),
                'reference' => __('ISO/IEC 27001, controls A.5.24, A.5.26 and A.5.30', 'grcmanager'),
            ],
        ];
    }
}
