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

use ProfileRight;

/**
 * Issue #1600 : GLPI ne lit les droits du profil qu'à la connexion (ou au changement de profil). Un
 * droit du plugin créé par une mise à jour, ou modifié par l'administrateur, n'entrait dans la session
 * qu'à la reconnexion. Les droits du plugin du profil actif sont relus en base :
 * - tout de suite, si un droit connu du plugin (rubrique, norme) manque à la session ;
 * - sinon au plus une fois toutes les 5 minutes par session.
 *
 * Seule la valeur réglée par l'administrateur est reprise : un droit retiré disparaît de la session
 * comme un droit ajouté y apparaît. Les droits de GLPI et des autres plugins ne sont pas touchés.
 */
final class SessionRightsRefresh
{
    /** Délai entre deux relectures, en secondes. */
    public const DELAY = 300;

    /** Clé de session de l'heure de la dernière relecture. */
    public const SESSION_KEY = 'plugin_grcmanager_rights_read_at';

    private const PREFIX = 'plugin_grcmanager';

    public static function apply(?int $now = null): void
    {
        $profile = $_SESSION['glpiactiveprofile'] ?? null;
        if (!is_array($profile) || (int) ($profile['id'] ?? 0) <= 0) {
            return;
        }
        $now ??= time();
        $known = [...SectionRights::names(), ...StandardRights::names()];
        $missing = array_diff($known, array_keys($profile));
        $readAt = (int) ($_SESSION[self::SESSION_KEY] ?? 0);
        if ($missing === [] && $now - $readAt < self::DELAY) {
            return;
        }

        $stored = array_filter(
            ProfileRight::getProfileRights((int) $profile['id']),
            static fn (string $name): bool => str_starts_with($name, self::PREFIX),
            ARRAY_FILTER_USE_KEY
        );
        $current = array_filter(
            $profile,
            static fn ($name): bool => is_string($name) && str_starts_with($name, self::PREFIX),
            ARRAY_FILTER_USE_KEY
        );
        // Droit absent en base : aucun accès (0), pour ne pas relire à chaque requête.
        foreach (array_keys($current + $stored + array_fill_keys($known, 0)) as $name) {
            $_SESSION['glpiactiveprofile'][$name] = (int) ($stored[$name] ?? 0);
        }
        $_SESSION[self::SESSION_KEY] = $now;
    }
}
