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

use Auth;
use Config;
use User;
use UserEmail;

/**
 * Issue #1824 : anonymisation d'un compte GLPI (droit à l'effacement, RGPD article 17).
 *
 * Le cœur de GLPI 11 et 12 ne sait que supprimer le compte (l'historique des tickets et du parc perd
 * son acteur) ou le désactiver (tout est gardé). Son « anonymisation » (Entité > Assistance) ne fait
 * que masquer le nom des techniciens dans l'interface simplifiée : rien n'est effacé. Ici, les liens
 * restent intacts (tickets, matériel, statistiques) et seul le contenu personnel change :
 * - fiche : identifiant remplacé selon le modèle réglé, nom remplacé par un libellé neutre, prénom,
 *   coordonnées, photo, lien à l'annuaire et secrets de connexion vidés, compte désactivé ;
 * - adresses de courriel du compte supprimées ;
 * - adresses de courriel saisies pour la personne comme acteur d'un ticket, d'un problème ou d'un
 *   changement vidées ;
 * - historique de GLPI : l'identifiant et les noms de la personne, actuels et passés, remplacés dans l'auteur
 *   et les valeurs ; valeurs de l'historique de sa propre fiche vidées ;
 * - journal des événements : l'identifiant remplacé dans les phrases que GLPI écrit lui-même.
 *
 * Rien d'autre n'est touché : les éléments gardés (tickets et leur texte, documents, matériel,
 * enregistrements du plugin, preuves) sont listés dans l'aperçu avec la raison. plan() est en lecture
 * seule ; execute() refait le plan et refuse si son empreinte diffère de celle de l'aperçu confirmé.
 */
final class PersonalDataEraser
{
    public const CONFIG_CONTEXT = 'plugin:grcmanager';

    public const PATTERN_KEY = 'gdpr_anonymization_pattern';

    public const OP_ACCOUNT = 'account';

    public const OP_EMAILS = 'emails';

    public const OP_ACTOR_EMAILS = 'actor_emails';

    public const OP_ACCOUNT_HISTORY = 'account_history';

    public const OP_HISTORY_NAMES = 'history_names';

    public const OP_EVENTS = 'events';

    /** Options de recherche de GLPI dans l'historique d'un compte : identifiant, nom de famille, prénom. */
    private const NAME_OPTIONS = ['logins' => 1, 'realnames' => 34, 'firstnames' => 9];

    /** Tables des acteurs des tickets, problèmes et changements. */
    private const ACTOR_TABLES = ['glpi_tickets_users', 'glpi_problems_users', 'glpi_changes_users'];

    public static function pattern(): string
    {
        $values = Config::getConfigurationValues(self::CONFIG_CONTEXT, [self::PATTERN_KEY]);

        return PersonalDataErasureRules::normalizePattern($values[self::PATTERN_KEY] ?? '');
    }

    /** @return bool vrai si le modèle a changé ; faux s'il est invalide ou identique */
    public static function savePattern(mixed $pattern): bool
    {
        if (!PersonalDataErasureRules::isValidPattern($pattern)) {
            return false;
        }
        $pattern = trim((string) $pattern);
        if ($pattern === self::pattern()) {
            return false;
        }
        Config::setConfigurationValues(self::CONFIG_CONTEXT, [self::PATTERN_KEY => $pattern]);

        return true;
    }

    public static function anonymizedLabel(): string
    {
        return __('Anonymized user', 'grcmanager');
    }

