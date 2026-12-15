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

namespace GlpiPlugin\Grcmanager\Services\Compliance;

/**
 * Issue #933 : dossier surveillé de la conformité de configuration, sans dépendance à GLPI.
 *
 * Le dossier est toujours un sous-dossier du dossier des fichiers de GLPI (GLPI_VAR_DIR), donné par
 * un chemin relatif fait de noms simples (lettres, chiffres, point, tiret, souligné) : ni chemin
 * absolu, ni « .. », ni lien symbolique qui sortirait de GLPI_VAR_DIR (vérifié sur le chemin réel).
 * Seuls les fichiers ordinaires du dossier lui-même sont lus, jamais les liens ni les sous-dossiers.
 * Un fichier lu est rangé dans « imported » ou « rejected » sous un nom refait par le plugin.
 */
final class ConfigScanFolder
{
    /** Dossier proposé par défaut, sous GLPI_VAR_DIR. */
    public const DEFAULT_RELATIVE = '_plugins/grcmanager/configscan';

    /** Sous-dossiers de rangement. */
    public const IMPORTED = 'imported';
    public const REJECTED = 'rejected';

    /** Fichiers lus au plus par passage de la tâche. */
    public const MAX_FILES = 20;

    /** Profondeur et longueur maximales du chemin relatif. */
    private const MAX_DEPTH = 6;
    private const MAX_LENGTH = 200;

    /**
     * Chemin relatif normalisé (séparateurs « / »), '' si vide, null s'il est refusé.
     */
    public static function normalize(string $relative): ?string
    {
        $relative = trim(str_replace('\\', '/', $relative));
        if ($relative === '') {
            return '';
        }
        if (strlen($relative) > self::MAX_LENGTH || str_starts_with($relative, '/') || str_contains($relative, ':')) {
            return null;
        }
        $parts = array_values(array_filter(explode('/', $relative), static fn (string $part): bool => $part !== ''));
        if ($parts === [] || count($parts) > self::MAX_DEPTH) {
            return null;
        }
        foreach ($parts as $part) {
            if ($part === '.' || $part === '..' || preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,63}$/', $part) !== 1) {
                return null;
            }
        }

        return implode('/', $parts);
    }

    /**
     * Chemin réel du dossier, s'il existe et reste sous la base ; null sinon.
     */
    public static function resolve(string $base, string $relative): ?string
    {
        $relative = self::normalize($relative);
        $realBase = realpath($base);
        if ($relative === null || $relative === '' || $realBase === false) {
            return null;
        }
        $real = realpath($realBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative));
        if ($real === false || !is_dir($real) || !self::isInside($realBase, $real)) {
            return null;
        }

        return $real;
    }

    /**
     * Crée le dossier (et ses rangements) sous la base s'il manque ; chemin réel ou null.
     */
    public static function ensure(string $base, string $relative): ?string
    {
        $relative = self::normalize($relative);
        $realBase = realpath($base);
        if ($relative === null || $relative === '' || $realBase === false) {
            return null;
        }
        $path = $realBase;
        foreach (explode('/', $relative) as $part) {
            $path .= DIRECTORY_SEPARATOR . $part;
            if (is_link($path)) {
                // Un lien posé dans le chemin n'est jamais suivi à la création.
                return self::resolve($base, $relative);
            }
            if (!is_dir($path) && !@mkdir($path, 0770) && !is_dir($path)) {
                return null;
            }
        }
        $real = self::resolve($base, $relative);
        if ($real !== null) {
            foreach ([self::IMPORTED, self::REJECTED] as $sub) {
                $dir = $real . DIRECTORY_SEPARATOR . $sub;
                if (!is_dir($dir) && !is_link($dir)) {
                    @mkdir($dir, 0770);
                }
            }
        }

        return $real;
    }

    /**
     * Fichiers à lire : fichiers ordinaires du dossier (pas les liens, pas les fichiers cachés), aux
     * extensions acceptées, les plus anciens d'abord. Issue #1452 : un autre dossier surveillé (les
     * sauvegardes) donne ses propres extensions ; sans liste, celles de la conformité de configuration.
     *
     * @param list<string> $extensions extensions acceptées, en minuscules, sans point
     * @return list<string> noms de fichiers (sans chemin)
     */
    public static function pending(string $dir, int $max = self::MAX_FILES, array $extensions = []): array
    {
        $names = @scandir($dir);
        if ($names === false) {
            return [];
        }
        $files = [];
        foreach ($names as $name) {
            if ($name === '' || $name[0] === '.' || !self::accepted($name, $extensions)) {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            if (is_link($path) || !is_file($path)) {
                continue;
            }
            $files[$name] = (int) @filemtime($path);
        }
        uksort($files, static fn (string $a, string $b): int => [$files[$a], $a] <=> [$files[$b], $b]);

        return array_slice(array_keys($files), 0, max(1, $max));
    }

    /**
     * Nom de rangement d'un fichier lu : date, puis nom d'origine réduit aux caractères sûrs.
     *
     * @param list<string> $extensions extensions gardées (voir pending())
     */
    public static function archiveName(string $name, string $date, array $extensions = []): string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $stem = (string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($name, PATHINFO_FILENAME));
        $stem = trim(substr($stem, 0, 80), '-');
        $stamp = (string) preg_replace('/\D/', '', $date);

        return $stamp . '-' . ($stem === '' ? 'scan' : $stem)
            . (in_array($extension, $extensions !== [] ? $extensions : ConfigScanParser::EXTENSIONS, true)
                ? '.' . $extension
                : '');
    }

    /**
     * @param list<string> $extensions
     */
    private static function accepted(string $name, array $extensions): bool
    {
        return $extensions === []
            ? ConfigScanParser::acceptedName($name)
            : in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $extensions, true);
    }

    private static function isInside(string $base, string $path): bool
    {
        $base = rtrim($base, '/\\') . DIRECTORY_SEPARATOR;

        return str_starts_with($path . DIRECTORY_SEPARATOR, $base) && $path !== rtrim($base, '/\\');
    }
}
