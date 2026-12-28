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
 *
 * Attention : pour un nouvel élément, initForm() appelle CommonDBTM::can(), qui recopie dans
 * $item->fields toutes les options reçues portant le nom d'une colonne. Les champs préremplis depuis
 * l'URL doivent donc être remis à leur valeur vide (forget()) avant d'appliquer les valeurs vérifiées.
 */
final class FormPreset
{
    /**
     * Remet à leur valeur d'un élément vide les champs recopiés depuis les options par initForm().
     *
     * @param list<string> $fields
     */
    public static function forget(CommonDBTM $item, array $fields): void
    {
        $empty = getItemForItemtype($item::class);
        if (!$empty instanceof CommonDBTM) {
            return;
        }
        $empty->getEmpty();
        foreach ($fields as $field) {
            if (array_key_exists($field, $item->fields)) {
                $item->fields[$field] = $empty->fields[$field] ?? 0;
            }
        }
    }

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
     * L'objet existe mais la personne ne peut pas le lire : un lien vers lui est gardé tel quel, sans
     * être nommé. Un objet supprimé n'est pas « caché ».
     *
     * @param class-string $itemtype
     */
    public static function isHidden(string $itemtype, int $id): bool
    {
        if ($id <= 0 || self::readableId($itemtype, $id) > 0) {
            return false;
        }
        $item = getItemForItemtype($itemtype);

        return $item instanceof CommonDBTM && $item->getFromDB($id);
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
