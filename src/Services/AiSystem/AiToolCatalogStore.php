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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

use GlpiPlugin\Grcmanager\Install\AiToolUsageTables;
use GlpiPlugin\Grcmanager\Services\AiSystem\AiToolUsageRules as Rules;

/**
 * Issue #1825 : lecture et écriture du catalogue des outils d'IA connus (table
 * glpi_plugin_grcmanager_aitools). Les droits sont contrôlés par l'appelant (bloc de configuration) ;
 * les méthodes renvoient un code d'erreur plutôt qu'un texte, traduit par l'écran.
 */
final class AiToolCatalogStore
{
    public const ERROR_NAME = 'name';
    public const ERROR_DUPLICATE = 'duplicate';
    public const ERROR_TERMS = 'terms';
    public const ERROR_NOT_FOUND = 'not_found';

    /**
     * Outils du catalogue, par nom.
     *
     * @return list<array{id: int, name: string, vendor: string, kind: string, terms: list<string>,
     *     is_active: bool}>
     */
    public static function all(bool $activeOnly = false): array
    {
        global $DB;

        if (!$DB->tableExists(AiToolUsageTables::TOOLS)) {
            return [];
        }
        $criteria = ['FROM' => AiToolUsageTables::TOOLS, 'ORDER' => 'name'];
        if ($activeOnly) {
            $criteria['WHERE'] = ['is_active' => 1];
        }
        $tools = [];
        foreach ($DB->request($criteria) as $row) {
            $tools[] = [
                'id'        => (int) $row['id'],
                'name'      => (string) $row['name'],
                'vendor'    => (string) $row['vendor'],
                'kind'      => Rules::sanitizeKind($row['kind']),
                'terms'     => Rules::decodeTerms(isset($row['terms']) ? (string) $row['terms'] : null),
                'is_active' => (bool) $row['is_active'],
            ];
        }

        return $tools;
    }

    /**
     * Saisie nettoyée d'un outil, ou code d'erreur.
     *
     * @param array<string, mixed> $input
     * @return array{name: string, vendor: string, kind: string, terms: string, is_active: int}|string
     */
    public static function sanitize(array $input): array|string
    {
        $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 255);
        if ($name === '') {
            return self::ERROR_NAME;
        }
        $terms = Rules::parseTerms((string) ($input['terms'] ?? ''));
        if ($terms === []) {
            return self::ERROR_TERMS;
        }

        return [
            'name'      => $name,
            'vendor'    => mb_substr(trim((string) ($input['vendor'] ?? '')), 0, 255),
            'kind'      => Rules::sanitizeKind($input['kind'] ?? ''),
            'terms'     => (string) json_encode($terms, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'is_active' => empty($input['is_active']) ? 0 : 1,
        ];
    }

    /** Un autre outil porte-t-il déjà ce nom ? */
    private static function nameTaken(string $name, int $exceptId = 0): bool
    {
        global $DB;

        $where = ['name' => $name];
        if ($exceptId > 0) {
            $where['NOT'] = ['id' => $exceptId];
        }

        return count($DB->request(['SELECT' => 'id', 'FROM' => AiToolUsageTables::TOOLS, 'WHERE' => $where])) > 0;
    }

    /**
     * Ajoute un outil : son identifiant, ou un code d'erreur.
     *
     * @param array<string, mixed> $input
     */
    public static function add(array $input): int|string
    {
        global $DB;

        $fields = self::sanitize($input);
        if (is_string($fields)) {
            return $fields;
        }
        if (self::nameTaken($fields['name'])) {
            return self::ERROR_DUPLICATE;
        }
        $now = date('Y-m-d H:i:s');
        $DB->insert(AiToolUsageTables::TOOLS, $fields + ['date_creation' => $now, 'date_mod' => $now]);

        return (int) $DB->insertId();
    }

    /**
     * Modifie un outil : null, ou un code d'erreur.
     *
     * @param array<string, mixed> $input
     */
    public static function update(int $id, array $input): ?string
    {
        global $DB;

        if (self::find($id) === null) {
            return self::ERROR_NOT_FOUND;
        }
        $fields = self::sanitize($input);
        if (is_string($fields)) {
            return $fields;
        }
        if (self::nameTaken($fields['name'], $id)) {
            return self::ERROR_DUPLICATE;
        }
        $DB->update(AiToolUsageTables::TOOLS, $fields + ['date_mod' => date('Y-m-d H:i:s')], ['id' => $id]);

        return null;
    }

    /** Supprime un outil et le souvenir des tickets ouverts pour lui (les tickets restent). */
    public static function delete(int $id): bool
    {
        global $DB;

        if (self::find($id) === null) {
            return false;
        }
        $DB->delete(AiToolUsageTables::TICKETS, ['plugin_grcmanager_aitools_id' => $id]);

        return (bool) $DB->delete(AiToolUsageTables::TOOLS, ['id' => $id]);
    }

    /**
     * Un outil du catalogue, ou null.
     *
     * @return array{id: int, name: string, vendor: string, kind: string, terms: list<string>,
     *     is_active: bool}|null
     */
    public static function find(int $id): ?array
    {
        foreach (self::all() as $tool) {
            if ($tool['id'] === $id) {
                return $tool;
            }
        }

        return null;
    }

    /**
     * Ajoute les outils du catalogue livré absents (par leur nom), sans modifier ni réactiver les
     * autres. Nombre d'outils ajoutés.
     */
    public static function restoreDefaults(): int
    {
        global $DB;

        if (!$DB->tableExists(AiToolUsageTables::TOOLS)) {
            return 0;
        }
        $added = 0;
        foreach (AiToolCatalogDefaults::TOOLS as $tool) {
            if (self::nameTaken($tool['name'])) {
                continue;
            }
            $result = self::add([
                'name'      => $tool['name'],
                'vendor'    => $tool['vendor'],
                'kind'      => $tool['kind'],
                'terms'     => implode("\n", $tool['terms']),
                'is_active' => 1,
            ]);
            if (is_int($result) && $result > 0) {
                $added++;
            }
        }

        return $added;
    }
}
