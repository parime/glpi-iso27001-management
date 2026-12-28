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
     * Noms sous lesquels GLPI a pu écrire la personne : identifiants, noms de famille seuls ou avec un prénom,
     * dans les deux ordres, actuels et passés, et noms déjà vus comme auteur. Les plus longs d'abord.
     *
     * @param list<string> $logins
     * @param list<string> $realnames
     * @param list<string> $firstnames
     * @param list<string> $authors
     * @param list<string> $neutral valeurs de l'anonymisation, jamais remplacées
     * @return list<string>
     */
    public static function knownNames(
        array $logins,
        array $realnames,
        array $firstnames,
        array $authors,
        array $neutral
    ): array {
        $names = array_merge($logins, $realnames, $authors);
        foreach ($realnames as $realname) {
            foreach ($firstnames as $firstname) {
                $names[] = "$realname $firstname";
                $names[] = "$firstname $realname";
            }
        }
        $names = array_values(array_unique(array_filter(
            array_map('trim', $names),
            static fn (string $name): bool => $name !== '' && !in_array($name, $neutral, true)
        )));
        usort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $names;
    }

    /** Nom d'un auteur de l'historique, sans son numéro ; vide si l'auteur n'est pas cette seule personne. */
    public static function authorName(string $author, int $usersId): string
    {
        return preg_match('/^([^()]+) \(' . $usersId . '\)$/u', $author, $match) === 1 ? $match[1] : '';
    }

    /**
     * Réécriture d'une ligne de l'historique de GLPI (glpi_logs) : la personne, telle que GLPI l'écrit
     * (« nom (id) »), est remplacée dans l'auteur et dans les valeurs, sous son nom actuel, un ancien nom ou
     * son identifiant ; un auteur qui n'est que cette personne sous un autre nom est remplacé en entier.
     * Un auteur qui nomme aussi quelqu'un d'autre (prise d'identité) garde l'autre nom. Une valeur qui n'est
     * pas de la forme « nom (id) », ou qui désigne un autre type d'objet, n'est jamais modifiée.
     *
     * @param array{user_name?: mixed, old_value?: mixed, new_value?: mixed, itemtype_link?: mixed} $row
     * @param list<string> $names knownNames()
     * @return array<string, string> champs modifiés seulement
     */
    public static function rewriteLogRow(array $row, array $names, string $newName, int $usersId): array
    {
        $changes = [];
        $author = (string) ($row['user_name'] ?? '');
        $newAuthor = self::authorName($author, $usersId) !== ''
            ? $newName : self::replaceName($author, $names, $newName, $usersId, true);
        if ($newAuthor !== $author) {
            $changes['user_name'] = $newAuthor;
        }
        $linked = (string) ($row['itemtype_link'] ?? '');
        if ($linked !== '' && !str_contains($linked, 'User')) {
            return $changes;
        }
        foreach (['old_value', 'new_value'] as $field) {
            $value = (string) ($row[$field] ?? '');
            $rewritten = self::replaceName($value, $names, $newName, $usersId, false);
            if ($rewritten !== $value) {
                $changes[$field] = $rewritten;
            }
        }

        return $changes;
    }

    /**
     * Remplace « nom (id) » en début de texte ou après une ponctuation. « Saint Paul (7) » n'est donc pas
     * « Paul (7) ». Dans un champ qui ne contient que des personnes, un mot peut précéder le nom.
     *
     * @param list<string> $names
     */
    public static function replaceName(
        string $value,
        array $names,
        string $newName,
        int $usersId,
        bool $onlyPeople
    ): string {
        if ($names === [] || !str_contains($value, '(' . $usersId . ')')) {
            return $value;
        }
        $before = $onlyPeople ? '(^|[^\p{L}\p{N}_.@-])' : '(^|[:;,>(\[]\s*)';
        $quoted = implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $names));

        return preg_replace_callback(
            '/' . $before . '(?:' . $quoted . ') \(' . $usersId . '\)/u',
            static fn (array $match): string => $match[1] . $newName,
            $value
        ) ?? $value;
    }

    /**
     * Remplace un argument d'une phrase du journal des événements s'il est l'identifiant de la personne, sans
     * tenir compte des majuscules, ou son nom suivi de son numéro.
     *
     * @param list<string> $logins
     * @param list<string> $names
     */
    public static function replaceEventArgument(
        string $value,
        array $logins,
        array $names,
        string $newLogin,
        string $newName,
        int $usersId
    ): string {
        return in_array(mb_strtolower($value), array_map(mb_strtolower(...), $logins), true)
            ? $newLogin : self::replaceName($value, $names, $newName, $usersId, false);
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
