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

namespace GlpiPlugin\Grcmanager\Config;

use Config;
use GlpiPlugin\Grcmanager\AuditLog;
use GlpiPlugin\Grcmanager\Services\Supplier\CriticalityRules as Rules;

/**
 * Issue #1867 : grille de criticité inhérente des fournisseurs (poids, seuils, exigences par
 * niveau), en JSON dans le contexte plugin:grcmanager, supprimé à la désinstallation avec les autres
 * réglages. La changer ne reclasse aucun fournisseur : chaque fiche signale l'écart et attend un
 * enregistrement.
 */
final class SupplierCriticalitySettings
{
    public const CONTEXT = 'plugin:grcmanager';

    public const RUBRIC_KEY = 'supplier_criticality_rubric';

    /**
     * @return array{
     *     weights: array<string, int>,
     *     thresholds: array<string, int>,
     *     tiers: array<string, array{months: int, template: int, documents: list<string>}>
     * }
     */
    public static function load(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [self::RUBRIC_KEY]);
        $stored = json_decode((string) ($values[self::RUBRIC_KEY] ?? ''), true);

        return Rules::normalizeRubric(is_array($stored) ? $stored : []);
    }

    /**
     * Enregistre la grille reçue ; faux si ses seuils ne sont pas strictement décroissants.
     *
     * @param array<mixed> $input
     */
    public static function save(array $input): bool
    {
        if (!Rules::thresholdsValid(Rules::thresholds($input))) {
            return false;
        }
        $before = self::load();
        $after = Rules::normalizeRubric($input);
        if ($after !== $before) {
            Config::setConfigurationValues(self::CONTEXT, [self::RUBRIC_KEY => (string) json_encode($after)]);
            AuditLog::record('config_change', 'Config', 0, 0, 'success', [
                self::RUBRIC_KEY => ['from' => $before, 'to' => $after],
            ]);
        }

        return true;
    }
}
