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

namespace GlpiPlugin\Grcmanager\Services\Access;

use Config;
use GLPIKey;

/**
 * Issue #917 : réglages de la lecture d'Okta (contexte plugin:grcmanager, supprimé à la désinstallation).
 *
 * Le jeton d'API est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS, setup.php) : GLPI le
 * chiffre avec sa clé à l'enregistrement et le masque dans l'historique ; il n'est déchiffré qu'au
 * moment de l'appel et n'est jamais renvoyé au navigateur ni journalisé.
 */
final class OktaMfaConfig
{
    public const CONTEXT = 'plugin:grcmanager';
    public const DOMAIN_KEY = 'mfa_okta_domain';
    public const TOKEN_KEY = 'mfa_okta_token';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::TOKEN_KEY];

    public static function domain(): string
    {
        return (string) (self::values()[self::DOMAIN_KEY] ?? '');
    }

    public static function hasToken(): bool
    {
        return (string) (self::values()[self::TOKEN_KEY] ?? '') !== '';
    }

    public static function isConfigured(): bool
    {
        return OktaMfaClient::isValidDomain(self::domain()) && self::hasToken();
    }

    public static function client(): OktaMfaClient
    {
        $stored = (string) (self::values()[self::TOKEN_KEY] ?? '');

        return new OktaMfaClient(self::domain(), $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored));
    }

    /**
     * Domaine saisi : « https:// » et la barre finale retirés, minuscules.
     */
    public static function normalizeDomain(string $domain): string
    {
        $domain = mb_strtolower(trim($domain));
        $domain = (string) preg_replace('#^https://#', '', $domain);

        return rtrim($domain, '/');
    }

    /**
     * Enregistre les réglages. Un jeton vide garde celui déjà enregistré (il n'est jamais réaffiché) ;
     * $clearToken l'efface. Un domaine invalide n'est pas enregistré : saved = false.
     *
     * @return array{saved: bool, changes: array<string, string>}
     */
    public static function save(string $domain, #[\SensitiveParameter] string $token, bool $clearToken): array
    {
        $domain = self::normalizeDomain($domain);
        $token = trim($token);
        if ($domain !== '' && !OktaMfaClient::isValidDomain($domain)) {
            return ['saved' => false, 'changes' => []];
        }
        $changes = [];
        $values = [];
        if ($domain !== self::domain()) {
            $values[self::DOMAIN_KEY] = $domain;
            $changes[self::DOMAIN_KEY] = $domain;
        }
        if ($clearToken && self::hasToken()) {
            $values[self::TOKEN_KEY] = '';
            $changes[self::TOKEN_KEY] = 'changed';
        } elseif (!$clearToken && $token !== '') {
            $values[self::TOKEN_KEY] = $token;
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes[self::TOKEN_KEY] = 'changed';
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
        return Config::getConfigurationValues(self::CONTEXT, [self::DOMAIN_KEY, self::TOKEN_KEY]);
    }
}
