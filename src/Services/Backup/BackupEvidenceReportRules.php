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

namespace GlpiPlugin\Grcmanager\Services\Backup;

/**
 * Issue #1645 : règles pures du rapport de preuve des sauvegardes par groupe de processus métier
 * (variante, filtre du périmètre, synthèses chiffrées). Aucune lecture de la base ni de la session.
 */
final class BackupEvidenceReportRules
{
    /** Version interne : détail des actifs, travaux, outils et écarts. */
    public const VARIANT_INTERNAL = 'internal';

    /** Version externe (auditeur, client) : synthèse chiffrée sans nom d'actif ni adresse. */
    public const VARIANT_EXTERNAL = 'external';

    /** Filtre de catégorie : toutes les catégories. */
    public const ALL_CATEGORIES = -1;

    public static function normalizeVariant(mixed $value): string
    {
        return $value === self::VARIANT_EXTERNAL ? self::VARIANT_EXTERNAL : self::VARIANT_INTERNAL;
    }

    /**
     * Catégorie demandée : -1 toutes, 0 sans catégorie, sinon un identifiant positif.
     */
    public static function normalizeCategory(mixed $value): int
    {
        if (!is_scalar($value) || $value === '' || !is_numeric($value)) {
            return self::ALL_CATEGORIES;
        }

        return max(self::ALL_CATEGORIES, (int) $value);
    }

    /**
     * Identifiants de processus demandés (positifs, uniques, triés).
     *
     * @return list<int>
     */
    public static function normalizeProcessIds(mixed $value): array
    {
        if (!is_array($value)) {
            $value = is_scalar($value) && $value !== '' ? [$value] : [];
        }
        $ids = [];
        foreach ($value as $id) {
            if (is_scalar($id) && is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        ksort($ids);

        return array_values($ids);
    }

    /**
     * Un processus est-il dans le périmètre demandé ?
     *
     * @param list<int> $processIds vide = tous les processus de la catégorie
     */
    public static function inScope(int $processId, int $processCategory, int $category, array $processIds): bool
    {
        if ($processIds !== [] && !in_array($processId, $processIds, true)) {
            return false;
        }

        return $category === self::ALL_CATEGORIES || $category === $processCategory;
    }

    /**
     * Les actifs sans processus métier ne figurent que dans le rapport complet (sans filtre).
     *
     * @param list<int> $processIds
     */
    public static function includesAssetsWithoutProcess(int $category, array $processIds): bool
    {
        return $category === self::ALL_CATEGORIES && $processIds === [];
    }

    /**
     * Restaurations testées d'une liste d'actifs : nombre par état et tests avec une preuve jointe.
     *
     * @param list<array{restore: string, restore_test_id?: int}> $rows
     * @param array<int, bool> $documented identifiant de test => preuve jointe
     * @return array{recent: int, old: int, failed: int, never: int, documented: int}
     */
    public static function restoreSummary(array $rows, array $documented): array
    {
        $summary = [
            BackupCoverageRules::RESTORE_RECENT => 0,
            BackupCoverageRules::RESTORE_OLD    => 0,
            BackupCoverageRules::RESTORE_FAILED => 0,
            BackupCoverageRules::RESTORE_NEVER  => 0,
            'documented'                        => 0,
        ];
        foreach ($rows as $row) {
            $state = array_key_exists($row['restore'], $summary) && $row['restore'] !== 'documented'
                ? $row['restore'] : BackupCoverageRules::RESTORE_NEVER;
            $summary[$state]++;
            $testId = (int) ($row['restore_test_id'] ?? 0);
            if ($testId > 0 && ($documented[$testId] ?? false)) {
                $summary['documented']++;
            }
        }

        return $summary;
    }

    /**
     * Actifs distincts (clé itemtype:id) d'une liste de groupes d'actifs.
     *
     * @param list<list<array{key: string}>> $lists
     * @return list<array<string, mixed>>
     */
    public static function uniqueAssets(array $lists): array
    {
        $unique = [];
        foreach ($lists as $rows) {
            foreach ($rows as $row) {
                $unique[(string) $row['key']] ??= $row;
            }
        }

        return array_values($unique);
    }
}
