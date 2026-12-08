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
use GLPIKey;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;

/**
 * Issue #840 : réglages des connecteurs de virtualisation Proxmox VE et vCenter (contexte
 * plugin:grcmanager, supprimés à la désinstallation avec les autres réglages du plugin).
 *
 * Le secret du jeton Proxmox VE et le mot de passe vCenter sont déclarés « configuration
 * sécurisée » (Hooks::SECURED_CONFIGS, setup.php) : GLPI les chiffre avec sa clé à l'enregistrement
 * et les masque dans l'historique ; ils ne sont déchiffrés qu'au moment de l'appel et ne sont
 * jamais renvoyés au navigateur ni journalisés.
 */
final class VirtualizationConfig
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
    /** Bilan de la dernière lecture de chaque source (JSON). */
    public const LAST_READ_KEY = 'virtualization_last_read';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::PROXMOX_SECRET_KEY, self::VCENTER_PASSWORD_KEY];

    /** Noms de produits (non traduits). */
    public const SOURCE_NAMES = [
        Rules::SOURCE_PROXMOX => 'Proxmox VE',
        Rules::SOURCE_VCENTER => 'vCenter',
    ];

    public static function rawUrl(string $source): string
    {
        $key = $source === Rules::SOURCE_VCENTER ? self::VCENTER_URL_KEY : self::PROXMOX_URL_KEY;

        return (string) (self::values()[$key] ?? '');
    }

    /** Adresse normalisée du serveur (vide si absente ou refusée). */
    public static function baseUrl(string $source): string
    {
        return Rules::normalizeBaseUrl(self::rawUrl($source), Http::allowsPrivateNetworks()) ?? '';
    }

    public static function proxmoxTokenId(): string
    {
        return (string) (self::values()[self::PROXMOX_TOKEN_ID_KEY] ?? '');
    }

    public static function vcenterUser(): string
    {
        return (string) (self::values()[self::VCENTER_USER_KEY] ?? '');
    }

    /** Secret (Proxmox VE) ou mot de passe (vCenter) enregistré. */
    public static function hasSecret(string $source): bool
    {
        $key = $source === Rules::SOURCE_VCENTER ? self::VCENTER_PASSWORD_KEY : self::PROXMOX_SECRET_KEY;

        return (string) (self::values()[$key] ?? '') !== '';
    }

    /** Vérification du certificat du serveur (cochée par défaut). */
    public static function verifyTls(string $source): bool
    {
        $key = $source === Rules::SOURCE_VCENTER ? self::VCENTER_VERIFY_KEY : self::PROXMOX_VERIFY_KEY;

        return (string) (self::values()[$key] ?? '1') !== '0';
    }

    public static function isConfigured(string $source): bool
    {
        if (self::baseUrl($source) === '' || !self::hasSecret($source)) {
            return false;
        }

        return $source === Rules::SOURCE_VCENTER ? self::vcenterUser() !== '' : self::proxmoxTokenId() !== '';
    }

    /**
     * Sources configurées.
     *
     * @return list<string>
     */
    public static function configuredSources(): array
    {
        return array_values(array_filter(Rules::SOURCES, static fn (string $s): bool => self::isConfigured($s)));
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

    public static function proxmoxClient(): ProxmoxClient
    {
        $stored = (string) (self::values()[self::PROXMOX_SECRET_KEY] ?? '');

        return new ProxmoxClient(
            self::baseUrl(Rules::SOURCE_PROXMOX),
            self::proxmoxTokenId(),
            $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored),
            self::verifyTls(Rules::SOURCE_PROXMOX)
        );
    }

    public static function vcenterClient(): VCenterClient
    {
        $stored = (string) (self::values()[self::VCENTER_PASSWORD_KEY] ?? '');

        return new VCenterClient(
            self::baseUrl(Rules::SOURCE_VCENTER),
            self::vcenterUser(),
            $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored),
            self::verifyTls(Rules::SOURCE_VCENTER)
        );
    }

    /**
     * Enregistre la connexion d'une source. Un secret vide garde celui déjà enregistré (il n'est
     * jamais réaffiché) ; $clearSecret l'efface. Une adresse ou un identifiant de jeton refusés ne
     * sont pas enregistrés : saved = false.
     *
     * @return array{saved: bool, changes: array<string, string>}
     */
    public static function saveConnection(
        string $source,
        string $url,
        string $identity,
        #[\SensitiveParameter] string $secret,
        bool $clearSecret,
        bool $verifyTls
    ): array {
        if (!in_array($source, Rules::SOURCES, true)) {
            return ['saved' => false, 'changes' => []];
        }
        $vcenter = $source === Rules::SOURCE_VCENTER;
        $url = trim($url);
        if ($url !== '' && Rules::normalizeBaseUrl($url, Http::allowsPrivateNetworks()) === null) {
            return ['saved' => false, 'changes' => []];
        }
        $identity = trim($identity);
        if (!$vcenter && $identity !== '' && Rules::normalizeTokenId($identity) === '') {
            return ['saved' => false, 'changes' => []];
        }
        $identity = mb_substr($identity, 0, 255);
        $keys = $vcenter
            ? [self::VCENTER_URL_KEY, self::VCENTER_USER_KEY, self::VCENTER_PASSWORD_KEY, self::VCENTER_VERIFY_KEY]
            : [self::PROXMOX_URL_KEY, self::PROXMOX_TOKEN_ID_KEY, self::PROXMOX_SECRET_KEY, self::PROXMOX_VERIFY_KEY];
        [$urlKey, $identityKey, $secretKey, $verifyKey] = $keys;
        $current = self::values();
        $values = [];
        $changes = [];
        if ($url !== (string) ($current[$urlKey] ?? '')) {
            $values[$urlKey] = $url;
            $changes[$urlKey] = $url;
        }
        if ($identity !== (string) ($current[$identityKey] ?? '')) {
            $values[$identityKey] = $identity;
            $changes[$identityKey] = $identity;
        }
        $secret = trim($secret);
        if ($clearSecret && (string) ($current[$secretKey] ?? '') !== '') {
            $values[$secretKey] = '';
            $changes[$secretKey] = 'changed';
        } elseif (!$clearSecret && $secret !== '') {
            $values[$secretKey] = $secret;
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes[$secretKey] = 'changed';
        }
        if ($verifyTls !== self::verifyTls($source)) {
            $values[$verifyKey] = $verifyTls ? '1' : '0';
            $changes[$verifyKey] = $verifyTls ? '1' : '0';
        }
        if ($values !== []) {
            Config::setConfigurationValues(self::CONTEXT, $values);
        }

        return ['saved' => true, 'changes' => $changes];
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
     * Bilan de la dernière lecture d'une source.
     *
     * @return array{date: string, version: string, error: string, hosts: int, vms: int, truncated: bool}
     */
    public static function lastRead(string $source): array
    {
        $raw = json_decode((string) (self::values()[self::LAST_READ_KEY] ?? ''), true);
        $raw = is_array($raw) && is_array($raw[$source] ?? null) ? $raw[$source] : [];

        return [
            'date'      => (string) ($raw['date'] ?? ''),
            'version'   => (string) ($raw['version'] ?? ''),
            'error'     => (string) ($raw['error'] ?? ''),
            'hosts'     => (int) ($raw['hosts'] ?? 0),
            'vms'       => (int) ($raw['vms'] ?? 0),
            'truncated' => (bool) ($raw['truncated'] ?? false),
        ];
    }

    /**
     * @param array<string, mixed> $lastRead
     */
    public static function saveLastRead(string $source, array $lastRead): void
    {
        $raw = json_decode((string) (self::values()[self::LAST_READ_KEY] ?? ''), true);
        $raw = is_array($raw) ? $raw : [];
        $raw[$source] = $lastRead;
        Config::setConfigurationValues(self::CONTEXT, [self::LAST_READ_KEY => json_encode($raw)]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::PROXMOX_URL_KEY, self::PROXMOX_TOKEN_ID_KEY, self::PROXMOX_SECRET_KEY, self::PROXMOX_VERIFY_KEY,
            self::VCENTER_URL_KEY, self::VCENTER_USER_KEY, self::VCENTER_PASSWORD_KEY, self::VCENTER_VERIFY_KEY,
            self::ENTITY_KEY, self::ENABLED_KEY, self::SETTINGS_KEY, self::LAST_READ_KEY,
        ]);
    }
}
