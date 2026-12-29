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

use GlpiPlugin\Grcmanager\Compat\Http;
use GlpiPlugin\Grcmanager\Services\Incident\Edr\EdrPrerequisites;
use GLPIKey;
use GlpiPlugin\Grcmanager\Services\Settings\SecretBinding;

/**
 * Issue #1797 : connexions SentinelOne, une par site (ou par console). Chacune a son nom, l'adresse
 * de sa console, sa propre clé d'API, l'entité GLPI de ses alertes sans ordinateur reconnu, son
 * interrupteur, sa reprise des menaces et alertes, le bilan de sa dernière lecture et le résultat
 * de son dernier test de connexion.
 *
 * La clé d'API est chiffrée avec la clé de GLPI (GLPIKey), comme l'était le jeton unique dans la
 * configuration sécurisée : elle n'est déchiffrée qu'au moment de l'appel, jamais renvoyée au
 * navigateur ni journalisée. Les lignes renvoyées par view() ne la contiennent pas.
 *
 * @phpstan-type Connection array{id: int, name: string, url: string, api_token: string,
 *     entities_id: int, is_active: int, threats_since: string, alerts_since: string,
 *     last_run: string, checks: string}
 */
final class SentinelOneConnections
{
    public const TABLE = 'glpi_plugin_grcmanager_sentineloneconnections';

    /** Colonne qui rattache un agent, une vulnérabilité ou une proposition à sa connexion. */
    public const FIELD = 'plugin_grcmanager_sentineloneconnections_id';

    public const MAX_NAME = 255;

    /**
     * Colonne chiffrée par GLPIKey, déclarée dans setup.php (Hooks::SECURED_FIELDS) : la commande
     * security:change_key de GLPI la rechiffre avec la nouvelle clé.
     */
    public const SECURED_FIELDS = [self::TABLE . '.api_token'];

    public static function tableExists(): bool
    {
        global $DB;

        return $DB->tableExists(self::TABLE);
    }

