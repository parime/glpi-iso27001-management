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
use Glpi\Search\SearchOption;

/**
 * Filtres des listes sur une valeur choisie dans une liste (statut, traitement, catégorie...).
 *
 * Deux cas que la recherche de GLPI ne traite pas seule :
 * - le choix « vide » d'une liste (« Aucune décision », « Pas encore classé ») : GLPI ignore tout
 *   critère dont la valeur est une chaîne vide, la liste revenait donc entière. Dans un formulaire de
 *   recherche, ce choix porte la valeur NONE, traduite ici en « champ vide » ;
 * - les champs qui gardent plusieurs valeurs (liste à virgules ou JSON) : « est » cherche la valeur
 *   parmi celles de la liste.
 */
final class ChoiceSearch
{
    /** Valeur, dans un critère de recherche, du choix dont la valeur enregistrée est vide. */
    public const NONE = 'grc_none';

    /** Champs qui gardent plusieurs valeurs. */
    private const LIST_FIELDS = [
        Audit::class              => ['risk_categories'],
        ProcessingActivity::class => ['data_subjects', 'data_categories', 'sensitive_data'],
    ];

    /**
     * Choix d'une liste ; dans un formulaire de recherche, le choix vide devient sélectionnable.
     *
     * @param array<int|string, mixed> $choices
     *
     * @return array<int|string, mixed>
     */
    public static function choices(string $name, array $choices): array
    {
        if (!str_contains($name, 'criteria[') || !array_key_exists('', $choices)) {
            return $choices;
        }
        $built = [];
        foreach ($choices as $key => $label) {
            $built[$key === '' ? self::NONE : $key] = $label;
        }

        return $built;
    }

    /**
     * Liste déroulante de getSpecificValueToSelect() (texte HTML de GLPI), choix vide compris.
     *
     * @param array<int|string, mixed> $choices
     * @param array<string, mixed>     $options
     */
    public static function select(string $name, array $choices, array $options = []): string
    {
        return (string) Dropdown::showFromArray(
            $name,
            self::choices($name, $choices),
            ['display' => false] + $options
        );
    }

    /**
     * Liste des éléments d'un type du plugin (risque, mesure, audit), dans les entités de la session.
     *
     * @param class-string<CommonDBTM> $itemtype
     */
    public static function itemSelect(string $itemtype, string $name, mixed $value): string
    {
        return (string) $itemtype::dropdown([
            'name'    => $name,
            'value'   => is_numeric($value) ? (int) $value : 0,
            'display' => false,
        ]);
    }

    /**
     * Critère d'une option traitée ici (Hooks::AUTO_ADD_WHERE), null pour laisser faire GLPI.
     *
     * @return array<int|string, mixed>|null
     */
    public static function addWhere(string $itemtype, int $option, mixed $value, string $searchtype, bool $nott): ?array
    {
        if (!in_array($searchtype, ['equals', 'notequals'], true) || !is_scalar($value)) {
            return null;
        }
        $value = (string) $value;
        $lists = self::LIST_FIELDS[$itemtype] ?? [];
        if ($value !== self::NONE && $lists === []) {
            return null;
        }
        $definition = SearchOption::getOptionsForItemtype($itemtype)[$option] ?? [];
        $field = (string) ($definition['field'] ?? '');
        $table = (string) ($definition['table'] ?? '');
        $isList = in_array($field, $lists, true);
        if ($field === '' || $table !== $itemtype::getTable() || ($value !== self::NONE && !$isList)) {
            return null;
        }

        $column = $table . '.' . $field;
        $found = $value === self::NONE
            ? [[$column => $isList ? ['', '[]'] : ''], [$column => null]]
            : self::inList($column, $value);

        if (($searchtype === 'notequals') === $nott) {
            return ['OR' => $found];
        }
        $others = [['NOT' => ['OR' => $found]]];
        // Un champ jamais rempli (NULL) n'a pas la valeur exclue.
        if ($value !== self::NONE) {
            $others[] = [$column => null];
        }

        return ['OR' => $others];
    }

    /**
     * Valeur présente dans une liste à virgules (« a,b ») ou JSON (« ["a","b"] »).
     *
     * @return list<array<string, mixed>>
     */
    private static function inList(string $column, string $value): array
    {
        $value = addcslashes($value, '%_\\');

        return [
            [$column => ['LIKE', $value]],
            [$column => ['LIKE', $value . ',%']],
            [$column => ['LIKE', '%,' . $value]],
            [$column => ['LIKE', '%,' . $value . ',%']],
            [$column => ['LIKE', '%"' . $value . '"%']],
        ];
    }
}
