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

namespace GlpiPlugin\Grcmanager\Services\Training;

use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #1225 : réglages du connecteur Mantra (contexte plugin:grcmanager, supprimés à la
 * désinstallation avec les autres réglages du plugin).
 *
 * Le secret du client est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS, setup.php) :
 * GLPI le chiffre avec sa clé à l'enregistrement et le masque dans l'historique ; il n'est déchiffré
 * qu'au moment de l'appel et n'est jamais renvoyé au navigateur ni journalisé.
 */
final class MantraConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'mantra_enabled';
    public const URL_KEY = 'mantra_url';
    public const CLIENT_KEY = 'mantra_client_id';
    public const SECRET_KEY = 'mantra_client_secret';
    public const COMPANY_KEY = 'mantra_company_id';
    /** Entité des formations et campagnes créées, et périmètre du rapprochement des personnes. */
    public const ENTITY_KEY = 'mantra_entities_id';
    public const TIMEOUT_KEY = 'mantra_timeout';
    /** Bilan du dernier passage (JSON : date et résultat de chaque liste). */
    public const LAST_RUN_KEY = 'mantra_last_run';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::SECRET_KEY];

    public static function isEnabled(): bool
    {
        return (string) (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    /** Adresse enregistrée, normalisée (adresse officielle si vide ; vide si refusée). */
    public static function url(): string
    {
        return MantraRules::normalizeBaseUrl(self::rawUrl(), Http::allowsPrivateNetworks()) ?? '';
    }

    public static function rawUrl(): string
    {
        return (string) (self::values()[self::URL_KEY] ?? '');
    }

    public static function clientId(): string
    {
        return (string) (self::values()[self::CLIENT_KEY] ?? '');
    }

    public static function hasSecret(): bool
    {
        return (string) (self::values()[self::SECRET_KEY] ?? '') !== '';
    }

    public static function companyId(): int
    {
        return MantraRules::normalizeCompanyId((string) (self::values()[self::COMPANY_KEY] ?? ''));
    }

    public static function entityId(): int
    {
        return max(0, (int) (self::values()[self::ENTITY_KEY] ?? 0));
    }

    public static function timeout(): int
    {
        return MantraClient::normalizeTimeout(self::values()[self::TIMEOUT_KEY] ?? '');
    }

    public static function isConfigured(): bool
    {
        return self::url() !== '' && trim(self::clientId()) !== '' && self::hasSecret();
    }

    public static function client(): MantraClient
    {
        $stored = (string) (self::values()[self::SECRET_KEY] ?? '');

        return new MantraClient(
            self::url(),
            self::clientId(),
            $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored),
            self::companyId(),
            null,
            self::timeout()
        );
    }

    /**
     * @return array{date: string, steps: array<string, array<string, mixed>>}|null
     */
    public static function lastRun(): ?array
    {
        $run = json_decode((string) (self::values()[self::LAST_RUN_KEY] ?? ''), true);

        return is_array($run) && isset($run['date'], $run['steps']) && is_array($run['steps']) ? $run : null;
    }

    /**
     * @param array<string, array<string, mixed>> $steps
     */
    public static function setLastRun(array $steps): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::LAST_RUN_KEY => (string) json_encode([
            'date'  => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'steps' => $steps,
        ])]);
    }

    /**
     * Enregistre la connexion. Un secret vide garde celui déjà enregistré (jamais réaffiché) ;
     * $clearSecret l'efface. Adresse refusée : saved = false, rien n'est enregistré.
     *
     * @return array{saved: bool, changes: array<string, string>}
     */
    public static function save(
        bool $enabled,
        string $url,
        string $clientId,
        #[\SensitiveParameter] string $secret,
        bool $clearSecret,
        mixed $companyId,
        int $entityId,
        mixed $timeout
    ): array {
        $url = trim($url);
        if (MantraRules::normalizeBaseUrl($url, Http::allowsPrivateNetworks()) === null) {
            return ['saved' => false, 'changes' => []];
        }
        $wanted = [
            self::URL_KEY     => $url === MantraRules::DEFAULT_BASE_URL ? '' : $url,
            self::CLIENT_KEY  => mb_substr(trim($clientId), 0, 255),
            self::COMPANY_KEY => (string) MantraRules::normalizeCompanyId($companyId),
            self::ENTITY_KEY  => (string) max(0, $entityId),
            self::TIMEOUT_KEY => (string) MantraClient::normalizeTimeout($timeout),
        ];
        $current = self::values();
        $values = [];
        $changes = [];
        foreach ($wanted as $key => $value) {
            if ((string) ($current[$key] ?? '') !== $value) {
                $values[$key] = $value;
                $changes[$key] = $value;
            }
        }
        $secret = trim($secret);
        if ($clearSecret && self::hasSecret()) {
            $values[self::SECRET_KEY] = '';
            $changes[self::SECRET_KEY] = 'changed';
        } elseif (!$clearSecret && $secret !== '') {
            $values[self::SECRET_KEY] = $secret;
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes[self::SECRET_KEY] = 'changed';
        }
        $enabledValue = $enabled ? '1' : '0';
        if ((string) ($current[self::ENABLED_KEY] ?? '0') !== $enabledValue) {
            $values[self::ENABLED_KEY] = $enabledValue;
            $changes[self::ENABLED_KEY] = $enabledValue;
        }
        if ($values !== []) {
            Config::setConfigurationValues(self::CONTEXT, $values);
        }

        return ['saved' => true, 'changes' => $changes];
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::ENABLED_KEY, self::URL_KEY, self::CLIENT_KEY, self::SECRET_KEY, self::COMPANY_KEY,
            self::ENTITY_KEY, self::TIMEOUT_KEY, self::LAST_RUN_KEY,
        ]);
    }
}
