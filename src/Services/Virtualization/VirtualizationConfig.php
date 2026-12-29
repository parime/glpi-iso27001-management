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

namespace GlpiPlugin\Grcmanager\Services\Virtualization;

use Config;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;

/**
 * Issue #840 : réglages des connecteurs de virtualisation Proxmox VE et vCenter (contexte
 * plugin:grcmanager, supprimés à la désinstallation avec les autres réglages du plugin).
 *
 * Le secret du jeton Proxmox VE et le mot de passe vCenter sont déclarés « configuration
 * sécurisée » (Hooks::SECURED_CONFIGS, setup.php) : GLPI les chiffre avec sa clé à l'enregistrement
 * et les masque dans l'historique ; ils ne sont déchiffrés qu'au moment de l'appel et ne sont
 * jamais renvoyés au navigateur ni journalisés.
 *
 * Issue #1635 : les connexions sont désormais plusieurs (VirtualizationConnections, table dédiée) ;
 * les clés uniques proxmox_* et vcenter_* ne servent plus qu'à la migration, qui les reprend comme
 * première connexion puis les supprime. Restent ici l'entité commune des lectures, la lecture
 * automatique et l'âge maximal des instantanés.
 */
final class VirtualizationConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';

    public const PROXMOX_URL_KEY = 'proxmox_url';
    public const PROXMOX_TOKEN_ID_KEY = 'proxmox_token_id';
    public const PROXMOX_SECRET_KEY = 'proxmox_token_secret';
    public const PROXMOX_VERIFY_KEY = 'proxmox_verify_tls';

    public const VCENTER_URL_KEY = 'vcenter_url';
    public const VCENTER_USER_KEY = 'vcenter_user';
    public const VCENTER_PASSWORD_KEY = 'vcenter_password';
    public const VCENTER_VERIFY_KEY = 'vcenter_verify_tls';

    /** Entité où sont rangées les lectures (visibles aussi de ses sous-entités). */
    public const ENTITY_KEY = 'virtualization_entities_id';
    /** Tâche automatique de lecture (désactivée par défaut). */
    public const ENABLED_KEY = 'virtualization_enabled';
    /** Âge maximal d'un instantané (JSON). */
    public const SETTINGS_KEY = 'virtualization_settings';
    /** Ancien bilan de la dernière lecture de chaque source (JSON), repris par la migration. */
    public const LAST_READ_KEY = 'virtualization_last_read';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::PROXMOX_SECRET_KEY, self::VCENTER_PASSWORD_KEY];

    public static function secretDestinations(): array
    {
        // Anciens réglages uniques, repris par la mise à jour (VirtualizationConnections).
        $base = static fn (string $url): ?string => Rules::normalizeBaseUrl($url, true);

        return [
            self::PROXMOX_SECRET_KEY   => [
                'tls' => self::PROXMOX_VERIFY_KEY,
            ] + SecretBinding::setting(self::PROXMOX_URL_KEY, $base),
            self::VCENTER_PASSWORD_KEY => [
                'tls' => self::VCENTER_VERIFY_KEY,
            ] + SecretBinding::setting(self::VCENTER_URL_KEY, $base),
        ];
    }

    /** Noms de produits (non traduits). */
    public const SOURCE_NAMES = [
        Rules::SOURCE_PROXMOX => 'Proxmox VE',
        Rules::SOURCE_VCENTER => 'vCenter',
    ];

    /**
     * Produits ayant au moins une connexion prête à être lue (issue #1635 : connexions multiples,
     * VirtualizationConnections).
     *
     * @return list<string>
     */
    public static function configuredSources(): array
    {
        $sources = array_unique(array_column(VirtualizationConnections::configured(), 'source'));

        return array_values(array_filter(Rules::SOURCES, static fn (string $s): bool => in_array($s, $sources, true)));
    }

    public static function entity(): int
    {
        return max(0, (int) (self::values()[self::ENTITY_KEY] ?? 0));
    }

    public static function isEnabled(): bool
    {
        return (string) (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    /**
     * @return array{snapshot_days: int}
     */
    public static function settings(): array
    {
        return Rules::normalizeSettings(json_decode((string) (self::values()[self::SETTINGS_KEY] ?? ''), true));
    }

    /**
     * @param array<mixed> $settings
     * @return array{snapshot_days: int}
     */
    public static function saveSettings(array $settings): array
    {
        $normalized = Rules::normalizeSettings($settings);
        Config::setConfigurationValues(self::CONTEXT, [self::SETTINGS_KEY => json_encode($normalized)]);

        return $normalized;
    }

    /**
     * Entité des lectures et lecture automatique.
     *
     * @return array<string, string>
     */
    public static function saveReading(int $entity, bool $enabled): array
    {
        $values = [];
        $entity = max(0, $entity);
        if ($entity !== self::entity()) {
            $values[self::ENTITY_KEY] = (string) $entity;
        }
        if ($enabled !== self::isEnabled()) {
            $values[self::ENABLED_KEY] = $enabled ? '1' : '0';
        }
        if ($values !== []) {
            Config::setConfigurationValues(self::CONTEXT, $values);
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::ENTITY_KEY, self::ENABLED_KEY, self::SETTINGS_KEY,
        ]);
    }
}
