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

namespace GlpiPlugin\Grcmanager\Services\Settings;

/**
 * Réglages d'un connecteur qui gardent un secret (clés SECURED) : chaque secret déclare la
 * destination à laquelle il est envoyé, pour le contrôle commun (SecretBinding). La classe est
 * aussi citée dans SecretBinding::CONNECTORS.
 *
 * @phpstan-type Destination array{keys: list<string>, address: \Closure(array<string, string>): string,
 *     tls?: string}
 */
interface HasSecretDestinations
{
    /**
     * Pour chaque clé de SECURED :
     * - keys : réglages qui déterminent la destination (adresse, région...) ; vide si elle est fixe ;
     * - address : adresse appelée d'après ces réglages (« https://serveur:port »), '' si aucune ;
     * - tls : réglage qui coupe la vérification du certificat quand il vaut « 0 », s'il existe.
     *
     * @return array<string, Destination>
     */
    public static function secretDestinations(): array;
}
