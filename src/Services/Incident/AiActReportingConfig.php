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

namespace GlpiPlugin\Grcmanager\Services\Incident;

use Config;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;

/**
 * Issue #1888 : signalement des incidents graves de l'AI Act dans les incidents de sécurité. Actif
 * quand le référentiel AI Act est activé ; l'option de la page du plugin permet de le retirer des
 * incidents en gardant le référentiel. Rien n'est effacé en base.
 */
final class AiActReportingConfig
{
    public const CONFIG_KEY = 'ai_act_incident_reporting';

    private static ?bool $option = null;

    /** Option de la page du plugin (activée par défaut). */
    public static function isOptionOn(): bool
    {
        if (self::$option === null) {
            $values = Config::getConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY]);
            self::$option = !isset($values[self::CONFIG_KEY]) || (bool) $values[self::CONFIG_KEY];
        }

        return self::$option;
    }

    public static function isFrameworkOn(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::AI_ACT);
    }

    public static function isEnabled(): bool
    {
        return self::isFrameworkOn() && self::isOptionOn();
    }

    public static function save(bool $enabled): void
    {
        Config::setConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY => $enabled ? 1 : 0]);
        self::$option = $enabled;
    }

    /** Relit le réglage à la prochaine demande (tests). */
    public static function reset(): void
    {
        self::$option = null;
    }

    /**
     * Retire le régime AI Act des champs de l'incident quand il est désactivé.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function restrict(array $fields): array
    {
        if (!self::isEnabled()) {
            $fields[AiActDeadlines::FLAG] = '';
        }

        return $fields;
    }
}
