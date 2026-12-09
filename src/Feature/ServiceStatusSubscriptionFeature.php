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

/**
 * Issue #1398 : aide de la page « Mes abonnements aux services » (front/servicestatus.subscriptions.php,
 * aussi onglet des préférences), ouverte à toute personne connectée.
 */
final class ServiceStatusSubscriptionFeature implements PageHelpProvider
{
    public static function pageHelp(): array
    {
        return [
            'servicestatus.subscriptions' => [
                'purpose'  => __(
                    'Be told by e-mail when a service you use changes state: outage, degraded service, '
                        . 'maintenance, and when it is back to normal. You only see the services of your entities.',
                    'grcmanager'
                ),
                'expected' => __(
                    'Click "Notify me of changes" next to the services you follow. You can unsubscribe at any '
                        . 'time from this page, from the banner of the home page or from your preferences.',
                    'grcmanager'
                ),
            ],
        ];
    }
}
