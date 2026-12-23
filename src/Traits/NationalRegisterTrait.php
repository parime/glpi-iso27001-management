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

use Document_Item;
use Dropdown;
use Entity;
use GlpiPlugin\Grcmanager\EntityPerimeter;
use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Perimeter\PerimeterRules;
use Log;
use Session;

/**
 * Registres nationaux de NIS2 tenus par entité (NIS2 Italia #703, ReCyF #599, NIS2 Portugal #1255) :
 * catégorie réglée par entité, registres accessibles et registre ouvert, entités de la
 * configuration, onglets et fiches du registre. La classe donne ses règles (registerRules()) et la
 * création de ses fiches (seed()) ; ENTITIES_TABLE est la table des catégories.
 */
trait NationalRegisterTrait
{
    /** @var array<int, string>|null entité => catégorie, lu une fois par requête */
    private static ?array $registerCategories = null;

    /**
     * Règles pures du registre (catégories, catalogue de la catégorie, fiches manquantes).
     *
     * @return class-string<NationalRegisterRules>
     */
    abstract protected static function registerRules(): string;

    /**
     * Crée les fiches absentes du registre de l'entité. Rejouable.
     *
     * @return int nombre de fiches créées
     */
    abstract public static function seed(int $entityId): int;

    // ------------------------------------------------------------------
    // Catégorie par entité
    // ------------------------------------------------------------------

    /**
     * Catégorie réglée par entité.
     *
     * @return array<int, string>
     */
    public static function categories(): array
    {
        global $DB;

        if (self::$registerCategories === null) {
            self::$registerCategories = [];
            if ($DB->tableExists(self::ENTITIES_TABLE)) {
                foreach ($DB->request(['FROM' => self::ENTITIES_TABLE]) as $row) {
                    $category = self::registerRules()::normalizeCategory($row['category']);
                    if ($category !== '') {
                        self::$registerCategories[(int) $row['entities_id']] = $category;
                    }
                }
            }
        }

        return self::$registerCategories;
    }

    public static function resetCategories(): void
    {
        self::$registerCategories = null;
    }

    public static function categoryOf(int $entityId): string
    {
        return self::categories()[$entityId] ?? '';
    }

    /**
     * Règle la catégorie d'une entité ('' la retire) et crée les fiches qui lui manquent. Retirer la
     * catégorie ne supprime aucune fiche : le registre réapparaît tel quel si elle est remise.
     *
     * @return int nombre de fiches créées
     */
    public static function setCategory(int $entityId, string $category): int
    {
        global $DB;

        $category = self::registerRules()::normalizeCategory($category);
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $existing = $DB->request(['FROM' => self::ENTITIES_TABLE, 'WHERE' => ['entities_id' => $entityId]])->current();
        if ($category === '') {
            if ($existing !== null) {
                $DB->delete(self::ENTITIES_TABLE, ['entities_id' => $entityId]);
            }
            self::resetCategories();

            return 0;
        }
        if ($existing === null) {
            $DB->insert(self::ENTITIES_TABLE, [
                'entities_id' => $entityId, 'category' => $category, 'date_creation' => $now, 'date_mod' => $now,
            ]);
        } elseif ((string) $existing['category'] !== $category) {
            $DB->update(
                self::ENTITIES_TABLE,
                ['category' => $category, 'date_mod' => $now],
                ['entities_id' => $entityId]
            );
        }
        self::resetCategories();

        return self::seed($entityId);
    }

    /**
     * Entité dont le registre s'applique à $entityId (par défaut l'entité active), null sans
     * registre.
     */
    public static function registerEntity(?int $entityId = null): ?int
    {
        return self::registerRules()::registerEntity(
            PerimeterRules::chain($entityId ?? EntityPerimeter::activeEntity(), EntityPerimeter::parents()),
            self::categories()
        );
    }

    /**
     * Registres que la personne peut ouvrir : celui de l'entité active, puis ceux des entités actives
     * de la session qui ont une catégorie (vue arborescente).
     *
     * @return array<int, array{name: string, category: string}>
     */
    public static function availableRegisters(): array
    {
        $registers = [];
        $own = self::registerEntity();
        $candidates = $own !== null ? [$own] : [];
        foreach ((array) ($_SESSION['glpiactiveentities'] ?? []) as $entityId) {
            if (self::categoryOf((int) $entityId) !== '') {
                $candidates[] = (int) $entityId;
            }
        }
        foreach (array_unique($candidates) as $entityId) {
            if (Session::haveAccessToEntity($entityId, true)) {
                $registers[$entityId] = [
                    'name'     => Dropdown::getDropdownName(Entity::getTable(), $entityId),
                    'category' => self::categoryOf($entityId),
                ];
            }
        }

        return $registers;
    }

    /**
     * Registre ouvert : celui demandé s'il fait partie des registres accessibles, sinon celui de
     * l'entité active, sinon le premier accessible ; null sans aucun registre.
     *
     * @param array<int, array{name: string, category: string}> $registers voir availableRegisters()
     */
    public static function selectedRegister(array $registers, mixed $requested): ?int
    {
        if (is_numeric($requested) && isset($registers[(int) $requested])) {
            return (int) $requested;
        }
        $own = self::registerEntity();
        if ($own !== null && isset($registers[$own])) {
            return $own;
        }
        $first = array_key_first($registers);

        return $first === null ? null : (int) $first;
    }

    /**
     * Entités proposées dans la configuration : celles de la session, avec leur catégorie.
     *
     * @return list<array{id: int, name: string, category: string}>
     */
    public static function configRows(): array
    {
        $rows = [];
        foreach ((array) ($_SESSION['glpiactiveentities'] ?? [0]) as $entityId) {
            $entityId = (int) $entityId;
            $rows[] = [
                'id'       => $entityId,
                'name'     => Dropdown::getDropdownName(Entity::getTable(), $entityId),
                'category' => self::categoryOf($entityId),
            ];
        }
        usort($rows, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return array_slice($rows, 0, 500);
    }

    // ------------------------------------------------------------------
    // Saisie
    // ------------------------------------------------------------------

    public function defineTabs($options = [])
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs)
            ->addStandardTab(Document_Item::class, $tabs, $options)
            ->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    // ------------------------------------------------------------------
    // Registre, synthèse et exports
    // ------------------------------------------------------------------

    /**
     * Fiches du registre d'une entité, dans le catalogue de sa catégorie.
     *
     * @return list<array<string, mixed>>
     */
    public static function registerRows(int $entityId): array
    {
        global $DB;

        $category = self::categoryOf($entityId);
        if ($category === '') {
            return [];
        }
        $rows = iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['entities_id' => $entityId],
        ]), false);

        return self::registerRules()::inCatalog($rows, $category);
    }
}
