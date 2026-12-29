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
 * Issue #850 : réglages du connecteur Sophos Central (contexte plugin:grcmanager).
 *
 * Le secret du client d'API est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS,
 * setup.php) : GLPI le chiffre avec sa clé à l'enregistrement et le masque dans l'historique ; il
 * n'est déchiffré qu'au moment de demander le jeton et n'est jamais renvoyé au navigateur ni
 * journalisé. Pas d'adresse à saisir : Sophos ID, « Who am I? » et l'hôte régional donné par
 * « Who am I? » sont fixés par la documentation (voir SophosCentralClient).
 */
final class SophosCentralConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'sophos_enabled';
    public const CLIENT_ID_KEY = 'sophos_client_id';
    public const SECRET_KEY = 'sophos_client_secret';
    /** Entité des alertes dont l'ordinateur n'est pas reconnu dans GLPI. */
    public const ENTITY_KEY = 'sophos_entities_id';
    /** Date (raisedAt) de la dernière alerte lue : reprise au passage suivant. */
    public const ALERTS_SINCE_KEY = 'sophos_alerts_since';
    /** Bilan du dernier passage (JSON : date et résultat de chaque liste). */
    public const LAST_RUN_KEY = 'sophos_last_run';
    public const TIMEOUT_KEY = 'sophos_timeout';
    /** Résultat du dernier test de connexion (JSON, sans secret), effacé quand les identifiants changent. */
    public const CHECKS_KEY = 'sophos_checks';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::SECRET_KEY];

    public static function secretDestinations(): array
    {
        return [self::SECRET_KEY => SecretBinding::fixed(SophosCentralClient::TOKEN_URL)];
    }

    /** Profondeur de la première lecture des alertes, en jours. */
    public const FIRST_RUN_DAYS = 30;

    /** Un poste vu par Sophos Central depuis moins de jours que cela est compté actif. */
    public const ACTIVE_DAYS = 7;

    public static function isEnabled(): bool
    {
        return self::store()->isOn(self::ENABLED_KEY);
    }

    public static function clientId(): string
    {
        return self::store()->text(self::CLIENT_ID_KEY);
    }

    public static function hasSecret(): bool
    {
        return self::store()->text(self::SECRET_KEY) !== '';
    }

    public static function secret(): string
    {
        return self::store()->decrypted(self::SECRET_KEY);
    }

    /** Identifiant et secret présents : la connexion peut être testée. */
    public static function isConfigured(): bool
    {
        return self::clientId() !== '' && self::hasSecret();
    }

    public static function entityId(): int
    {
        return self::store()->positive(self::ENTITY_KEY);
    }

    public static function timeout(): int
    {
        return SophosCentralClient::normalizeTimeout(self::store()->text(self::TIMEOUT_KEY));
    }

    public static function client(): SophosCentralClient
    {
        return new SophosCentralClient(self::clientId(), self::secret(), null, self::timeout());
    }

    /** Date du paramètre « from » des alertes (30 jours en arrière à la première lecture). */
    public static function alertsSince(): string
    {
        $value = self::store()->text(self::ALERTS_SINCE_KEY);

        return $value !== ''
            ? $value
            : gmdate('Y-m-d\TH:i:s.000\Z', time() - self::FIRST_RUN_DAYS * 86400);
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
     * Enregistre le résultat d'un test de connexion (SophosCentralClient::testConnection()).
     *
     * @param array<string, string> $results
     */
    public static function saveChecks(array $results, string $date): void
    {
        self::store()->writeChecks(self::CHECKS_KEY, self::permissions(), $results, $date);
    }

    /**
     * Prérequis pour l'écran de réglage : rôle à donner aux identifiants et état de la dernière
     * vérification de chaque lecture.
     *
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public static function checks(): array
    {
        return self::store()->readChecks(self::CHECKS_KEY, self::permissions());
    }

    /**
     * Enregistre les réglages du formulaire. Un secret vide garde le secret enregistré (il n'est
     * jamais réaffiché) ; $clearSecret l'efface. Renvoie les changements (sans valeur secrète)
     * pour le journal d'audit.
     *
     * @return array<string, int|string>
     */
    public static function save(
        bool $enabled,
        string $clientId,
        #[\SensitiveParameter] string $secret,
        bool $clearSecret,
        int $entityId,
        mixed $timeout
    ): array {
        $before = [
            'enabled'   => self::isEnabled(),
            'client_id' => self::clientId(),
            'timeout'   => self::timeout(),
            'entity'    => self::entityId(),
        ];
        $clientId = mb_substr(trim($clientId), 0, 255);
        $secret = trim($secret);
        $values = [
            self::CLIENT_ID_KEY => $clientId,
            self::ENTITY_KEY    => (string) max(0, $entityId),
            self::TIMEOUT_KEY   => (string) SophosCentralClient::normalizeTimeout($timeout),
        ];
        $secretChanged = false;
        if ($clearSecret) {
            $values[self::SECRET_KEY] = '';
            $secretChanged = self::hasSecret();
        } elseif ($secret !== '') {
            $values[self::SECRET_KEY] = $secret;
            $secretChanged = true;
        }
        if ($secretChanged || $clientId !== $before['client_id']) {
            // Autres identifiants : autre tenant possible, la lecture et la vérification reprennent.
            $values[self::CHECKS_KEY] = '';
            $values[self::ALERTS_SINCE_KEY] = '';
        }
        $configured = $clientId !== '' && ($secret !== '' || (!$clearSecret && self::hasSecret()));
        $values[self::ENABLED_KEY] = $enabled && $configured ? '1' : '0';
        self::store()->write($values);

        return array_filter([
            'sophos_enabled'   => $before['enabled'] !== self::isEnabled() ? (int) self::isEnabled() : null,
            'sophos_client_id' => $before['client_id'] !== self::clientId() ? 'changed' : null,
            'sophos_secret'    => $secretChanged ? 'changed' : null,
            'sophos_timeout'   => $before['timeout'] !== self::timeout() ? self::timeout() : null,
            'sophos_entities_id' => $before['entity'] !== self::entityId() ? self::entityId() : null,
        ], static fn ($value): bool => $value !== null);
    }

    /**
     * Rôle à donner aux identifiants pour chaque lecture vérifiée.
     *
     * @return array<string, string>
     */
    private static function permissions(): array
    {
        return array_fill_keys(array_keys(SophosCentralClient::PREREQUISITES), SophosCentralClient::ROLE);
    }

    private static function store(): EdrConfigStore
    {
        return new EdrConfigStore([
            self::ENABLED_KEY, self::CLIENT_ID_KEY, self::SECRET_KEY, self::ENTITY_KEY,
            self::ALERTS_SINCE_KEY, self::LAST_RUN_KEY, self::TIMEOUT_KEY, self::CHECKS_KEY,
        ]);
    }
}
