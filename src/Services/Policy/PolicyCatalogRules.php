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

namespace GlpiPlugin\Grcmanager\Services\Policy;

/**
 * Issue #1783 (lot 2) : règles pures (sans GLPI) du catalogue par type de « Mes politiques ».
 *
 * - Type de politique : sécurité de l'information, santé et sécurité, ressources humaines,
 *   qualité... La liste proposée sur la fiche est réglée dans la configuration du plugin (types par
 *   défaut cochés, plus des types propres à l'organisation, un par ligne). Un type par défaut est
 *   enregistré par sa clé (libellé traduit), un type ajouté par son libellé.
 * - Groupe du catalogue : le type de la politique ; à défaut, une procédure d'exploitation (champ
 *   `category`) rejoint le groupe des procédures, et une politique sans type le groupe « Autres ».
 * - Les compteurs et le filtre portent sur la liste déjà réduite au public (PolicyLibrary).
 */
final class PolicyCatalogRules
{
    /** Types proposés par défaut, dans l'ordre d'affichage. */
    public const DEFAULT_TYPES = [
        'information_security', 'data_protection', 'health_safety', 'human_resources', 'quality',
        'environment', 'governance',
    ];

    /** Longueur de la colonne `policy_type`. */
    public const MAX_TYPE_LENGTH = 64;
    public const MAX_TYPES = 50;

    /** Groupe des procédures d'exploitation sans type. */
    public const GROUP_PROCEDURES = '_operating_procedures';
    /** Groupe des politiques sans type. */
    public const GROUP_OTHER = '_other';

    /** Type saisi ou choisi : texte court sans balise ni retour à la ligne ; vide pour « aucun type ». */
    public static function sanitizeType(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $clean = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value)));
        // Les clés des groupes réservés ne sont jamais un type.
        if (str_starts_with($clean, '_')) {
            $clean = ltrim($clean, '_ ');
        }

        return mb_substr($clean, 0, self::MAX_TYPE_LENGTH);
    }

    /**
     * Liste des types : sans doublon (casse ignorée), sans entrée vide, au plus MAX_TYPES.
     *
     * @param array<mixed> $types
     * @return list<string>
     */
    public static function sanitizeTypes(array $types): array
    {
        $clean = [];
        foreach ($types as $type) {
            $value = self::sanitizeType($type);
            if ($value === '') {
                continue;
            }
            $clean[mb_strtolower($value)] ??= $value;
            if (count($clean) >= self::MAX_TYPES) {
                break;
            }
        }

        return array_values($clean);
    }

    /**
     * Types d'un formulaire : types par défaut cochés (dans leur ordre), puis types ajoutés, un par
     * ligne.
     *
     * @param array<mixed> $checked
     * @return list<string>
     */
    public static function fromForm(array $checked, string $others): array
    {
        $defaults = array_values(array_filter(
            self::DEFAULT_TYPES,
            static fn (string $key): bool => in_array($key, $checked, true)
        ));

        return self::sanitizeTypes(array_merge($defaults, preg_split('/\R/u', $others) ?: []));
    }

    /**
     * Types ajoutés (hors liste par défaut) d'une liste réglée.
     *
     * @param list<string> $types
     * @return list<string>
     */
    public static function customTypes(array $types): array
    {
        return array_values(array_filter(
            $types,
            static fn (string $type): bool => !in_array($type, self::DEFAULT_TYPES, true)
        ));
    }

    /** Groupe du catalogue d'une politique : son type, sinon procédures ou « Autres ». */
    public static function groupOf(string $category, string $type): string
    {
        $type = self::sanitizeType($type);
        if ($type !== '') {
            return $type;
        }

        return $category === OperatingProcedureRules::CATEGORY_PROCEDURE ? self::GROUP_PROCEDURES : self::GROUP_OTHER;
    }

    /** Groupe demandé dans l'adresse (filtre) : vide pour « tous les types ». */
    public static function sanitizeGroup(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $value = trim((string) $value);
        if ($value === self::GROUP_PROCEDURES || $value === self::GROUP_OTHER) {
            return $value;
        }

        return self::sanitizeType($value);
    }

    /**
     * Garde les politiques du groupe demandé (vide : toutes).
     *
     * @template T of array<string, mixed>
     * @param list<T> $entries
     * @return list<T>
     */
    public static function filterByGroup(array $entries, string $group): array
    {
        if ($group === '') {
            return $entries;
        }

        return array_values(array_filter(
            $entries,
            static fn (array $entry): bool => mb_strtolower((string) ($entry['group'] ?? '')) === mb_strtolower($group)
        ));
    }

    /**
     * Nombre de politiques par groupe, dans l'ordre du catalogue : types réglés dans leur ordre,
     * puis les autres types par ordre alphabétique, puis les procédures, puis « Autres ». Seuls les
     * groupes présents dans la liste figurent.
     *
     * @param list<array<string, mixed>> $entries
     * @param list<string> $configured
     * @return array<string, int>
     */
    public static function groupCounts(array $entries, array $configured): array
    {
        $counts = [];
        foreach ($entries as $entry) {
            $group = (string) ($entry['group'] ?? '');
            $counts[$group] = ($counts[$group] ?? 0) + 1;
        }
        $ordered = [];
        foreach ($configured as $type) {
            if (isset($counts[$type])) {
                $ordered[$type] = $counts[$type];
                unset($counts[$type]);
            }
        }
        $tail = [];
        foreach ([self::GROUP_PROCEDURES, self::GROUP_OTHER] as $special) {
            if (isset($counts[$special])) {
                $tail[$special] = $counts[$special];
                unset($counts[$special]);
            }
        }
        uksort($counts, static fn ($a, $b): int => strnatcasecmp((string) $a, (string) $b));

        return $ordered + $counts + $tail;
    }

    /**
     * Regroupe la liste (déjà filtrée) par groupe, dans l'ordre du catalogue ; l'ordre des politiques
     * est gardé dans chaque groupe.
     *
     * @template T of array<string, mixed>
     * @param list<T> $entries
     * @param list<string> $configured
     * @return array<string, list<T>>
     */
    public static function groupEntries(array $entries, array $configured): array
    {
        $groups = array_fill_keys(array_map('strval', array_keys(self::groupCounts($entries, $configured))), []);
        foreach ($entries as $entry) {
            $groups[(string) ($entry['group'] ?? '')][] = $entry;
        }

        return $groups;
    }
}
