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
use DbUtils;

/**
 * Lien vers une fiche, seulement si la personne peut l'ouvrir : un ticket, un incident ou un ticket
 * récurrent cité par une page du plugin dépend de droits et d'entités que cette page ne vérifie pas. Sans
 * ce contrôle, le lien menait à « Accès refusé ».
 */
final class ReadableLink
{
    /** @var array<string, bool> réponse par fiche, le temps de la requête */
    private static array $known = [];

    /** La personne peut-elle ouvrir cette fiche ? */
    public static function opens(string $itemtype, mixed $id): bool
    {
        $id = is_numeric($id) ? (int) $id : 0;
        if ($id <= 0) {
            return false;
        }
        $key = ($_SESSION['glpiID'] ?? 0) . ' ' . $itemtype . ' ' . $id;
        if (!isset(self::$known[$key])) {
            $item = (new DbUtils())->getItemForItemtype($itemtype);
            self::$known[$key] = $item instanceof CommonDBTM && $item->can($id, READ);
        }

        return self::$known[$key];
    }

    /** Adresse de la fiche, '' si la personne ne peut pas l'ouvrir. */
    public static function url(string $itemtype, mixed $id): string
    {
        return self::opens($itemtype, $id) && is_a($itemtype, CommonDBTM::class, true)
            ? (string) $itemtype::getFormURLWithID((int) $id)
            : '';
    }

    /**
     * Type d'une colonne de liste : lien, ou simple texte si le profil n'ouvre aucune fiche de ce type.
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public static function datatype(string $itemtype): string
    {
        return $itemtype::canView() ? 'itemlink' : 'string';
    }

    /** Oublie les réponses gardées (droits changés au cours de la requête : tests, tâches). */
    public static function reset(): void
    {
        self::$known = [];
    }
}
