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

namespace GlpiPlugin\Grcmanager;

use Config;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig;
use GlpiPlugin\Grcmanager\Services\Control\FrameworkSelection;
use GlpiPlugin\Grcmanager\Services\Dora\MajorIncidentRules;

/**
 * Issue #1894 : seuils internes du classement DORA. Ils servent d'alerte et ne peuvent qu'être plus
 * stricts que le règlement délégué (UE) 2024/1772 : la conclusion proposée suit toujours le texte.
 */
final class DoraClassificationConfig
{
    public const CONFIG_KEY = 'dora_classification_thresholds';

    public static function isEnabled(): bool
    {
        return FrameworkConfig::isEnabled(FrameworkSelection::DORA);
    }

    /** @return array<string, int> seuils appliqués */
    public static function thresholds(): array
    {
        $values = Config::getConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [self::CONFIG_KEY]);
        $stored = json_decode((string) ($values[self::CONFIG_KEY] ?? ''), true);

        return MajorIncidentRules::limits(is_array($stored) ? $stored : []);
    }

    /**
     * Seuils saisis ; null si l'un d'eux est illisible ou moins strict que le texte.
     *
     * @param array<string, mixed> $input
     * @return array<string, int>|null
     */
    public static function clean(array $input): ?array
    {
        $clean = [];
        foreach (MajorIncidentRules::THRESHOLDS as $key => $legal) {
            $raw = is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';
            if ($raw === '') {
                $clean[$key] = $legal;
                continue;
            }
            if (preg_match('/^\d{1,9}$/', $raw) !== 1 || (int) $raw > $legal) {
                return null;
            }
            $clean[$key] = (int) $raw;
        }

        return $clean;
    }

    /** @param array<string, int> $thresholds */
    public static function save(array $thresholds): void
    {
        Config::setConfigurationValues(FrameworkConfig::CONFIG_CONTEXT, [
            self::CONFIG_KEY => (string) json_encode(MajorIncidentRules::limits($thresholds)),
        ]);
    }
}
