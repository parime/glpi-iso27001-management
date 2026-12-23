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

namespace GlpiPlugin\Grcmanager\Services\Acn;

/**
 * Règles pures communes aux registres nationaux de NIS2 tenus par entité (NationalRegisterTrait) :
 * même forme pour ReCyF (RecyfRules) et NIS2 Portugal (Dl125Rules).
 */
interface NationalRegisterRules
{
    /** Catégorie connue du registre, '' sinon. */
    public static function normalizeCategory(mixed $value): string;

    /**
     * Fiches du catalogue de la catégorie.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function inCatalog(array $rows, string $category): array;

    /**
     * Codes du catalogue absents du registre.
     *
     * @param list<string> $existing codes déjà enregistrés
     * @return list<string>
     */
    public static function missingCodes(array $existing): array;

    /**
     * Entité la plus proche qui a une catégorie, null sinon.
     *
     * @param list<int> $chain entité puis ses parents jusqu'à la racine
     * @param array<int, string> $categories entité => catégorie réglée
     */
    public static function registerEntity(array $chain, array $categories): ?int;
}
