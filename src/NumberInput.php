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

use GlpiPlugin\Grcmanager\Services\Environment\EnvironmentalIndicatorRules;
use Session;

/**
 * Nombres décimaux saisis dans un champ texte : « 12,5 », « 1 250,75 » ou « 12.5 ».
 *
 * Sans ce passage, « 12,5 » était enregistré 12 dans plusieurs registres (mesures d'un objectif
 * par exemple), et une saisie illisible (« 12 kWh ») effaçait la valeur alors que GLPI annonçait
 * un enregistrement réussi.
 */
final class NumberInput
{
    /**
     * Champs de $labels (champ => libellé affiché) convertis en nombre ; null si le champ est vide.
     * Faux, avec un message qui nomme le champ, si une saisie n'est pas un nombre.
     *
     * @param array<string, mixed> $input
     * @param array<string, string> $labels
     * @return array<string, mixed>|false
     */
    public static function clean(array $input, array $labels): array|false
    {
        $unreadable = [];
        foreach (array_intersect_key($labels, $input) as $field => $label) {
            $raw = $input[$field];
            $empty = $raw === null || $raw === 'NULL' || (is_string($raw) && trim($raw) === '');
            $number = $empty ? null : EnvironmentalIndicatorRules::number($raw);
            if (!$empty && $number === null) {
                $unreadable[] = $label;
            }
            $input[$field] = $number;
        }
        if ($unreadable === []) {
            return $input;
        }
        Session::addMessageAfterRedirect(
            htmlescape(sprintf(
                __('%s: enter a number only, for example 1250 or 12.5. Nothing was saved.', 'grcmanager'),
                implode(', ', $unreadable)
            )),
            false,
            ERROR
        );

        return false;
    }
}
