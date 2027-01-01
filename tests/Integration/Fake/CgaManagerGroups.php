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

namespace GlpiPlugin\Grcmanager\Tests\Integration\Fake;

/** Doublure de la capacité déclarée par un Configuration GLPI Auto compatible (issue #2058). */
final class CgaManagerGroups
{
    public const MANAGER_GROUPS_CONTRACT = 1;

    public static string $url = '/plugins/configurationglpiauto/front/wizard.php';

    public static function managerGroupsUrl(): string
    {
        return self::$url;
    }
}
