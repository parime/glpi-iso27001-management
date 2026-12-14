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

namespace GlpiPlugin\Grcmanager;

use CommonGLPI;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use Session;

/**
 * Simple ancre sans table ni CommonDBTM, même convention que Menu (voir son propre
 * docblock) : ne sert qu'à donner une entrée de menu propre à front/referentiels.php (ROADMAP.md
 * "Version 2.2", bibliothèque de contrôles étendue) : un écran purement consultatif, sans
 * CommonDBTM ni table qui lui soit propre.
 */
class Referentials extends CommonGLPI
{
    public static function getMenuName()
    {
        return __('Reference frameworks', 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-books';
    }

    /**
     * Issue #1481 : la page des référentiels suit le droit des mesures (celui de la SoA, qu'elle
     * vérifie) et n'a rien à montrer sans référentiel actif (issue #403).
     */
    public static function canView(): bool
    {
        return (bool) Session::haveRight(Control::$rightname, READ) && FrameworkConfig::enabled() !== [];
    }

    /** Issue #1038 : entrée de la rubrique « Réglementations » (src/Navigation/Section/). */
    public static function getMenuContent()
    {
        return Menu::withSubPages(self::class, self::ownMenuContent());
    }

    /**
     * @return array<string, mixed>|false
     */
    private static function ownMenuContent()
    {
        if (!self::canView()) {
            return false;
        }

        return [
            'title' => self::getMenuName(),
            'page'  => '/plugins/grcmanager/front/referentiels.php',
            'icon'  => self::getIcon(),
        ];
    }
}
