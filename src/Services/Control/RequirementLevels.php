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

namespace GlpiPlugin\Grcmanager\Services\Control;

/**
 * Issue #1509 : niveaux auxquels s'applique une exigence d'un référentiel personnalisé (colonne
 * facultative « levels » du fichier importé), par exemple les niveaux A, B et C de TAPA FSR. Une
 * exigence sans niveau s'applique à tous. PHP pur.
 */
final class RequirementLevels
{
    /** Longueur maximale enregistrée (colonne levels). */
    public const MAX_LENGTH = 32;

    /** Un niveau : lettres et chiffres, 1 à 8 caractères. */
    private const TOKEN = '/^[A-Z0-9]{1,8}$/';

    /**
     * Niveaux d'une cellule (« A, B », « a b », « A;B;C »), en majuscules, sans doublon, séparés par
     * une espace ; null si un niveau est invalide ou si la liste dépasse la longueur maximale.
     */
    public static function normalize(string $cell): ?string
    {
        $levels = [];
        foreach (preg_split('/[\s,;\/|]+/u', strtoupper(trim($cell))) ?: [] as $token) {
            if ($token === '') {
                continue;
            }
            if (preg_match(self::TOKEN, $token) !== 1) {
                return null;
            }
            $levels[$token] = $token;
        }
        $value = implode(' ', $levels);

        return strlen($value) <= self::MAX_LENGTH ? $value : null;
    }

    /**
     * @return list<string>
     */
    public static function decode(string $levels): array
    {
        return array_values(array_filter(explode(' ', $levels), static fn (string $l): bool => $l !== ''));
    }

    /**
     * L'exigence de niveaux $levels s'applique-t-elle au niveau $level ? Sans niveau visé, ou sans
     * niveau sur l'exigence : oui.
     */
    public static function appliesTo(string $levels, string $level): bool
    {
        return $level === '' || $levels === '' || in_array($level, self::decode($levels), true);
    }
}
