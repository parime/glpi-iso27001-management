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

namespace GlpiPlugin\Grcmanager\Services\Logging;

use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Logging\LogApiRules as Rules;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #924 : réglages de la lecture par API de Graylog, d'Elastic ou d'OpenSearch et de Splunk
 * (contexte plugin:grcmanager, supprimés à la désinstallation avec les autres réglages du plugin).
 *
 * Les secrets (jeton d'accès de Graylog, clé d'API ou mot de passe d'Elastic ou d'OpenSearch, jeton
 * de Splunk) sont déclarés « configuration sécurisée » (Hooks::SECURED_CONFIGS, setup.php) : GLPI
 * les chiffre avec sa clé à l'enregistrement et les masque dans l'historique ; ils ne sont déchiffrés
 * qu'au moment de l'appel et ne sont jamais renvoyés au navigateur ni journalisés.
 */
final class LogApiConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';

    /** Période lue (jours), commune aux trois plateformes. */
    public const LOOKBACK_KEY = 'logapi_lookback_days';

    /** Bilan de la dernière lecture de chaque plateforme (JSON : date, hôtes, erreur). */
    public const LAST_READ_KEY = 'logapi_last_read';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = ['logapi_graylog_secret', 'logapi_elastic_secret', 'logapi_splunk_secret'];

    public static function secretDestinations(): array
    {
        $destinations = [];
        foreach (Rules::PLATFORMS as $platform) {
            $destinations[self::key($platform, 'secret')] = SecretBinding::setting(
                self::key($platform, 'url'),
                static fn (string $url): ?string => Rules::normalizeBaseUrl($url, true)
            );
        }

        return $destinations;
    }

    /** Options texte de chaque plateforme (clé courte => normalisation). */
    private const OPTIONS = [
        Rules::GRAYLOG => ['field'],
        Rules::ELASTIC => ['auth', 'username', 'index', 'host_field', 'time_field'],
        Rules::SPLUNK  => ['index'],
    ];

    public static function key(string $platform, string $name): string
    {
        return 'logapi_' . $platform . '_' . $name;
    }

    public static function rawUrl(string $platform): string
    {
        return (string) (self::values()[self::key($platform, 'url')] ?? '');
    }

    public static function baseUrl(string $platform): string
    {
        return Rules::normalizeBaseUrl(self::rawUrl($platform), Http::allowsPrivateNetworks()) ?? '';
    }

    public static function hasSecret(string $platform): bool
    {
        return (string) (self::values()[self::key($platform, 'secret')] ?? '') !== '';
    }

    public static function isConfigured(string $platform): bool
    {
        return in_array($platform, Rules::PLATFORMS, true) && self::baseUrl($platform) !== ''
            && self::hasSecret($platform)
            && ($platform !== Rules::ELASTIC || self::options($platform)['auth'] !== Rules::AUTH_BASIC
                || self::options($platform)['username'] !== '');
    }

    /**
     * @return list<string> plateformes configurées
     */
    public static function configured(): array
    {
        return array_values(array_filter(Rules::PLATFORMS, self::isConfigured(...)));
    }

    public static function lookbackDays(): int
    {
        return Rules::normalizeLookback(self::values()[self::LOOKBACK_KEY] ?? null);
    }

    /**
     * Options d'une plateforme, avec leurs valeurs par défaut.
     *
     * @return array{auth: string, username: string, index: string, host_field: string, time_field: string,
     *     field: string}
     */
    public static function options(string $platform): array
    {
        $values = self::values();
        $get = static fn (string $name): string => trim((string) ($values[self::key($platform, $name)] ?? ''));

        return [
            'auth'       => $get('auth') === Rules::AUTH_BASIC ? Rules::AUTH_BASIC : Rules::AUTH_APIKEY,
            'username'   => $get('username'),
            'index'      => $platform === Rules::SPLUNK
                ? (Rules::normalizeSplunkIndex($get('index')) ?? Rules::DEFAULT_SPLUNK_INDEX)
                : (Rules::normalizeIndex($get('index')) ?? Rules::DEFAULT_INDEX),
            'host_field' => Rules::normalizeField($get('host_field')) ?? Rules::DEFAULT_HOST_FIELD,
            'time_field' => Rules::normalizeField($get('time_field')) ?? Rules::DEFAULT_TIME_FIELD,
            'field'      => Rules::normalizeField($get('field')) ?? Rules::DEFAULT_GRAYLOG_FIELD,
        ];
    }

    public static function client(string $platform): LogApiClient
    {
        $stored = (string) (self::values()[self::key($platform, 'secret')] ?? '');

        return new LogApiClient(
            $platform,
            self::baseUrl($platform),
            $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored),
            self::options($platform)
        );
    }

    /**
     * Enregistre la connexion d'une plateforme. Un secret vide garde celui déjà enregistré (il n'est
     * jamais réaffiché) ; $clearSecret l'efface. Une adresse ou une option refusée n'enregistre rien.
     *
     * @param array<string, mixed> $options
     * Changer de serveur sans saisir de nouveau le secret : refusé, error = « secret_required »
     * (SecretBinding). Une adresse vidée efface aussi le secret.
     *
     * @return array{saved: bool, changes: array<string, string>, error?: string}
     */
    public static function save(
        string $platform,
        string $url,
        #[\SensitiveParameter] string $secret,
        bool $clearSecret,
        array $options
    ): array {
        $refused = ['saved' => false, 'changes' => []];
        if (!in_array($platform, Rules::PLATFORMS, true)) {
            return $refused;
        }
        $url = trim($url);
        if ($url !== '' && Rules::normalizeBaseUrl($url, Http::allowsPrivateNetworks()) === null) {
            return $refused;
        }
        $new = [self::key($platform, 'url') => $url];
        foreach (self::OPTIONS[$platform] as $name) {
            $value = trim(is_scalar($options[$name] ?? null) ? (string) $options[$name] : '');
            $normalized = match ($name) {
                'auth'     => $value === Rules::AUTH_BASIC ? Rules::AUTH_BASIC : Rules::AUTH_APIKEY,
                'username' => mb_substr($value, 0, 255),
                'index'    => $value === '' ? '' : ($platform === Rules::SPLUNK
                    ? Rules::normalizeSplunkIndex($value) : Rules::normalizeIndex($value)),
                default    => $value === '' ? '' : Rules::normalizeField($value),
            };
            if ($normalized === null) {
                return $refused;
            }
            $new[self::key($platform, $name)] = $normalized;
        }
        $current = self::values();
        $values = [];
        $changes = [];
        foreach ($new as $key => $value) {
            if ($value !== (string) ($current[$key] ?? '')) {
                $values[$key] = $value;
                $changes[$key] = $value;
            }
        }
        $secretKey = self::key($platform, 'secret');
        $secret = trim($secret);
        if ($clearSecret && self::hasSecret($platform)) {
            $values[$secretKey] = '';
            $changes[$secretKey] = 'changed';
        } elseif (!$clearSecret && $secret !== '') {
            $values[$secretKey] = $secret;
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes[$secretKey] = 'changed';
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
     * @return array{saved: bool, changes: array<string, string>}
     */
    public static function saveLookback(mixed $days): array
    {
        $days = Rules::normalizeLookback($days);
        if ($days === self::lookbackDays()) {
            return ['saved' => true, 'changes' => []];
        }
        Config::setConfigurationValues(self::CONTEXT, [self::LOOKBACK_KEY => $days]);

        return ['saved' => true, 'changes' => [self::LOOKBACK_KEY => (string) $days]];
    }

    /**
     * Bilan de la dernière lecture d'une plateforme (vide si jamais lue).
     *
     * @return array{date: string, error: string, hosts: int, entity: int}
     */
    public static function lastRead(string $platform): array
    {
        $all = json_decode((string) (self::values()[self::LAST_READ_KEY] ?? ''), true);
        $raw = is_array($all) && is_array($all[$platform] ?? null) ? $all[$platform] : [];

        return [
            'date'   => (string) ($raw['date'] ?? ''),
            'error'  => (string) ($raw['error'] ?? ''),
            'hosts'  => (int) ($raw['hosts'] ?? 0),
            'entity' => (int) ($raw['entity'] ?? 0),
        ];
    }

    /**
     * @param array{date: string, error: string, hosts: int, entity: int} $lastRead
     */
    public static function saveLastRead(string $platform, array $lastRead): void
    {
        $all = json_decode((string) (self::values()[self::LAST_READ_KEY] ?? ''), true);
        $all = is_array($all) ? $all : [];
        $all[$platform] = $lastRead;
        Config::setConfigurationValues(self::CONTEXT, [self::LAST_READ_KEY => json_encode($all)]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        $keys = [self::LOOKBACK_KEY, self::LAST_READ_KEY];
        foreach (Rules::PLATFORMS as $platform) {
            $keys[] = self::key($platform, 'url');
            $keys[] = self::key($platform, 'secret');
            foreach (self::OPTIONS[$platform] as $name) {
                $keys[] = self::key($platform, $name);
            }
        }

        return Config::getConfigurationValues(self::CONTEXT, $keys);
    }
}