    /**
     * Aperçu : opérations avec leur nombre d'éléments et le détail des champs de la fiche, et
     * l'empreinte à confirmer. Lecture seule.
     *
     * @return array{users_id: int, found: bool, login: string, ldap: bool,
     *     operations: list<array{key: string, label: string, count: int, details: list<string>}>,
     *     fingerprint: string, total: int}
     */
    public static function plan(int $usersId): array
    {
        global $DB;

        $account = $DB->request(['FROM' => 'glpi_users', 'WHERE' => ['id' => $usersId]])->current();
        if (!is_array($account) || $usersId <= 0) {
            return [
                'users_id' => $usersId, 'found' => false, 'login' => '', 'ldap' => false, 'operations' => [],
                'fingerprint' => '', 'total' => 0,
            ];
        }
        $login = PersonalDataErasureRules::login(self::pattern(), $usersId);
        $accountChanges = PersonalDataErasureRules::accountChanges($account, $login, self::anonymizedLabel());
        $oldName = User::getNameForLog($usersId);
        $identity = self::identity($account, $login);
        $operations = [
            [
                'key'     => self::OP_ACCOUNT,
                'label'   => __(
                    'Account: login replaced, name replaced by a neutral label, personal fields emptied, '
                        . 'account disabled',
                    'grcmanager'
                ),
                'count'   => count($accountChanges),
                'details' => array_values(array_unique(
                    array_map([self::class, 'fieldLabel'], array_keys($accountChanges))
                )),
            ],
            [
                'key'     => self::OP_EMAILS,
                'label'   => __('Email addresses of the account deleted', 'grcmanager'),
                'count'   => countElementsInTable('glpi_useremails', ['users_id' => $usersId]),
                'details' => [],
            ],
            [
                'key'     => self::OP_ACTOR_EMAILS,
                'label'   => __(
                    'Email addresses entered for the person on tickets, problems and changes emptied',
                    'grcmanager'
                ),
                'count'   => self::actorEmailCount($usersId),
                'details' => [],
            ],
            [
                'key'     => self::OP_ACCOUNT_HISTORY,
                'label'   => __(
                    'History of the account: old and new values emptied (dates and fields changed are kept)',
                    'grcmanager'
                ),
                'count'   => countElementsInTable('glpi_logs', self::accountHistoryCriteria($usersId)),
                'details' => [],
            ],
            [
                'key'     => self::OP_HISTORY_NAMES,
                'label'   => __(
                    'History of GLPI: login, current and former names of the person replaced by the neutral label',
                    'grcmanager'
                ),
                'count'   => count(self::historyRewrites($usersId, $identity)),
                'details' => [],
            ],
            [
                'key'     => self::OP_EVENTS,
                'label'   => __(
                    'Event log of GLPI: login replaced in the sentences written by GLPI, in English or in your '
                        . 'language. Not changed: sentences in another language or written by a plugin, and the log '
                        . 'files of the server',
                    'grcmanager'
                ),
                'count'   => count(self::eventRewrites($usersId, $identity, $login)),
                'details' => [],
            ],
        ];
        $counts = [];
        $total = 0;
        foreach ($operations as $operation) {
            $counts[$operation['key']] = $operation['count'];
            $total += $operation['count'];
        }

        return [
            'users_id'    => $usersId,
            'found'       => true,
            'login'       => $login,
            'ldap'        => (int) ($account['authtype'] ?? Auth::DB_GLPI) !== Auth::DB_GLPI,
            'operations'  => $operations,
            'fingerprint' => PersonalDataErasureRules::fingerprint($usersId, $oldName, $counts),
            'total'       => $total,
        ];
    }

    /**
     * Exécute le plan s'il est identique à l'aperçu confirmé (même empreinte). L'appelant a vérifié
     * les droits, le jeton CSRF et la confirmation explicite.
     *
     * @return array{done: bool, reason: string, counts: array<string, int>}
     */
    public static function execute(int $usersId, string $fingerprint): array
    {
        global $DB;

        $plan = self::plan($usersId);
        if (!$plan['found'] || !PersonalDataErasureRules::sameFingerprint($fingerprint, $plan['fingerprint'])) {
            return ['done' => false, 'reason' => 'changed', 'counts' => []];
        }
        $account = $DB->request(['FROM' => 'glpi_users', 'WHERE' => ['id' => $usersId]])->current();
        $changes = PersonalDataErasureRules::accountChanges((array) $account, $plan['login'], self::anonymizedLabel());
        // Lus avant de vider l'historique de la fiche, qui contient les anciens noms.
        $identity = self::identity((array) $account, $plan['login']);
        $rewrites = self::historyRewrites($usersId, $identity);
        $events = self::eventRewrites($usersId, $identity, $plan['login']);
        $counts = [];
        foreach ($plan['operations'] as $operation) {
            $counts[$operation['key']] = $operation['count'];
        }

        $DB->beginTransaction();
        try {
            if ($changes !== []) {
                $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
                $DB->update('glpi_users', $changes + ['date_mod' => $now], ['id' => $usersId]);
            }
            self::deleteEmails($usersId);
            foreach (self::ACTOR_TABLES as $table) {
                if ($DB->tableExists($table)) {
                    $DB->update($table, ['alternative_email' => ''], self::actorEmailCriteria($usersId));
                }
            }
            foreach ($rewrites as $logId => $fields) {
                $DB->update('glpi_logs', $fields, ['id' => $logId]);
            }
            foreach ($events as $eventId => $message) {
                $DB->update('glpi_events', ['message' => $message], ['id' => $eventId]);
            }
            if ($counts[self::OP_ACCOUNT_HISTORY] > 0) {
                $DB->update(
                    'glpi_logs',
                    ['old_value' => '', 'new_value' => ''],
                    self::accountHistoryCriteria($usersId)
                );
            }
            $DB->commit();
        } catch (\Throwable $e) {
            $DB->rollBack();

            return ['done' => false, 'reason' => 'error', 'counts' => []];
        }
        // Photo : le fichier aussi, une fois la fiche enregistrée.
        if (array_key_exists('picture', $changes) && !empty($account['picture'])) {
            User::dropPictureFiles((string) $account['picture']);
        }

        return ['done' => true, 'reason' => '', 'counts' => $counts];
    }

