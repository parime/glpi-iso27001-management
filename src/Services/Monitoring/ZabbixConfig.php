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

namespace GlpiPlugin\Grcmanager\Services\Monitoring;

use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #836 : réglages du connecteur Zabbix (contexte plugin:grcmanager, supprimés à la
 * désinstallation avec les autres réglages du plugin).
 *
 * Le jeton d'API est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS, setup.php) : GLPI
 * le chiffre avec sa clé à l'enregistrement et le masque dans l'historique ; il n'est déchiffré qu'au
 * moment de l'appel et n'est jamais renvoyé au navigateur ni journalisé.
 *
 * Issue #1254 : le connecteur devient « Supervision (NMS) » ; l'outil choisi (Zabbix par défaut, ou
 * ManageEngine OpManager) donne le pilote. Les clés zabbix_* sont gardées (pas de migration) ; la
 * clé d'API d'OpManager suit la même règle que le jeton de Zabbix.
 *
 * Issue #1284 : LibreNMS et PRTG ; leur jeton ou clé d'API suit la même règle.
 * Issue #1969 : Centreon, même règle pour son jeton.
 */
final class ZabbixConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';
    public const URL_KEY = 'zabbix_url';
    public const TOKEN_KEY = 'zabbix_api_token';
    /** Entité où sont rangées les lectures (visibles aussi de ses sous-entités). */
    public const ENTITY_KEY = 'zabbix_entities_id';
    /** Tâche automatique de lecture (désactivée par défaut). */
    public const ENABLED_KEY = 'zabbix_enabled';
    /** Actifs concernés et période des problèmes (JSON). */
    public const SETTINGS_KEY = 'zabbix_settings';
    /** Bilan de la dernière lecture (JSON : date, version, nombres, erreur). */
    public const LAST_READ_KEY = 'zabbix_last_read';

    /** Issue #1254 : outil de supervision choisi (Zabbix par défaut). */
    public const TYPE_KEY = 'zabbix_nms_type';
    /** Issue #1254 : adresse du serveur OpManager et clé d'API (chiffrée, jamais réaffichée). */
    public const OPMANAGER_URL_KEY = 'opmanager_url';
    public const OPMANAGER_KEY_KEY = 'opmanager_api_key';
    /** Issue #1284 : adresse du serveur LibreNMS et jeton d'API (chiffré, jamais réaffiché). */
    public const LIBRENMS_URL_KEY = 'librenms_url';
    public const LIBRENMS_TOKEN_KEY = 'librenms_api_token';
    /** Issue #1284 : adresse du serveur PRTG et clé d'API (chiffrée, jamais réaffichée). */
    public const PRTG_URL_KEY = 'prtg_url';
    public const PRTG_KEY_KEY = 'prtg_api_key';
    /** Issue #1969 : adresse du serveur Centreon et jeton d'API (chiffré, jamais réaffiché). */
    public const CENTREON_URL_KEY = 'centreon_url';
    public const CENTREON_TOKEN_KEY = 'centreon_api_token';

    /** Outils pris en charge : clé => nom de produit (non traduit). */
    public const TYPES = [
        ZabbixDriver::SOURCE    => 'Zabbix',
        OpManagerDriver::SOURCE => 'ManageEngine OpManager',
        LibreNmsDriver::SOURCE  => 'LibreNMS',
        PrtgDriver::SOURCE      => 'Paessler PRTG',
        CentreonDriver::SOURCE  => 'Centreon',
    ];

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [
        self::TOKEN_KEY, self::OPMANAGER_KEY_KEY, self::LIBRENMS_TOKEN_KEY, self::PRTG_KEY_KEY,
        self::CENTREON_TOKEN_KEY,
    ];

    public static function secretDestinations(): array
    {
        $base = static fn (string $url): ?string => OpManagerDriver::normalizeBaseUrl($url, true);

        return [
            self::TOKEN_KEY          => SecretBinding::setting(self::URL_KEY, $base),
            self::OPMANAGER_KEY_KEY  => SecretBinding::setting(self::OPMANAGER_URL_KEY, $base),
            self::LIBRENMS_TOKEN_KEY => SecretBinding::setting(self::LIBRENMS_URL_KEY, $base),
            self::PRTG_KEY_KEY       => SecretBinding::setting(self::PRTG_URL_KEY, $base),
            self::CENTREON_TOKEN_KEY => SecretBinding::setting(self::CENTREON_URL_KEY, $base),
        ];
    }

    public static function rawUrl(): string
    {
        return (string) (self::values()[self::URL_KEY] ?? '');
    }

    /** Adresse de l'API, normalisée (vide si absente ou refusée). */
    public static function apiUrl(): string
    {
        return ZabbixRules::normalizeApiUrl(self::rawUrl(), Http::allowsPrivateNetworks()) ?? '';
    }

    public static function hasToken(): bool
    {
        return (string) (self::values()[self::TOKEN_KEY] ?? '') !== '';
    }

    public static function entity(): int
    {
        return max(0, (int) (self::values()[self::ENTITY_KEY] ?? 0));
    }

    public static function isEnabled(): bool
    {
        return (string) (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    /** Adresse et jeton (ou clé d'API) de l'outil choisi présents : la lecture peut être lancée. */
    public static function isConfigured(): bool
    {
        if (self::type() === OpManagerDriver::SOURCE) {
            return self::opManagerUrl() !== '' && self::hasOpManagerKey();
        }
        if (self::type() === LibreNmsDriver::SOURCE) {
            return self::libreNmsUrl() !== '' && self::hasLibreNmsToken();
        }
        if (self::type() === PrtgDriver::SOURCE) {
            return self::prtgUrl() !== '' && self::hasPrtgKey();
        }
        if (self::type() === CentreonDriver::SOURCE) {
            return self::centreonUrl() !== '' && self::hasCentreonToken();
        }

        return self::apiUrl() !== '' && self::hasToken();
    }

    /** Issue #1254 : outil de supervision choisi (clé de TYPES), Zabbix par défaut. */
    public static function type(): string
    {
        $type = (string) (self::values()[self::TYPE_KEY] ?? '');

        return isset(self::TYPES[$type]) ? $type : ZabbixDriver::SOURCE;
    }

    /** Nom de l'outil (nom de produit, non traduit). */
    public static function typeName(?string $type = null): string
    {
        return self::TYPES[$type ?? self::type()] ?? self::TYPES[ZabbixDriver::SOURCE];
    }

    public static function opManagerRawUrl(): string
    {
        return (string) (self::values()[self::OPMANAGER_URL_KEY] ?? '');
    }

    /** Adresse du serveur OpManager, normalisée (vide si absente ou refusée). */
    public static function opManagerUrl(): string
    {
        return OpManagerDriver::normalizeBaseUrl(self::opManagerRawUrl(), Http::allowsPrivateNetworks()) ?? '';
    }

    public static function hasOpManagerKey(): bool
    {
        return (string) (self::values()[self::OPMANAGER_KEY_KEY] ?? '') !== '';
    }

    public static function libreNmsRawUrl(): string
    {
        return (string) (self::values()[self::LIBRENMS_URL_KEY] ?? '');
    }

    /** Issue #1284 : adresse du serveur LibreNMS, normalisée (vide si absente ou refusée). */
    public static function libreNmsUrl(): string
    {
        return LibreNmsDriver::normalizeBaseUrl(self::libreNmsRawUrl(), Http::allowsPrivateNetworks()) ?? '';
    }

    public static function hasLibreNmsToken(): bool
    {
        return (string) (self::values()[self::LIBRENMS_TOKEN_KEY] ?? '') !== '';
    }

    public static function prtgRawUrl(): string
    {
        return (string) (self::values()[self::PRTG_URL_KEY] ?? '');
    }

    /** Issue #1284 : adresse du serveur PRTG, normalisée (vide si absente ou refusée). */
    public static function prtgUrl(): string
    {
        return PrtgDriver::normalizeBaseUrl(self::prtgRawUrl(), Http::allowsPrivateNetworks()) ?? '';
    }

    public static function hasPrtgKey(): bool
    {
        return (string) (self::values()[self::PRTG_KEY_KEY] ?? '') !== '';
    }

    public static function centreonRawUrl(): string
    {
        return (string) (self::values()[self::CENTREON_URL_KEY] ?? '');
    }

    /** Issue #1969 : adresse du serveur Centreon, normalisée (vide si absente ou refusée). */
    public static function centreonUrl(): string
    {
        return CentreonDriver::normalizeBaseUrl(self::centreonRawUrl(), Http::allowsPrivateNetworks()) ?? '';
    }

    public static function hasCentreonToken(): bool
    {
        return (string) (self::values()[self::CENTREON_TOKEN_KEY] ?? '') !== '';
    }

    /**
     * @return array{scope: string, period_days: int}
     */
    public static function settings(): array
    {
        return ZabbixRules::normalizeSettings(json_decode((string) (self::values()[self::SETTINGS_KEY] ?? ''), true));
    }

    /**
     * @param array<mixed> $settings
     * @return array{scope: string, period_days: int}
     */
    public static function saveSettings(array $settings): array
    {
        $normalized = ZabbixRules::normalizeSettings($settings);
        Config::setConfigurationValues(self::CONTEXT, [self::SETTINGS_KEY => json_encode($normalized)]);

        return $normalized;
    }

    /**
     * Issue #1254 : pilote de l'outil de supervision configuré.
     */
    public static function driver(): MonitoringDriver
    {
        if (self::type() === OpManagerDriver::SOURCE) {
            $stored = (string) (self::values()[self::OPMANAGER_KEY_KEY] ?? '');

            // Issue #1281 : mémoire locale des alarmes vues ouvertes (heure de début observée).
            return new OpManagerDriver(
                self::opManagerUrl(),
                $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored),
                null,
                OpManagerAlarmMemory::observe(...)
            );
        }
        if (self::type() === LibreNmsDriver::SOURCE) {
            $stored = (string) (self::values()[self::LIBRENMS_TOKEN_KEY] ?? '');

            return new LibreNmsDriver(
                self::libreNmsUrl(),
                $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored)
            );
        }
        if (self::type() === PrtgDriver::SOURCE) {
            $stored = (string) (self::values()[self::PRTG_KEY_KEY] ?? '');

            return new PrtgDriver(
                self::prtgUrl(),
                $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored)
            );
        }
        if (self::type() === CentreonDriver::SOURCE) {
            $stored = (string) (self::values()[self::CENTREON_TOKEN_KEY] ?? '');

            return new CentreonDriver(
                self::centreonUrl(),
                $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored)
            );
        }

        return new ZabbixDriver(self::client());
    }

    /**
     * Issue #945 : ce que fournit l'outil configuré (MonitoringDriver::CAPABILITY_*), sans appel réseau.
     *
     * @return array<string, bool>
     */
    public static function capabilities(): array
    {
        return self::driver()->capabilities();
    }

    public static function client(): ZabbixClient
    {
        $stored = (string) (self::values()[self::TOKEN_KEY] ?? '');

        return new ZabbixClient(self::apiUrl(), $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored));
    }

    /**
     * Enregistre la connexion. Un jeton vide garde celui déjà enregistré (il n'est jamais réaffiché) ;
     * $clearToken l'efface. Une adresse refusée n'est pas enregistrée : saved = false.
     *
     * Changer de serveur sans saisir de nouveau le secret : refusé, error = « secret_required »
     * (SecretBinding). Une adresse vidée efface aussi le secret.
     *
     * @return array{saved: bool, changes: array<string, string>, error?: string}
     */
    public static function save(
        string $url,
        #[\SensitiveParameter] string $token,
        bool $clearToken,
        int $entity,
        bool $enabled,
        ?string $type = null
    ): array {
        // Issue #1254 : $type choisit l'outil (et les champs enregistrés) ; null = Zabbix, sans
        // changer l'outil choisi.
        if ($type !== null && !isset(self::TYPES[$type])) {
            return ['saved' => false, 'changes' => []];
        }
        [$urlKey, $tokenKey] = match ($type) {
            OpManagerDriver::SOURCE => [self::OPMANAGER_URL_KEY, self::OPMANAGER_KEY_KEY],
            LibreNmsDriver::SOURCE  => [self::LIBRENMS_URL_KEY, self::LIBRENMS_TOKEN_KEY],
            PrtgDriver::SOURCE      => [self::PRTG_URL_KEY, self::PRTG_KEY_KEY],
            CentreonDriver::SOURCE  => [self::CENTREON_URL_KEY, self::CENTREON_TOKEN_KEY],
            default                 => [self::URL_KEY, self::TOKEN_KEY],
        };
        $url = trim($url);
        $allowHttp = Http::allowsPrivateNetworks();
        $valid = $type !== null && $type !== ZabbixDriver::SOURCE
            ? OpManagerDriver::normalizeBaseUrl($url, $allowHttp) !== null
            : ZabbixRules::normalizeApiUrl($url, $allowHttp) !== null;
        if ($url !== '' && !$valid) {
            return ['saved' => false, 'changes' => []];
        }
        $token = trim($token);
        $changes = [];
        $values = [];
        if ($type !== null && $type !== self::type()) {
            $values[self::TYPE_KEY] = $type;
            $changes[self::TYPE_KEY] = $type;
        }
        if ($url !== (string) (self::values()[$urlKey] ?? '')) {
            $values[$urlKey] = $url;
            $changes[$urlKey] = $url;
        }
        $hasToken = (string) (self::values()[$tokenKey] ?? '') !== '';
        if ($clearToken && $hasToken) {
            $values[$tokenKey] = '';
            $changes[$tokenKey] = 'changed';
        } elseif (!$clearToken && $token !== '') {
            $values[$tokenKey] = $token;
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes[$tokenKey] = 'changed';
        }
        $entity = max(0, $entity);
        if ($entity !== self::entity()) {
            $values[self::ENTITY_KEY] = $entity;
            $changes[self::ENTITY_KEY] = (string) $entity;
        }
        if ($enabled !== self::isEnabled()) {
            $values[self::ENABLED_KEY] = $enabled ? '1' : '0';
            $changes[self::ENABLED_KEY] = $enabled ? '1' : '0';
        }
        $erased = SecretBinding::guard(self::values(), $values);
        if ($erased === null) {
            return ['saved' => false, 'changes' => [], 'error' => SecretBinding::ERROR_SECRET_REQUIRED];
        }
        $changes += array_fill_keys($erased, 'changed');
        if ($values !== []) {
            Config::setConfigurationValues(self::CONTEXT, $values);
        }

        return ['saved' => true, 'changes' => $changes];
    }

    /**
     * @return array{date: string, version: string, error: string, hosts: int, problems: int, services: int,
     *     truncated: bool, sla_supported: bool, alarms_total: int, availability_capable: bool,
     *     availability_hosts: int, availability_error: string}
     */
    public static function lastRead(): array
    {
        $raw = json_decode((string) (self::values()[self::LAST_READ_KEY] ?? ''), true);
        $raw = is_array($raw) ? $raw : [];

        return [
            'date'          => (string) ($raw['date'] ?? ''),
            'version'       => (string) ($raw['version'] ?? ''),
            'error'         => (string) ($raw['error'] ?? ''),
            'hosts'         => (int) ($raw['hosts'] ?? 0),
            'problems'      => (int) ($raw['problems'] ?? 0),
            'services'      => (int) ($raw['services'] ?? 0),
            'truncated'     => (bool) ($raw['truncated'] ?? false),
            'sla_supported' => (bool) ($raw['sla_supported'] ?? false),
            // Issue #1281 : alarmes renvoyées par l'outil quand la lecture a été tronquée (0 sinon).
            'alarms_total'  => (int) ($raw['alarms_total'] ?? 0),
            // Issue #945 : disponibilité des hôtes mesurée par l'outil (capacité du pilote, hôtes mesurés).
            'availability_capable' => (bool) ($raw['availability_capable'] ?? false),
            'availability_hosts'   => (int) ($raw['availability_hosts'] ?? 0),
            'availability_error'   => (string) ($raw['availability_error'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $lastRead
     */
    public static function saveLastRead(array $lastRead): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::LAST_READ_KEY => json_encode($lastRead)]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::URL_KEY, self::TOKEN_KEY, self::ENTITY_KEY, self::ENABLED_KEY, self::SETTINGS_KEY,
            self::LAST_READ_KEY, self::TYPE_KEY, self::OPMANAGER_URL_KEY, self::OPMANAGER_KEY_KEY,
            self::LIBRENMS_URL_KEY, self::LIBRENMS_TOKEN_KEY, self::PRTG_URL_KEY, self::PRTG_KEY_KEY,
            self::CENTREON_URL_KEY, self::CENTREON_TOKEN_KEY,
        ]);
    }
}
