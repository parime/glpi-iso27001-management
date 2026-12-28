<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager\Services\Regulatory;

use Config;
use GlpiPlugin\Grcmanager\AuditLog;

/**
 * Issue #1869 : réglages de la veille réglementaire (page de configuration du plugin, onglet
 * « Référentiels ») : délai de qualification, sources publiques lues (aucune par défaut), mots-clés des
 * sources générales, et résultat de la dernière lecture de chaque source.
 */
final class RegulatoryWatchConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const DELAY = 'regulatory_watch_delay';
    public const SOURCES = 'regulatory_watch_sources';
    public const KEYWORDS = 'regulatory_watch_keywords';
    public const STATE = 'regulatory_watch_state';

    public const DEFAULT_DELAY = 30;
    public const MAX_DELAY = 365;

    private static function value(string $key): ?string
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [$key]);

        return isset($values[$key]) ? (string) $values[$key] : null;
    }

    /** Jours laissés pour qualifier une évolution ; 0 : aucun délai. */
    public static function delay(): int
    {
        $value = self::value(self::DELAY);

        return is_numeric($value) ? min(self::MAX_DELAY, max(0, (int) $value)) : self::DEFAULT_DELAY;
    }

    /** @return list<string> sources à lire, vide par défaut */
    public static function sources(): array
    {
        return RegulatoryFeedRules::sources(json_decode((string) self::value(self::SOURCES), true));
    }

    /** @return list<string> */
    public static function keywords(): array
    {
        $value = self::value(self::KEYWORDS);

        return $value === null ? RegulatoryFeedRules::DEFAULT_KEYWORDS : RegulatoryFeedRules::keywords($value);
    }

    public static function save(int $delay, mixed $sources, string $keywords): void
    {
        $values = [
            self::DELAY    => (string) min(self::MAX_DELAY, max(0, $delay)),
            self::SOURCES  => (string) json_encode(RegulatoryFeedRules::sources($sources)),
            self::KEYWORDS => implode("\n", RegulatoryFeedRules::keywords($keywords)),
        ];
        Config::setConfigurationValues(self::CONTEXT, $values);
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => $values]);
    }

    /**
     * Dernière lecture de chaque source.
     *
     * @return array<string, array{date: string, ok: bool, new: int, error: string}>
     */
    public static function state(): array
    {
        $decoded = json_decode((string) self::value(self::STATE), true);
        $state = [];
        foreach (is_array($decoded) ? $decoded : [] as $source => $row) {
            if (isset(RegulatoryFeedRules::SOURCES[$source]) && is_array($row)) {
                $state[$source] = [
                    'date'  => (string) ($row['date'] ?? ''),
                    'ok'    => (bool) ($row['ok'] ?? false),
                    'new'   => (int) ($row['new'] ?? 0),
                    'error' => (string) ($row['error'] ?? ''),
                ];
            }
        }

        return $state;
    }

    public static function saveState(string $source, bool $ok, int $new, string $error): void
    {
        $state = self::state();
        $state[$source] = [
            'date' => date('Y-m-d H:i:s'), 'ok' => $ok, 'new' => $new, 'error' => mb_substr($error, 0, 200),
        ];
        Config::setConfigurationValues(self::CONTEXT, [self::STATE => (string) json_encode($state)]);
    }
}
