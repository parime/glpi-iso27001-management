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
 * Issue #1531 : normes (systèmes de management) que le plugin sait gérer, et règles du réglage
 * « Normes actives ». Sans GLPI : la lecture et l'enregistrement sont dans ActiveStandards.
 *
 * Le réglage est une liste de clés, dans l'ordre de KNOWN ; il garde toujours au moins une norme.
 */
final class StandardRules
{
    public const ISO27001 = 'iso27001';
    public const ISO9001 = 'iso9001';
    public const ISO14001 = 'iso14001';
    public const ISO45001 = 'iso45001';
    /** Issue #1812 : management de l'énergie. */
    public const ISO50001 = 'iso50001';
    /** Issue #1880 : management de la conformité. */
    public const ISO37301 = 'iso37301';
    /** Issue #1881 : management anticorruption. */
    public const ISO37001 = 'iso37001';
    public const TAPA = 'tapa';
    public const GDPR = 'gdpr';
    /** Issue #1881 : loi française Sapin II, article 17 (une loi, pas une norme certifiable). */
    public const SAPIN2 = 'sapin2';

    /** Normes connues, dans l'ordre d'affichage. */
    public const KNOWN = [
        self::ISO27001,
        self::ISO9001,
        self::ISO14001,
        self::ISO50001,
        self::ISO45001,
        self::ISO37301,
        self::ISO37001,
        self::TAPA,
        self::GDPR,
        self::SAPIN2,
    ];

    /** Réglage d'une installation où rien n'a encore été choisi : le SMSI, comme avant. */
    public const DEFAULT = [self::ISO27001];

    /** La clé désigne-t-elle une norme connue ? */
    public static function isKnown(string $key): bool
    {
        return in_array($key, self::KNOWN, true);
    }

    /**
     * Normes actives d'après une liste (formulaire) ou la valeur enregistrée (JSON) : clés connues,
     * sans doublon, dans l'ordre de KNOWN. Liste vide si rien de valable.
     *
     * @return list<string>
     */
    public static function normalize(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw)) {
            return [];
        }
        $keys = array_map(static fn (mixed $key): string => is_scalar($key) ? trim((string) $key) : '', $raw);

        return array_values(array_filter(self::KNOWN, static fn (string $key): bool => in_array($key, $keys, true)));
    }

    /**
     * Normes à enregistrer à la première lecture : le SMSI, et le RGPD si son registre sert déjà
     * (rien de ce qui est utilisé aujourd'hui ne disparaît).
     *
     * @return list<string>
     */
    public static function defaults(bool $gdprInUse): array
    {
        return $gdprInUse ? [self::ISO27001, self::GDPR] : self::DEFAULT;
    }

    /**
     * Normes actives lues dans la valeur enregistrée ; $fallback si elle est absente ou ne contient
     * aucune norme connue (au moins une norme reste active).
     *
     * @param list<string> $fallback
     * @return list<string>
     */
    public static function effective(mixed $stored, array $fallback): array
    {
        $active = self::normalize($stored);

        return $active !== [] ? $active : $fallback;
    }

    /**
     * Valeur enregistrée dans la configuration (JSON).
     *
     * @param array<mixed> $active
     */
    public static function encode(array $active): string
    {
        return (string) json_encode(self::normalize($active));
    }
}
