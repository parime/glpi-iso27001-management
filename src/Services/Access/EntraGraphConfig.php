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
 * Issue #852 : réglages de la lecture de Microsoft Entra ID par Microsoft Graph (contexte
 * plugin:grcmanager, supprimé à la désinstallation).
 *
 * Le secret de l'application est déclaré « configuration sécurisée » (Hooks::SECURED_CONFIGS,
 * setup.php) : GLPI le chiffre avec sa clé à l'enregistrement et le masque dans l'historique ; il
 * n'est déchiffré qu'au moment de l'appel et n'est jamais renvoyé au navigateur ni journalisé.
 */
final class EntraGraphConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';
    public const TENANT_KEY = 'mfa_graph_tenant';
    public const CLIENT_KEY = 'mfa_graph_client_id';
    public const SECRET_KEY = 'mfa_graph_secret';
    /** #1086 : résultat de la dernière vérification des prérequis (JSON, sans secret). */
    public const CHECKS_KEY = 'mfa_graph_checks';
    /** #1544 : domaines UPN autorisés pour le suivi MFA (liste séparée par des virgules, vide : tous). */
    public const UPN_DOMAINS_KEY = 'mfa_graph_upn_domains';

    /** États d'un prérequis affichés à l'écran de réglage. */
    public const CHECK_OK = 'ok';
    public const CHECK_PERMISSION = 'missing_permission';
    public const CHECK_LICENSE = 'missing_license';
    public const CHECK_ERROR = 'error';
    public const CHECK_UNCHECKED = 'unchecked';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::SECRET_KEY];

    public static function secretDestinations(): array
    {
        // Le locataire ne change que le chemin, toujours chez Microsoft.
        return [self::SECRET_KEY => SecretBinding::fixed(EntraGraphClient::LOGIN_BASE)];
    }

    public static function tenant(): string
    {
        return (string) (self::values()[self::TENANT_KEY] ?? '');
    }

    public static function clientId(): string
    {
        return (string) (self::values()[self::CLIENT_KEY] ?? '');
    }

    /**
     * #1544 : domaines UPN autorisés pour le suivi MFA, vide si aucun filtre.
     *
     * @return list<string>
     */
    public static function upnDomains(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [self::UPN_DOMAINS_KEY]);

        return UpnDomainRules::parse((string) ($values[self::UPN_DOMAINS_KEY] ?? ''))['domains'];
    }

    /**
     * #1544 : enregistre les domaines UPN autorisés. Refusé (rien de changé) si une entrée n'est pas
     * un nom de domaine.
     *
     * @return array{saved: bool, invalid: list<string>, changes: array<string, string>}
     */
    public static function saveUpnDomains(string $raw): array
    {
        $parsed = UpnDomainRules::parse($raw);
        if ($parsed['invalid'] !== []) {
            return ['saved' => false, 'invalid' => $parsed['invalid'], 'changes' => []];
        }
        $value = implode(', ', $parsed['domains']);
        if ($parsed['domains'] === self::upnDomains()) {
            return ['saved' => true, 'invalid' => [], 'changes' => []];
        }
        Config::setConfigurationValues(self::CONTEXT, [self::UPN_DOMAINS_KEY => $value]);

        return ['saved' => true, 'invalid' => [], 'changes' => [self::UPN_DOMAINS_KEY => $value]];
    }

    public static function hasSecret(): bool
    {
        return (string) (self::values()[self::SECRET_KEY] ?? '') !== '';
    }

    /** Locataire, application et secret présents : la lecture peut être lancée. */
    public static function isConfigured(): bool
    {
        return EntraGraphClient::isValidTenant(self::tenant())
            && EntraGraphClient::isValidClientId(self::clientId())
            && self::hasSecret();
    }

    public static function client(): EntraGraphClient
    {
        $stored = (string) (self::values()[self::SECRET_KEY] ?? '');

        return new EntraGraphClient(
            self::tenant(),
            self::clientId(),
            $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored)
        );
    }

    /**
     * Enregistre les réglages. Un secret vide garde celui déjà enregistré (il n'est jamais
     * réaffiché) ; $clearSecret l'efface. Un locataire ou un identifiant invalide n'est pas
     * enregistré : renvoie false.
     *
     * @return array{saved: bool, changes: array<string, string>}
     */
    public static function save(
        string $tenant,
        string $clientId,
        #[\SensitiveParameter] string $secret,
        bool $clearSecret
    ): array {
        $tenant = mb_strtolower(trim($tenant));
        $clientId = mb_strtolower(trim($clientId));
        $secret = trim($secret);
        $valid = ($tenant === '' || EntraGraphClient::isValidTenant($tenant))
            && ($clientId === '' || EntraGraphClient::isValidClientId($clientId));
        if (!$valid) {
            return ['saved' => false, 'changes' => []];
        }
        $changes = [];
        $values = [];
        if ($tenant !== self::tenant()) {
            $values[self::TENANT_KEY] = $tenant;
            $changes[self::TENANT_KEY] = $tenant;
        }
        if ($clientId !== self::clientId()) {
            $values[self::CLIENT_KEY] = $clientId;
            $changes[self::CLIENT_KEY] = $clientId;
        }
        if ($clearSecret && self::hasSecret()) {
            $values[self::SECRET_KEY] = '';
            $changes[self::SECRET_KEY] = 'changed';
        } elseif (!$clearSecret && $secret !== '') {
            $values[self::SECRET_KEY] = $secret;
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes[self::SECRET_KEY] = 'changed';
        }
        if ($values !== []) {
            // Autre application ou autre secret : l'ancienne vérification ne vaut plus.
            $values[self::CHECKS_KEY] = '';
            Config::setConfigurationValues(self::CONTEXT, $values);
        }

        return ['saved' => true, 'changes' => $changes];
    }

    /**
     * #1086 : enregistre le résultat d'une vérification (codes d'erreur par prérequis, cf.
     * EntraGraphClient::checkPrerequisites()).
     *
     * @param array<string, string> $results
     */
    public static function saveChecks(array $results, string $date): void
    {
        $codes = [];
        // #839 : seuls les prérequis vérifiés (fonctions actives) ; les autres restent « non vérifiés ».
        foreach (array_keys(EntraGraphClient::PREREQUISITES) as $key) {
            if (isset($results[$key])) {
                $codes[$key] = (string) $results[$key];
            }
        }
        Config::setConfigurationValues(self::CONTEXT, [
            self::CHECKS_KEY => (string) json_encode(['date' => $date, 'results' => $codes]),
        ]);
    }

    /**
     * #1086 : prérequis du connecteur pour l'écran de réglage : permission, licence, usage et état de
     * la dernière vérification (CHECK_*). Sans vérification, tout est « non vérifié ».
     * #839 : seulement les prérequis des fonctions données (Intune et Defender quand leur lecture est
     * activée) ; « license » : licence exigée, vide si aucune.
     *
     * @param list<string> $features
     * @return array{date: string, rows: list<array{key: string, permission: string, license: string,
     *     feature: string, api: string, status: string}>}
     */
    public static function checks(array $features = EntraGraphClient::BASE_FEATURES): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT, [self::CHECKS_KEY]);
        $stored = json_decode((string) ($values[self::CHECKS_KEY] ?? ''), true);
        $stored = is_array($stored) ? $stored : [];
        $results = is_array($stored['results'] ?? null) ? $stored['results'] : [];
        $rows = [];
        foreach (EntraGraphClient::PREREQUISITES as $key => $prerequisite) {
            if (!in_array($prerequisite['feature'], $features, true)) {
                continue;
            }
            $code = $results[$key] ?? null;
            $rows[] = [
                'key'        => $key,
                'permission' => $prerequisite['permission'],
                'license'    => $prerequisite['license'],
                'feature'    => $prerequisite['feature'],
                'api'        => $prerequisite['api'] ?? 'graph',
                'status'     => is_string($code) ? self::status($code) : self::CHECK_UNCHECKED,
            ];
        }
        foreach (EntraGraphClient::UNCHECKED_PERMISSIONS as $permission) {
            $rows[] = [
                'key' => mb_strtolower($permission), 'permission' => $permission, 'license' => '',
                'feature' => 'shares', 'api' => 'graph', 'status' => self::CHECK_UNCHECKED,
            ];
        }

        return ['date' => is_string($stored['date'] ?? null) ? $stored['date'] : '', 'rows' => $rows];
    }

    /** État affiché d'un code d'erreur de vérification. */
    public static function status(string $code): string
    {
        return match ($code) {
            ''                                   => self::CHECK_OK,
            EntraGraphClient::ERROR_FORBIDDEN    => self::CHECK_PERMISSION,
            EntraGraphClient::ERROR_LICENSE      => self::CHECK_LICENSE,
            default                              => self::CHECK_ERROR,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [self::TENANT_KEY, self::CLIENT_KEY, self::SECRET_KEY]);
    }
}
