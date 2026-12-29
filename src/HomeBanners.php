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

namespace GlpiPlugin\Grcmanager;

/**
 * Encarts du plugin sur la page d'accueil de GLPI (hook display_central, une seule fonction par
 * plugin). Chacun décide seul s'il a quelque chose à montrer.
 */
final class HomeBanners
{
    public static function display(): void
    {
        ServiceStatus::displayHelpdeskBanner();
        TrainingReminder::display();
    }
}
