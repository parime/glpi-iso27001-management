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

namespace GlpiPlugin\Grcmanager\Compat;

use Session;

/**
 * CSRF token for the plugin's forms, on GLPI 11 and GLPI 12.
 *
 * GLPI 11 still checks the `_glpi_csrf_token` field of every POST, so the form must carry a fresh
 * token. GLPI 12 protects forms without tokens: Session::getNewCSRFToken() is deprecated there,
 * returns "" and triggers Toolbox::deprecated() on every call. On GLPI 12 we therefore return ""
 * without calling it (the hidden field stays, empty and ignored).
 */
final class Csrf
{
    public static function token(): string
    {
        if (GlpiVersion::isAtLeast12()) {
            return '';
        }

        return (string) Session::getNewCSRFToken();
    }
}
