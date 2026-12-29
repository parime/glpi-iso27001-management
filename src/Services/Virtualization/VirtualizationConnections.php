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

namespace GlpiPlugin\Grcmanager\Services\Virtualization;

use Config;
use GLPIKey;
use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Install\VirtualizationTables;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;
use GlpiPlugin\Grcmanager\Services\Virtualization\VirtualizationRules as Rules;

/**
 * Issue #1635 : connexions aux serveurs Proxmox VE et vCenter (plusieurs de chaque, par exemple des
 * serveurs Proxmox VE autonomes de sites différents ou des vCenter non liés).
 *
 * Chaque connexion a un nom libre, une adresse (mêmes contrôles qu'avant : https, ou http si les
 * adresses internes sont autorisées, sans identifiants ni paramètres ; appels par Http::send()), un
 * identifiant de jeton Proxmox VE ou un utilisateur vCenter, un secret chiffré par la clé de GLPI
 * (GLPIKey, comme les anciens réglages SECURED_CONFIGS) jamais renvoyé au navigateur ni journalisé,
 * la vérification du certificat, une entité de rangement facultative (sinon l'entité commune des
 * lectures) et le bilan de sa dernière lecture.
 *
 * @phpstan-type Connection array{id: int, name: string, source: string, url: string, identity: string,
 *     has_secret: bool, verify_tls: bool, use_common_entity: bool, entities_id: int}
 */
final class VirtualizationConnections
{
    /** Connexions au plus (la lecture les parcourt toutes). */
    public const MAX = 50;

    /** Codes de refus d'un enregistrement (jamais le secret). */
    public const ERROR_URL = 'url';
    public const ERROR_IDENTITY = 'identity';
    public const ERROR_SOURCE = 'source';
    public const ERROR_LIMIT = 'limit';
    public const ERROR_NOT_FOUND = 'not_found';
    /** Issue #1635 : adresse changée ou certificat plus vérifié, sans nouveau secret. */
    public const ERROR_SECRET_REQUIRED = SecretBinding::ERROR_SECRET_REQUIRED;

    /** Colonne chiffrée par GLPIKey (Hooks::SECURED_FIELDS : reprise par le changement de clé de GLPI). */
    public const SECURED_FIELDS = [VirtualizationTables::CONNECTIONS . '.secret'];

    /**
     * Connexions, par produit puis par nom.
     *
     * @return list<Connection>
     */
    public static function all(): array
    {
        global $DB;

        // Code plus récent que la base (mise à jour du plugin pas encore faite) : aucune connexion.
        if (!$DB->tableExists(VirtualizationTables::CONNECTIONS)) {
            return [];
        }
        $connections = [];
        foreach (
            $DB->request([
                'FROM'  => VirtualizationTables::CONNECTIONS,
                'ORDER' => ['source', 'name', 'id'],
            ]) as $row
        ) {
            $connections[] = self::fromRow($row);
        }

        return $connections;
    }

