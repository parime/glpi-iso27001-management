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
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #917 : réglages de la lecture de Google Workspace (contexte plugin:grcmanager, supprimé à la
 * désinstallation) : clé JSON d'un compte de service avec délégation au niveau du domaine, adresse de
 * l'administrateur dont il prend l'identité, identifiant du compte Google Workspace.
 *
 * Seules l'adresse du compte de service (client_email) et sa clé privée (private_key) sont gardées
 * de la clé JSON ; elles sont déclarées « configuration sécurisée » (Hooks::SECURED_CONFIGS,
 * setup.php), chiffrées par GLPI, jamais renvoyées au navigateur ni journalisées. L'adresse du compte
 * de service est aussi gardée en clair pour l'afficher : ce n'est pas un secret.
 */
final class GoogleMfaConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';
    public const KEY_KEY = 'mfa_google_key';
    public const ACCOUNT_KEY = 'mfa_google_account';
    public const ADMIN_KEY = 'mfa_google_admin';
    public const CUSTOMER_KEY = 'mfa_google_customer';
    public const DEFAULT_CUSTOMER = 'my_customer';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::KEY_KEY];

    public static function secretDestinations(): array
    {
        return [self::KEY_KEY => SecretBinding::fixed(GoogleWorkspaceMfaClient::TOKEN_URL)];
    }

    public static function serviceAccount(): string
    {
        return (string) (self::values()[self::ACCOUNT_KEY] ?? '');
    }

    public static function admin(): string
    {
        return (string) (self::values()[self::ADMIN_KEY] ?? '');
    }

    public static function customer(): string
    {
        $customer = (string) (self::values()[self::CUSTOMER_KEY] ?? '');

        return $customer !== '' ? $customer : self::DEFAULT_CUSTOMER;
    }

    public static function hasKey(): bool
    {
        return (string) (self::values()[self::KEY_KEY] ?? '') !== '';
    }

    public static function isConfigured(): bool
    {
        return self::hasKey()
            && GoogleWorkspaceMfaClient::isValidEmail(self::serviceAccount())
            && GoogleWorkspaceMfaClient::isValidEmail(self::admin());
    }

    public static function client(): GoogleWorkspaceMfaClient
    {
        $stored = (string) (self::values()[self::KEY_KEY] ?? '');
        $key = $stored === '' ? null : self::parseKey((string) (new GLPIKey())->decrypt($stored));

        return new GoogleWorkspaceMfaClient(
            $key['client_email'] ?? '',
            $key['private_key'] ?? '',
            self::admin(),
            self::customer()
        );
    }

    /**
     * Lit la clé JSON d'un compte de service (fichier téléchargé de la console Google Cloud) : garde
     * client_email et private_key. null si ce n'est pas une clé de compte de service lisible.
     *
     * @return array{client_email: string, private_key: string}|null
     */
    public static function parseKey(#[\SensitiveParameter] string $json): ?array
    {
        $data = json_decode(trim($json), true);
        if (!is_array($data)) {
            return null;
        }
        $email = $data['client_email'] ?? null;
        $key = $data['private_key'] ?? null;
        if (
            !is_string($email) || !GoogleWorkspaceMfaClient::isValidEmail($email)
            || !is_string($key) || !str_contains($key, 'PRIVATE KEY-----')
        ) {
            return null;
        }

        return ['client_email' => $email, 'private_key' => $key];
    }

    /**
     * Enregistre les réglages. Une clé vide garde celle déjà enregistrée (jamais réaffichée) ; $clearKey
     * l'efface. Une adresse d'administrateur, un identifiant de compte ou une clé illisible ne sont pas
     * enregistrés : saved = false.
     *
     * @return array{saved: bool, changes: array<string, string>}
     */
    public static function save(
        string $admin,
        string $customer,
        #[\SensitiveParameter] string $keyJson,
        bool $clearKey
    ): array {
        $admin = mb_strtolower(trim($admin));
        $customer = trim($customer);
        $keyJson = trim($keyJson);
        $key = $keyJson === '' ? null : self::parseKey($keyJson);
        $valid = ($admin === '' || GoogleWorkspaceMfaClient::isValidEmail($admin))
            && ($customer === '' || GoogleWorkspaceMfaClient::isValidCustomer($customer))
            && ($keyJson === '' || $key !== null);
        if (!$valid) {
            return ['saved' => false, 'changes' => []];
        }
        $current = self::values();
        $changes = [];
        $values = [];
        if ($admin !== self::admin()) {
            $values[self::ADMIN_KEY] = $admin;
            $changes[self::ADMIN_KEY] = $admin;
        }
        if ($customer !== (string) ($current[self::CUSTOMER_KEY] ?? '')) {
            $values[self::CUSTOMER_KEY] = $customer;
            $changes[self::CUSTOMER_KEY] = $customer;
        }
        if ($clearKey && self::hasKey()) {
            $values[self::KEY_KEY] = '';
            $values[self::ACCOUNT_KEY] = '';
            $changes[self::KEY_KEY] = 'changed';
        } elseif (!$clearKey && $key !== null) {
            $values[self::KEY_KEY] = (string) json_encode($key);
            $values[self::ACCOUNT_KEY] = $key['client_email'];
            // Seulement le fait qu'elle ait changé, jamais sa valeur.
            $changes[self::KEY_KEY] = 'changed';
            $changes[self::ACCOUNT_KEY] = $key['client_email'];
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
        return Config::getConfigurationValues(
            self::CONTEXT,
            [self::KEY_KEY, self::ACCOUNT_KEY, self::ADMIN_KEY, self::CUSTOMER_KEY]
        );
    }
}
