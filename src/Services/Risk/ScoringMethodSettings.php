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

namespace GlpiPlugin\Grcmanager\Services\Risk;

use Config;
use GlpiPlugin\Grcmanager\AuditLog;

/**
 * Issue #1904 : réglages des méthodes de cotation (page de configuration du plugin, onglet
 * « Risques ») : méthodes proposées sur les risques, aucune par défaut, et correspondance vers la
 * matrice pour chaque nombre de niveaux (ScoringProjection). Même stockage et même journal d'audit
 * que les autres réglages du plugin.
 */
final class ScoringMethodSettings
{
    private const CONTEXT = 'plugin:grcmanager';
    public const METHODS_KEY = 'risk_scoring_methods';
    public const MAPPING_KEY = 'risk_scoring_mapping';

    /** @var array{methods: list<string>, mapping: array<mixed>}|null */
    private static ?array $cache = null;

    /** @return array{methods: list<string>, mapping: array<mixed>} */
    private static function load(): array
    {
        if (self::$cache === null) {
            $values = Config::getConfigurationValues(self::CONTEXT, [self::METHODS_KEY, self::MAPPING_KEY]);
            $mapping = json_decode((string) ($values[self::MAPPING_KEY] ?? ''), true);
            self::$cache = [
                'methods' => array_values(array_intersect(
                    ScoringProjection::METHODS,
                    explode(',', (string) ($values[self::METHODS_KEY] ?? ''))
                )),
                'mapping' => is_array($mapping) ? array_filter($mapping, is_array(...)) : [],
            ];
        }

        return self::$cache;
    }

    /** @return list<string> méthodes activées */
    public static function methods(): array
    {
        return self::load()['methods'];
    }

    public static function isEnabled(string $method): bool
    {
        return in_array($method, self::methods(), true);
    }

    /**
     * Correspondance enregistrée si elle est valable, sinon celle par défaut.
     *
     * @return list<float|int>
     */
    public static function mapping(string $key, int $levels): array
    {
        return ScoringProjection::validate($key, $levels, self::load()['mapping'][$key][$levels] ?? null)
            ?? ScoringProjection::defaults($key, $levels);
    }

    /**
     * Enregistre les méthodes et les correspondances de la taille actuelle de la matrice ; celles des
     * autres tailles sont gardées.
     *
     * @param array<mixed> $methods
     * @param array<string, array{levels: int, values: list<float|int>}> $mappings
     */
    public static function save(array $methods, array $mappings): void
    {
        $stored = self::load()['mapping'];
        foreach ($mappings as $key => $mapping) {
            $stored[$key][$mapping['levels']] = $mapping['values'];
        }
        $values = [
            self::METHODS_KEY => implode(',', array_intersect(ScoringProjection::METHODS, $methods)),
            self::MAPPING_KEY => (string) json_encode($stored),
        ];
        Config::setConfigurationValues(self::CONTEXT, $values);
        self::$cache = null;
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $values]);
    }

    /** Suppression à la désinstallation. */
    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, [self::METHODS_KEY, self::MAPPING_KEY]);
        self::$cache = null;
    }

    /** Tests : relire la configuration après une modification directe. */
    public static function reset(): void
    {
        self::$cache = null;
    }
}
