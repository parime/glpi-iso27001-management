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
use Glpi\DBAL\QuerySubQuery;

/**
 * Issue #1505 (lot 2) : option de recherche « Normes » des objets communs (ItemStandard::ITEMTYPES),
 * affichable en colonne et donc reprise par les exports CSV, PDF et ODS du moteur de recherche, et
 * critères partagés avec le filtre « Norme » du tableau de bord (StandardDashboardFilter).
 *
 * Le filtre ne fait que restreindre : la recherche garde toujours le périmètre de la session
 * (ItemStandard::restrictSearch()), et seules les normes actives auxquelles la session a accès sont
 * proposées. Un objet sans rattachement :
 * - dans la recherche, « Normes est ISO 9001 » ne retient que les objets rattachés à ISO 9001 (la
 *   colonne les montre) ; la valeur « Sans rattachement » retrouve les objets sans norme ;
 * - dans le tableau de bord, une norme choisie retient ses objets ET ceux sans rattachement, qui
 *   relèvent de toute norme (règle de l'issue #1529, ItemStandard::visibleWith()).
 *
 * Classe d'affichage seulement (clé « itemtype » de l'option) : aucun écran, aucun droit propre.
 */
final class ItemStandardSearch extends CommonDBTM
{
    /** Identifiant de l'option de recherche, le même pour les sept classes. */
    public const SEARCH_OPTION = 1505;

    /** Valeur « sans rattachement ». */
    public const NONE = 'none';

    public static function getTable($classname = null)
    {
        return ItemStandard::TABLE;
    }

    public static function getTypeName($nb = 0)
    {
        return _x('item standards tab', 'Standards', 'grcmanager');
    }

    /**
     * Option ajoutée par chaque classe commune à la fin de son rawSearchOptions().
     *
     * @return list<array<string, mixed>>
     */
    public static function optionsFor(string $itemtype): array
    {
        if (!in_array($itemtype, ItemStandard::ITEMTYPES, true)) {
            return [];
        }

        return [[
            'id'            => self::SEARCH_OPTION,
            'table'         => ItemStandard::TABLE,
            'field'         => 'standard',
            'name'          => self::getTypeName(2),
            'itemtype'      => self::class,
            'datatype'      => 'specific',
            'searchtype'    => ['equals', 'notequals', 'contains', 'notcontains'],
            'forcegroupby'  => true,
            'massiveaction' => false,
            'nosort'        => true,
            'joinparams'    => ['jointype' => 'itemtype_item'],
        ]];
    }

    /**
     * Valeurs proposées : normes actives auxquelles la session a accès, puis « Sans rattachement ».
     *
     * @return array<string, string>
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (StandardRights::granted() as $standard) {
            $choices[$standard] = ActiveStandards::label($standard);
        }
        if ($choices !== []) {
            $choices[self::NONE] = __('No standard linked', 'grcmanager');
        }

        return $choices;
    }

    /**
     * Critère des objets de $itemtype (table $table) qui répondent à la valeur $value :
     * - « Sans rattachement » : les objets sans norme ;
     * - une norme proposée : les objets qui y sont rattachés, plus ceux sans rattachement si
     *   $withUnlinked (tableau de bord) ;
     * - toute autre valeur (norme inactive, non accessible, inconnue) : aucun objet.
     *
     * @return array<int|string, mixed>
     */
    public static function criteria(string $itemtype, string $table, string $value, bool $withUnlinked): array
    {
        if (!array_key_exists($value, self::choices())) {
            return [$table . '.id' => 0];
        }
        $unlinked = ['NOT' => [$table . '.id' => self::linked($itemtype, [])]];
        if ($value === self::NONE) {
            return $unlinked;
        }
        $linked = [$table . '.id' => self::linked($itemtype, [$value])];

        return $withUnlinked ? ['OR' => [$unlinked, $linked]] : $linked;
    }

    /**
     * Hooks::AUTO_ADD_WHERE (plugin_grcmanager_addWhere()) : critère de l'option « Normes ». « est »
     * et « n'est pas » prennent une valeur proposée ; « contient » cherche le texte dans le nom des
     * normes proposées (et dans « Sans rattachement »). Null pour une autre option.
     *
     * $nott vient du lien « ET NON » ; pour « ne contient pas », GLPI l'a déjà inversé avant d'appeler
     * le crochet (SQLProvider::getWhereCriteria()), pas pour « n'est pas ».
     *
     * @return array<int|string, mixed>|null
     */
    public static function addWhere(string $itemtype, int $option, mixed $value, string $searchtype, bool $nott): ?array
    {
        if ($option !== self::SEARCH_OPTION || !in_array($itemtype, ItemStandard::ITEMTYPES, true)) {
            return null;
        }
        $table = $itemtype::getTable();
        $value = trim((string) $value);
        $exclude = ($searchtype === 'notequals') !== $nott;
        if (in_array($searchtype, ['contains', 'notcontains'], true)) {
            if ($value === '') {
                return [$table . '.id' => ['>', 0]];
            }
            $matches = array_keys(array_filter(
                self::choices(),
                static fn (string $label, string $key): bool => mb_stripos($label, $value) !== false
                    || stripos($key, $value) !== false,
                ARRAY_FILTER_USE_BOTH
            ));
            $any = array_map(
                static fn (string $key): array => self::criteria($itemtype, $table, $key, false),
                $matches
            );
            $found = $any === [] ? [$table . '.id' => 0] : ['OR' => $any];
        } else {
            $found = self::criteria($itemtype, $table, $value, false);
        }

        return $exclude ? ['NOT' => $found] : $found;
    }

    /** Sous-requête des objets de $itemtype rattachés à l'une des normes $standards (à une norme si vide). */
    private static function linked(string $itemtype, array $standards): QuerySubQuery
    {
        $where = ['itemtype' => $itemtype];
        if ($standards !== []) {
            $where['standard'] = $standards;
        }

        return new QuerySubQuery(['SELECT' => 'items_id', 'FROM' => ItemStandard::TABLE, 'WHERE' => $where]);
    }

    /**
     * Libellé d'une norme dans la colonne et les exports (texte seul).
     *
     * @param array<string, mixed>|string $values
     * @param array<string, mixed> $options
     */
    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        $key = is_array($values) ? (string) ($values[$field] ?? '') : (string) $values;
        if ($field !== 'standard') {
            return parent::getSpecificValueToDisplay($field, $values, $options);
        }
        $label = ActiveStandards::label($key);

        return htmlescape($label !== '' ? $label : $key);
    }

    /**
     * Liste des valeurs proposées pour « est » et « n'est pas ».
     *
     * @param array<string, mixed>|string $values
     * @param array<string, mixed> $options
     */
    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if ($field !== 'standard') {
            return parent::getSpecificValueToSelect($field, $name, $values, $options);
        }
        $value = is_array($values) ? (string) ($values[$field] ?? '') : (string) $values;

        return Dropdown::showFromArray($name, self::choices(), ['value' => $value, 'display' => false]);
    }
}
