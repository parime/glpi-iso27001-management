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

use Auth;
use ReflectionMethod;
use Session;
use User;

/**
 * Issue #876 : session GLPI de l'utilisateur d'un jeton MCP, le temps d'une requête.
 *
 * Le point d'entrée est déclaré « sans état » (SessionManager::registerPluginStatelessPath, comme
 * l'API de GLPI) : aucun cookie n'est lu ni envoyé. La session est ouverte par Session::init(),
 * exactement comme une connexion à l'interface : compte actif, non supprimé, dans ses dates de
 * validité ; profil par défaut, entités et droits de l'utilisateur chargés par GLPI. Sous GLPI 12,
 * la session est temporaire (rien n'est écrit) ; sous GLPI 11, la session PHP ouverte pour
 * l'occasion est détruite à la fin de la requête.
 */
final class McpSession
{
    private static bool $started = false;

    public static function open(int $usersId): bool
    {
        $user = new User();
        if ($usersId <= 0 || !$user->getFromDB($usersId)) {
            return false;
        }
        $auth = new Auth();
        $auth->auth_succeded = true;
        $auth->user = $user;
        $temporary = (new ReflectionMethod(Session::class, 'init'))->getNumberOfParameters() > 1;
        if ($temporary) {
            // GLPI 12 : second paramètre « session temporaire », absent de GLPI 11 (branche ci-dessous).
            // @phpstan-ignore arguments.count
            Session::init($auth, true);
        } else {
            // GLPI 11 : Session::init() détruit et régénère la session PHP ; elle doit exister. Sans
            // cookie (session.use_cookies = 0 pour une ressource sans état), elle n'est jamais
            // réutilisée et elle est détruite par close().
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            self::$started = true;
            Session::init($auth);
        }
        // Session::init() a déjà choisi le profil par défaut de l'utilisateur (sinon le premier) et
        // chargé ses entités ; un compte refusé laisse auth_succeded à faux.
        if (!$auth->auth_succeded || (int) Session::getLoginUserID() !== $usersId) {
            return false;
        }
        EntityPerimeter::reset();

        return isset($_SESSION['glpiactiveprofile']);
    }

    public static function close(): void
    {
        if (self::$started && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
        self::$started = false;
    }
}
