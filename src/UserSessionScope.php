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

namespace GlpiPlugin\Grcmanager;

use Profile;
use Session;
use User;

/**
 * Issue #877 : lecture « comme la personne » pour son récapitulatif, envoyé par une tâche
 * automatique où GLPI accorde tous les droits. Pour chacun des profils de la personne, la session
 * reçoit ce profil, toutes ses entités et la langue de la personne, puis le traitement est appelé :
 * les sources de « Mon espace GRC » appliquent alors les droits et les entités de cette personne,
 * et les textes sont dans sa langue. La session d'origine (et sa langue) est toujours rétablie.
 *
 * eachProfile() est en lecture seule : aucune écriture n'est faite sous l'identité de la personne.
 * firstProfile() (issue #2013) sert à la génération planifiée du dossier de preuves.
 */
final class UserSessionScope
{
    /**
     * @template T
     * @param callable(): T $callback
     * @return list<T> un résultat par profil utilisable (aucun si le compte est introuvable)
     */
    public static function eachProfile(int $usersId, callable $callback): array
    {
        $results = [];
        self::within($usersId, static function (array $profileIds) use ($callback, &$results): void {
            foreach ($profileIds as $profilesId) {
                if (self::activate($profilesId)) {
                    $results[] = $callback();
                }
            }
        });

        return $results;
    }

    /**
     * Issue #2013 : traitement fait avec un seul profil de la personne, comme si elle s'était connectée :
     * son profil par défaut s'il convient, sinon le premier qui convient. Les droits de plusieurs profils
     * ne s'additionnent jamais. Contrairement à eachProfile(), le traitement peut écrire : ce qu'il crée
     * a cette personne pour auteur.
     *
     * @template T
     * @param callable(): bool $accepts le profil actif permet-il ce traitement ?
     * @param callable(): T $callback
     * @return T|null null si aucun profil ne convient, ou si le compte est introuvable
     */
    public static function firstProfile(int $usersId, callable $accepts, callable $callback): mixed
    {
        $result = null;
        self::within(
            $usersId,
            static function (array $profileIds, User $user) use ($accepts, $callback, &$result): void {
                $default = (int) ($user->fields['profiles_id'] ?? 0);
                usort(
                    $profileIds,
                    static fn (int $a, int $b): int => [$a !== $default, $a] <=> [$b !== $default, $b]
                );
                foreach ($profileIds as $profilesId) {
                    if (self::activate($profilesId) && $accepts()) {
                        $result = $callback();

                        return;
                    }
                }
            }
        );

        return $result;
    }

    /** Compte avec lequel la personne pourrait se connecter aujourd'hui. */
    public static function isUsable(int $usersId, ?string $now = null): bool
    {
        $user = new User();
        if ($usersId <= 0 || !$user->getFromDB($usersId)) {
            return false;
        }
        $now ??= date('Y-m-d H:i:s');
        $begin = (string) ($user->fields['begin_date'] ?? '');
        $end = (string) ($user->fields['end_date'] ?? '');

        return !empty($user->fields['is_active'])
            && empty($user->fields['is_deleted'])
            && ($begin === '' || $begin <= $now)
            && ($end === '' || $end > $now);
    }

    /**
     * @param callable(list<int>, User): void $callback reçoit les profils de la personne
     */
    private static function within(int $usersId, callable $callback): void
    {
        $user = new User();
        if ($usersId <= 0 || !$user->getFromDB($usersId)) {
            return;
        }
        $saved = $_SESSION;
        $savedLanguage = (string) ($_SESSION['glpilanguage'] ?? '');
        $language = (string) ($user->fields['language'] ?: ($GLOBALS['CFG_GLPI']['language'] ?? ''));
        try {
            // Sans ces clés, GLPI ne considère plus la session comme celle d'une tâche automatique,
            // qui a tous les droits.
            unset(
                $_SESSION['glpicronuserrunning'],
                $_SESSION['glpiinventoryuserrunning'],
                $_SESSION['glpiactiveprofile'],
                $_SESSION['glpiactiveentities'],
                $_SESSION['glpigroups']
            );
            $_SESSION['glpiID'] = $usersId;
            $_SESSION['glpiname'] = (string) $user->fields['name'];
            $_SESSION['glpidefault_entity'] = (int) $user->fields['entities_id'];
            if ($language !== '' && $language !== $savedLanguage) {
                $_SESSION['glpilanguage'] = $language;
                Session::loadLanguage($language);
            }
            Session::initEntityProfiles($usersId);
            $callback(array_map('intval', array_keys($_SESSION['glpiprofiles'] ?? [])), $user);
        } finally {
            $_SESSION = $saved;
            if ($language !== '' && $language !== $savedLanguage) {
                Session::loadLanguage($savedLanguage);
            }
        }
    }

    /**
     * Profil actif et toutes ses entités, comme Session::changeProfile(), sans le crochet de
     * changement de profil des autres plugins.
     */
    private static function activate(int $profilesId): bool
    {
        $entities = $_SESSION['glpiprofiles'][$profilesId]['entities'] ?? [];
        $profile = new Profile();
        if ($entities === [] || !$profile->getFromDB($profilesId)) {
            return false;
        }
        $profile->cleanProfile();
        $_SESSION['glpiactiveprofile'] = ['entities' => $entities] + $profile->fields;
        $_SESSION['glpiactiveentities'] = [];

        return (bool) Session::changeActiveEntities('all');
    }
}
