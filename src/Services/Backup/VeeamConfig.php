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

namespace GlpiPlugin\Grcmanager\Services\Backup;

use Config;
use CronTask;
use Entity;
use GLPIKey;
use GlpiPlugin\Grcmanager\BackupCoverage;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #838 : réglages du connecteur Veeam Backup & Replication (contexte plugin:grcmanager,
 * supprimé à la désinstallation).
 *
 * Le mot de passe du compte de lecture est déclaré « configuration sécurisée »
 * (Hooks::SECURED_CONFIGS, setup.php) : GLPI le chiffre avec sa clé à l'enregistrement et le
 * masque dans l'historique ; il n'est déchiffré qu'au moment de l'appel et n'est jamais renvoyé au
 * navigateur ni journalisé.
 */
final class VeeamConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';
    public const URL_KEY = 'veeam_url';
    public const USER_KEY = 'veeam_username';
    public const PASSWORD_KEY = 'veeam_password';
    public const VERSION_KEY = 'veeam_api_version';
    /** Issue #1735 : appel direct du serveur Veeam, sans le proxy réglé dans GLPI. */
    public const BYPASS_PROXY_KEY = 'veeam_bypass_proxy';
    /** Issue #958 : lecture planifiée activée (action automatique « backupveeamread »). */
    public const SCHEDULE_KEY = 'veeam_schedule_enabled';
    /** Issue #958 : entité des résultats de la lecture planifiée (-1 : pas encore réglée). */
    public const SCHEDULE_ENTITY_KEY = 'veeam_schedule_entity';
    /** Issue #958 : bilan du dernier passage (JSON : date, erreur, machines lues). */
    public const SCHEDULE_LAST_KEY = 'veeam_schedule_last';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::PASSWORD_KEY];

    public static function secretDestinations(): array
    {
        return [self::PASSWORD_KEY => SecretBinding::setting(
            self::URL_KEY,
            static fn (string $url): ?string => $url === '' ? '' : VeeamClient::normalizeUrl($url, true)
        )];
    }

    /** Adresse enregistrée, normalisée (vide si absente ou refusée). */
    public static function url(): string
    {
        return VeeamClient::normalizeUrl(
            (string) (self::values()[self::URL_KEY] ?? ''),
            Http::allowsPrivateNetworks()
        ) ?? '';
    }

    /** Adresse telle qu'enregistrée, pour le formulaire. */
    public static function rawUrl(): string
    {
        return (string) (self::values()[self::URL_KEY] ?? '');
    }

    public static function username(): string
    {
        return (string) (self::values()[self::USER_KEY] ?? '');
    }

    public static function apiVersion(): string
    {
        $version = (string) (self::values()[self::VERSION_KEY] ?? '');

        return VeeamClient::isValidApiVersion($version) ? $version : VeeamClient::DEFAULT_API_VERSION;
    }

    /** Issue #1735 : ne pas passer par le proxy de GLPI (serveur Veeam à une adresse interne). */
    public static function bypassProxy(): bool
    {
        return (string) (self::values()[self::BYPASS_PROXY_KEY] ?? '') === '1';
    }

    /** Issue #958 : lecture planifiée activée. */
    public static function scheduleEnabled(): bool
    {
        return (string) (self::values()[self::SCHEDULE_KEY] ?? '') === '1';
    }

    /** Issue #958 : entité de la lecture planifiée, -1 si elle n'a pas encore été réglée. */
    public static function scheduleEntity(): int
    {
        $value = self::values()[self::SCHEDULE_ENTITY_KEY] ?? null;

        return is_numeric($value) ? (int) $value : -1;
    }

    /**
     * Issue #958 : enregistre la lecture planifiée et son entité, accessible à l'utilisateur.
     * L'action automatique suit l'interrupteur.
     *
     * @return array{saved: bool, changes: array<string, string>}
     */
    public static function saveSchedule(bool $enabled, int $entityId): array
    {
        if ($entityId < 0 || !(new Entity())->getFromDB($entityId) || !\Session::haveAccessToEntity($entityId)) {
            return ['saved' => false, 'changes' => []];
        }
        $stored = self::values();
        $wanted = [self::SCHEDULE_KEY => $enabled ? '1' : '0', self::SCHEDULE_ENTITY_KEY => (string) $entityId];
        $changes = [];
        foreach ($wanted as $key => $value) {
            if ($value !== (string) ($stored[$key] ?? '')) {
                $changes[$key] = $value;
            }
        }
        if ($changes !== []) {
            Config::setConfigurationValues(self::CONTEXT, $changes);
        }
        self::syncCronState($enabled);

        return ['saved' => true, 'changes' => $changes];
    }

    /**
     * Issue #958 : bilan du dernier passage planifié.
     *
     * @return array{date: string, error: string, imported: int}
     */
    public static function lastScheduledRun(): array
    {
        $data = json_decode((string) (self::values()[self::SCHEDULE_LAST_KEY] ?? ''), true);
        $data = is_array($data) ? $data : [];

        return [
            'date'     => is_string($data['date'] ?? null) ? $data['date'] : '',
            'error'    => is_string($data['error'] ?? null) ? $data['error'] : '',
            'imported' => is_numeric($data['imported'] ?? null) ? (int) $data['imported'] : 0,
        ];
    }

    /** @param array{date: string, error: string, imported: int} $run */
    public static function saveLastScheduledRun(array $run): void
    {
        Config::setConfigurationValues(self::CONTEXT, [self::SCHEDULE_LAST_KEY => (string) json_encode($run)]);
    }

    /** Issue #958 : l'action automatique suit l'interrupteur (désactivée par défaut). */
    public static function syncCronState(bool $enabled): void
    {
        $task = new CronTask();
        if ($task->getFromDBByCrit(['itemtype' => BackupCoverage::class, 'name' => BackupCoverage::CRON_VEEAM])) {
            $state = $enabled ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE;
            $current = (int) $task->fields['state'];
            if ($current !== $state && !($enabled && $current === CronTask::STATE_RUNNING)) {
                $task->update(['id' => $task->getID(), 'state' => $state]);
            }
        }
    }

    public static function hasPassword(): bool
    {
        return (string) (self::values()[self::PASSWORD_KEY] ?? '') !== '';
    }

    /** Adresse, compte et mot de passe présents : la lecture peut être lancée. */
    public static function isConfigured(): bool
    {
        return self::url() !== '' && trim(self::username()) !== '' && self::hasPassword();
    }

    public static function client(): VeeamClient
    {
        $stored = (string) (self::values()[self::PASSWORD_KEY] ?? '');

        return new VeeamClient(
            self::url(),
            self::username(),
            $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored),
            self::apiVersion(),
            null,
            self::bypassProxy()
        );
    }

    /**
     * Enregistre les réglages. Un mot de passe vide garde celui déjà enregistré (il n'est jamais
     * réaffiché) ; $clearPassword l'efface. Une adresse refusée (pas HTTPS, identifiants dans
     * l'adresse) n'est pas enregistrée : saved = false.
     *
     * Changer de serveur sans saisir de nouveau le secret : refusé, error = « secret_required »
     * (SecretBinding). Une adresse vidée efface aussi le secret.
     *
     * @return array{saved: bool, changes: array<string, string>, error?: string}
     */
    public static function save(
        string $url,
        string $username,
        #[\SensitiveParameter] string $password,
        string $apiVersion,
        bool $clearPassword,
        bool $bypassProxy = false
    ): array {
        $url = trim($url);
        $normalized = $url === '' ? '' : VeeamClient::normalizeUrl($url, Http::allowsPrivateNetworks());
        if ($normalized === null) {
            return ['saved' => false, 'changes' => []];
        }
        $username = mb_substr(trim($username), 0, 255);
        $apiVersion = VeeamClient::isValidApiVersion($apiVersion) ? $apiVersion : VeeamClient::DEFAULT_API_VERSION;
        $password = trim($password);
        $changes = [];
        $values = [];
        $stored = self::values();
        $wanted = [
            self::URL_KEY          => $normalized,
            self::USER_KEY         => $username,
            self::VERSION_KEY      => $apiVersion,
            self::BYPASS_PROXY_KEY => $bypassProxy ? '1' : '0',
        ];
        foreach ($wanted as $key => $value) {
            if ($value !== (string) ($stored[$key] ?? '')) {
                $values[$key] = $value;
                $changes[$key] = $value;
            }
        }
        if ($clearPassword && self::hasPassword()) {
            $values[self::PASSWORD_KEY] = '';
            $changes[self::PASSWORD_KEY] = 'changed';
        } elseif (!$clearPassword && $password !== '') {
            $values[self::PASSWORD_KEY] = $password;
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes[self::PASSWORD_KEY] = 'changed';
        }
        $erased = SecretBinding::guard($stored, $values);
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
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(
            self::CONTEXT,
            [
                self::URL_KEY, self::USER_KEY, self::PASSWORD_KEY, self::VERSION_KEY, self::BYPASS_PROXY_KEY,
                self::SCHEDULE_KEY, self::SCHEDULE_ENTITY_KEY, self::SCHEDULE_LAST_KEY,
            ]
        );
    }
}
