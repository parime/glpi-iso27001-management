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
 * Issue #1444 : réglages de la cotation résiduelle proposée (page de configuration du plugin,
 * onglet « Risques ») : affichage de la proposition, activé par défaut, et baisse maximale de la
 * probabilité, en crans (ResidualSuggestionRules). Même stockage et même journal d'audit que les
 * autres réglages du plugin.
 */
final class ResidualSuggestionSettings
{
    private const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'risk_residual_suggestion_enabled';
    public const MAX_STEPS_KEY = 'risk_residual_suggestion_max_steps';

    /** @var array{enabled: bool, max_steps: int}|null */
    private static ?array $cache = null;

    /**
     * @return array{enabled: bool, max_steps: int}
     */
    public static function load(): array
    {
        if (self::$cache === null) {
            $values = Config::getConfigurationValues(self::CONTEXT, [self::ENABLED_KEY, self::MAX_STEPS_KEY]);
            self::$cache = [
                'enabled'   => (string) ($values[self::ENABLED_KEY] ?? '1') !== '0',
                'max_steps' => ResidualSuggestionRules::normalizeMaxSteps(
                    $values[self::MAX_STEPS_KEY] ?? ResidualSuggestionRules::DEFAULT_MAX_STEPS
                ),
            ];
        }

        return self::$cache;
    }

    public static function isEnabled(): bool
    {
        return self::load()['enabled'];
    }

    public static function maxSteps(): int
    {
        return self::load()['max_steps'];
    }

    public static function save(bool $enabled, int $maxSteps): void
    {
        $maxSteps = ResidualSuggestionRules::normalizeMaxSteps($maxSteps);
        Config::setConfigurationValues(self::CONTEXT, [
            self::ENABLED_KEY   => $enabled ? '1' : '0',
            self::MAX_STEPS_KEY => (string) $maxSteps,
        ]);
        self::$cache = null;
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => [
            self::ENABLED_KEY   => $enabled,
            self::MAX_STEPS_KEY => $maxSteps,
        ]]);
    }

    /** Suppression à la désinstallation. */
    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, [self::ENABLED_KEY, self::MAX_STEPS_KEY]);
        self::$cache = null;
    }

    /** Tests : relire la configuration après une modification directe. */
    public static function reset(): void
    {
        self::$cache = null;
    }
}
