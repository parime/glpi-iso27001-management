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

use CommonDBTM;
use Entity;
use Session;

/**
 * Issue #1534 : valeurs d'un formulaire de création préremplies depuis l'URL. Un objet lié
 * (fournisseur, lieu, risque, application...) n'est repris que s'il existe, que l'utilisateur a le
 * droit de lecture sur son type et qu'il est visible depuis les entités de la session ; sinon il
 * est ignoré, pour que le formulaire n'affiche jamais le nom d'un objet que l'utilisateur ne peut
 * pas voir.
 */
final class FormPreset
{
    /**
     * Numéro de l'objet s'il peut être prérempli, sinon 0.
     *
     * @param class-string $itemtype
     */
    public static function readableId(string $itemtype, int $id): int
    {
        if ($id <= 0 || !is_a($itemtype, CommonDBTM::class, true) || !$itemtype::canView()) {
            return 0;
        }
        $item = getItemForItemtype($itemtype);
        if (!$item instanceof CommonDBTM || !$item->getFromDB($id) || !$item->canViewItem()) {
            return 0;
        }

        return $id;
    }

    /**
     * L'entité reçue existe-t-elle et fait-elle partie des entités de la session ?
     */
    public static function isSessionEntity(int $entityId): bool
    {
        return $entityId >= 0
            && Session::haveAccessToEntity($entityId)
            && (new Entity())->getFromDB($entityId);
    }
}
