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

namespace GlpiPlugin\Grcmanager\Compat;

/**
 * Issue #1907 : GLPI 12 demande de ressaisir le mot de passe, toutes les 15 minutes, avant de lire ou de
 * modifier un compte ; en attendant, User::can() répond non. GLPI 11 n'a pas ces méthodes : rien ne change.
 */
final class ReAuthentication
{
    /** @param class-string $itemtype */
    public static function isNeeded(string $itemtype): bool
    {
        $method = [$itemtype, 'isUserReauthenticationNeeded'];

        return is_callable($method) && $method() === true;
    }

    /**
     * Le droit est-il donné, mot de passe à ressaisir ou non ? Pour afficher un nom, un lien ou un bouton ;
     * avant d'écrire, check() puis le contrôle habituel, can().
     *
     * @param object                    $item  objet de GLPI (CommonDBTM)
     * @param array<string, mixed>|null $input création : valeurs du nouvel élément
     */
    public static function allows(object $item, int $id, int $right, ?array $input = null): bool
    {
        $method = [$item, 'can'];
        $needed = null;
        // GLPI 12 répond dans le quatrième paramètre ; GLPI 11 ne l'a pas et l'ignore.
        $allowed = is_callable($method) && call_user_func_array($method, [$id, $right, &$input, &$needed]) === true;

        return $allowed || self::isTrue($needed);
    }

    /** Valeur écrite par référence, que l'analyse statique ne suit pas. */
    private static function isTrue(mixed $value): bool
    {
        return $value === true;
    }

    /**
     * Envoie vers la page de GLPI si besoin. GLPI rejoue ensuite la même requête, formulaire compris : à
     * appeler avant toute lecture ou écriture, pour que la première requête n'ait rien fait.
     *
     * @param class-string $itemtype
     */
    public static function check(string $itemtype): void
    {
        $method = [$itemtype, 'checkReAuthenticationOrRedirect'];
        if (is_callable($method)) {
            $method();
        }
    }
}
