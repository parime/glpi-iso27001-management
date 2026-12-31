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

use GlpiPlugin\Grcmanager\Services\Compliance\ConfigScanFolder;

/**
 * Issue #1449 : dossier surveillé d'une preuve, sans dépendance à GLPI.
 *
 * Mêmes garde-fous que le dossier surveillé de la conformité de configuration (#933, normalisation
 * et résolution de ConfigScanFolder) : chemin relatif fait de noms simples, ni chemin absolu, ni
 * « .. », ni lien symbolique qui sortirait de la base (vérifié sur le chemin réel). Le dossier d'une
 * preuve est relatif au dossier des preuves, lui-même sous le dossier des fichiers de GLPI.
 *
 * Lecture seule : seuls le nom, la taille et la date de modification des fichiers ordinaires du
 * dossier lui-même sont lus (ni liens, ni sous-dossiers, ni fichiers cachés) ; aucun fichier n'est
 * déplacé ni supprimé, et un fichier n'est ouvert que pour l'importer, sur clic (issue #2021).
 *
 * @phpstan-import-type Candidate from EvidenceSourceRules
 */
final class EvidenceSourceFolder
{
    /** Dossier des preuves proposé par défaut, sous GLPI_VAR_DIR. */
    public const DEFAULT_RELATIVE = '_plugins/grcmanager/evidence';

    /**
     * Chemin relatif normalisé, '' si vide, null s'il est refusé.
     */
    public static function normalize(string $relative): ?string
    {
        return ConfigScanFolder::normalize($relative);
    }

    /**
     * Chemin réel du dossier, s'il existe et reste sous la base ; null sinon.
     */
    public static function resolve(string $base, string $relative): ?string
    {
        return ConfigScanFolder::resolve($base, $relative);
    }

    /**
     * Crée le dossier sous la base s'il manque (sans jamais suivre un lien posé dans le chemin) ;
     * chemin réel ou null.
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
                return self::resolve($base, $relative);
            }
            if (!is_dir($path) && !@mkdir($path, 0770) && !is_dir($path)) {
                return null;
            }
        }

        return self::resolve($base, $relative);
    }

    /**
     * Fichiers retenus du dossier (voir EvidenceSourceRules::acceptedFile()) et nombre de fichiers
     * écartés (type ou taille).
     *
     * @return array{files: list<Candidate>, ignored: int}
     */
    public static function scan(string $dir, int $maxBytes): array
    {
        $out = ['files' => [], 'ignored' => 0];
        $realDir = realpath($dir);
        $names = $realDir === false ? false : @scandir($realDir);
        if ($realDir === false || $names === false) {
            return $out;
        }
        foreach ($names as $name) {
            if ($name === '.' || $name === '..' || $name === '' || $name[0] === '.') {
                continue;
            }
            $path = $realDir . DIRECTORY_SEPARATOR . $name;
            if (is_link($path) || !is_file($path)) {
                continue;
            }
            $size = @filesize($path);
            $mtime = @filemtime($path);
            if ($size === false || $mtime === false || !EvidenceSourceRules::acceptedFile($name, $size, $maxBytes)) {
                $out['ignored']++;
                continue;
            }
            $out['files'][] = [
                'name' => mb_substr($name, 0, 255),
                'size' => $size,
                'date' => date('Y-m-d H:i:s', $mtime),
            ];
        }

        return $out;
    }

    /**
     * Issue #2021 : chemin réel du fichier proposé, pour l'importer ; null s'il n'est plus là, s'il a changé
     * depuis la proposition (autre date) ou s'il n'est plus acceptable (lien, taille, extension).
     */
    public static function file(string $dir, string $name, string $date, int $maxBytes): ?string
    {
        $realDir = realpath($dir);
        if ($realDir === false || $name === '' || $name !== basename($name) || str_contains($name, '\\')) {
            return null;
        }
        $path = $realDir . DIRECTORY_SEPARATOR . $name;
        if (is_link($path) || !is_file($path)) {
            return null;
        }
        $mtime = @filemtime($path);
        $size = @filesize($path);

        return $mtime !== false && $size !== false && date('Y-m-d H:i:s', $mtime) === $date
            && EvidenceSourceRules::acceptedFile($name, $size, $maxBytes) ? $path : null;
    }
}
