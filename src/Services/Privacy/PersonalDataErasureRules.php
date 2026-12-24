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

namespace GlpiPlugin\Grcmanager\Services\Privacy;

/**
 * Issue #1824 : règles pures de l'anonymisation d'un compte GLPI (droit à l'effacement, RGPD article
 * 17), sans base de données : identifiant de remplacement, champs de la fiche vidés, réécriture d'une
 * ligne d'historique, empreinte de l'aperçu.
 *
 * L'empreinte garantit que l'exécution porte exactement sur ce que l'aperçu a montré : elle est
 * recalculée au moment de confirmer et toute différence (une donnée ajoutée entre-temps) fait refuser
 * l'exécution.
 */
final class PersonalDataErasureRules
{
    public const PLACEHOLDER = '{id}';

    public const DEFAULT_PATTERN = 'anonymized-{id}';

    public const MAX_PATTERN_LENGTH = 100;

    /**
     * Champs de la fiche utilisateur vidés (valeur null) quand ils existent et ne sont pas vides :
     * identité, coordonnées, rattachement à l'annuaire, jetons et secrets de connexion, photo.
     */
    public const CLEARED_ACCOUNT_FIELDS = [
        'firstname', 'middlename', 'nickname', 'phone', 'phone2', 'mobile', 'registration_number',
        'comment', 'picture', 'user_dn', 'user_dn_hash', 'sync_field', 'password', 'password_history',
        'password_forget_token', 'personal_token', 'api_token', 'cookie_token', '2fa',
    ];

    /** Champs gardés dans l'export du droit d'accès : jamais de mot de passe, de jeton ni de secret. */
    public const EXPORTED_ACCOUNT_FIELDS = [
        'id', 'name', 'realname', 'firstname', 'middlename', 'nickname', 'phone', 'phone2', 'mobile',
        'registration_number', 'comment', 'language', 'is_active', 'authtype', 'user_dn', 'begin_date',
        'end_date', 'last_login', 'date_creation', 'date_mod',
    ];

    /**
     * Modèle d'identifiant réglé, ou celui par défaut s'il est invalide. Il doit contenir {id} pour
     * rester unique, et ne garder que des caractères sans risque dans un identifiant de connexion.
     */
    public static function normalizePattern(mixed $pattern): string
    {
        $pattern = trim(is_scalar($pattern) ? (string) $pattern : '');
        if (
            $pattern === ''
            || mb_strlen($pattern) > self::MAX_PATTERN_LENGTH
            || substr_count($pattern, self::PLACEHOLDER) !== 1
            || preg_match('/^[A-Za-z0-9 ._@{}-]+$/', $pattern) !== 1
            || preg_match('/[{}]/', str_replace(self::PLACEHOLDER, '', $pattern)) === 1
        ) {
            return self::DEFAULT_PATTERN;
        }

        return $pattern;
    }

    public static function isValidPattern(mixed $pattern): bool
    {
        return is_scalar($pattern) && self::normalizePattern($pattern) === trim((string) $pattern);
    }

    /** Identifiant de connexion de remplacement. */
    public static function login(string $pattern, int $usersId): string
    {
        return str_replace(self::PLACEHOLDER, (string) $usersId, self::normalizePattern($pattern));
    }

    /**
     * Champs de la fiche à modifier : identifiant remplacé, nom de famille remplacé par le libellé
     * neutre, champs personnels vidés, compte désactivé. Seuls les champs qui changent sont rendus.
     *
     * @param array<string, mixed> $account ligne de glpi_users
     * @return array<string, mixed>
     */
    public static function accountChanges(array $account, string $login, string $label): array
    {
        $changes = [];
        if (array_key_exists('name', $account) && (string) $account['name'] !== $login) {
            $changes['name'] = $login;
        }
        if (array_key_exists('realname', $account) && (string) $account['realname'] !== $label) {
            $changes['realname'] = $label;
        }
        foreach (self::CLEARED_ACCOUNT_FIELDS as $field) {
            if (array_key_exists($field, $account) && $account[$field] !== null && (string) $account[$field] !== '') {
                $changes[$field] = null;
            }
        }
        if (array_key_exists('is_active', $account) && (int) $account['is_active'] !== 0) {
            $changes['is_active'] = 0;
        }

        return $changes;
    }

    /**
     * Réécriture d'une ligne de l'historique de GLPI (glpi_logs) : le nom de la personne, tel que
     * GLPI l'écrit (« Nom Prénom (id) »), est remplacé dans l'auteur et dans les valeurs ; un auteur
     * qui n'est que cette personne sous un ancien nom (« Ancien nom (id) ») est remplacé en entier.
     * Un auteur qui nomme aussi quelqu'un d'autre (prise d'identité) garde l'autre nom.
     *
     * @param array{user_name?: mixed, old_value?: mixed, new_value?: mixed} $row
     * @return array<string, string> champs modifiés seulement
     */
    public static function rewriteLogRow(array $row, string $oldName, string $newName, int $usersId): array
    {
        $changes = [];
        $suffix = '(' . $usersId . ')';
        $replace = static function (string $value) use ($oldName, $newName, $suffix): string {
            if ($oldName === '' || !str_ends_with($oldName, $suffix)) {
                return $value;
            }

            return str_replace($oldName, $newName, $value);
        };
        $author = (string) ($row['user_name'] ?? '');
        $newAuthor = $replace($author);
        if ($newAuthor === $author && preg_match('/^[^()]+ \(' . $usersId . '\)$/u', $author) === 1) {
            $newAuthor = $newName;
        }
        if ($newAuthor !== $author) {
            $changes['user_name'] = $newAuthor;
        }
        foreach (['old_value', 'new_value'] as $field) {
            $value = (string) ($row[$field] ?? '');
            $rewritten = $replace($value);
            if ($rewritten !== $value) {
                $changes[$field] = $rewritten;
            }
        }

        return $changes;
    }

    /**
     * Empreinte d'un aperçu : la personne, son nom actuel et le nombre d'éléments de chaque
     * opération. Ordre des clés indifférent.
     *
     * @param array<string, int> $counts opération => nombre d'éléments
     */
    public static function fingerprint(int $usersId, string $currentName, array $counts): string
    {
        ksort($counts);

        return hash('sha256', (string) json_encode([$usersId, $currentName, $counts]));
    }

    /** Comparaison à temps constant de l'empreinte envoyée et de celle recalculée. */
    public static function sameFingerprint(mixed $posted, string $expected): bool
    {
        return is_string($posted) && $posted !== '' && hash_equals($expected, $posted);
    }

    /**
     * Ligne de l'export du droit d'accès pour la fiche : seulement les champs autorisés.
     *
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    public static function exportedAccount(array $account): array
    {
        $out = [];
        foreach (self::EXPORTED_ACCOUNT_FIELDS as $field) {
            if (array_key_exists($field, $account)) {
                $out[$field] = $account[$field];
            }
        }

        return $out;
    }

    /**
     * Colonnes d'une table qui désignent un utilisateur GLPI (users_id, users_id_xxx).
     *
     * @param list<string> $fields
     * @return list<string>
     */
    public static function userColumns(array $fields): array
    {
        return array_values(array_filter(
            $fields,
            static fn(string $field): bool => $field === 'users_id' || str_starts_with($field, 'users_id_')
        ));
    }
}
