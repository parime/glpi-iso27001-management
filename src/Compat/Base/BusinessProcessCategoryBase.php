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

use CommonDropdown;
use GlpiPlugin\Grcmanager\Compat\GlpiVersion;

/*
 * Parent de \GlpiPlugin\Grcmanager\BusinessProcessCategory (issue #1644).
 *
 * Redéclare les propriétés du cœur que la classe modifie : non typées sous GLPI 11, typées sous
 * GLPI 12 (voir GlpiVersion), même raison que RiskCategoryBase.
 */
if (GlpiVersion::isAtLeast12()) {
    abstract class BusinessProcessCategoryBase extends CommonDropdown
    {
        public static string $rightname = \GlpiPlugin\Grcmanager\BusinessProcessCategory::RIGHTNAME;
        public bool $can_be_translated = false;
    }
} else {
    abstract class BusinessProcessCategoryBase extends CommonDropdown
    {
        public static $rightname = \GlpiPlugin\Grcmanager\BusinessProcessCategory::RIGHTNAME;
        public $can_be_translated = false;
    }
}
