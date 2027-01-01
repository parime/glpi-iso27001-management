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

namespace GlpiPlugin\Grcmanager;

use GlpiPlugin\Grcmanager\Compat\Base\ProductAliasBase;
use Session;

/**
 * One GLPI software name (the exact string as it appears in `glpi_softwares.name` on this
 * instance's inventory) manually declared as an alias of a CanonicalProduct -
 * several per product, managed inline on that product's own form (see
 * CanonicalProduct::showProductAliases()), no menu/search screen of its own, same
 * convention as ObjectiveMeasurement.
 *
 * Matched by GlpiPlugin\Grcmanager\Services\Cve\InventoryCveMatcher by exact string equality only
 * - never a fuzzy/normalized match, same "no invented correlation" principle as the rest of this
 * plugin family.
 *
 * Uses CanonicalProduct's own right rather than a dedicated one: a product alias
 * has no meaningful access boundary of its own, separate from the product it documents.
 */
class ProductAlias extends ProductAliasBase
{
    public const RIGHTNAME = SectionRights::ASSET;

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_grcmanager_productaliases';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Software alias', 'Software aliases', $nb, 'grcmanager');
    }

    /** Le nom du logiciel tient lieu de nom : les messages de GLPI affichaient « N/A ». */
    public static function getNameField()
    {
        return 'alias';
    }

    /**
     * `alias` is UNIQUE in the database (one GLPI software name can only ever point to one
     * canonical product, see Installer.php): without this check, a duplicate submission reaches
     * CommonDBTM::add()'s raw INSERT and surfaces as an uncaught RuntimeException (HTTP 500,
     * confirmed live against a real GLPI instance for the sibling CpeReference,
     * same underlying issue here) instead of the normal Session::addMessageAfterRedirect() error
     * flow every other validation failure in this plugin uses.
     */
    public function prepareInputForAdd($input)
    {
        $input = FieldLimits::cutTexts($this, $input);
        $alias = trim((string) ($input['alias'] ?? ''));

        if ($alias === '') {
            Session::addMessageAfterRedirect(
                __('Please enter an alias.', 'grcmanager'),
                false,
                ERROR
            );

            return false;
        }

        global $DB;
        // Ligne restée sans produit (produit supprimé avant que sa suppression n'efface ses
        // identifiants) : elle ne doit pas bloquer une nouvelle saisie sur la clé unique.
        $orphans = $DB->request([
            'SELECT'    => [self::getTable() . '.id'],
            'FROM'      => self::getTable(),
            'LEFT JOIN' => [
                CanonicalProduct::getTable() => [
                    'FKEY' => [
                        self::getTable() => 'plugin_grcmanager_canonicalproducts_id',
                        CanonicalProduct::getTable() => 'id',
                    ],
                ],
            ],
            'WHERE'     => [
                self::getTable() . '.alias'                    => $alias,
                CanonicalProduct::getTable() . '.id' => null,
            ],
        ]);
        foreach ($orphans as $orphan) {
            $DB->delete(self::getTable(), ['id' => (int) $orphan['id']]);
        }
        $existing = $DB->request([
            'SELECT' => ['manufacturer', 'product'],
            'FROM'   => CanonicalProduct::getTable(),
            'INNER JOIN' => [
                self::getTable() => [
                    'FKEY' => [
                        self::getTable() => 'plugin_grcmanager_canonicalproducts_id',
                        CanonicalProduct::getTable() => 'id',
                    ],
                ],
            ],
            'WHERE' => [self::getTable() . '.alias' => $alias],
        ])->current();

        if ($existing !== null) {
            Session::addMessageAfterRedirect(
                sprintf(
                    __('This alias is already attached to product "%s / %s".', 'grcmanager'),
                    $existing['manufacturer'],
                    $existing['product']
                ),
                false,
                ERROR
            );

            return false;
        }

        $input['alias'] = $alias;

        return $input;
    }

    /**
     * @return list<array{id: int, alias: string}>
     */
    public static function getForCanonicalProduct(int $canonicalProductId): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'alias'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['plugin_grcmanager_canonicalproducts_id' => $canonicalProductId],
                'ORDER'  => 'alias ASC',
            ]) as $row
        ) {
            $rows[] = ['id' => (int) $row['id'], 'alias' => (string) $row['alias']];
        }

        return $rows;
    }

    /**
     * Resolves a raw GLPI software name to its canonical product id, or null if no alias matches
     * - an unmatched software must be silently skipped by the caller, never guessed at (see class
     * docblock).
     */
    public static function resolveCanonicalProductId(string $softwareName): ?int
    {
        global $DB;

        foreach (
            $DB->request([
                'SELECT' => ['plugin_grcmanager_canonicalproducts_id'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['alias' => $softwareName],
            ]) as $row
        ) {
            return (int) $row['plugin_grcmanager_canonicalproducts_id'];
        }

        return null;
    }
}
