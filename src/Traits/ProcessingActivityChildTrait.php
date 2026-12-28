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

use CommonDBTM;
use GlpiPlugin\Grcmanager\ProcessingActivity;

/**
 * Analyse rattachée à une fiche du registre des traitements, une seule par fiche (AIPD, issue #375 ;
 * analyse d'intérêt légitime, issue #1898) : elle reprend les droits et l'entité de la fiche. La classe
 * déclare la constante ACTIVITY_FK.
 */
trait ProcessingActivityChildTrait
{
    use ParentItemTrait;

    private static function newParent(): CommonDBTM
    {
        return new ProcessingActivity();
    }

    private static function parentKey(): string
    {
        return self::ACTIVITY_FK;
    }

    public static function forActivity(int $activityId): ?self
    {
        $item = new self();

        return $item->getFromDBByCrit([self::ACTIVITY_FK => $activityId]) ? $item : null;
    }
}