    /**
     * @return Connection|null
     */
    public static function get(int $id): ?array
    {
        global $DB;

        if ($id <= 0) {
            return null;
        }
        $row = $DB->request(['FROM' => VirtualizationTables::CONNECTIONS, 'WHERE' => ['id' => $id]])->current();

        return is_array($row) ? self::fromRow($row) : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return Connection
     */
    private static function fromRow(array $row): array
    {
        return [
            'id'                => (int) $row['id'],
            'name'              => (string) $row['name'],
            'source'            => (string) $row['source'],
            'url'               => (string) $row['url'],
            'identity'          => (string) $row['identity'],
            // Seulement sa présence : le secret chiffré ne sort jamais d'ici, sauf pour l'appel.
            'has_secret'        => self::hasStoredSecret((string) ($row['secret'] ?? '')),
            'verify_tls'        => (int) $row['verify_tls'] !== 0,
            'use_common_entity' => (int) $row['use_common_entity'] !== 0,
            'entities_id'       => (int) $row['entities_id'],
        ];
    }

    /**
     * Vrai si un secret est enregistré. La commande de changement de clé de GLPI rechiffre aussi une
     * valeur vide (connexion sans secret) : seul le secret déchiffré compte.
     */
    public static function hasStoredSecret(string $stored): bool
    {
        return $stored !== '' && (string) (new GLPIKey())->decrypt($stored) !== '';
    }

    /** Nom du produit (non traduit). */
    public static function productName(string $source): string
    {
        return VirtualizationConfig::SOURCE_NAMES[$source] ?? $source;
    }

    /**
     * Noms des connexions par identifiant (affichage des lectures).
     *
     * @return array<int, array{name: string, source: string}>
     */
    public static function names(): array
    {
        $names = [];
        foreach (self::all() as $connection) {
            $names[$connection['id']] = ['name' => $connection['name'], 'source' => $connection['source']];
        }

        return $names;
    }

    /**
     * Adresse normalisée (vide si absente ou refusée).
     *
     * @param array{url: string} $connection
     */
    public static function baseUrl(array $connection): string
    {
        return Rules::normalizeBaseUrl((string) $connection['url'], Http::allowsPrivateNetworks()) ?? '';
    }

    /**
     * @param Connection $connection
     */
    public static function isConfigured(array $connection): bool
    {
        if (self::baseUrl($connection) === '' || !$connection['has_secret'] || $connection['identity'] === '') {
            return false;
        }

        return in_array($connection['source'], Rules::SOURCES, true);
    }

    /**
     * Connexions prêtes à être lues.
     *
     * @return list<Connection>
     */
    public static function configured(): array
    {
        return array_values(array_filter(self::all(), self::isConfigured(...)));
    }

    /**
     * Entité où sont rangées les lectures de la connexion.
     *
     * @param array{use_common_entity: bool, entities_id: int} $connection
     */
    public static function entityOf(array $connection): int
    {
        return $connection['use_common_entity'] ? VirtualizationConfig::entity() : max(0, $connection['entities_id']);
    }

    /**
     * Client de lecture de la connexion (secret déchiffré seulement ici, au moment de l'appel).
     *
     * @param Connection $connection
     */
    public static function client(array $connection): ProxmoxClient|VCenterClient
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['secret'],
            'FROM'   => VirtualizationTables::CONNECTIONS,
            'WHERE'  => ['id' => $connection['id']],
        ])->current();
        $stored = is_array($row) ? (string) ($row['secret'] ?? '') : '';
        $secret = $stored === '' ? '' : (string) (new GLPIKey())->decrypt($stored);

        $url = self::baseUrl($connection);

        return $connection['source'] === Rules::SOURCE_VCENTER
            ? new VCenterClient($url, $connection['identity'], $secret, $connection['verify_tls'])
            : new ProxmoxClient($url, $connection['identity'], $secret, $connection['verify_tls']);
    }

    /**
     * Ajoute ($id = 0) ou modifie une connexion. Un secret vide garde celui déjà enregistré (il n'est
     * jamais réaffiché) ; $clearSecret l'efface. Le produit d'une connexion existante ne change pas
     * (ses lectures en dépendent). Une adresse ou un identifiant de jeton refusés ne sont pas
     * enregistrés : saved = false et le code de l'erreur. changes ne contient jamais le secret, seulement
     * « changed ».
     *
     * @param array{name?: string, source?: string, url?: string, identity?: string, secret?: string,
     *     clear_secret?: bool, verify_tls?: bool, use_common_entity?: bool, entities_id?: int} $input
     * @return array{saved: bool, id: int, error: string, changes: array<string, mixed>}
     */
    public static function save(int $id, #[\SensitiveParameter] array $input): array
    {
        global $DB;

        $refused = static fn (string $error): array => [
            'saved' => false, 'id' => $id, 'error' => $error, 'changes' => [],
        ];
        $current = $id > 0 ? self::get($id) : null;
        if ($id > 0 && $current === null) {
            return $refused(self::ERROR_NOT_FOUND);
        }
        $source = $current['source'] ?? (string) ($input['source'] ?? '');
        if (!in_array($source, Rules::SOURCES, true)) {
            return $refused(self::ERROR_SOURCE);
        }
        if ($current === null && countElementsInTable(VirtualizationTables::CONNECTIONS) >= self::MAX) {
            return $refused(self::ERROR_LIMIT);
        }
        $url = trim((string) ($input['url'] ?? ''));
        if ($url !== '' && Rules::normalizeBaseUrl($url, Http::allowsPrivateNetworks()) === null) {
            return $refused(self::ERROR_URL);
        }
        $identity = trim((string) ($input['identity'] ?? ''));
        if ($source === Rules::SOURCE_PROXMOX && $identity !== '' && Rules::normalizeTokenId($identity) === '') {
            return $refused(self::ERROR_IDENTITY);
        }
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            // Nom par défaut : le produit, suivi du serveur s'il est connu.
            $host = (string) (parse_url($url, PHP_URL_HOST) ?? '');
            $name = self::productName($source) . ($host !== '' ? ' ' . $host : '');
        }
        $values = [
            'name'              => mb_substr($name, 0, 255),
            'url'               => mb_substr($url, 0, 255),
            'identity'          => mb_substr($identity, 0, 255),
            'verify_tls'        => !empty($input['verify_tls']) ? 1 : 0,
            'use_common_entity' => ($input['use_common_entity'] ?? true) ? 1 : 0,
            'entities_id'       => max(0, (int) ($input['entities_id'] ?? 0)),
        ];
        if ($values['use_common_entity'] === 1) {
            $values['entities_id'] = 0;
        }
        $changes = [];
        foreach ($values as $field => $value) {
            $before = match ($field) {
                'verify_tls', 'use_common_entity' => $current === null ? null : ($current[$field] ? 1 : 0),
                default                           => $current[$field] ?? null,
            };
            if ($before !== $value) {
                $changes[$field] = $value;
            }
        }
        $secret = trim((string) ($input['secret'] ?? ''));
        // Le secret enregistré ne part jamais vers une autre adresse que celle pour laquelle il a été saisi :
        // une adresse changée (même serveur écrit autrement accepté) exige de le saisir à nouveau.
        // Le chemin de l'adresse et la vérification du certificat comptent aussi. Adresse vidée : secret effacé.
        $from = Rules::normalizeBaseUrl($current['url'] ?? '', true) ?? '';
        $to = Rules::normalizeBaseUrl($url, true) ?? '';
        $decision = SecretBinding::decide(
            $from,
            $to,
            $current['has_secret'] ?? false,
            $secret !== '' || !empty($input['clear_secret']),
            parse_url($from, PHP_URL_PATH) !== parse_url($to, PHP_URL_PATH)
                || (($current['verify_tls'] ?? false) && $values['verify_tls'] === 0)
        );
        if ($decision === SecretBinding::REFUSED) {
            return $refused(self::ERROR_SECRET_REQUIRED);
        }
        if (
            $decision === SecretBinding::ERASED
            || (!empty($input['clear_secret']) && ($current['has_secret'] ?? false))
        ) {
            $values['secret'] = '';
            $changes['secret'] = 'changed';
        } elseif (empty($input['clear_secret']) && $secret !== '') {
            $values['secret'] = (string) (new GLPIKey())->encrypt($secret);
            // Seulement le fait qu'il ait changé, jamais sa valeur.
            $changes['secret'] = 'changed';
        }
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        if ($current === null) {
            $DB->insert(VirtualizationTables::CONNECTIONS, $values + [
                'source'        => $source,
                'secret'        => $values['secret'] ?? '',
                'last_read'     => '',
                'date_creation' => $now,
                'date_mod'      => $now,
            ]);
            $id = (int) $DB->insertId();
            $changes = ['source' => $source] + $changes;
        } elseif ($changes !== []) {
            $DB->update(VirtualizationTables::CONNECTIONS, $values + ['date_mod' => $now], ['id' => $id]);
        }

        return ['saved' => true, 'id' => $id, 'error' => '', 'changes' => $changes];
    }

    /**
     * Supprime une connexion et purge ses lectures (rien n'est changé dans l'hyperviseur).
     *
     * @return array{deleted: bool, name: string, source: string, hosts: int, vms: int}
     */
    public static function delete(int $id): array
    {
        global $DB;

        $connection = self::get($id);
        if ($connection === null) {
            return ['deleted' => false, 'name' => '', 'source' => '', 'hosts' => 0, 'vms' => 0];
        }
        $where = [VirtualizationTables::CONNECTION_FK => $id];
        $hosts = countElementsInTable(VirtualizationTables::HOSTS, $where);
        $vms = countElementsInTable(VirtualizationTables::VMS, $where);
        $DB->delete(VirtualizationTables::HOSTS, $where);
        $DB->delete(VirtualizationTables::VMS, $where);
        $DB->delete(VirtualizationTables::CONNECTIONS, ['id' => $id]);

        return [
            'deleted' => true,
            'name'    => $connection['name'],
            'source'  => $connection['source'],
            'hosts'   => $hosts,
            'vms'     => $vms,
        ];
    }

    /**
     * Bilan de la dernière lecture d'une connexion.
     *
     * @return array{date: string, version: string, error: string, hosts: int, vms: int, truncated: bool}
     */
    public static function lastRead(int $id): array
    {
        global $DB;

        $row = $id > 0 ? $DB->request([
            'SELECT' => ['last_read'],
            'FROM'   => VirtualizationTables::CONNECTIONS,
            'WHERE'  => ['id' => $id],
        ])->current() : null;

        return self::normalizeLastRead(json_decode(is_array($row) ? (string) $row['last_read'] : '', true));
    }

    /**
     * @return array{date: string, version: string, error: string, hosts: int, vms: int, truncated: bool}
     */
    private static function normalizeLastRead(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];

        return [
            'date'      => (string) ($raw['date'] ?? ''),
            'version'   => (string) ($raw['version'] ?? ''),
            'error'     => (string) ($raw['error'] ?? ''),
            'hosts'     => (int) ($raw['hosts'] ?? 0),
            'vms'       => (int) ($raw['vms'] ?? 0),
            'truncated' => (bool) ($raw['truncated'] ?? false),
        ];
    }

    /**
     * @param array<string, mixed> $lastRead
     */
    public static function saveLastRead(int $id, array $lastRead): void
    {
        global $DB;

        $DB->update(
            VirtualizationTables::CONNECTIONS,
            ['last_read' => (string) json_encode($lastRead)],
            ['id' => $id]
        );
    }

    /**
     * Migration (rejouable) : les anciens réglages uniques de Proxmox VE et de vCenter deviennent la
     * première connexion de chaque produit, avec le secret chiffré tel quel, la vérification du
     * certificat, l'entité commune et le bilan de la dernière lecture ; les lectures existantes de ce
     * produit y sont rattachées. Les anciens réglages sont ensuite supprimés (une seule source de
     * vérité, aucun secret en double).
     */
    public static function migrateLegacySettings(): void
    {
        global $DB;

        $legacy = [
            Rules::SOURCE_PROXMOX => [
                VirtualizationConfig::PROXMOX_URL_KEY, VirtualizationConfig::PROXMOX_TOKEN_ID_KEY,
                VirtualizationConfig::PROXMOX_SECRET_KEY, VirtualizationConfig::PROXMOX_VERIFY_KEY,
            ],
            Rules::SOURCE_VCENTER => [
                VirtualizationConfig::VCENTER_URL_KEY, VirtualizationConfig::VCENTER_USER_KEY,
                VirtualizationConfig::VCENTER_PASSWORD_KEY, VirtualizationConfig::VCENTER_VERIFY_KEY,
            ],
        ];
        $keys = array_merge(...array_values($legacy));
        $keys[] = VirtualizationConfig::LAST_READ_KEY;
        $values = Config::getConfigurationValues(VirtualizationConfig::CONTEXT, $keys);
        if ($values === []) {
            return;
        }
        $lastReads = json_decode((string) ($values[VirtualizationConfig::LAST_READ_KEY] ?? ''), true);
        $lastReads = is_array($lastReads) ? $lastReads : [];
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        foreach ($legacy as $source => [$urlKey, $identityKey, $secretKey, $verifyKey]) {
            $url = trim((string) ($values[$urlKey] ?? ''));
            $identity = trim((string) ($values[$identityKey] ?? ''));
            $secret = (string) ($values[$secretKey] ?? '');
            if ($url === '' && $identity === '' && $secret === '') {
                continue;
            }
            $host = (string) (parse_url($url, PHP_URL_HOST) ?? '');
            $last = $lastReads[$source] ?? null;
            $DB->insert(VirtualizationTables::CONNECTIONS, [
                'name'              => mb_substr(trim(self::productName($source) . ' ' . $host), 0, 255),
                'source'            => $source,
                'url'               => mb_substr($url, 0, 255),
                'identity'          => mb_substr($identity, 0, 255),
                // Déjà chiffré par GLPI (SECURED_CONFIGS) : recopié tel quel, jamais déchiffré ici.
                'secret'            => $secret,
                'verify_tls'        => (string) ($values[$verifyKey] ?? '1') !== '0' ? 1 : 0,
                'use_common_entity' => 1,
                'entities_id'       => 0,
                'last_read'         => is_array($last) ? (string) json_encode($last) : '',
                'date_creation'     => $now,
                'date_mod'          => $now,
            ]);
            $id = (int) $DB->insertId();
            foreach ([VirtualizationTables::HOSTS, VirtualizationTables::VMS] as $table) {
                $DB->update($table, [VirtualizationTables::CONNECTION_FK => $id], [
                    'source' => $source, VirtualizationTables::CONNECTION_FK => 0,
                ]);
            }
        }
        Config::deleteConfigurationValues(VirtualizationConfig::CONTEXT, $keys);
    }
}
