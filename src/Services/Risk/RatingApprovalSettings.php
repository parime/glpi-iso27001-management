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
 * Issue #885 : réglages de la validation des modifications de cotation (page de configuration du
 * plugin, onglet « Risques ») : activation, désactivée par défaut, et groupe valideur de chaque
 * étape, dans l'ordre (le nombre d'étapes est le nombre de groupes). Même stockage que les autres
 * réglages du plugin (Config, contexte plugin:grcmanager), même journal d'audit que l'approbation
 * des politiques (PolicyApprovalConfig::save()).
 */
final class RatingApprovalSettings
{
    private const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'risk_rating_approval_enabled';
    public const GROUPS_KEY = 'risk_rating_approval_groups';

    /** @var array{enabled: bool, groups: list<int>}|null */
    private static ?array $cache = null;

    /**
     * @return array{enabled: bool, groups: list<int>}
     */
    public static function load(): array
    {
        if (self::$cache === null) {
            $values = Config::getConfigurationValues(self::CONTEXT, [self::ENABLED_KEY, self::GROUPS_KEY]);
            $decoded = json_decode((string) ($values[self::GROUPS_KEY] ?? ''), true);
            $groups = RatingApprovalRules::sanitizeGroups(is_array($decoded) ? $decoded : []);
            self::$cache = [
                // Sans groupe, aucune demande ne pourrait aboutir : la validation reste inactive.
                'enabled' => (int) ($values[self::ENABLED_KEY] ?? 0) === 1 && $groups !== [],
                'groups'  => $groups,
            ];
        }

        return self::$cache;
    }

    public static function isEnabled(): bool
    {
        return self::load()['enabled'];
    }

    /** @return list<int> */
    public static function groups(): array
    {
        return self::load()['groups'];
    }

    /**
     * Enregistre les réglages et les trace dans le journal d'audit du plugin.
     *
     * @param list<int> $groups groupe de chaque étape, dans l'ordre
     */
    public static function save(bool $enabled, array $groups): void
    {
        $groups = RatingApprovalRules::sanitizeGroups($groups);
        Config::setConfigurationValues(self::CONTEXT, [
            self::ENABLED_KEY => $enabled && $groups !== [] ? '1' : '0',
            self::GROUPS_KEY  => (string) json_encode($groups),
        ]);
        self::$cache = null;
        AuditLog::record('config_change', 'Config', 0, 0, 'success', ['changes' => [
            self::ENABLED_KEY => $enabled,
            self::GROUPS_KEY  => $groups,
        ]]);
    }

    /** Suppression à la désinstallation. */
    public static function uninstall(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, [self::ENABLED_KEY, self::GROUPS_KEY]);
        self::$cache = null;
    }

    /** Tests : relire la configuration après une modification directe. */
    public static function reset(): void
    {
        self::$cache = null;
    }
}
