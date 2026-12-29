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

namespace GlpiPlugin\Grcmanager\Services\DependencyTrack;

use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityRules;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;
use GlpiPlugin\Grcmanager\Services\Settings\ConnectorSettings;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #1442 : réglages du connecteur Dependency-Track (contexte plugin:grcmanager).
 *
 * La clé d'API est déclarée « configuration sécurisée » (Hooks::SECURED_CONFIGS, setup.php) : GLPI
 * la chiffre avec sa clé et la masque dans l'historique ; elle n'est déchiffrée qu'au moment de
 * l'appel et n'est jamais renvoyée au navigateur ni journalisée.
 *
 * Adresse : HTTPS. HTTP n'est accepté que si l'administrateur coche « laboratoire » : la clé
 * circulerait en clair, ce réglage n'a de sens que pour un serveur de test sur un réseau isolé.
 */
final class DependencyTrackConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'dtrack_enabled';
    public const URL_KEY = 'dtrack_url';
    public const API_KEY = 'dtrack_api_key';
    public const ALLOW_HTTP_KEY = 'dtrack_allow_http';
    public const TIMEOUT_KEY = 'dtrack_timeout';
    /** Résultat du dernier test (JSON, sans secret), effacé quand l'adresse ou la clé change. */
    public const CHECKS_KEY = 'dtrack_checks';
    /** Version, équipe et droits de modification relevés au dernier test (JSON). */
    public const SERVER_KEY = 'dtrack_server';
    /** Bilan de la dernière lecture (JSON). */
    public const LAST_RUN_KEY = 'dtrack_last_run';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::API_KEY];

    public static function secretDestinations(): array
    {
        return [self::API_KEY => SecretBinding::setting(
            self::URL_KEY,
            static fn (string $url): ?string => self::normalizeUrl($url, true)
        )];
    }

    public static function isEnabled(): bool
    {
        return (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    public static function url(): string
    {
        return (string) (self::values()[self::URL_KEY] ?? '');
    }

    public static function allowHttp(): bool
    {
        return (self::values()[self::ALLOW_HTTP_KEY] ?? '0') === '1';
    }

    public static function hasApiKey(): bool
    {
        return (self::values()[self::API_KEY] ?? '') !== '';
    }

    public static function apiKey(): string
    {
        $stored = (string) (self::values()[self::API_KEY] ?? '');

        return $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored);
    }

    /** Adresse valable (HTTPS, ou HTTP si le laboratoire est coché) et clé présente. */
    public static function isConfigured(): bool
    {
        return self::normalizeUrl(self::url(), self::allowHttp()) !== null && self::hasApiKey();
    }

    public static function timeout(): int
    {
        return DependencyTrackClient::normalizeTimeout(self::values()[self::TIMEOUT_KEY] ?? '');
    }

    public static function client(): DependencyTrackClient
    {
        return new DependencyTrackClient(
            self::normalizeUrl(self::url(), self::allowHttp()) ?? '',
            self::apiKey(),
            null,
            self::timeout()
        );
    }

    /**
     * Adresse du serveur d'API : https (http seulement pour un laboratoire déclaré), sans
     * identifiants, paramètres ni fragment ; le suffixe « /api » saisi par habitude est retiré (les
     * chemins de l'API le contiennent déjà). null si refusée.
     */
    public static function normalizeUrl(string $url, bool $allowHttp = false): ?string
    {
        $url = CodeSecurityRules::normalizeServerUrl($url, $allowHttp);
        if ($url === null) {
            return null;
        }

        return (string) preg_replace('#/api$#i', '', $url);
    }

    /**
     * @return array{date: string, steps: array<string, int|string>}|null
     */
    public static function lastRun(): ?array
    {
        return ConnectorSettings::decodeRun(self::values()[self::LAST_RUN_KEY] ?? '');
    }

    /**
     * @param array<string, int|string> $steps
     */
    public static function setLastRun(array $steps): void
    {
        ConnectorSettings::storeRun(self::LAST_RUN_KEY, $steps);
    }

    /**
     * Enregistre le résultat d'un test (DependencyTrackClient::testConnection()), sans secret.
     *
     * @param array{version: string, team: string, projects: int|null, checks: array<string, string>,
     *     extra: list<string>} $test
     */
    public static function saveTest(array $test, string $date): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            self::CHECKS_KEY => EdrPrerequisites::encode(
                array_keys(DependencyTrackClient::PERMISSIONS),
                $test['checks'],
                $date
            ),
            self::SERVER_KEY => (string) json_encode([
                'version'  => $test['version'],
                'team'     => $test['team'],
                'projects' => $test['projects'],
                'extra'    => $test['extra'],
            ]),
        ]);
    }

    /**
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public static function checks(): array
    {
        return EdrPrerequisites::decode(
            (string) (self::values()[self::CHECKS_KEY] ?? ''),
            DependencyTrackClient::PERMISSIONS
        );
    }

    /**
     * @return array{version: string, team: string, projects: int|null, extra: list<string>}
     */
    public static function server(): array
    {
        $server = json_decode((string) (self::values()[self::SERVER_KEY] ?? ''), true);
        $server = is_array($server) ? $server : [];

        return [
            'version'  => is_string($server['version'] ?? null) ? $server['version'] : '',
            'team'     => is_string($server['team'] ?? null) ? $server['team'] : '',
            'projects' => is_int($server['projects'] ?? null) ? $server['projects'] : null,
            'extra'    => array_values(array_filter((array) ($server['extra'] ?? []), 'is_string')),
        ];
    }

    /**
     * Enregistre les réglages du formulaire. Une clé vide garde celle enregistrée (jamais
     * réaffichée) ; $clearKey l'efface. Adresse refusée : la précédente est gardée et 'url' est
     * renvoyé dans « invalid ». Autre serveur sans clé saisie de nouveau : rien n'est enregistré et
     * « invalid » vaut ['secret_required'] (SecretBinding) ; une adresse vidée efface aussi la clé.
     * Renvoie les changements (sans valeur secrète) pour le journal.
     *
     * @return array{changes: array<string, int|string>, invalid: list<string>}
     */
    public static function save(
        bool $enabled,
        string $url,
        #[\SensitiveParameter] string $apiKey,
        bool $clearKey,
        bool $allowHttp,
        mixed $timeout
    ): array {
        $before = [
            'enabled'    => self::isEnabled(),
            'url'        => self::url(),
            'allow_http' => self::allowHttp(),
            'timeout'    => self::timeout(),
        ];
        $invalid = [];
        $url = trim($url);
        $normalized = $url === '' ? '' : self::normalizeUrl($url, $allowHttp);
        if ($normalized === null) {
            // La clé saisie allait avec l'adresse refusée : elle n'est pas liée à la précédente.
            $invalid[] = 'url';
            $normalized = $before['url'];
            $apiKey = '';
        }
        $values = [
            self::URL_KEY        => $normalized,
            self::ALLOW_HTTP_KEY => $allowHttp ? '1' : '0',
            self::TIMEOUT_KEY    => (string) DependencyTrackClient::normalizeTimeout($timeout),
        ];
        $keyChanged = ConnectorSettings::applySecret(
            $values,
            self::API_KEY,
            trim($apiKey),
            $clearKey,
            self::hasApiKey()
        );
        $erased = SecretBinding::guard(self::values(), $values);
        if ($erased === null) {
            return ['changes' => [], 'invalid' => [SecretBinding::ERROR_SECRET_REQUIRED]];
        }
        $keyChanged = $keyChanged || $erased !== [];
        if ($keyChanged || $normalized !== $before['url']) {
            $values[self::CHECKS_KEY] = '';
            $values[self::SERVER_KEY] = '';
        }
        $hasKey = !$clearKey && (trim($apiKey) !== '' || self::hasApiKey());
        $configured = self::normalizeUrl($normalized, $allowHttp) !== null && $hasKey;
        $values[self::ENABLED_KEY] = $enabled && $configured ? '1' : '0';
        Config::setConfigurationValues(self::CONTEXT, $values);

        return [
            'changes' => array_filter([
                'dtrack_enabled'    => $before['enabled'] !== self::isEnabled() ? (int) self::isEnabled() : null,
                'dtrack_url'        => $before['url'] !== self::url() ? self::url() : null,
                'dtrack_api_key'    => $keyChanged ? 'changed' : null,
                'dtrack_allow_http' => $before['allow_http'] !== self::allowHttp() ? (int) self::allowHttp() : null,
                'dtrack_timeout'    => $before['timeout'] !== self::timeout() ? self::timeout() : null,
            ], static fn ($value): bool => $value !== null),
            'invalid' => $invalid,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::ENABLED_KEY, self::URL_KEY, self::API_KEY, self::ALLOW_HTTP_KEY, self::TIMEOUT_KEY,
            self::CHECKS_KEY, self::SERVER_KEY, self::LAST_RUN_KEY,
        ]);
    }
}
