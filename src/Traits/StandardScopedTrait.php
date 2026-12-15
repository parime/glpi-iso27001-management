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

namespace GlpiPlugin\Grcmanager\Traits;

use GlpiPlugin\Grcmanager\StandardRights;

/**
 * Issue #1531 : objet propre à une norme. Tant que sa norme n'est pas active (réglage « Normes
 * actives »), personne ne peut le voir ni le modifier : il disparaît des menus, des onglets d'autres
 * objets, des recherches et des tableaux de bord, qui passent tous par canView(). Les données sont
 * gardées et réapparaissent avec la norme.
 *
 * Issue #1529 : il faut aussi l'accès à sa norme (StandardRights), en plus du droit de l'écran.
 */
trait StandardScopedTrait
{
    /** Clé de la norme de l'objet (StandardRules). */
    abstract public static function activeStandard(): string;

    public static function canView(): bool
    {
        return StandardRights::has(static::activeStandard()) && (bool) parent::canView();
    }

    public static function canCreate(): bool
    {
        return StandardRights::has(static::activeStandard()) && (bool) parent::canCreate();
    }

    public static function canUpdate(): bool
    {
        return StandardRights::has(static::activeStandard()) && (bool) parent::canUpdate();
    }

    public static function canDelete(): bool
    {
        return StandardRights::has(static::activeStandard()) && (bool) parent::canDelete();
    }

    public static function canPurge(): bool
    {
        return StandardRights::has(static::activeStandard()) && (bool) parent::canPurge();
    }
}
