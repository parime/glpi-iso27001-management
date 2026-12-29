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
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #1918 : réglages du connecteur Trend Vision One (contexte plugin:grcmanager).
 *
 * La clé d'API est déclarée « configuration sécurisée » (Hooks::SECURED_CONFIGS, setup.php) : GLPI
 * la chiffre avec sa clé (GLPIKey) à l'enregistrement et la masque dans l'historique ; elle n'est
 * déchiffrée qu'au moment d'appeler Trend et n'est jamais renvoyée au navigateur ni journalisée.
 * Pas d'adresse à saisir : seule la région se choisit, son hôte est fixé par la documentation (voir
 * TrendVisionOneClient).
 */
final class TrendVisionOneConfig implements HasSecretDestinations
{
    public const CONTEXT = EdrConfigStore::CONTEXT;
    public const ENABLED_KEY = 'trendv1_enabled';
    public const REGION_KEY = 'trendv1_region';
    public const API_KEY = 'trendv1_api_key';
    /** Entité des alertes dont le poste n'est pas reconnu dans GLPI. */
    public const ENTITY_KEY = 'trendv1_entities_id';
    /** Date (createdDateTime) de la dernière alerte lue : reprise au passage suivant. */
    public const ALERTS_SINCE_KEY = 'trendv1_alerts_since';
    /** Bilan du dernier passage (JSON : date et résultat de chaque liste). */
    public const LAST_RUN_KEY = 'trendv1_last_run';
    public const TIMEOUT_KEY = 'trendv1_timeout';
    /** Résultat du dernier test de connexion (JSON, sans la clé), effacé quand la clé change. */
    public const CHECKS_KEY = 'trendv1_checks';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::API_KEY];

    public static function secretDestinations(): array
    {
        return [self::API_KEY => SecretBinding::setting(
            self::REGION_KEY,
            static fn (string $region): string => 'https://' . TrendVisionOneClient::REGIONS[
                TrendVisionOneClient::normalizeRegion($region) ?? TrendVisionOneClient::DEFAULT_REGION
            ]
        )];
    }

    /** Profondeur de la première lecture des alertes, en jours. */
    public const FIRST_RUN_DAYS = 30;

    /**
     * Marge relue avant la dernière alerte, en secondes : les alertes apparaissent avec retard (le
     * connecteur officiel pour Sentinel attend 10 minutes). Une alerte déjà connue n'est pas reprise.
     */
    public const OVERLAP = 600;

    /** Un poste vu par la console depuis moins de jours que cela est compté actif. */
    public const ACTIVE_DAYS = 7;

    public static function isEnabled(): bool
    {
        return self::store()->isOn(self::ENABLED_KEY);
    }

    public static function region(): string
    {
        return TrendVisionOneClient::normalizeRegion(self::store()->text(self::REGION_KEY))
            ?? TrendVisionOneClient::DEFAULT_REGION;
    }

    /** Clé enregistrée : la connexion peut être testée. */
    public static function isConfigured(): bool
    {
        return self::store()->text(self::API_KEY) !== '';
    }

    public static function apiKey(): string
    {
        return self::store()->decrypted(self::API_KEY);
    }

    public static function entityId(): int
    {
        return self::store()->positive(self::ENTITY_KEY);
    }

    public static function timeout(): int
    {
        return TrendVisionOneClient::normalizeTimeout(self::store()->text(self::TIMEOUT_KEY));
    }

    public static function client(): TrendVisionOneClient
    {
        return new TrendVisionOneClient(self::region(), self::apiKey(), null, self::timeout());
    }

    /**
     * Début de la lecture des alertes : dernière alerte lue moins la marge, ou FIRST_RUN_DAYS jours
     * en arrière à la première lecture.
     */
    public static function alertsFrom(): string
    {
        $last = strtotime(self::store()->text(self::ALERTS_SINCE_KEY));
        $now = strtotime((string) ($_SESSION['glpi_currenttime'] ?? '')) ?: time();

        return gmdate(
            'Y-m-d\TH:i:s\Z',
            $last !== false ? $last - self::OVERLAP : $now - self::FIRST_RUN_DAYS * 86400
        );
    }

    public static function setAlertsSince(string $date): void
    {
        self::store()->write([self::ALERTS_SINCE_KEY => $date]);
    }

    /**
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

    /**
     * @param array<string, string> $results codes de TrendVisionOneClient::testConnection()
     */
    public static function saveChecks(array $results, string $date): void
    {
        self::store()->writeChecks(self::CHECKS_KEY, TrendVisionOneClient::PERMISSIONS, $results, $date);
    }

    /**
     * Droit de chaque lecture et état de la dernière vérification, pour l'écran de réglage.
     *
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public static function checks(): array
    {
        return self::store()->readChecks(self::CHECKS_KEY, TrendVisionOneClient::PERMISSIONS);
    }

    /**
     * Enregistre les réglages du formulaire. Une clé vide garde celle enregistrée (elle n'est
     * jamais réaffichée) ; $clearKey l'efface. Renvoie les changements, sans la valeur de la clé,
     * pour le journal d'audit.
     *
     * null : autre région (donc autre serveur) sans saisir de nouveau le secret, rien n'est enregistré
     * (SecretBinding).
     *
     * @return array<string, int|string>|null
     */
    public static function save(
        bool $enabled,
        string $region,
        #[\SensitiveParameter] string $apiKey,
        bool $clearKey,
        int $entityId,
        mixed $timeout
    ): ?array {
        $before = self::snapshot();
        // Une clé collée peut contenir des retours à la ligne : jamais d'espace dans un jeton.
        $apiKey = $clearKey ? '' : (string) preg_replace('/\s+/', '', $apiKey);
        $region = TrendVisionOneClient::normalizeRegion($region) ?? self::region();
        $keyChanged = $apiKey !== '' || ($clearKey && self::isConfigured());
        $configured = $apiKey !== '' || (!$clearKey && self::isConfigured());
        $values = [
            self::REGION_KEY  => $region,
            self::ENTITY_KEY  => (string) max(0, $entityId),
            self::TIMEOUT_KEY => (string) TrendVisionOneClient::normalizeTimeout($timeout),
            self::ENABLED_KEY => $enabled && $configured ? '1' : '0',
        ];
        if ($keyChanged) {
            $values[self::API_KEY] = $apiKey;
        }
        if ($keyChanged || $region !== self::region()) {
            // Autre clé ou autre région : la lecture et la vérification reprennent.
            $values[self::CHECKS_KEY] = '';
            $values[self::ALERTS_SINCE_KEY] = '';
        }
        if (!self::store()->writeSettings($values)) {
            return null;
        }

        return array_diff_assoc(self::snapshot(), $before)
            + ($keyChanged ? [self::API_KEY => 'changed'] : []);
    }

    /**
     * Réglages comparés pour le journal d'audit, sans la clé.
     *
     * @return array<string, int|string>
     */
    private static function snapshot(): array
    {
        return [
            self::ENABLED_KEY => (int) self::isEnabled(),
            self::REGION_KEY  => self::region(),
            self::ENTITY_KEY  => self::entityId(),
            self::TIMEOUT_KEY => self::timeout(),
        ];
    }

    private static function store(): EdrConfigStore
    {
        return new EdrConfigStore([
            self::ENABLED_KEY, self::REGION_KEY, self::API_KEY, self::ENTITY_KEY,
            self::ALERTS_SINCE_KEY, self::LAST_RUN_KEY, self::TIMEOUT_KEY, self::CHECKS_KEY,
        ]);
    }
}
