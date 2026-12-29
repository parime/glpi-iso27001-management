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

use Dropdown;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\FormPreset;
use Session;
use User;

/**
 * Registre propre à un référentiel facultatif (systèmes d'IA, produits CRA...) : droits et entrée de
 * menu suivent l'activation du référentiel. La classe dit quand son registre est actif.
 */
trait FrameworkGatedRegisterTrait
{
    /** Le référentiel dont dépend le registre est-il activé ? */
    abstract public static function isModuleEnabled(): bool;

    public static function canView(): bool
    {
        return static::isModuleEnabled() && (bool) parent::canView();
    }

    public static function canCreate(): bool
    {
        return static::isModuleEnabled() && (bool) parent::canCreate();
    }

    public static function canUpdate(): bool
    {
        return static::isModuleEnabled() && (bool) parent::canUpdate();
    }

    public static function canDelete(): bool
    {
        return static::isModuleEnabled() && (bool) parent::canDelete();
    }

    public static function canPurge(): bool
    {
        return static::isModuleEnabled() && (bool) parent::canPurge();
    }

    /**
     * Sous-page de la rubrique « Réglementations », avec le droit général du plugin.
     *
     * @return array<string, mixed>|false
     */
    public static function getMenuContent()
    {
        if (!static::isModuleEnabled() || !static::canView()) {
            return false;
        }

        return [
            'title' => static::getTypeName(Session::getPluralNumber()),
            'page'  => static::getSearchURL(false),
            'icon'  => static::getIcon(),
        ];
    }

    /** Refus d'une saisie avec un message, sans rien enregistrer. */
    private static function refuse(string $message): false
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }

    /**
     * L'objet lié existe-t-il et la personne peut-elle le voir ? Un responsable doit seulement
     * exister (choisi dans la liste des utilisateurs de GLPI).
     *
     * @param class-string $itemtype
     */
    private static function canSeeLinkedItem(string $itemtype, int $id): bool
    {
        if ($itemtype === User::class) {
            return (new User())->getFromDB($id);
        }

        return FormPreset::readableId($itemtype, $id) > 0;
    }

    /**
     * Lien inchangé, ou vers un objet que la personne ne peut pas lire : la valeur enregistrée est gardée.
     * Un responsable, choisi dans la liste des utilisateurs de GLPI, se remplace toujours.
     *
     * @param class-string $itemtype
     */
    private static function keepsLink(string $itemtype, int $posted, int $current): bool
    {
        return $itemtype === User::class ? $posted === $current : FormPreset::keepsLink($itemtype, $posted, $current);
    }

    /**
     * Choix d'une liste d'éléments du plugin dans les entités de la session ; la valeur actuelle
     * reste choisie même hors de la liste (affichée par son numéro).
     *
     * @return array<int, string>
     */
    private static function choices(string $table, string $field, int $current): array
    {
        global $DB;

        $choices = [0 => Dropdown::EMPTY_VALUE];
        foreach (
            $DB->request([
                'SELECT' => ['id', $field],
                'FROM'   => $table,
                'WHERE'  => EntityPerimeter::criteria($table),
                'ORDER'  => $field,
            ]) as $row
        ) {
            $choices[(int) $row['id']] = (string) $row[$field];
        }
        if ($current > 0 && !isset($choices[$current])) {
            $choices[$current] = '#' . $current;
        }

        return $choices;
    }
}
