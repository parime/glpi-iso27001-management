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

namespace GlpiPlugin\Grcmanager\Services\Scanner;

/**
 * Issue #2017 : accès au dossier surveillé des rapports de tests d'intrusion, sans dépendance à GLPI.
 *
 * - Le dossier est sous une racine déclarée par qui administre le serveur (ScanFolder::ROOTS_CONSTANT),
 *   jamais dans un dossier interdit (GLPI, ses fichiers, sa configuration) ni au-dessus de lui.
 * - Le chemin est écrit simplement et égal à son chemin réel : ni « .. », ni lien symbolique. Il est
 *   contrôlé à chaque lecture, pas seulement à l'enregistrement du réglage.
 * - Seuls les fichiers ordinaires du dossier lui-même sont vus : ni les liens, ni les fichiers cachés, ni
 *   les sous-dossiers. Un fichier modifié il y a moins de deux minutes est encore en cours de copie.
 * - Un fichier est copié avant d'être lu : le contenu contrôlé est le contenu importé.
 */
final class ScanFolderAccess
{
    /** Extensions des rapports ZAP, Nuclei, Nmap et Burp Suite. */
    public const EXTENSIONS = ['json', 'jsonl', 'xml'];

    /** Durée sans modification avant de lire un fichier, en secondes. */
    public const QUIET = 120;

    /** Éléments d'un dossier vus au plus. */
    public const MAX_ENTRIES = 5000;

    /** Sous-dossiers de rangement, si le réglage demande de déplacer les fichiers lus. */
    public const IMPORTED = 'imported';
    public const REJECTED = 'rejected';

    /** Fin de fichier relue pour repérer une copie incomplète. */
    private const TAIL_BYTES = 1048576;

    /** @var list<string> */
    private readonly array $forbidden;

    /**
     * @param list<string> $roots     racines permises, chemins absolus
     * @param list<string> $forbidden dossiers interdits, eux-mêmes et tout leur contenu
     */
    public function __construct(private readonly array $roots, array $forbidden)
    {
        $real = [];
        foreach ($forbidden as $folder) {
            $path = $folder === '' ? false : realpath($folder);
            if ($path !== false) {
                $real[] = $path;
            }
        }
        $this->forbidden = array_values(array_unique($real));
    }

    /**
     * Racines utilisables, telles qu'elles sont écrites sur le serveur.
     *
     * @return list<string>
     */
    public function roots(): array
    {
        $usable = [];
        foreach ($this->roots as $root) {
            $root = self::trimmed($root);
            try {
                $this->check($root);
                $usable[] = $root;
            } catch (ScanFolderException) {
                continue;
            }
        }

        return array_values(array_unique($usable));
    }

    /**
     * Chemin réel du dossier, sous une racine utilisable.
     *
     * @throws ScanFolderException
     */
    public function resolve(string $folder): string
    {
        $folder = self::trimmed($folder);
        foreach ($this->roots() as $root) {
            if (self::isInside($folder, $root)) {
                return $this->check($folder);
            }
        }

        throw new ScanFolderException(ScanFolderException::DENIED);
    }

    /**
     * @throws ScanFolderException
     */
    private function check(string $folder): string
    {
        if (!self::isPlain($folder)) {
            throw new ScanFolderException(ScanFolderException::DENIED);
        }
        clearstatcache();
        $real = realpath($folder);
        if ($real === false || !is_dir($real)) {
            throw new ScanFolderException(ScanFolderException::MISSING);
        }
        if (!self::same($real, $folder)) {
            throw new ScanFolderException(ScanFolderException::LINK);
        }
        // Racine du disque, dossier interdit, ou dossier qui en contient un.
        if (dirname($real) === $real) {
            throw new ScanFolderException(ScanFolderException::DENIED);
        }
        foreach ($this->forbidden as $forbidden) {
            if (self::isInside($real, $forbidden) || self::isInside($forbidden, $real)) {
                throw new ScanFolderException(ScanFolderException::DENIED);
            }
        }

        return $real;
    }

    /**
     * Rapports du dossier, du plus ancien au plus récent ; « waiting » : fichiers encore en cours de copie,
     * « ignored » : liens, fichiers cachés et autres extensions.
     *
     * @return array{files: list<array{name: string, size: int, modified: int, version: string}>,
     *     waiting: int, ignored: int}
     * @throws ScanFolderException
     */
    public function listing(string $folder, ?int $now = null): array
    {
        $dir = $this->resolve($folder);
        $now ??= time();
        $names = @scandir($dir);
        if ($names === false) {
            throw new ScanFolderException(ScanFolderException::UNREADABLE);
        }
        $names = array_diff($names, ['.', '..']);
        if (count($names) > self::MAX_ENTRIES) {
            throw new ScanFolderException(ScanFolderException::TOO_MANY);
        }
        $found = ['files' => [], 'waiting' => 0, 'ignored' => 0];
        foreach ($names as $name) {
            $path = $dir . DIRECTORY_SEPARATOR . $name;
            if (!is_link($path) && is_dir($path)) {
                continue;
            }
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $stat = $name[0] !== '.' && in_array($extension, self::EXTENSIONS, true) && !is_link($path)
                && is_file($path) ? @stat($path) : false;
            if ($stat === false) {
                $found['ignored']++;
            } elseif (abs($now - max($stat['mtime'], $stat['ctime'])) < self::QUIET) {
                $found['waiting']++;
            } else {
                $found['files'][] = [
                    'name'     => $name,
                    'size'     => $stat['size'],
                    'modified' => $stat['mtime'],
                    'version'  => self::version($stat),
                ];
            }
        }
        usort(
            $found['files'],
            static fn (array $a, array $b): int => [$a['modified'], $a['name']] <=> [$b['modified'], $b['name']]
        );

        return $found;
    }

