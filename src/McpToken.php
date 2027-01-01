<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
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

namespace GlpiPlugin\Grcmanager;

use DBmysql;
use Glpi\DBAL\QueryExpression;
use GlpiPlugin\Grcmanager\Install\McpTables as Tables;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules as Rules;

/**
 * Issue #876 : jeton personnel d'accès au serveur MCP.
 *
 * - créé par un utilisateur pour lui-même : l'assistant lit les données avec SES droits et SES
 *   entités, jamais plus ; personne ne crée de jeton au nom d'un autre ;
 * - `glpigrc_<numéro>_<secret>`, le secret étant 32 octets aléatoires (random_bytes) en
 *   hexadécimal ; seule l'empreinte SHA-256 est gardée, comparée en temps constant ;
 * - date d'expiration obligatoire (au plus la durée réglée par l'administrateur) ;
 * - révocable à tout moment par son propriétaire, et par un administrateur (droit de mise à jour de
 *   la configuration de GLPI) ;
 * - montré en clair une seule fois, juste après sa création.
 * Distinct du jeton personnel de l'API GLPI, qui n'est jamais accepté ici.
 */
final class McpToken
{
    private const SESSION_KEY = 'grcmanager_mcp_token_once';
    private const MAX_NAME = 100;

    /** Nom affiché dans le journal d'audit. */
    public static function getTypeName(int $nb = 0): string
    {
        return __('AI assistant (MCP)', 'grcmanager');
    }

    /**
     * Crée un jeton pour l'utilisateur et renvoie sa valeur en clair (seule fois où elle existe).
     */
    public static function generate(int $usersId, string $name, mixed $days): string
    {
        global $DB;

        $maxDays = McpSettings::all()['token_days'];
        $days = Rules::bounded($days, $maxDays, 1, $maxDays);
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? ''), 0, self::MAX_NAME);
        $secret = bin2hex(random_bytes(Rules::SECRET_BYTES));
        $now = date('Y-m-d H:i:s');
        $DB->insert(Tables::TOKENS, [
            'users_id'        => $usersId,
            'name'            => $name !== '' ? $name : __('AI assistant', 'grcmanager'),
            'token_hash'      => Rules::hashSecret($secret),
            'date_expiration' => date('Y-m-d H:i:s', (int) strtotime('+' . $days . ' days')),
            'date_creation'   => $now,
            'date_mod'        => $now,
        ]);

        return Rules::formatToken((int) $DB->insertId(), $secret);
    }

    /**
     * Révoque un jeton : celui de l'utilisateur, ou n'importe lequel si $any (administrateur).
     */
    public static function revoke(int $tokenId, int $actorId, bool $any): bool
    {
        global $DB;

        $where = ['id' => $tokenId, 'is_revoked' => 0];
        if (!$any) {
            $where['users_id'] = $actorId;
        }
        $now = date('Y-m-d H:i:s');
        $DB->update(Tables::TOKENS, [
            'is_revoked' => 1, 'date_revoked' => $now, 'users_id_revoke' => $actorId, 'date_mod' => $now,
        ], $where);

        return $DB->affectedRows() > 0;
    }

    /**
     * Jeton valide (format, empreinte, ni révoqué ni expiré) : sa ligne, sinon null.
     *
     * @return array{id: int, users_id: int, name: string, call_count: int}|null
     */
    public static function find(string $token): ?array
    {
        global $DB;

        $parsed = Rules::parseToken($token);
        if ($parsed === null) {
            return null;
        }
        $row = $DB->request(['FROM' => Tables::TOKENS, 'WHERE' => ['id' => $parsed['id']], 'LIMIT' => 1])->current();
        $expected = is_array($row) ? (string) $row['token_hash'] : str_repeat('0', 64);
        // Comparaison en temps constant, même quand la ligne n'existe pas.
        if (!hash_equals($expected, Rules::hashSecret($parsed['secret'])) || !is_array($row)) {
            return null;
        }
        $expiration = (string) ($row['date_expiration'] ?? '');
        if ((int) $row['is_revoked'] === 1 || $expiration === '' || $expiration <= date('Y-m-d H:i:s')) {
            return null;
        }

        return [
            'id'         => (int) $row['id'],
            'users_id'   => (int) $row['users_id'],
            'name'       => (string) $row['name'],
            'call_count' => (int) $row['call_count'],
        ];
    }

    /**
     * Note l'utilisation d'un jeton (date, nombre d'appels).
     *
     * @param array{id: int, call_count: int} $token voir find()
     */
    public static function touch(array $token): void
    {
        global $DB;

        $DB->update(Tables::TOKENS, [
            'date_last_use' => date('Y-m-d H:i:s'),
            'call_count'    => new QueryExpression(DBmysql::quoteName('call_count') . ' + 1'),
        ], ['id' => $token['id']]);
    }

    /**
     * Jetons d'un utilisateur, ou de tous ($usersId null), sans le secret ni son empreinte.
     *
     * @return list<array{id: int, users_id: int, owner: string, name: string, date_creation: string,
     *     date_expiration: string, date_last_use: string, call_count: int, state: string}>
     */
    public static function listFor(?int $usersId): array
    {
        global $DB;

        $now = date('Y-m-d H:i:s');
        $tokens = [];
        foreach (
            $DB->request([
                'SELECT' => [
                    'id', 'users_id', 'name', 'date_creation', 'date_expiration', 'date_last_use', 'call_count',
                    'is_revoked',
                ],
                'FROM'   => Tables::TOKENS,
                'WHERE'  => $usersId === null ? [] : ['users_id' => $usersId],
                'ORDER'  => ['is_revoked ASC', 'id DESC'],
                'LIMIT'  => 200,
            ]) as $row
        ) {
            $expiration = (string) ($row['date_expiration'] ?? '');
            $tokens[] = [
                'id'              => (int) $row['id'],
                'users_id'        => (int) $row['users_id'],
                'owner'           => getUserName((int) $row['users_id']),
                'name'            => (string) $row['name'],
                'date_creation'   => (string) ($row['date_creation'] ?? ''),
                'date_expiration' => $expiration,
                'date_last_use'   => (string) ($row['date_last_use'] ?? ''),
                'call_count'      => (int) $row['call_count'],
                'state'           => (int) $row['is_revoked'] === 1
                    ? 'revoked'
                    : ($expiration === '' || $expiration <= $now ? 'expired' : 'active'),
            ];
        }

        return $tokens;
    }

    /**
     * Garde le jeton en clair pour l'affichage suivant seulement (après la redirection).
     */
    public static function rememberForDisplay(string $token): void
    {
        $_SESSION[self::SESSION_KEY] = $token;
    }

    public static function pullForDisplay(): ?string
    {
        $token = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        return is_string($token) && $token !== '' ? $token : null;
    }
}
