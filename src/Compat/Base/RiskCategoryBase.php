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

namespace GlpiPlugin\Grcmanager\Compat\Base;

use CommonDBTM;
use GlpiPlugin\Grcmanager\Compat\GlpiVersion;

/*
 * Parent of \GlpiPlugin\Grcmanager\RiskCategory (issue #1181).
 *
 * Redeclares the GLPI core property that class overrides: untyped on GLPI 11, typed on GLPI 12
 * (see GlpiVersion), same reason as RiskReviewBase. A category of the risk taxonomy; its changes are
 * recorded in the plugin audit log (AuditLog), like the appetite settings.
 */
if (GlpiVersion::isAtLeast12()) {
    abstract class RiskCategoryBase extends CommonDBTM
    {
        public static string $rightname = \GlpiPlugin\Grcmanager\RiskCategory::RIGHTNAME;
    }
} else {
    abstract class RiskCategoryBase extends CommonDBTM
    {
        public static $rightname = \GlpiPlugin\Grcmanager\RiskCategory::RIGHTNAME;
    }
}