    /**
     * Toutes les connexions, par nom.
     *
     * @return list<Connection>
     */
    public static function all(): array
    {
        global $DB;

        if (!self::tableExists()) {
            return [];
        }
        $rows = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'ORDER' => ['name', 'id']]) as $row) {
            $rows[] = self::typed($row);
        }

        return $rows;
    }

    /**
     * @return Connection|null
     */
    public static function find(int $id): ?array
    {
        global $DB;

        if ($id <= 0 || !self::tableExists()) {
            return null;
        }
        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $id]])->current();

        return $row === null ? null : self::typed($row);
    }

    /**
     * Connexions actives dont l'adresse et la clé sont renseignées : celles que lit la tâche.
     *
     * @return list<Connection>
     */
    public static function active(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (array $row): bool => $row['is_active'] === 1 && self::isConfigured($row)
        ));
    }

    /** Noms des connexions, par identifiant (filtre par site). */
    public static function names(): array
    {
        $names = [];
        foreach (self::all() as $row) {
            $names[$row['id']] = $row['name'];
        }

        return $names;
    }

    /**
     * @param Connection $row
     */
    public static function url(array $row): string
    {
        return SentinelOneParser::normalizeConsoleUrl($row['url'], Http::allowsPrivateNetworks()) ?? '';
    }

    /**
     * @param Connection $row
     */
    public static function isConfigured(array $row): bool
    {
        return self::url($row) !== '' && $row['api_token'] !== '';
    }

    /**
     * Clé d'API déchiffrée, au moment de l'appel seulement.
     *
     * @param Connection $row
     */
    public static function token(array $row): string
    {
        return $row['api_token'] !== '' ? (string) (new GLPIKey())->decrypt($row['api_token']) : '';
    }

    /**
     * @param Connection $row
     */
    public static function client(array $row): SentinelOneClient
    {
        return new SentinelOneClient(self::url($row), self::token($row), null, SentinelOneConfig::timeout());
    }

    /**
     * Enregistre une connexion (nouvelle si $id vaut 0). Une clé vide garde la clé enregistrée ;
     * $clearToken l'efface. Une adresse refusée (pas HTTPS, identifiants dans l'adresse) n'est pas
     * enregistrée. Un nom vide prend le nom de l'hôte de la console.
     *
     * Autre console sans saisir de nouveau la clé : refusé, rien n'est enregistré (SecretBinding). Une
     * adresse vidée efface aussi la clé.
     *
     * @return array{id: int, url_ok: bool, changes: array<string, int|string>, error?: string}
     *     changes : champs modifiés, la clé seulement notée « changed », jamais sa valeur
     */
    public static function save(
        int $id,
        string $name,
        string $url,
        #[\SensitiveParameter] string $token,
        bool $clearToken,
        int $entityId,
        bool $active
    ): array {
        global $DB;

        $previous = self::find($id);
        if ($id > 0 && $previous === null) {
            return ['id' => 0, 'url_ok' => false, 'changes' => []];
        }
        $url = trim($url);
        $normalized = $url === '' ? '' : SentinelOneParser::normalizeConsoleUrl($url, Http::allowsPrivateNetworks());
        $values = ['entities_id' => max(0, $entityId)];
        $previousUrl = $previous['url'] ?? '';
        if ($normalized !== null) {
            $values['url'] = $normalized;
            if ($normalized !== $previousUrl) {
                // Autre console : la lecture reprend de zéro et l'ancien test ne vaut plus.
                $values['threats_since'] = '';
                $values['alerts_since'] = '';
                $values['checks'] = '';
            }
        }
        // Adresse refusée : la précédente reste ; la clé saisie allait avec l'adresse refusée.
        $token = $normalized === null ? '' : trim($token);
        $decision = $normalized === null ? SecretBinding::KEPT : SecretBinding::decide(
            $previousUrl,
            $normalized,
            ($previous['api_token'] ?? '') !== '',
            $clearToken || $token !== ''
        );
        if ($decision === SecretBinding::REFUSED) {
            return [
                'id' => $id, 'url_ok' => true, 'changes' => [], 'error' => SecretBinding::ERROR_SECRET_REQUIRED,
            ];
        }
        if ($clearToken || $decision === SecretBinding::ERASED) {
            $values['api_token'] = '';
        } elseif ($token !== '') {
            $values['api_token'] = (string) (new GLPIKey())->encrypt($token);
        }
        if (isset($values['api_token'])) {
            $values['checks'] = '';
        }
        $name = trim($name);
        if ($name === '') {
            $name = (string) (parse_url($values['url'] ?? $previousUrl, PHP_URL_HOST) ?: 'SentinelOne');
        }
        $values['name'] = mb_substr($name, 0, self::MAX_NAME);
        $hasUrl = ($values['url'] ?? $previousUrl) !== '';
        $values['is_active'] = $active && $normalized !== null && $hasUrl ? 1 : 0;
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $values['date_mod'] = $now;

        if ($previous === null) {
            $DB->insert(self::TABLE, $values + [
                'url' => '', 'api_token' => '', 'threats_since' => '', 'alerts_since' => '',
                'last_run' => '', 'checks' => '', 'date_creation' => $now,
            ]);
            $id = (int) $DB->insertId();
        } else {
            $DB->update(self::TABLE, $values, ['id' => $id]);
        }

        return [
            'id'      => $id,
            'url_ok'  => $normalized !== null,
            'changes' => self::changes($previous, $values),
        ];
    }

    /**
     * Supprime une connexion avec ses agents et ses vulnérabilités lus (ils ne seraient plus mis à
     * jour). Les alertes déjà proposées restent à vérifier ; celles importées restent des incidents.
     */
    public static function delete(int $id): bool
    {
        global $DB;

        if (self::find($id) === null) {
            return false;
        }
        $tables = [
            \GlpiPlugin\Grcmanager\SentinelOneAlert::AGENTS_TABLE,
            \GlpiPlugin\Grcmanager\SentinelOneAlert::VULNERABILITIES_TABLE,
        ];
        foreach ($tables as $table) {
            if ($DB->tableExists($table) && $DB->fieldExists($table, self::FIELD)) {
                $DB->delete($table, [self::FIELD => $id]);
            }
        }

        return (bool) $DB->delete(self::TABLE, ['id' => $id]);
    }

    /**
     * Date de création de la dernière menace ou alerte lue par cette connexion (30 jours en arrière
     * à la première lecture).
     *
     * @param Connection|null $row
     */
    public static function since(?array $row, string $list): string
    {
        $value = $row === null ? '' : ($list === 'alerts' ? $row['alerts_since'] : $row['threats_since']);

        return $value !== ''
            ? $value
            : gmdate('Y-m-d\TH:i:s.000\Z', time() - SentinelOneConfig::FIRST_RUN_DAYS * 86400);
    }

    public static function setSince(int $id, string $list, string $date): void
    {
        self::write($id, [($list === 'alerts' ? 'alerts_since' : 'threats_since') => $date]);
    }

    /**
     * @param array<string, array{items: int, complete: bool, error: string}> $steps
     */
    public static function setLastRun(int $id, array $steps): void
    {
        $date = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        self::write($id, ['last_run' => (string) json_encode(['date' => $date, 'steps' => $steps])]);
    }

    /**
     * @param Connection $row
     * @return array{date: string, steps: array<string, array{items: int, complete: bool, error: string}>}|null
     */
    public static function lastRun(array $row): ?array
    {
        $decoded = json_decode($row['last_run'], true);
        if (!is_array($decoded) || !isset($decoded['date'], $decoded['steps']) || !is_array($decoded['steps'])) {
            return null;
        }

        return $decoded;
    }

    /**
     * @param array<string, string> $results code d'erreur de chaque liste (SentinelOneClient::testConnection())
     */
    public static function saveChecks(int $id, array $results, string $date): void
    {
        self::write($id, ['checks' => EdrPrerequisites::encode(
            array_keys(SentinelOneClient::PREREQUISITES),
            $results,
            $date
        )]);
    }

    /**
     * @param Connection|null $row
     * @return array{date: string, rows: list<array{key: string, permission: string, status: string}>}
     */
    public static function checks(?array $row): array
    {
        return EdrPrerequisites::decode($row['checks'] ?? '', SentinelOneClient::PREREQUISITES);
    }

    /**
     * Ligne affichable : jamais la clé, seulement sa présence.
     *
     * @param Connection $row
     * @return array<string, mixed>
     */
    public static function view(array $row): array
    {
        $run = self::lastRun($row);
        $errors = $run === null ? [] : array_filter(array_column($run['steps'], 'error'));

        return [
            'id'          => $row['id'],
            'name'        => $row['name'],
            'url'         => $row['url'],
            'host'        => (string) (parse_url($row['url'], PHP_URL_HOST) ?? ''),
            'url_parts'   => \GlpiPlugin\Grcmanager\Config\ConnectorAddress::parts($row['url']),
            'has_token'   => $row['api_token'] !== '',
            'entities_id' => $row['entities_id'],
            'entity_name' => (string) \Dropdown::getDropdownName('glpi_entities', $row['entities_id']),
            'is_active'   => $row['is_active'] === 1,
            'configured'  => self::isConfigured($row),
            'last_run'    => $run,
            'last_status' => $run === null ? 'never' : ($errors === [] ? 'ok' : 'error'),
            'checks'      => self::checks($row),
        ];
    }

    /**
     * Issue #1797 : la configuration unique d'avant (contexte plugin:grcmanager) devient la première
     * connexion, une seule fois : tant qu'aucune connexion n'existe et qu'une adresse ou un jeton
     * est enregistré. La clé, déjà chiffrée par GLPI, est reprise telle quelle. Les agents, les
     * vulnérabilités et les propositions déjà lus lui sont rattachés, puis les anciennes clés sont
     * effacées de la configuration (le jeton n'est gardé qu'à un seul endroit).
     *
     * @return int identifiant de la connexion créée, 0 si rien n'était à reprendre
     */
    public static function migrateLegacy(): int
    {
        global $DB;

        if (!self::tableExists() || countElementsInTable(self::TABLE) > 0) {
            return 0;
        }
        $keys = [
            SentinelOneConfig::ENABLED_KEY, SentinelOneConfig::URL_KEY, SentinelOneConfig::TOKEN_KEY,
            SentinelOneConfig::ENTITY_KEY, SentinelOneConfig::THREATS_SINCE_KEY, SentinelOneConfig::ALERTS_SINCE_KEY,
            SentinelOneConfig::LAST_RUN_KEY, SentinelOneConfig::CHECKS_KEY,
        ];
        $legacy = array_map('strval', \Config::getConfigurationValues(SentinelOneConfig::CONTEXT, $keys));
        $url = $legacy[SentinelOneConfig::URL_KEY] ?? '';
        $token = $legacy[SentinelOneConfig::TOKEN_KEY] ?? '';
        if ($url === '' && $token === '') {
            return 0;
        }
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $DB->insert(self::TABLE, [
            'name'          => (string) (parse_url($url, PHP_URL_HOST) ?: 'SentinelOne'),
            'url'           => $url,
            'api_token'     => $token,
            'entities_id'   => max(0, (int) ($legacy[SentinelOneConfig::ENTITY_KEY] ?? 0)),
            'is_active'     => ($legacy[SentinelOneConfig::ENABLED_KEY] ?? '') === '1' && $url !== '' ? 1 : 0,
            'threats_since' => $legacy[SentinelOneConfig::THREATS_SINCE_KEY] ?? '',
            'alerts_since'  => $legacy[SentinelOneConfig::ALERTS_SINCE_KEY] ?? '',
            'last_run'      => $legacy[SentinelOneConfig::LAST_RUN_KEY] ?? '',
            'checks'        => $legacy[SentinelOneConfig::CHECKS_KEY] ?? '',
            'date_creation' => $now,
            'date_mod'      => $now,
        ]);
        $id = (int) $DB->insertId();
        foreach (
            [
                \GlpiPlugin\Grcmanager\SentinelOneAlert::AGENTS_TABLE,
                \GlpiPlugin\Grcmanager\SentinelOneAlert::VULNERABILITIES_TABLE,
                'glpi_plugin_grcmanager_sentinelonealerts',
            ] as $table
        ) {
            if ($DB->tableExists($table) && $DB->fieldExists($table, self::FIELD)) {
                $DB->update($table, [self::FIELD => $id], [self::FIELD => 0]);
            }
        }
        // Le bilan global (LAST_RUN_KEY) reste : il résume toutes les connexions.
        \Config::deleteConfigurationValues(SentinelOneConfig::CONTEXT, [
            SentinelOneConfig::ENABLED_KEY, SentinelOneConfig::URL_KEY, SentinelOneConfig::TOKEN_KEY,
            SentinelOneConfig::ENTITY_KEY, SentinelOneConfig::THREATS_SINCE_KEY, SentinelOneConfig::ALERTS_SINCE_KEY,
            SentinelOneConfig::CHECKS_KEY,
        ]);

        return $id;
    }

    /**
     * @param array<string, int|string> $values
     */
    private static function write(int $id, array $values): void
    {
        global $DB;

        if ($id > 0 && self::tableExists()) {
            $DB->update(self::TABLE, $values, ['id' => $id]);
        }
    }

    /**
     * @param Connection|null $previous
     * @param array<string, int|string> $values
     * @return array<string, int|string>
     */
    private static function changes(?array $previous, array $values): array
    {
        $changes = [];
        foreach (['name', 'url', 'entities_id', 'is_active'] as $field) {
            if (array_key_exists($field, $values) && (string) ($previous[$field] ?? '') !== (string) $values[$field]) {
                $changes[$field] = $values[$field];
            }
        }
        if (array_key_exists('api_token', $values) && ($previous['api_token'] ?? '') !== $values['api_token']) {
            $changes['api_token'] = 'changed';
        }

        return $changes;
    }

    /**
     * @param array<string, mixed> $row
     * @return Connection
     */
    private static function typed(array $row): array
    {
        return [
            'id'            => (int) $row['id'],
            'name'          => (string) $row['name'],
            'url'           => (string) $row['url'],
            'api_token'     => (string) $row['api_token'],
            'entities_id'   => (int) $row['entities_id'],
            'is_active'     => (int) $row['is_active'],
            'threats_since' => (string) $row['threats_since'],
            'alerts_since'  => (string) $row['alerts_since'],
            'last_run'      => (string) $row['last_run'],
            'checks'        => (string) $row['checks'],
        ];
    }
}