    /**
     * Copie un fichier de listing() vers $target ; faux s'il a changé depuis la liste ou pendant la copie
     * (il sera relu plus tard), ou s'il a été remplacé par un lien.
     *
     * @throws ScanFolderException
     */
    public function copy(string $folder, string $name, string $version, string $target): bool
    {
        $path = $this->resolve($folder) . DIRECTORY_SEPARATOR . $name;
        if (!self::isName($name) || is_link($path) || !is_file($path)) {
            return false;
        }
        $in = @fopen($path, 'rb');
        if ($in === false) {
            throw new ScanFolderException(ScanFolderException::FILE_UNREADABLE);
        }
        $out = @fopen($target, 'xb');
        if ($out === false) {
            fclose($in);
            throw new ScanFolderException(ScanFolderException::FILE_UNREADABLE);
        }
        try {
            $before = fstat($in);
            $copied = stream_copy_to_stream($in, $out, ScannerReports::MAX_BYTES + 1);
            $after = fstat($in);
            clearstatcache();
            $entry = @lstat($path);
        } finally {
            fclose($in);
            fclose($out);
        }
        if ($copied === false) {
            throw new ScanFolderException(ScanFolderException::FILE_UNREADABLE);
        }

        return $before !== false && $after !== false && $entry !== false
            && self::version($before) === $version && self::version($after) === $version
            && self::version($entry) === $version && $copied === $before['size'];
    }

    /**
     * Range un fichier lu dans un sous-dossier, créé s'il manque, sous un nom daté ; faux si ce n'est pas
     * possible : le fichier reste alors en place. Un fichier déjà rangé n'est jamais écrasé.
     */
    public function move(string $folder, string $name, string $version, string $sub, string $date): bool
    {
        try {
            $dir = $this->resolve($folder);
        } catch (ScanFolderException) {
            return false;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $name;
        $target = $dir . DIRECTORY_SEPARATOR . ($sub === self::IMPORTED ? self::IMPORTED : self::REJECTED);
        if (is_link($target) || (!is_dir($target) && !@mkdir($target, 0770))) {
            return false;
        }
        clearstatcache();
        $stat = self::isName($name) ? @lstat($path) : false;
        if ($stat === false || is_link($path) || self::version($stat) !== $version) {
            return false;
        }
        $stem = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', pathinfo($name, PATHINFO_FILENAME)), '-');
        $base = preg_replace('/\D/', '', $date) . '-' . ($stem === '' ? 'report' : substr($stem, 0, 80));
        $extension = '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
        for ($i = 0; $i < 100; $i++) {
            $archive = $target . DIRECTORY_SEPARATOR . $base . ($i === 0 ? '' : '-' . $i) . $extension;
            if (!file_exists($archive) && !is_link($archive)) {
                return @rename($path, $archive);
            }
        }

        return false;
    }

    /**
     * Vrai si la copie d'un rapport s'est arrêtée avant la fin : XML sans la fin de son élément principal,
     * ou dernière ligne JSONL coupée (son lecteur la passerait sans le dire).
     */
    public static function isIncomplete(string $path, string $extension): bool
    {
        $extension = strtolower($extension);
        if ($extension !== 'xml') {
            // Un tableau JSON est décodé en entier par son lecteur, qui refuse un fichier coupé.
            if (str_starts_with(ltrim((string) @file_get_contents($path, false, null, 0, 64)), '[')) {
                return false;
            }
            $size = (int) @filesize($path);
            $tail = rtrim((string) @file_get_contents($path, false, null, max(0, $size - self::TAIL_BYTES)));
            $break = strrpos($tail, "\n");
            if ($break === false && $size > self::TAIL_BYTES) {
                return false;
            }
            $last = trim($break === false ? $tail : substr($tail, $break + 1));

            // PHP 8.2 n'a pas json_validate().
            return str_starts_with($last, '{') && json_decode($last) === null;
        }

        return XmlReport::isBroken($path);
    }

    public static function isInside(string $path, string $root): bool
    {
        $path = self::comparable($path);
        $root = self::comparable($root);

        return $path === $root || str_starts_with($path, rtrim($root, '/') . '/');
    }

    /** Chemin absolu écrit simplement : ni « . » ni « .. », ni enveloppe de flux, ni caractère de contrôle. */
    private static function isPlain(string $folder): bool
    {
        return strlen($folder) <= 255
            && preg_match('#^(?:/|[A-Za-z]:[\\\\/])#', $folder) === 1
            && preg_match('/[\x00-\x1F\x7F]/', $folder) !== 1
            && !str_contains($folder, '://')
            && array_intersect(['.', '..'], preg_split('#[\\\\/]#', $folder) ?: []) === [];
    }

    private static function isName(string $name): bool
    {
        return $name !== '' && $name[0] !== '.' && strpbrk($name, "/\\\0") === false;
    }

    private static function same(string $a, string $b): bool
    {
        return self::comparable($a) === self::comparable($b);
    }

    private static function comparable(string $path): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower(str_replace('\\', '/', $path));
        }

        return self::trimmed((string) preg_replace('#(?<!^)/{2,}#', '/', $path));
    }

    private static function trimmed(string $folder): string
    {
        $folder = trim($folder);
        $short = rtrim($folder, '/\\');

        return $short === '' ? $folder : $short;
    }

    /**
     * @param array<int|string, int> $stat
     */
    private static function version(array $stat): string
    {
        return $stat['size'] . '-' . $stat['mtime'] . '-' . $stat['ctime'];
    }
}
