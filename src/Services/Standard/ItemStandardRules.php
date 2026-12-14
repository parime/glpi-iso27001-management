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

namespace GlpiPlugin\Grcmanager\Services\Standard;

/**
 * Issue #1529 (lot C) : règles pures du champ « Normes » d'un objet commun. Le rattachement ne doit
 * jamais élargir l'accès au-delà de ce que la personne voit déjà :
 * - seules les normes auxquelles elle a accès peuvent être cochées ou décochées ;
 * - les normes de l'objet auxquelles elle n'a pas accès sont gardées telles quelles ;
 * - retirer la dernière norme d'un objet rattaché est refusé : sans rattachement, il deviendrait
 *   visible de tout profil qui a accès à une norme.
 */
final class ItemStandardRules
{
    /**
     * Normes de l'objet après enregistrement, ou null si le changement est refusé.
     *
     * @param list<string> $existing  normes actuelles de l'objet
     * @param list<string> $submitted normes cochées dans le formulaire
     * @param list<string> $granted   normes auxquelles la session a accès
     * @return list<string>|null
     */
    public static function merge(array $existing, array $submitted, array $granted): ?array
    {
        $existing = StandardRules::normalize($existing);
        $kept = array_values(array_diff($existing, $granted));
        $chosen = array_values(array_intersect(StandardRules::normalize($submitted), $granted));
        $result = StandardRules::normalize(array_merge($kept, $chosen));
        if ($existing !== [] && $result === []) {
            return null;
        }

        return $result;
    }

    /**
     * Normes que la session peut cocher : celles auxquelles elle a accès. Les autres normes de
     * l'objet sont seulement affichées.
     *
     * @param list<string> $existing
     * @param list<string> $granted
     * @return array{editable: list<string>, readonly: list<string>}
     */
    public static function choices(array $existing, array $granted): array
    {
        return [
            'editable' => StandardRules::normalize($granted),
            'readonly' => array_values(array_diff(StandardRules::normalize($existing), $granted)),
        ];
    }
}
