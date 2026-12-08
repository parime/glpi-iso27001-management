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

/**
 * Issue #1183 : réglages de la simulation de Monte-Carlo (Configuration > Plugins > GRC Manager,
 * onglet « Risques ») : nombre d'années simulées et graine des tirages. Valeurs par défaut de
 * MonteCarloRules ; bornes appliquées à la lecture comme à l'enregistrement.
 */
final class MonteCarloSettings
{
    private const CONTEXT = 'plugin:grcmanager';
    private const ITERATIONS_KEY = 'montecarlo_iterations';
    private const SEED_KEY = 'montecarlo_seed';

    /** @var array{iterations: int, seed: int}|null */
    private static ?array $cache = null;

    /**
     * @return array{iterations: int, seed: int}
     */
    public static function load(): array
    {
        if (self::$cache === null) {
            $values = Config::getConfigurationValues(self::CONTEXT, [self::ITERATIONS_KEY, self::SEED_KEY]);
            self::$cache = [
                'iterations' => self::iterations($values[self::ITERATIONS_KEY] ?? null),
                'seed'       => MonteCarloRules::seed($values[self::SEED_KEY] ?? MonteCarloRules::SEED_DEFAULT),
            ];
        }

        return self::$cache;
    }

    /**
     * Nombre d'itérations borné ; valeur par défaut si absente ou illisible.
     */
    public static function iterations(mixed $value): int
    {
        if (is_string($value)) {
            $value = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($value));
        }
        if (!is_numeric($value)) {
            return MonteCarloRules::ITERATIONS_DEFAULT;
        }

        return max(MonteCarloRules::ITERATIONS_MIN, min(MonteCarloRules::ITERATIONS_MAX, (int) $value));
    }

    /**
     * Enregistre les réglages (ramenés dans leurs bornes).
     *
     * @return array{iterations: int, seed: int} valeurs enregistrées
     */
    public static function save(mixed $iterations, mixed $seed): array
    {
        $values = ['iterations' => self::iterations($iterations), 'seed' => MonteCarloRules::seed($seed)];
        Config::setConfigurationValues(self::CONTEXT, [
            self::ITERATIONS_KEY => (string) $values['iterations'],
            self::SEED_KEY       => (string) $values['seed'],
        ]);
        self::$cache = null;

        return $values;
    }

    /**
     * Suppression à la désinstallation.
     */
    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, [self::ITERATIONS_KEY, self::SEED_KEY]);
        self::$cache = null;
    }

    /**
     * Tests : relire la configuration après une modification directe.
     */
    public static function reset(): void
    {
        self::$cache = null;
    }
}
