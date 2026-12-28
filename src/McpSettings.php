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

namespace GlpiPlugin\Grcmanager;

use Config;
use GlpiPlugin\Grcmanager\Install\McpTables as Tables;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules as Rules;

/**
 * Issue #876 : réglages du serveur MCP (Configuration > onglet Connecteurs, bloc « Assistant IA
 * (MCP) ») : activation (désactivé par défaut), domaines de données exposés, noms de personnes
 * (masqués par défaut), limitation de débit,
 * durée maximale des jetons.
 */
final class McpSettings
{
    public const CONTEXT = 'plugin:grcmanager';

    /**
     * @return array{enabled: bool, scopes: list<string>, names: bool, rate_limit: int, token_days: int}
     */
    public static function all(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT, Tables::CONFIG_KEYS);

        return [
            'enabled'    => (bool) ($values[Tables::ENABLED_KEY] ?? false),
            'scopes'     => Rules::decodeScopes($values[Tables::SCOPE_KEY] ?? null),
            'names'      => (bool) ($values[Tables::NAMES_KEY] ?? false),
            'rate_limit' => self::bounded(
                $values[Tables::RATE_KEY] ?? null,
                Rules::DEFAULT_RATE_LIMIT,
                Rules::MAX_RATE_LIMIT
            ),
            'token_days' => self::bounded(
                $values[Tables::DAYS_KEY] ?? null,
                Rules::DEFAULT_TOKEN_DAYS,
                Rules::MAX_TOKEN_DAYS
            ),
        ];
    }

    public static function isEnabled(): bool
    {
        return self::all()['enabled'];
    }

    /**
     * Enregistre les réglages envoyés par le bloc ; renvoie les réglages modifiés (clé => valeur)
     * pour le journal d'audit.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function save(array $input): array
    {
        $before = self::all();
        $scopes = is_array($input['mcp_scope'] ?? null) ? Rules::normalizeScopes($input['mcp_scope']) : [];
        $after = [
            'enabled'    => !empty($input[Tables::ENABLED_KEY]),
            'scopes'     => $scopes,
            'names'      => !empty($input[Tables::NAMES_KEY]),
            'rate_limit' => self::bounded(
                $input[Tables::RATE_KEY] ?? null,
                $before['rate_limit'],
                Rules::MAX_RATE_LIMIT
            ),
            'token_days' => self::bounded(
                $input[Tables::DAYS_KEY] ?? null,
                $before['token_days'],
                Rules::MAX_TOKEN_DAYS
            ),
        ];
        Config::setConfigurationValues(self::CONTEXT, [
            Tables::ENABLED_KEY => $after['enabled'] ? 1 : 0,
            Tables::SCOPE_KEY   => (string) json_encode($after['scopes']),
            Tables::NAMES_KEY   => $after['names'] ? 1 : 0,
            Tables::RATE_KEY    => $after['rate_limit'],
            Tables::DAYS_KEY    => $after['token_days'],
        ]);
        $changes = [];
        foreach ($after as $key => $value) {
            if ($before[$key] !== $value) {
                $changes['mcp_' . $key] = $value;
            }
        }

        return $changes;
    }

    /**
     * Adresse du point d'entrée MCP, à donner à l'assistant.
     */
    public static function endpointURL(): string
    {
        global $CFG_GLPI;

        return rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/') . '/plugins/grcmanager/front/mcp.php';
    }

    /**
     * Origines acceptées dans l'en-tête Origin : celle de l'adresse de GLPI (Configuration >
     * Générale), jamais celle que la requête annonce.
     *
     * @return list<string>
     */
    public static function allowedOrigins(): array
    {
        global $CFG_GLPI;

        $origin = Rules::origin((string) ($CFG_GLPI['url_base'] ?? ''));

        return $origin === null ? [] : [$origin];
    }

    private static function bounded(mixed $value, int $default, int $max): int
    {
        return Rules::bounded($value, $default, 1, $max);
    }
}
