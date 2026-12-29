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

use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrConfigStore;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #707 : réglages du connecteur SentinelOne (contexte plugin:grcmanager).
 *
 * Issue #1797 : la console, la clé d'API, l'entité, l'interrupteur, la reprise et le dernier test
 * sont propres à chaque connexion (SentinelOneConnections, une par site). Restent ici les réglages
 * communs à toutes les connexions (criticité minimale, délai d'attente) et le bilan global du
 * dernier passage. Les anciennes clés restent déclarées : la mise à jour les reprend comme première
 * connexion (SentinelOneConnections::migrateLegacy()), et le jeton reste déclaré « configuration
 * sécurisée » (setup.php) pour qu'un ancien jeton ne soit jamais affiché dans l'historique.
 */
final class SentinelOneConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';
    /** Clés de la configuration unique d'avant #1797, reprises par la mise à jour. */
    public const ENABLED_KEY = 'sentinelone_enabled';
    public const URL_KEY = 'sentinelone_url';
    public const TOKEN_KEY = 'sentinelone_api_token';
    public const ENTITY_KEY = 'sentinelone_entities_id';
    public const THREATS_SINCE_KEY = 'sentinelone_threats_since';
    public const ALERTS_SINCE_KEY = 'sentinelone_alerts_since';
    public const CHECKS_KEY = 'sentinelone_checks';
    /** Bilan global du dernier passage, toutes connexions réunies (JSON : date et chaque liste). */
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

    /** États d'un prérequis affichés à l'écran de réglage. */
    public const CHECK_OK = EdrPrerequisites::CHECK_OK;
    public const CHECK_PERMISSION = EdrPrerequisites::CHECK_PERMISSION;
    public const CHECK_UNAVAILABLE = EdrPrerequisites::CHECK_UNAVAILABLE;
    public const CHECK_ERROR = EdrPrerequisites::CHECK_ERROR;
    public const CHECK_UNCHECKED = EdrPrerequisites::CHECK_UNCHECKED;

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::TOKEN_KEY];

    public static function secretDestinations(): array
    {
        // Ancien réglage unique, repris par la mise à jour (SentinelOneConnections::migrateLegacy()).
        return [self::TOKEN_KEY => SecretBinding::setting(
            self::URL_KEY,
            static fn (string $url): ?string => SentinelOneParser::normalizeConsoleUrl($url, true)
        )];
    }

    /** Profondeur de la première lecture des menaces et alertes, en jours. */
    public const FIRST_RUN_DAYS = 30;

    /** Au moins une connexion active et renseignée : la tâche automatique a quelque chose à lire. */
    public static function isEnabled(): bool
    {
        return SentinelOneConnections::active() !== [];
    }

    /** Au moins une connexion dont l'adresse et la clé sont renseignées. */
    public static function isConfigured(): bool
    {
        foreach (SentinelOneConnections::all() as $row) {
            if (SentinelOneConnections::isConfigured($row)) {
                return true;
            }
        }

        return false;
    }

    /** Criticité minimale des vulnérabilités importées ('' : toutes, comportement par défaut). */
    public static function minSeverity(): string
    {
        $value = self::store()->text(self::MIN_SEVERITY_KEY);

        return in_array($value, SentinelOneParser::SEVERITY_LEVELS, true) ? $value : '';
    }

    /** Enregistre la criticité minimale ; une valeur inconnue revient à « toutes ». */
    public static function setMinSeverity(string $minSeverity): void
    {
        self::store()->write([
            self::MIN_SEVERITY_KEY => in_array($minSeverity, SentinelOneParser::SEVERITY_LEVELS, true)
                ? $minSeverity
                : '',
        ]);
    }

    /** Délai d'attente des requêtes, en secondes (20 par défaut). */
    public static function timeout(): int
    {
        return SentinelOneClient::normalizeTimeout(self::store()->text(self::TIMEOUT_KEY));
    }

    /** Enregistre le délai d'attente, ramené dans ses bornes. */
    public static function setTimeout(mixed $seconds): void
    {
        self::store()->write([
            self::TIMEOUT_KEY => (string) SentinelOneClient::normalizeTimeout($seconds),
        ]);
    }

    /**
     * Bilan global du dernier passage (toutes connexions), ou null.
     *
     * @return array{date: string, steps: array<string, array{items: int, complete: bool, error: string}>}|null
     */
    public static function lastRun(): ?array
    {
        return self::store()->run(self::LAST_RUN_KEY);
    }

    /**
     * @param array<string, array{items: int, complete: bool, error: string}> $steps
     */
    public static function setLastRun(array $steps): void
    {
        self::store()->writeRun(self::LAST_RUN_KEY, $steps);
    }

    /** État affiché d'un code d'erreur de vérification. */
    public static function status(string $code): string
    {
        return EdrPrerequisites::status($code);
    }

    private static function store(): EdrConfigStore
    {
        return new EdrConfigStore([self::LAST_RUN_KEY, self::MIN_SEVERITY_KEY, self::TIMEOUT_KEY]);
    }
}
