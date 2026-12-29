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
use GlpiPlugin\Grcmanager\Services\Settings\ConnectorSettings;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #1225 : réglages du connecteur Mantra (contexte plugin:grcmanager, supprimés à la
 * désinstallation avec les autres réglages du plugin).
 *
 * Le secret du client est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS, setup.php) :
 * GLPI le chiffre avec sa clé à l'enregistrement et le masque dans l'historique ; il n'est déchiffré
 * qu'au moment de l'appel et n'est jamais renvoyé au navigateur ni journalisé.
 */
final class MantraConfig implements HasSecretDestinations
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

    public static function secretDestinations(): array
    {
        // Adresse vide : adresse officielle de Mantra.
        return [self::SECRET_KEY => SecretBinding::setting(
            self::URL_KEY,
            static fn (string $url): ?string => MantraRules::normalizeBaseUrl($url, true)
        )];
    }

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
        return ConnectorSettings::decodeRun(self::values()[self::LAST_RUN_KEY] ?? '');
    }

    /**
     * @param array<string, array<string, mixed>> $steps
     */
    public static function setLastRun(array $steps): void
    {
        ConnectorSettings::storeRun(self::LAST_RUN_KEY, $steps);
    }

    /**
     * Enregistre la connexion. Un secret vide garde celui déjà enregistré (jamais réaffiché) ;
     * $clearSecret l'efface. Adresse refusée : saved = false, rien n'est enregistré.
     *
     * Changer de serveur sans saisir de nouveau le secret : refusé, error = « secret_required »
     * (SecretBinding). Une adresse vidée efface aussi le secret.
     *
     * @return array{saved: bool, changes: array<string, string>, error?: string}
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
        // Effacement demandé sans secret enregistré : rien à écrire.
        $stored = self::hasSecret();
        $secret = $clearSecret ? '' : trim($secret);
        if (ConnectorSettings::applySecret($values, self::SECRET_KEY, $secret, $clearSecret && $stored, $stored)) {
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes[self::SECRET_KEY] = 'changed';
        }
        $enabledValue = $enabled ? '1' : '0';
        if ((string) ($current[self::ENABLED_KEY] ?? '0') !== $enabledValue) {
            $values[self::ENABLED_KEY] = $enabledValue;
            $changes[self::ENABLED_KEY] = $enabledValue;
        }
        $erased = SecretBinding::guard($current, $values);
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
