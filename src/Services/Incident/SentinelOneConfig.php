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

namespace GlpiPlugin\Grcmanager\Services\Incident;

use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Compat\Http;

/**
 * Issue #707 : réglages du connecteur SentinelOne (contexte plugin:grcmanager).
 *
 * Le jeton d'API est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS, setup.php) : GLPI
 * le chiffre avec sa clé (GLPIKey) à l'enregistrement et le masque dans l'historique ; il n'est
 * déchiffré qu'au moment de l'appel et n'est jamais renvoyé au navigateur ni journalisé.
 */
final class SentinelOneConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'sentinelone_enabled';
    public const URL_KEY = 'sentinelone_url';
    public const TOKEN_KEY = 'sentinelone_api_token';
    /** Entité des alertes dont l'ordinateur n'est pas reconnu dans GLPI. */
    public const ENTITY_KEY = 'sentinelone_entities_id';
    /** Date de création de la dernière menace / alerte lue : reprise au passage suivant. */
    public const THREATS_SINCE_KEY = 'sentinelone_threats_since';
    public const ALERTS_SINCE_KEY = 'sentinelone_alerts_since';
    /** Bilan du dernier passage (JSON : date et résultat de chaque liste). */
    public const LAST_RUN_KEY = 'sentinelone_last_run';
    /**
     * Issue #1160 : criticité minimale des vulnérabilités applicatives importées ('' : toutes,
     * sinon une valeur de SentinelOneParser::SEVERITY_LEVELS). Appliquée avant l'écriture en base.
     */
    public const MIN_SEVERITY_KEY = 'sentinelone_vuln_min_severity';
    /**
     * Issue #1206 : délai d'attente des requêtes vers la console, en secondes (vide : 20 s, voir
     * SentinelOneClient::TIMEOUT ; borné entre MIN_TIMEOUT et MAX_TIMEOUT).
     */
    public const TIMEOUT_KEY = 'sentinelone_timeout';
    /**
     * Issue #1084 : résultat de la dernière vérification des prérequis (JSON : date et code
     * d'erreur de chaque liste, sans secret), effacé quand la console ou le jeton change.
     */
    public const CHECKS_KEY = 'sentinelone_checks';

    /** États d'un prérequis affichés à l'écran de réglage. */
    public const CHECK_OK = 'ok';
    public const CHECK_PERMISSION = 'missing_permission';
    public const CHECK_UNAVAILABLE = 'unavailable';
    public const CHECK_ERROR = 'error';
    public const CHECK_UNCHECKED = 'unchecked';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::TOKEN_KEY];

    /** Profondeur de la première lecture des menaces et alertes, en jours. */
    public const FIRST_RUN_DAYS = 30;

    public static function isEnabled(): bool
    {
        return (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    /** Adresse de la console enregistrée, normalisée (vide si absente ou refusée). */
    public static function url(): string
    {
        return SentinelOneParser::normalizeConsoleUrl(
            (string) (self::values()[self::URL_KEY] ?? ''),
            Http::allowsPrivateNetworks()
        ) ?? '';
    }

    /** Adresse telle qu'enregistrée, pour le formulaire. */
    public static function rawUrl(): string
    {
        return (string) (self::values()[self::URL_KEY] ?? '');
    }

    public static function hasToken(): bool
    {
        return (self::values()[self::TOKEN_KEY] ?? '') !== '';
    }

    public static function token(): string
    {
        $stored = (string) (self::values()[self::TOKEN_KEY] ?? '');

        return $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored);
    }

    /** Adresse et jeton présents : la connexion peut être testée. */
    public static function isConfigured(): bool
    {
        return self::url() !== '' && self::hasToken();
    }

    public static function entityId(): int
    {
        return max(0, (int) (self::values()[self::ENTITY_KEY] ?? 0));
    }

    /** Criticité minimale des vulnérabilités importées ('' : toutes, comportement par défaut). */
    public static function minSeverity(): string
    {
        $value = (string) (self::values()[self::MIN_SEVERITY_KEY] ?? '');

        return in_array($value, SentinelOneParser::SEVERITY_LEVELS, true) ? $value : '';
    }

    /** Enregistre la criticité minimale ; une valeur inconnue revient à « toutes ». */
    public static function setMinSeverity(string $minSeverity): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            self::MIN_SEVERITY_KEY => in_array($minSeverity, SentinelOneParser::SEVERITY_LEVELS, true)
                ? $minSeverity
                : '',
        ]);
    }

    /** Délai d'attente des requêtes, en secondes (20 par défaut). */
    public static function timeout(): int
    {
        return SentinelOneClient::normalizeTimeout(self::values()[self::TIMEOUT_KEY] ?? '');
    }

    /** Enregistre le délai d'attente, ramené dans ses bornes. */
    public static function setTimeout(mixed $seconds): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            self::TIMEOUT_KEY => (string) SentinelOneClient::normalizeTimeout($seconds),
        ]);
    }

    public static function client(): SentinelOneClient
    {
        return new SentinelOneClient(self::url(), self::token(), null, self::timeout());
    }

    public static function since(string $list): string
    {
        $key = $list === 'alerts' ? self::ALERTS_SINCE_KEY : self::THREATS_SINCE_KEY;
        $value = (string) (self::values()[$key] ?? '');

        return $value !== ''
            ? $value
            : gmdate('Y-m-d\TH:i:s.000\Z', time() - self::FIRST_RUN_DAYS * 86400);
    }

    public static function setSince(string $list, string $date): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            ($list === 'alerts' ? self::ALERTS_SINCE_KEY : self::THREATS_SINCE_KEY) => $date,
        ]);
    }

    /**
     * @return array{date: string, steps: array<string, array{items: int, complete: bool, error: string}>}|null
     */
    public static function lastRun(): ?array
    {
        $run = json_decode((string) (self::values()[self::LAST_RUN_KEY] ?? ''), true);

        return is_array($run) && isset($run['date'], $run['steps']) && is_array($run['steps']) ? $run : null;
    }

    /**
     * @param array<string, array{items: int, complete: bool, error: string}> $steps
     */
    public static function setLastRun(array $steps): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::LAST_RUN_KEY => (string) json_encode([
            'date'  => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'steps' => $steps,
        ])]);
    }

    /**
     * Issue #1084 : enregistre le résultat d'un test de connexion (code d'erreur de chaque liste,
     * SentinelOneClient::testConnection()).
     *
     * @param array<string, string> $results
     */
    public static function saveChecks(array $results, string $date): void
    {
        $codes = [];
        foreach (array_keys(SentinelOneClient::PREREQUISITES) as $list) {
            $codes[$list] = (string) ($results[$list] ?? '');
        }
        Config::setConfigurationValues(self::CONTEXT, [
            self::CHECKS_KEY => (string) json_encode(['date' => $date, 'results' => $codes]),
        ]);
    }

    /**
     * Issue #1084 : prérequis de chaque liste pour l'écran de réglage (droit SentinelOne et état de
     * la dernière vérification, CHECK_*). Sans vérification, tout est « non vérifié ».
     *
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public static function checks(): array
    {
        $stored = json_decode((string) (self::values()[self::CHECKS_KEY] ?? ''), true);
        $stored = is_array($stored) ? $stored : [];
        $results = is_array($stored['results'] ?? null) ? $stored['results'] : [];
        $rows = [];
        foreach (SentinelOneClient::PREREQUISITES as $list => $permission) {
            $code = $results[$list] ?? null;
            $rows[] = [
                'key'        => $list,
                'permission' => $permission,
                'status'     => is_string($code) ? self::status($code) : self::CHECK_UNCHECKED,
            ];
        }

        return ['date' => is_string($stored['date'] ?? null) ? $stored['date'] : '', 'rows' => $rows];
    }

    /** État affiché d'un code d'erreur de vérification. */
    public static function status(string $code): string
    {
        return match ($code) {
            ''                                   => self::CHECK_OK,
            SentinelOneClient::ERROR_FORBIDDEN   => self::CHECK_PERMISSION,
            SentinelOneClient::ERROR_NOT_FOUND   => self::CHECK_UNAVAILABLE,
            default                              => self::CHECK_ERROR,
        };
    }

    /**
     * Enregistre les réglages du formulaire. Un jeton vide garde le jeton déjà enregistré (il n'est
     * jamais réaffiché) ; $clearToken l'efface. Une adresse refusée (pas HTTPS, identifiants dans
     * l'adresse) n'est pas enregistrée : renvoie false.
     */
    public static function save(
        bool $enabled,
        string $url,
        #[\SensitiveParameter] string $token,
        bool $clearToken,
        int $entityId
    ): bool {
        $url = trim($url);
        $normalized = $url === '' ? '' : SentinelOneParser::normalizeConsoleUrl($url, Http::allowsPrivateNetworks());
        $values = [
            self::ENTITY_KEY => (string) max(0, $entityId),
        ];
        if ($normalized !== null) {
            if ($normalized !== self::url()) {
                // Autre console : la lecture reprend de zéro.
                $values[self::THREATS_SINCE_KEY] = '';
                $values[self::ALERTS_SINCE_KEY] = '';
            }
            $values[self::URL_KEY] = $normalized;
        }
        $token = trim($token);
        if ($clearToken) {
            $values[self::TOKEN_KEY] = '';
        } elseif ($token !== '') {
            $values[self::TOKEN_KEY] = $token;
        }
        if (isset($values[self::TOKEN_KEY]) || ($normalized !== null && $normalized !== self::url())) {
            // Autre jeton ou autre console : l'ancienne vérification des prérequis ne vaut plus.
            $values[self::CHECKS_KEY] = '';
        }
        $values[self::ENABLED_KEY] = $enabled && $normalized !== null ? '1' : '0';
        Config::setConfigurationValues(self::CONTEXT, $values);

        return $normalized !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::ENABLED_KEY, self::URL_KEY, self::TOKEN_KEY, self::ENTITY_KEY,
            self::THREATS_SINCE_KEY, self::ALERTS_SINCE_KEY, self::LAST_RUN_KEY, self::MIN_SEVERITY_KEY,
            self::TIMEOUT_KEY, self::CHECKS_KEY,
        ]);
    }
}
