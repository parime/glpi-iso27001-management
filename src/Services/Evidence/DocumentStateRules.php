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

namespace GlpiPlugin\Grcmanager\Services\Evidence;

use GlpiPlugin\Grcmanager\Services\Cve\SafeUrl;

/**
 * Issue #2056 : état d'un document GLPI proposé à la lecture, sans accès à GLPI ni au disque.
 *
 * Un document GLPI porte un fichier (`filepath`), une adresse web (`link`), les deux ou aucun. Le fichier
 * passe d'abord ; sans lui, l'adresse n'est retenue que si elle est en http(s).
 */
final class DocumentStateRules
{
    public const FILE = 'file';
    public const LINK = 'link';
    public const MISSING = 'missing';

    public static function state(bool $fileExists, string $link): string
    {
        if ($fileExists) {
            return self::FILE;
        }

        return self::webLink($link) !== '' ? self::LINK : self::MISSING;
    }

    /** Adresse http(s) utilisable, ou chaîne vide. */
    public static function webLink(string $link): string
    {
        $link = trim($link);
        // Caractères invisibles ou de sens d'écriture : ils fausseraient l'hôte montré à la personne.
        if (preg_match('/[\p{C}\p{Z}]/u', $link) !== 0) {
            return '';
        }

        return SafeUrl::isWebUrl($link) ? $link : '';
    }

    /** Hôte montré à côté du lien ; celui qui suit « @ », jamais le nom de compte placé devant. */
    public static function host(string $link): string
    {
        return strtolower((string) parse_url(self::webLink($link), PHP_URL_HOST));
    }

    /** Chemin relatif utilisable : ni vide, ni remontant dans l'arborescence. */
    public static function relativePath(string $filepath): string
    {
        return str_contains($filepath, '..') ? '' : $filepath;
    }
}
