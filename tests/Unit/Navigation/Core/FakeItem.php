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

namespace GlpiPlugin\Grcmanager\Tests\Navigation\Core;

/**
 * Issue #1949 : classe de base de GLPI réduite à ce que lit le menu du plugin (CommonGLPI et CommonDBTM),
 * pour lire les libellés des onglets sans GLPI ni base de données. Tous les droits sont accordés.
 */
class FakeItem
{
    // Droits des objets d'assistance (CommonITILObject).
    public const READMY = 1;
    public const READALL = 1024;

    /** @var string */
    public static $rightname = '';

    /** @var array<string, mixed> */
    public $fields = [];

    /** @var bool */
    public $dohistory = false;

    public static function getTypeName($nb = 0)
    {
        return '';
    }

    public static function getMenuName()
    {
        return static::getTypeName(2);
    }

    public static function getIcon()
    {
        return 'ti ti-circle';
    }

    public static function getSearchURL($full = true)
    {
        return '/front/page.php';
    }

    public static function getMenuContent()
    {
        return ['title' => static::getMenuName(), 'page' => static::getSearchURL(false), 'icon' => static::getIcon()];
    }

    public static function canView(): bool
    {
        return true;
    }

    public static function canCreate(): bool
    {
        return true;
    }

    /** @param array<int, mixed> $arguments */
    public static function __callStatic(string $name, array $arguments): mixed
    {
        return null;
    }
}