    /** Adresses du compte, par l'objet de GLPI ; sans historique, qui recopierait l'adresse effacée. */
    private static function deleteEmails(int $usersId): void
    {
        global $DB;

        $ids = array_column(iterator_to_array($DB->request([
            'SELECT' => ['id'], 'FROM' => UserEmail::getTable(), 'WHERE' => ['users_id' => $usersId],
        ]), false), 'id');
        foreach ($ids as $id) {
            if (!(new UserEmail())->delete(['id' => (int) $id], true, false)) {
                throw new \RuntimeException('user email');
            }
        }
    }

    /**
     * Identifiants et noms de la personne, actuels et passés, lus dans sa fiche, dans l'historique de sa fiche
     * et parmi les auteurs de l'historique.
     *
     * @param array<string, mixed> $account ligne de glpi_users
     * @return array{logins: list<string>, names: list<string>}
     */
    private static function identity(array $account, string $newLogin): array
    {
        global $DB;

        $usersId = (int) $account['id'];
        $values = [
            'logins'     => [(string) ($account['name'] ?? '')],
            'realnames'  => [(string) ($account['realname'] ?? '')],
            'firstnames' => [(string) ($account['firstname'] ?? '')],
        ];
        $fields = array_flip(self::NAME_OPTIONS);
        foreach (
            $DB->request([
                'SELECT' => ['id_search_option', 'old_value', 'new_value'],
                'FROM'   => 'glpi_logs',
                'WHERE'  => [
                    'itemtype' => User::class, 'items_id' => $usersId,
                    'id_search_option' => array_values(self::NAME_OPTIONS),
                ],
            ]) as $row
        ) {
            $field = $fields[(int) $row['id_search_option']];
            $values[$field][] = (string) $row['old_value'];
            $values[$field][] = (string) $row['new_value'];
        }
        $authors = [];
        foreach (
            $DB->request([
                'SELECT' => ['user_name'], 'DISTINCT' => true, 'FROM' => 'glpi_logs',
                'WHERE'  => ['user_name' => ['LIKE', '%(' . $usersId . ')']],
            ]) as $row
        ) {
            $authors[] = PersonalDataErasureRules::authorName((string) $row['user_name'], $usersId);
        }
        $neutral = [$newLogin, self::anonymizedLabel()];
        $clean = static fn (array $list): array => array_values(array_diff(
            array_unique(array_filter(array_map('trim', $list), static fn (string $value): bool => $value !== '')),
            $neutral
        ));

        return [
            'logins' => $clean($values['logins']),
            'names'  => PersonalDataErasureRules::knownNames(
                $clean($values['logins']),
                $clean($values['realnames']),
                $clean($values['firstnames']),
                $authors,
                $neutral
            ),
        ];
    }

