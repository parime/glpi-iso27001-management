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

namespace GlpiPlugin\Grcmanager\Services\Cve;

/**
 * Issue #1338 : comparaison des versions de paquets Debian et Ubuntu, comme dpkg. PHP pur.
 *
 * Format et ordre définis par la politique Debian, section 5.6.12 « Version » :
 * https://www.debian.org/doc/debian-policy/ch-controlfields.html#version
 * - forme `[époque:]version_amont[-révision_debian]` ; l'époque est un entier (0 si absente) ;
 *   la révision suit le DERNIER tiret ; son absence équivaut à la révision « 0 » ;
 * - comparaison de l'époque (nombre), puis de la version amont, puis de la révision, chacune
 *   par alternance de parties non numériques (lettres avant les autres caractères, « ~ » avant
 *   tout, même la fin de la chaîne) et de parties numériques (comparées comme des nombres).
 *
 * L'algorithme suit verrevcmp() de dpkg (lib/dpkg/version.c,
 * https://git.dpkg.org/cgit/dpkg/dpkg.git/tree/lib/dpkg/version.c). Une chaîne qui n'est pas une
 * version Debian valide n'est jamais comparée : null, l'appelant garde alors la vulnérabilité.
 */
final class DpkgVersion
{
    /** Caractères permis par la politique dans la version amont et la révision. */
    private const UPSTREAM_PATTERN = '/^[0-9][A-Za-z0-9.+~:-]*$/';

    private const REVISION_PATTERN = '/^[A-Za-z0-9.+~]+$/';

    /**
     * @return array{epoch: int, upstream: string, revision: string}|null
     */
    public static function parse(string $version): ?array
    {
        $version = trim($version);
        if ($version === '' || strlen($version) > 200) {
            return null;
        }
        $epoch = 0;
        $colon = strpos($version, ':');
        if ($colon !== false) {
            $epochPart = substr($version, 0, $colon);
            if (preg_match('/^\d{1,9}$/', $epochPart) !== 1) {
                return null;
            }
            $epoch = (int) $epochPart;
            $version = substr($version, $colon + 1);
        }
        $revision = '0';
        $dash = strrpos($version, '-');
        if ($dash !== false) {
            $revision = substr($version, $dash + 1);
            $version = substr($version, 0, $dash);
            if (preg_match(self::REVISION_PATTERN, $revision) !== 1) {
                return null;
            }
        }
        // Un deux-points n'est permis dans la version amont qu'avec une époque.
        if (preg_match(self::UPSTREAM_PATTERN, $version) !== 1 || ($colon === false && str_contains($version, ':'))) {
            return null;
        }

        return ['epoch' => $epoch, 'upstream' => $version, 'revision' => $revision];
    }

    public static function isValid(string $version): bool
    {
        return self::parse($version) !== null;
    }

    /**
     * Version amont seule (sans époque ni révision), null si la version n'est pas valide.
     */
    public static function upstream(string $version): ?string
    {
        $parsed = self::parse($version);

        return $parsed === null ? null : $parsed['upstream'];
    }

    /**
     * Négatif si $a < $b, 0 si égales, positif si $a > $b ; null si l'une n'est pas valide.
     */
    public static function compare(string $a, string $b): ?int
    {
        $left = self::parse($a);
        $right = self::parse($b);
        if ($left === null || $right === null) {
            return null;
        }
        if ($left['epoch'] !== $right['epoch']) {
            return $left['epoch'] <=> $right['epoch'];
        }
        $upstream = self::verrevcmp($left['upstream'], $right['upstream']);

        return $upstream !== 0 ? $upstream : self::verrevcmp($left['revision'], $right['revision']);
    }

    /**
     * Poids d'un caractère dans une partie non numérique (order() de dpkg) : « ~ » avant la fin de
     * chaîne, la fin de chaîne et les chiffres à 0, les lettres avant les autres caractères.
     */
    private static function order(string $char): int
    {
        if ($char === '' || ctype_digit($char)) {
            return 0;
        }
        if (ctype_alpha($char)) {
            return ord($char);
        }

        return $char === '~' ? -1 : ord($char) + 256;
    }

    private static function verrevcmp(string $a, string $b): int
    {
        $i = 0;
        $j = 0;
        $lengthA = strlen($a);
        $lengthB = strlen($b);
        while ($i < $lengthA || $j < $lengthB) {
            $firstDiff = 0;
            while (
                ($i < $lengthA && !ctype_digit($a[$i]))
                || ($j < $lengthB && !ctype_digit($b[$j]))
            ) {
                $orderA = self::order($a[$i] ?? '');
                $orderB = self::order($b[$j] ?? '');
                if ($orderA !== $orderB) {
                    return $orderA <=> $orderB;
                }
                $i++;
                $j++;
            }
            while ($i < $lengthA && $a[$i] === '0') {
                $i++;
            }
            while ($j < $lengthB && $b[$j] === '0') {
                $j++;
            }
            while ($i < $lengthA && $j < $lengthB && ctype_digit($a[$i]) && ctype_digit($b[$j])) {
                if ($firstDiff === 0) {
                    $firstDiff = ord($a[$i]) <=> ord($b[$j]);
                }
                $i++;
                $j++;
            }
            if ($i < $lengthA && ctype_digit($a[$i])) {
                return 1;
            }
            if ($j < $lengthB && ctype_digit($b[$j])) {
                return -1;
            }
            if ($firstDiff !== 0) {
                return $firstDiff;
            }
        }

        return 0;
    }
}
