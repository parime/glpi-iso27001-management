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
use Dropdown;
use Entity;
use Group;
use Session;
use Supplier;
use User;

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
        if (!$item instanceof CommonDBTM) {
            return 0;
        }

        return $item->getFromDB($id) && self::isReadable($item) ? $id : 0;
    }

    /** La personne peut-elle lire cet objet, déjà chargé ? */
    public static function isReadable(CommonDBTM $item): bool
    {
        // can() applique aussi les restrictions des plugins (documents restreints), sauf pour les types que
        // GLPI 12 protège par la ressaisie du mot de passe : voir isHidden().
        if ($item instanceof User || $item instanceof Group) {
            // nosemgrep: glpi-item-method-without-can, glpi-visibility-from-canviewitem-only
            return $item::canView() && $item->canViewItem();
        }

        return (bool) $item->can($item->getID(), READ);
    }

    /**
     * L'objet existe mais la personne ne peut pas le lire : un lien vers lui est gardé tel quel, sans
     * être nommé. Un objet supprimé n'est pas « caché » ; sans session (tâche automatique), rien ne l'est.
     *
     * Droit du type puis entité, sans can() : sous GLPI 12, can() refuse aussi les groupes et les comptes
     * tant que le mot de passe n'a pas été ressaisi, ce qui n'est pas un défaut de droit.
     *
     * @param class-string $itemtype
     */
    public static function isHidden(string $itemtype, int $id): bool
    {
        if ($id <= 0 || !EntityPerimeter::hasSession() || self::readableId($itemtype, $id) > 0) {
            return false;
        }

        return self::linkExists($itemtype, $id);
    }

    /**
     * Lien à enregistrer : la valeur actuelle si la personne ne peut pas la lire ou ne la change pas, la
     * valeur reçue si elle est lisible, sinon 0. Sans session (tâche automatique, import), seule
     * l'existence de l'objet est demandée.
     *
     * @param class-string $itemtype
     */
    public static function linkToSave(string $itemtype, int $posted, int $current): int
    {
        if (self::keepsLink($itemtype, $posted, $current)) {
            return $current;
        }
        if (!EntityPerimeter::hasSession()) {
            return self::linkExists($itemtype, $posted) ? $posted : 0;
        }

        return self::readableId($itemtype, $posted);
    }

    /**
     * Le lien enregistré reste-t-il tel quel : la personne ne le change pas, ou ne peut pas lire l'objet ?
     *
     * @param class-string $itemtype
     */
    public static function keepsLink(string $itemtype, int $posted, int $current): bool
    {
        return $posted === $current || self::isHidden($itemtype, $current);
    }

    /**
     * Nom d'un objet lié : vide sans objet, « non visible » si la personne ne peut pas le lire.
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public static function linkName(string $itemtype, int $id): string
    {
        if ($id <= 0) {
            return '';
        }
        if (self::isHidden($itemtype, $id)) {
            return self::hiddenName($itemtype);
        }

        return (string) Dropdown::getDropdownName($itemtype::getTable(), $id);
    }

    /** Ce qui remplace le nom d'un objet que la personne ne peut pas lire. */
    public static function hiddenName(string $itemtype): string
    {
        return $itemtype === Supplier::class
            ? __('Supplier not visible', 'grcmanager') : __('Item not visible', 'grcmanager');
    }

    /**
     * Liste de choix d'un lien : montrée avec le droit de lire le type, sauf si l'objet déjà lié est
     * caché (la liste native de GLPI affiche son nom sans contrôler les droits).
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public static function canChoose(string $itemtype, int $current): bool
    {
        return (bool) $itemtype::canView() && !self::isHidden($itemtype, $current);
    }

    /** @param class-string $itemtype */
    private static function linkExists(string $itemtype, int $id): bool
    {
        $item = $id > 0 ? getItemForItemtype($itemtype) : false;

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
