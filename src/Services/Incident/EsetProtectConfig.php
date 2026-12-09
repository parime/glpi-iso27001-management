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
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;

/**
 * Issue #850 : réglages du connecteur ESET PROTECT (contexte plugin:grcmanager).
 *
 * Le mot de passe du compte API est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS,
 * setup.php) : GLPI le chiffre avec sa clé à l'enregistrement et le masque dans l'historique ; il
 * n'est déchiffré qu'au moment de demander le jeton et n'est jamais renvoyé au navigateur ni
 * journalisé. Pas d'adresse à saisir : seule la région se choisit, les domaines de chaque région
 * sont fixés par la documentation (voir EsetProtectClient).
 */
final class EsetProtectConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'eset_enabled';
    public const REGION_KEY = 'eset_region';
    public const USERNAME_KEY = 'eset_username';
    public const PASSWORD_KEY = 'eset_password';
    /** Entité des détections dont l'ordinateur n'est pas reconnu dans GLPI. */
    public const ENTITY_KEY = 'eset_entities_id';
    /** Date (occurTime) de la dernière détection lue : reprise au passage suivant. */
    public const DETECTIONS_SINCE_KEY = 'eset_detections_since';
    /** Bilan du dernier passage (JSON : date et résultat de chaque liste). */
    public const LAST_RUN_KEY = 'eset_last_run';
    public const TIMEOUT_KEY = 'eset_timeout';
    /** Résultat du dernier test de connexion (JSON, sans secret), effacé quand les identifiants changent. */
    public const CHECKS_KEY = 'eset_checks';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::PASSWORD_KEY];

    /** Profondeur de la première lecture des détections, en jours. */
    public const FIRST_RUN_DAYS = 30;

    /** Un poste synchronisé avec ESET PROTECT depuis moins de jours que cela est compté actif. */
    public const ACTIVE_DAYS = 7;

    public static function isEnabled(): bool
    {
        return (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    public static function region(): string
    {
        return EsetProtectClient::normalizeRegion(self::values()[self::REGION_KEY] ?? '')
            ?? EsetProtectClient::DEFAULT_REGION;
    }

    public static function username(): string
    {
        return (string) (self::values()[self::USERNAME_KEY] ?? '');
    }

    public static function hasPassword(): bool
    {
        return (self::values()[self::PASSWORD_KEY] ?? '') !== '';
    }

    public static function password(): string
    {
        $stored = (string) (self::values()[self::PASSWORD_KEY] ?? '');

        return $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored);
    }

    /** Compte et mot de passe présents : la connexion peut être testée. */
    public static function isConfigured(): bool
    {
        return self::username() !== '' && self::hasPassword();
    }

    public static function entityId(): int
    {
        return max(0, (int) (self::values()[self::ENTITY_KEY] ?? 0));
    }

    public static function timeout(): int
    {
        return EsetProtectClient::normalizeTimeout(self::values()[self::TIMEOUT_KEY] ?? '');
    }

    public static function client(): EsetProtectClient
    {
        return new EsetProtectClient(self::region(), self::username(), self::password(), null, self::timeout());
    }

    /** Date du paramètre startTime des détections (30 jours en arrière à la première lecture). */
    public static function detectionsSince(): string
    {
        $value = (string) (self::values()[self::DETECTIONS_SINCE_KEY] ?? '');

        return $value !== ''
            ? $value
            : gmdate('Y-m-d\TH:i:s\Z', time() - self::FIRST_RUN_DAYS * 86400);
    }

    public static function setDetectionsSince(string $date): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::DETECTIONS_SINCE_KEY => $date]);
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
     * Enregistre le résultat d'un test de connexion (EsetProtectClient::testConnection()).
     *
     * @param array<string, string> $results
     */
    public static function saveChecks(array $results, string $date): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            self::CHECKS_KEY => EdrPrerequisites::encode(array_keys(EsetProtectClient::PERMISSIONS), $results, $date),
        ]);
    }

    /**
     * Prérequis pour l'écran de réglage : droit de chaque lecture et état de la dernière
     * vérification.
     *
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public static function checks(): array
    {
        return EdrPrerequisites::decode(
            (string) (self::values()[self::CHECKS_KEY] ?? ''),
            EsetProtectClient::PERMISSIONS
        );
    }

    /**
     * Enregistre les réglages du formulaire. Un mot de passe vide garde celui enregistré (il n'est
     * jamais réaffiché) ; $clearPassword l'efface. Renvoie les changements (sans valeur secrète)
     * pour le journal d'audit.
     *
     * @return array<string, int|string>
     */
    public static function save(
        bool $enabled,
        string $region,
        string $username,
        #[\SensitiveParameter] string $password,
        bool $clearPassword,
        int $entityId,
        mixed $timeout
    ): array {
        $before = [
            'enabled'  => self::isEnabled(),
            'region'   => self::region(),
            'username' => self::username(),
            'timeout'  => self::timeout(),
            'entity'   => self::entityId(),
        ];
        $region = EsetProtectClient::normalizeRegion($region) ?? $before['region'];
        $username = mb_substr(trim($username), 0, 255);
        $values = [
            self::REGION_KEY   => $region,
            self::USERNAME_KEY => $username,
            self::ENTITY_KEY   => (string) max(0, $entityId),
            self::TIMEOUT_KEY  => (string) EsetProtectClient::normalizeTimeout($timeout),
        ];
        $passwordChanged = false;
        if ($clearPassword) {
            $values[self::PASSWORD_KEY] = '';
            $passwordChanged = self::hasPassword();
        } elseif ($password !== '') {
            // Mot de passe gardé tel quel (une espace peut en faire partie).
            $values[self::PASSWORD_KEY] = $password;
            $passwordChanged = true;
        }
        if ($passwordChanged || $username !== $before['username'] || $region !== $before['region']) {
            // Autre compte ou autre région : la lecture et la vérification reprennent.
            $values[self::CHECKS_KEY] = '';
            $values[self::DETECTIONS_SINCE_KEY] = '';
        }
        $configured = $username !== '' && ($password !== '' || (!$clearPassword && self::hasPassword()));
        $values[self::ENABLED_KEY] = $enabled && $configured ? '1' : '0';
        Config::setConfigurationValues(self::CONTEXT, $values);

        return array_filter([
            'eset_enabled'     => $before['enabled'] !== self::isEnabled() ? (int) self::isEnabled() : null,
            'eset_region'      => $before['region'] !== self::region() ? self::region() : null,
            'eset_username'    => $before['username'] !== self::username() ? 'changed' : null,
            'eset_password'    => $passwordChanged ? 'changed' : null,
            'eset_timeout'     => $before['timeout'] !== self::timeout() ? self::timeout() : null,
            'eset_entities_id' => $before['entity'] !== self::entityId() ? self::entityId() : null,
        ], static fn ($value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::ENABLED_KEY, self::REGION_KEY, self::USERNAME_KEY, self::PASSWORD_KEY, self::ENTITY_KEY,
            self::DETECTIONS_SINCE_KEY, self::LAST_RUN_KEY, self::TIMEOUT_KEY, self::CHECKS_KEY,
        ]);
    }
}
