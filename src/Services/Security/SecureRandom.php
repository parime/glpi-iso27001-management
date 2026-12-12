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

namespace GlpiPlugin\Grcmanager\Services\Security;

/**
 * Issue #1498 (Sonar php:S2245) : valeurs aléatoires tirées du générateur cryptographique de PHP
 * (random_int(), random_bytes()), jamais de mt_rand() ni de uniqid().
 *
 * Un suffixe d'identifiant HTML n'est pas un secret, mais un nom de fichier temporaire prévisible
 * permettrait d'écraser ou de deviner le fichier d'un autre envoi : les deux passent par ici pour
 * qu'aucun générateur prévisible ne reste dans le code.
 */
final class SecureRandom
{
    /** Longueur en octets du préfixe d'un fichier temporaire (32 caractères hexadécimaux). */
    public const UPLOAD_PREFIX_BYTES = 16;

    /**
     * Suffixe des identifiants HTML d'un formulaire (paramètre « rand » des listes déroulantes de
     * GLPI), dans la même plage que mt_rand().
     */
    public static function domSuffix(): int
    {
        return random_int(1, mt_getrandmax());
    }

    /**
     * Préfixe unique d'un fichier déposé dans GLPI_TMP_DIR (retiré du nom affiché par
     * Document::add(), paramètre _prefix_filename) : imprévisible et sans caractère spécial.
     */
    public static function uploadPrefix(): string
    {
        return bin2hex(random_bytes(self::UPLOAD_PREFIX_BYTES));
    }
}
