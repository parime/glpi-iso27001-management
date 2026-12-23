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
use GlpiPlugin\Grcmanager\Services\Acn\AcnRules;
use GlpiPlugin\Grcmanager\Services\Acn\NationalRegisterRules;
use GlpiPlugin\Grcmanager\Services\Perimeter\PerimeterRules;
use Log;
use Session;

/**
 * Registres nationaux de NIS2 tenus par entité (ReCyF #599, NIS2 Portugal #1255) : catégorie réglée
 * par entité, création des fiches du catalogue, registres accessibles, saisie (applicabilité, état,
 * justification) et fiches du registre. La classe donne ses règles (registerRules()), son catalogue
 * (isCatalogCode()) et le message de justification ; ENTITIES_TABLE est la table des catégories.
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

    /** Code présent dans le catalogue du registre. */
    abstract protected static function isCatalogCode(string $code): bool;

    /** Message affiché quand une fiche non applicable n'est pas justifiée. */
    abstract protected static function justificationRequiredMessage(): string;

    // ------------------------------------------------------------------
    // Catégorie par entité et création des fiches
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
     * Crée les fiches absentes du registre de l'entité (tout le catalogue). Rejouable.
     *
     * @return int nombre de fiches créées
     */
    public static function seed(int $entityId): int
    {
        global $DB;

        $existing = [];
        foreach (
            $DB->request([
                'SELECT' => ['code'],
                'FROM'   => self::getTable(),
                'WHERE'  => ['entities_id' => $entityId],
            ]) as $row
        ) {
            $existing[] = (string) $row['code'];
        }
        $created = 0;
        foreach (self::registerRules()::missingCodes($existing) as $code) {
            $requirement = new self();
            if (
                $requirement->add([
                    'entities_id'           => $entityId,
                    'code'                  => $code,
                    'applicability'         => 'yes',
                    'implementation_status' => 'not_started',
                    '_no_history'           => true,
                ])
            ) {
                $created++;
            }
        }

        return $created;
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

    public function prepareInputForAdd($input)
    {
        $input['entities_id']  = (int) ($input['entities_id'] ?? EntityPerimeter::activeEntity());
        $input['is_recursive'] = 1;
        if (!self::isCatalogCode((string) ($input['code'] ?? ''))) {
            return false;
        }

        return $this->normalizeInput($input, []);
    }

    public function prepareInputForUpdate($input)
    {
        // Le code (ou numéro) identifie la fiche dans le catalogue et dans le registre de son entité.
        unset($input['code'], $input['entities_id'], $input['is_recursive']);

        return $this->normalizeInput($input, $this->fields);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $current
     * @return array<string, mixed>|false
     */
    private function normalizeInput(array $input, array $current)
    {
        if (array_key_exists('applicability', $input)) {
            $input['applicability'] = AcnRules::normalizeApplicability($input['applicability']);
        }
        if (array_key_exists('implementation_status', $input)) {
            $input['implementation_status'] = AcnRules::normalizeStatus($input['implementation_status']);
        }
        if (array_key_exists('users_id', $input)) {
            $input['users_id'] = max(0, (int) $input['users_id']);
        }
        if (array_key_exists('due_date', $input) && in_array($input['due_date'], ['', null, 'NULL'], true)) {
            $input['due_date'] = 'NULL';
        }
        if (AcnRules::errors(array_merge($current, $input)) !== []) {
            Session::addMessageAfterRedirect(
                htmlescape(self::justificationRequiredMessage()),
                false,
                ERROR
            );

            return false;
        }

        return $input;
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