    /**
     * Messages du journal des événements à réécrire : seulement les phrases que GLPI écrit lui-même.
     *
     * @param array{logins: list<string>, names: list<string>} $identity
     * @return array<int, string> id => message
     */
    private static function eventRewrites(int $usersId, array $identity, string $newLogin): array
    {
        global $DB;

        $criteria = [['message' => ['LIKE', '%(' . $usersId . ')%']]];
        foreach ($identity['logins'] as $login) {
            $criteria[] = ['message' => ['LIKE', '%' . addcslashes($login, '%_\\') . '%']];
        }
        $newName = sprintf(__('%1$s (%2$s)'), self::anonymizedLabel(), $usersId);
        $replace = static fn (string $value): string => PersonalDataErasureRules::replaceEventArgument(
            $value,
            $identity['logins'],
            $identity['names'],
            $newLogin,
            $newName,
            $usersId
        );
        $translate = static fn (string $sentence): string => (string) __($sentence);
        $patterns = [
            0 => GlpiEventSentences::patterns($translate, false),
            1 => GlpiEventSentences::patterns($translate, true),
        ];
        $rewrites = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'type', 'items_id', 'message'], 'FROM' => 'glpi_events',
                'WHERE'  => ['OR' => $criteria],
            ]) as $row
        ) {
            $own = $row['type'] === 'users' && (int) $row['items_id'] === $usersId ? 1 : 0;
            $message = GlpiEventSentences::rewrite((string) $row['message'], $patterns[$own], $replace);
            if ($message !== (string) $row['message']) {
                $rewrites[(int) $row['id']] = $message;
            }
        }

        return $rewrites;
    }

    /**
     * Lignes de l'historique à réécrire (l'historique de la fiche compris : son auteur peut être la
     * personne ; ses valeurs sont ensuite vidées).
     *
     * @param array{logins: list<string>, names: list<string>} $identity
     * @return array<int, array<string, string>> id => champs modifiés
     */
    private static function historyRewrites(int $usersId, array $identity): array
    {
        global $DB;

        $newName = sprintf(__('%1$s (%2$s)'), self::anonymizedLabel(), $usersId);
        $marker = '%(' . $usersId . ')%';
        $rewrites = [];
        foreach (
            $DB->request([
                'SELECT' => ['id', 'user_name', 'old_value', 'new_value', 'itemtype_link'],
                'FROM'   => 'glpi_logs',
                'WHERE'  => [
                    'OR' => [
                        'user_name' => ['LIKE', $marker],
                        'old_value' => ['LIKE', $marker],
                        'new_value' => ['LIKE', $marker],
                    ],
                ],
            ]) as $row
        ) {
            $fields = PersonalDataErasureRules::rewriteLogRow($row, $identity['names'], $newName, $usersId);
            if ($fields !== []) {
                $rewrites[(int) $row['id']] = $fields;
            }
        }

        return $rewrites;
    }

    /** @return array<string, mixed> */
    private static function accountHistoryCriteria(int $usersId): array
    {
        return [
            'itemtype' => User::class,
            'items_id' => $usersId,
            'OR'       => [['old_value' => ['<>', '']], ['new_value' => ['<>', '']]],
        ];
    }

    /** @return array<string, mixed> */
    private static function actorEmailCriteria(int $usersId): array
    {
        return ['users_id' => $usersId, 'alternative_email' => ['<>', ''], 'NOT' => ['alternative_email' => null]];
    }

    private static function actorEmailCount(int $usersId): int
    {
        global $DB;

        $count = 0;
        foreach (self::ACTOR_TABLES as $table) {
            if ($DB->tableExists($table)) {
                $count += countElementsInTable($table, self::actorEmailCriteria($usersId));
            }
        }

        return $count;
    }

    /** Libellé d'un champ de la fiche vidé ou remplacé. */
    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'name'                => __('Login'),
            'realname'            => __('Surname'),
            'firstname'           => __('First name'),
            'middlename', 'nickname' => __('Other names', 'grcmanager'),
            'phone'               => __('Phone'),
            'phone2'              => __('Phone 2'),
            'mobile'              => __('Mobile phone'),
            'registration_number' => __('Administrative number'),
            'comment'             => __('Comments'),
            'picture'             => __('Picture'),
            'user_dn', 'user_dn_hash', 'sync_field' => __('Link to the directory (LDAP)', 'grcmanager'),
            'is_active'           => __('Active'),
            default               => __(
                'Connection secrets (password, tokens, two-factor authentication)',
                'grcmanager'
            ),
        };
    }
}
