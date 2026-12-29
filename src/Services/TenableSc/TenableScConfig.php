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

namespace GlpiPlugin\Grcmanager\Services\TenableSc;

use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Services\CodeSecurity\CodeSecurityRules;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;
use GlpiPlugin\Grcmanager\Services\Settings\ConnectorSettings;
use GlpiPlugin\Grcmanager\Services\Settings\HasSecretDestinations;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #1480 : réglages du connecteur Tenable Security Center (contexte plugin:grcmanager).
 *
 * La clé d'accès et la clé secrète sont déclarées « configuration sécurisée »
 * (Hooks::SECURED_CONFIGS, setup.php) : GLPI les chiffre avec sa clé et les masque dans
 * l'historique ; elles ne sont déchiffrées qu'au moment de l'appel et ne sont jamais renvoyées au
 * navigateur ni journalisées.
 *
 * Adresse : HTTPS seulement. Certificat vérifié par défaut ; la vérification ne se coupe que sur
 * choix explicite (certificat auto-signé d'une installation interne).
 */
final class TenableScConfig implements HasSecretDestinations
{
    public const CONTEXT = 'plugin:grcmanager';
    public const ENABLED_KEY = 'tenablesc_enabled';
    public const URL_KEY = 'tenablesc_url';
    public const ACCESS_KEY = 'tenablesc_access_key';
    public const SECRET_KEY = 'tenablesc_secret_key';
    public const VERIFY_TLS_KEY = 'tenablesc_verify_tls';
    public const TIMEOUT_KEY = 'tenablesc_timeout';
    /** Entité GLPI des constats et des hôtes lus. */
    public const ENTITY_KEY = 'tenablesc_entities_id';
    /** Dépôts lus (JSON, liste d'identifiants) ; vide : tous les dépôts visibles du compte. */
    public const REPOSITORIES_KEY = 'tenablesc_repositories';
    /** Résultat du dernier test (JSON, sans secret), effacé quand l'adresse ou une clé change. */
    public const CHECKS_KEY = 'tenablesc_checks';
    /** Version, compte, rôle et dépôts relevés au dernier test ou à la dernière lecture (JSON). */
    public const SERVER_KEY = 'tenablesc_server';
    /** Bilan de la dernière lecture (JSON). */
    public const LAST_RUN_KEY = 'tenablesc_last_run';

    /** Clés à déclarer en configuration sécurisée. */
    public const SECURED = [self::ACCESS_KEY, self::SECRET_KEY];

    public static function secretDestinations(): array
    {
        $destination = [
            'tls' => self::VERIFY_TLS_KEY,
        ] + SecretBinding::setting(self::URL_KEY, static fn (string $url): ?string => self::normalizeUrl($url));

        return [self::ACCESS_KEY => $destination, self::SECRET_KEY => $destination];
    }

    /** Dépôts gardés au plus dans la liste proposée. */
    public const MAX_REPOSITORIES = 200;

    public static function isEnabled(): bool
    {
        return (self::values()[self::ENABLED_KEY] ?? '0') === '1';
    }

    public static function url(): string
    {
        return (string) (self::values()[self::URL_KEY] ?? '');
    }

    public static function verifyTls(): bool
    {
        return (self::values()[self::VERIFY_TLS_KEY] ?? '1') !== '0';
    }

    public static function hasKeys(): bool
    {
        $values = self::values();

        return ($values[self::ACCESS_KEY] ?? '') !== '' && ($values[self::SECRET_KEY] ?? '') !== '';
    }

    private static function decrypt(string $key): string
    {
        $stored = (string) (self::values()[$key] ?? '');

        return $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored);
    }

    /** Adresse valable et les deux clés présentes. */
    public static function isConfigured(): bool
    {
        return self::normalizeUrl(self::url()) !== null && self::hasKeys();
    }

    public static function timeout(): int
    {
        return TenableScClient::normalizeTimeout(self::values()[self::TIMEOUT_KEY] ?? '');
    }

    public static function entity(): int
    {
        return max(0, (int) (self::values()[self::ENTITY_KEY] ?? 0));
    }

    /**
     * @return list<int>
     */
    public static function repositories(): array
    {
        $ids = json_decode((string) (self::values()[self::REPOSITORIES_KEY] ?? ''), true);

        return self::ids(is_array($ids) ? $ids : []);
    }

    public static function client(): TenableScClient
    {
        return new TenableScClient(
            self::normalizeUrl(self::url()) ?? '',
            self::decrypt(self::ACCESS_KEY),
            self::decrypt(self::SECRET_KEY),
            null,
            self::timeout(),
            self::verifyTls()
        );
    }

    /**
     * Adresse du serveur : https seulement, sans identifiants, paramètres ni fragment ; le suffixe
     * « /rest » saisi par habitude est retiré (les chemins de l'API le contiennent). null si refusée.
     */
    public static function normalizeUrl(string $url): ?string
    {
        $url = CodeSecurityRules::normalizeServerUrl($url, false);

        return $url === null ? null : (string) preg_replace('#/rest$#i', '', $url);
    }

    /**
     * @return array{date: string, steps: array<string, int|string|bool>}|null
     */
    public static function lastRun(): ?array
    {
        return ConnectorSettings::decodeRun(self::values()[self::LAST_RUN_KEY] ?? '');
    }

    /**
     * @param array<string, int|string|bool> $steps
     */
    public static function setLastRun(array $steps): void
    {
        ConnectorSettings::storeRun(self::LAST_RUN_KEY, $steps);
    }

    /**
     * Enregistre le résultat d'un test (TenableScClient::testConnection()), sans secret.
     *
     * @param array{version: string, user: string, role: string, repositories: list<array<string, mixed>>,
     *     vulnerabilities: int|null, checks: array<string, string>} $test
     */
    public static function saveTest(array $test, string $date): void
    {
        Config::setConfigurationValues(self::CONTEXT, [
            self::CHECKS_KEY => EdrPrerequisites::encode(array_keys(TenableScClient::CHECKS), $test['checks'], $date),
            self::SERVER_KEY => (string) json_encode([
                'version'         => $test['version'],
                'user'            => $test['user'],
                'role'            => $test['role'],
                'vulnerabilities' => $test['vulnerabilities'],
                'repositories'    => self::repositoryList($test['repositories']),
            ]),
        ]);
    }

    /**
     * Met à jour la liste des dépôts proposés après une lecture réussie.
     *
     * @param list<array<string, mixed>> $repositories
     */
    public static function saveRepositories(array $repositories): void
    {
        $server = self::server();
        $server['repositories'] = self::repositoryList($repositories);
        Config::setConfigurationValues(self::CONTEXT, [self::SERVER_KEY => (string) json_encode($server)]);
    }

    /**
     * @param list<array<string, mixed>> $repositories
     * @return list<array{id: int, name: string, vulns: int|null}>
     */
    private static function repositoryList(array $repositories): array
    {
        $list = [];
        foreach (array_slice($repositories, 0, self::MAX_REPOSITORIES) as $repository) {
            $list[] = [
                'id'    => (int) ($repository['id'] ?? 0),
                'name'  => (string) ($repository['name'] ?? ''),
                'vulns' => is_int($repository['vulns'] ?? null) ? $repository['vulns'] : null,
            ];
        }

        return $list;
    }

    /**
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public static function checks(): array
    {
        return EdrPrerequisites::decode((string) (self::values()[self::CHECKS_KEY] ?? ''), TenableScClient::CHECKS);
    }

    /**
     * @return array{version: string, user: string, role: string, vulnerabilities: int|null,
     *     repositories: list<array{id: int, name: string, vulns: int|null}>}
     */
    public static function server(): array
    {
        $server = json_decode((string) (self::values()[self::SERVER_KEY] ?? ''), true);
        $server = is_array($server) ? $server : [];
        $repositories = [];
        foreach ((array) ($server['repositories'] ?? []) as $repository) {
            if (is_array($repository) && (int) ($repository['id'] ?? 0) > 0) {
                $repositories[] = [
                    'id'    => (int) $repository['id'],
                    'name'  => (string) ($repository['name'] ?? ''),
                    'vulns' => is_int($repository['vulns'] ?? null) ? $repository['vulns'] : null,
                ];
            }
        }

        return [
            'version'         => is_string($server['version'] ?? null) ? $server['version'] : '',
            'user'            => is_string($server['user'] ?? null) ? $server['user'] : '',
            'role'            => is_string($server['role'] ?? null) ? $server['role'] : '',
            'vulnerabilities' => is_int($server['vulnerabilities'] ?? null) ? $server['vulnerabilities'] : null,
            'repositories'    => $repositories,
        ];
    }

    /**
     * Enregistre les réglages du formulaire. Une clé vide garde celle enregistrée (jamais
     * réaffichée) ; $clearKeys efface les deux. Adresse ou clé refusée : la précédente est gardée
     * et « url » ou « keys » est renvoyé dans « invalid ». Autre serveur ou vérification du
     * certificat coupée sans clés saisies de nouveau : rien n'est enregistré et « invalid » vaut
     * ['secret_required'] (SecretBinding) ; une adresse vidée efface aussi les clés. Renvoie les
     * changements (sans valeur secrète) pour le journal.
     *
     * @param list<mixed> $repositories
     * @return array{changes: array<string, int|string>, invalid: list<string>}
     */
    public static function save(
        bool $enabled,
        string $url,
        #[\SensitiveParameter] string $accessKey,
        #[\SensitiveParameter] string $secretKey,
        bool $clearKeys,
        bool $verifyTls,
        mixed $timeout,
        int $entity,
        array $repositories
    ): array {
        $before = [
            'enabled'      => self::isEnabled(),
            'url'          => self::url(),
            'verify_tls'   => self::verifyTls(),
            'timeout'      => self::timeout(),
            'entity'       => self::entity(),
            'repositories' => self::repositories(),
        ];
        $invalid = [];
        $url = trim($url);
        $normalized = $url === '' ? '' : self::normalizeUrl($url);
        if ($normalized === null) {
            $invalid[] = 'url';
            $normalized = $before['url'];
        }
        $values = [
            self::URL_KEY          => $normalized,
            self::VERIFY_TLS_KEY   => $verifyTls ? '1' : '0',
            self::TIMEOUT_KEY      => (string) TenableScClient::normalizeTimeout($timeout),
            self::ENTITY_KEY       => (string) max(0, $entity),
            self::REPOSITORIES_KEY => (string) json_encode(self::ids($repositories)),
        ];
        $keysChanged = false;
        $accessKey = trim($accessKey);
        $secretKey = trim($secretKey);
        if ($clearKeys) {
            $values[self::ACCESS_KEY] = '';
            $values[self::SECRET_KEY] = '';
            $keysChanged = self::hasKeys();
        } elseif ($accessKey !== '' || $secretKey !== '') {
            // Les deux clés vont par paire : l'une sans l'autre n'est pas enregistrée.
            if (
                $accessKey === '' || $secretKey === ''
                || !TenableScClient::isValidKey($accessKey) || !TenableScClient::isValidKey($secretKey)
            ) {
                $invalid[] = 'keys';
            } elseif ($invalid === []) {
                // Adresse refusée : les clés saisies allaient avec elle, pas avec la précédente.
                $values[self::ACCESS_KEY] = $accessKey;
                $values[self::SECRET_KEY] = $secretKey;
                $keysChanged = true;
            }
        }
        $erased = SecretBinding::guard(self::values(), $values);
        if ($erased === null) {
            return ['changes' => [], 'invalid' => [SecretBinding::ERROR_SECRET_REQUIRED]];
        }
        $keysChanged = $keysChanged || $erased !== [];
        if ($keysChanged || $normalized !== $before['url']) {
            $values[self::CHECKS_KEY] = '';
            $values[self::SERVER_KEY] = '';
        }
        $hasKeys = !$clearKeys && $erased === [] && ($keysChanged || self::hasKeys());
        $configured = self::normalizeUrl($normalized) !== null && $hasKeys;
        $values[self::ENABLED_KEY] = $enabled && $configured ? '1' : '0';
        Config::setConfigurationValues(self::CONTEXT, $values);

        return [
            'changes' => array_filter([
                'tenablesc_enabled'      => $before['enabled'] !== self::isEnabled() ? (int) self::isEnabled() : null,
                'tenablesc_url'          => $before['url'] !== self::url() ? self::url() : null,
                'tenablesc_keys'         => $keysChanged ? 'changed' : null,
                'tenablesc_verify_tls'   => $before['verify_tls'] !== self::verifyTls()
                    ? (int) self::verifyTls() : null,
                'tenablesc_timeout'      => $before['timeout'] !== self::timeout() ? self::timeout() : null,
                'tenablesc_entities_id'  => $before['entity'] !== self::entity() ? self::entity() : null,
                'tenablesc_repositories' => $before['repositories'] !== self::repositories()
                    ? implode(',', self::repositories()) : null,
            ], static fn ($value): bool => $value !== null),
            'invalid' => $invalid,
        ];
    }

    /**
     * @param array<mixed> $values
     * @return list<int>
     */
    private static function ids(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value > 0) {
                $ids[(int) $value] = true;
            }
        }

        return array_slice(array_keys($ids), 0, self::MAX_REPOSITORIES);
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(): array
    {
        return Config::getConfigurationValues(self::CONTEXT, [
            self::ENABLED_KEY, self::URL_KEY, self::ACCESS_KEY, self::SECRET_KEY, self::VERIFY_TLS_KEY,
            self::TIMEOUT_KEY, self::ENTITY_KEY, self::REPOSITORIES_KEY, self::CHECKS_KEY, self::SERVER_KEY,
            self::LAST_RUN_KEY,
        ]);
    }
}
