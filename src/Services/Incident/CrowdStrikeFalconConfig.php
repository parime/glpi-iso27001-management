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
 * Issue #850 : réglages du connecteur CrowdStrike Falcon (contexte plugin:grcmanager).
 *
 * Le secret du client d'API est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS,
 * setup.php) : GLPI le chiffre avec sa clé à l'enregistrement et le masque dans l'historique ; il
 * n'est déchiffré qu'au moment de demander le jeton et n'est jamais renvoyé au navigateur ni
 * journalisé. Pas d'adresse à saisir : seul le cloud se choisit, l'hôte de chaque cloud est fixé
 * par la documentation (voir CrowdStrikeFalconClient).
 */
final class CrowdStrikeFalconConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'falcon_enabled';
    public const CLOUD_KEY = 'falcon_cloud';
    public const CLIENT_ID_KEY = 'falcon_client_id';
    public const SECRET_KEY = 'falcon_client_secret';
    /** Entité des alertes dont le poste n'est pas reconnu dans GLPI. */
    public const ENTITY_KEY = 'falcon_entities_id';
    /** Date (created_timestamp) de la dernière alerte lue : reprise au passage suivant. */
    public const ALERTS_SINCE_KEY = 'falcon_alerts_since';
    /** Bilan du dernier passage (JSON : date et résultat de chaque liste). */
    public const LAST_RUN_KEY = 'falcon_last_run';
    public const TIMEOUT_KEY = 'falcon_timeout';
    /** Résultat du dernier test de connexion (JSON, sans secret), effacé quand les identifiants changent. */
    public const CHECKS_KEY = 'falcon_checks';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::SECRET_KEY];

    /** Profondeur de la première lecture des alertes, en jours. */
    public const FIRST_RUN_DAYS = 30;

    /** Un poste vu par la console depuis moins de jours que cela est compté actif. */
    public const ACTIVE_DAYS = 7;

    public static function isEnabled(): bool
    {
        return (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    public static function cloud(): string
    {
        return CrowdStrikeFalconClient::normalizeCloud(self::values()[self::CLOUD_KEY] ?? '')
            ?? CrowdStrikeFalconClient::DEFAULT_CLOUD;
    }

    public static function clientId(): string
    {
        return (string) (self::values()[self::CLIENT_ID_KEY] ?? '');
    }

    public static function hasSecret(): bool
    {
        return (self::values()[self::SECRET_KEY] ?? '') !== '';
    }

    public static function secret(): string
    {
        $stored = (string) (self::values()[self::SECRET_KEY] ?? '');

        return $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored);
    }

    /** Identifiant et secret présents : la connexion peut être testée. */
    public static function isConfigured(): bool
    {
        return self::clientId() !== '' && self::hasSecret();
    }

    public static function entityId(): int
    {
        return max(0, (int) (self::values()[self::ENTITY_KEY] ?? 0));
    }

    public static function timeout(): int
    {
        return CrowdStrikeFalconClient::normalizeTimeout(self::values()[self::TIMEOUT_KEY] ?? '');
    }

    public static function client(): CrowdStrikeFalconClient
    {
        return new CrowdStrikeFalconClient(self::cloud(), self::clientId(), self::secret(), null, self::timeout());
    }

    /** Date de départ des alertes (FIRST_RUN_DAYS jours en arrière à la première lecture). */
    public static function alertsSince(): string
    {
        $value = (string) (self::values()[self::ALERTS_SINCE_KEY] ?? '');
        if ($value !== '') {
            return $value;
        }
        $now = strtotime((string) ($_SESSION['glpi_currenttime'] ?? '')) ?: time();

        return gmdate('Y-m-d\TH:i:s\Z', $now - self::FIRST_RUN_DAYS * 86400);
    }

    public static function setAlertsSince(string $date): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::ALERTS_SINCE_KEY => $date]);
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
     * Enregistre le résultat d'un test de connexion (CrowdStrikeFalconClient::testConnection()).
     *
     * @param array<string, string> $results
     */
    public static function saveChecks(array $results, string $date): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            self::CHECKS_KEY => EdrPrerequisites::encode(
                array_keys(CrowdStrikeFalconClient::PERMISSIONS),
                $results,
                $date
            ),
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
            CrowdStrikeFalconClient::PERMISSIONS
        );
    }

    /**
     * Enregistre les réglages du formulaire. Un secret vide garde celui enregistré (il n'est jamais
     * réaffiché) ; $clearSecret l'efface. Renvoie les changements (sans valeur secrète) pour le
     * journal d'audit.
     *
     * @return array<string, int|string>
     */
    public static function save(
        bool $enabled,
        string $cloud,
        string $clientId,
        #[\SensitiveParameter] string $secret,
        bool $clearSecret,
        int $entityId,
        mixed $timeout
    ): array {
        $before = [
            'enabled'   => self::isEnabled(),
            'cloud'     => self::cloud(),
            'client_id' => self::clientId(),
            'timeout'   => self::timeout(),
            'entity'    => self::entityId(),
        ];
        $cloud = CrowdStrikeFalconClient::normalizeCloud($cloud) ?? $before['cloud'];
        $clientId = mb_substr(trim($clientId), 0, 255);
        $values = [
            self::CLOUD_KEY     => $cloud,
            self::CLIENT_ID_KEY => $clientId,
            self::ENTITY_KEY    => (string) max(0, $entityId),
            self::TIMEOUT_KEY   => (string) CrowdStrikeFalconClient::normalizeTimeout($timeout),
        ];
        $secretChanged = false;
        if ($clearSecret) {
            $values[self::SECRET_KEY] = '';
            $secretChanged = self::hasSecret();
        } elseif (trim($secret) !== '') {
            $values[self::SECRET_KEY] = trim($secret);
            $secretChanged = true;
        }
        if ($secretChanged || $clientId !== $before['client_id'] || $cloud !== $before['cloud']) {
            // Autre client ou autre cloud : la lecture et la vérification reprennent.
            $values[self::CHECKS_KEY] = '';
            $values[self::ALERTS_SINCE_KEY] = '';
        }
        $configured = $clientId !== '' && (trim($secret) !== '' || (!$clearSecret && self::hasSecret()));
        $values[self::ENABLED_KEY] = $enabled && $configured ? '1' : '0';
        Config::setConfigurationValues(self::CONTEXT, $values);

        return array_filter([
            'falcon_enabled'     => $before['enabled'] !== self::isEnabled() ? (int) self::isEnabled() : null,
            'falcon_cloud'       => $before['cloud'] !== self::cloud() ? self::cloud() : null,
            'falcon_client_id'   => $before['client_id'] !== self::clientId() ? 'changed' : null,
            'falcon_secret'      => $secretChanged ? 'changed' : null,
            'falcon_timeout'     => $before['timeout'] !== self::timeout() ? self::timeout() : null,
            'falcon_entities_id' => $before['entity'] !== self::entityId() ? self::entityId() : null,
        ], static fn ($value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::ENABLED_KEY, self::CLOUD_KEY, self::CLIENT_ID_KEY, self::SECRET_KEY, self::ENTITY_KEY,
            self::ALERTS_SINCE_KEY, self::LAST_RUN_KEY, self::TIMEOUT_KEY, self::CHECKS_KEY,
        ]);
    }
}
