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

/**
 * Issue #1449 : règles des sources surveillées d'une preuve (dossier du serveur ou bibliothèque
 * SharePoint), sans dépendance à GLPI.
 *
 * Seuls le nom, la taille et la date de modification des fichiers sont lus : aucun contenu n'est
 * ouvert ni exécuté. Un fichier n'est retenu que si son extension figure dans EXTENSIONS (documents,
 * tableaux, images, exports texte ; ni script, ni exécutable, ni archive, ni page web) et si sa
 * taille ne dépasse pas la limite réglée. Le plus récent des fichiers retenus propose une nouvelle
 * date de validité (date du fichier + durée de validité de la source), jamais appliquée sans clic.
 *
 * @phpstan-type Candidate array{name: string, size: int, date: string}
 */
final class EvidenceSourceRules
{
    public const TYPE_NONE = '';
    public const TYPE_FOLDER = 'folder';
    public const TYPE_SHAREPOINT = 'sharepoint';

    public const TYPES = [self::TYPE_FOLDER, self::TYPE_SHAREPOINT];

    /** Extensions acceptées, toujours en minuscules. */
    public const EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp',
        'csv', 'txt', 'json', 'xml', 'png', 'jpg', 'jpeg',
    ];

    /** Durée de validité proposée par défaut, en jours, et bornes. */
    public const DEFAULT_VALIDITY_DAYS = 365;
    public const MAX_VALIDITY_DAYS = 3650;

    /** Taille maximale d'un fichier retenu (Mo) : par défaut et borne haute. */
    public const DEFAULT_MAX_MB = 50;
    public const MAX_MAX_MB = 1024;

    /** Bibliothèques SharePoint autorisées au plus. */
    public const MAX_LIBRARIES = 50;

    /** Profondeur maximale d'un sous-dossier SharePoint. */
    private const MAX_DEPTH = 6;

    public static function isType(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /**
     * Fichier retenu : nom non caché, extension acceptée, taille dans la limite.
     */
    public static function acceptedFile(string $name, int $size, int $maxBytes): bool
    {
        if ($name === '' || $name[0] === '.' || $size < 0 || $size > $maxBytes) {
            return false;
        }
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($extension, self::EXTENSIONS, true);
    }

    public static function normalizeValidityDays(int $days): int
    {
        return $days < 1 ? self::DEFAULT_VALIDITY_DAYS : min($days, self::MAX_VALIDITY_DAYS);
    }

    public static function normalizeMaxMb(int $mb): int
    {
        return $mb < 1 ? self::DEFAULT_MAX_MB : min($mb, self::MAX_MAX_MB);
    }

    /**
     * Le fichier le plus récent parmi les candidats (date, puis nom), null s'il n'y en a aucun.
     *
     * @param list<Candidate> $candidates
     * @return Candidate|null
     */
    public static function newest(array $candidates): ?array
    {
        $best = null;
        foreach ($candidates as $candidate) {
            if (!self::isDateTime($candidate['date'])) {
                continue;
            }
            if ($best === null || [$candidate['date'], $candidate['name']] > [$best['date'], $best['name']]) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * Date de validité proposée pour un fichier déposé le $fileDate.
     */
    public static function proposedValidUntil(string $fileDate, int $validityDays): ?string
    {
        if (!self::isDateTime($fileDate)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($fileDate, 0, 10));
        if ($date === false) {
            return null;
        }

        return $date->modify('+' . self::normalizeValidityDays($validityDays) . ' days')->format('Y-m-d');
    }

    /**
     * Un renouvellement est-il à proposer ? Fichier plus récent que le dernier fichier accepté ou
     * écarté, et date proposée postérieure à la validité actuelle (une validité déjà plus longue
     * n'est jamais raccourcie).
     */
    public static function shouldPropose(
        string $fileDate,
        ?string $acknowledged,
        ?string $currentValidUntil,
        int $validityDays
    ): bool {
        $proposed = self::proposedValidUntil($fileDate, $validityDays);
        if ($proposed === null) {
            return false;
        }
        if ($acknowledged !== null && self::isDateTime($acknowledged) && $fileDate <= $acknowledged) {
            return false;
        }
        $current = substr((string) $currentValidUntil, 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $current) !== 1 || $proposed > $current;
    }

    public static function isDateTime(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', $value) === 1;
    }

    /**
     * Date ISO 8601 de Graph (« 2026-03-04T10:20:30Z ») en date et heure locales « Y-m-d H:i:s ».
     */
    public static function fromIso(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) !== 1) {
            return '';
        }
        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return '';
        }

        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /**
     * Adresse d'un site SharePoint Online normalisée (https://<locataire>.sharepoint.com[/sites/X]),
     * null si elle est refusée.
     */
    public static function normalizeSiteUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 255) {
            return null;
        }
        $parts = parse_url($url);
        if (
            !is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user'])
            || isset($parts['pass']) || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment'])
        ) {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.sharepoint\.com$/', $host) !== 1) {
            return null;
        }
        $segments = array_values(array_filter(
            explode('/', (string) ($parts['path'] ?? '')),
            static fn (string $part): bool => $part !== ''
        ));
        if (count($segments) > 4) {
            return null;
        }
        foreach ($segments as $segment) {
            if (preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,99}$/', $segment) !== 1) {
                return null;
            }
        }

        return 'https://' . $host . ($segments === [] ? '' : '/' . implode('/', $segments));
    }

    /**
     * Nom d'une bibliothèque de documents (tel qu'affiché dans SharePoint), null s'il est refusé.
     */
    public static function normalizeLibrary(string $name): ?string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 128 || preg_match('/[\x00-\x1F\x7F\/\\\\|:*?"<>#%]/u', $name) === 1) {
            return null;
        }

        return $name;
    }

    /**
     * Sous-dossier d'une bibliothèque (« Audits/2026 »), '' pour la racine, null s'il est refusé :
     * ni « .. », ni caractère interdit par SharePoint, profondeur limitée.
     */
    public static function normalizeLibraryFolder(string $folder): ?string
    {
        $folder = trim(str_replace('\\', '/', $folder));
        if ($folder === '') {
            return '';
        }
        if (mb_strlen($folder) > 255) {
            return null;
        }
        $parts = array_values(array_filter(
            array_map('trim', explode('/', $folder)),
            static fn (string $part): bool => $part !== ''
        ));
        if ($parts === [] || count($parts) > self::MAX_DEPTH) {
            return null;
        }
        foreach ($parts as $part) {
            if (
                $part === '.' || $part === '..' || str_starts_with($part, '~')
                || preg_match('/[\x00-\x1F\x7F|:*?"<>#%]/u', $part) === 1
            ) {
                return null;
            }
        }

        return implode('/', $parts);
    }

    /**
     * Bibliothèques autorisées par l'administrateur : une par ligne, « adresse du site | bibliothèque ».
     * Les lignes invalides sont écartées (et signalées par $invalid), les doublons ignorés.
     *
     * @param-out int $invalid
     * @return list<array{key: string, site: string, library: string}>
     */
    public static function parseLibraries(string $text, ?int &$invalid = null): array
    {
        $invalid = 0;
        $libraries = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $pair = explode('|', $line, 2);
            $site = self::normalizeSiteUrl($pair[0]);
            $library = self::normalizeLibrary($pair[1] ?? '');
            if ($site === null || $library === null) {
                $invalid++;
                continue;
            }
            $key = self::libraryKey($site, $library);
            if (!isset($libraries[$key]) && count($libraries) < self::MAX_LIBRARIES) {
                $libraries[$key] = ['key' => $key, 'site' => $site, 'library' => $library];
            }
        }

        return array_values($libraries);
    }

    /**
     * @param list<array{key: string, site: string, library: string}> $libraries
     */
    public static function formatLibraries(array $libraries): string
    {
        return implode("\n", array_map(
            static fn (array $lib): string => $lib['site'] . ' | ' . $lib['library'],
            $libraries
        ));
    }

    /** Clé stable d'une bibliothèque (site et nom, sans casse). */
    public static function libraryKey(string $site, string $library): string
    {
        return substr(hash('sha256', strtolower($site) . '|' . mb_strtolower($library)), 0, 16);
    }

    /**
     * Requête Graph du site : GET /sites/{hostname} (site racine) ou /sites/{hostname}:/{chemin}
     * (https://learn.microsoft.com/en-us/graph/api/site-getbypath?view=graph-rest-1.0).
     */
    public static function siteRequest(string $site): ?string
    {
        $site = self::normalizeSiteUrl($site);
        if ($site === null) {
            return null;
        }
        $parts = parse_url($site);
        $host = (string) ($parts['host'] ?? '');
        $path = (string) ($parts['path'] ?? '');

        return 'sites/' . $host . ($path === '' ? '' : ':' . $path) . '?$select=id,webUrl';
    }

    /**
     * Requête Graph des éléments d'un dossier d'une bibliothèque : GET /drives/{id}/root/children ou
     * /drives/{id}/root:/{chemin}:/children
     * (https://learn.microsoft.com/en-us/graph/api/driveitem-list-children?view=graph-rest-1.0).
     */
    public static function childrenRequest(string $driveId, string $folder): ?string
    {
        $folder = self::normalizeLibraryFolder($folder);
        if ($folder === null || $driveId === '' || preg_match('/^[A-Za-z0-9!_.-]{1,200}$/', $driveId) !== 1) {
            return null;
        }
        $root = 'drives/' . $driveId . '/root';
        $path = implode('/', array_map('rawurlencode', $folder === '' ? [] : explode('/', $folder)));

        return $root . ($path === '' ? '' : ':/' . $path . ':') . '/children'
            . '?$select=id,name,size,lastModifiedDateTime,file,folder&$top=200';
    }

    /**
     * Requête Graph d'un fichier d'un dossier : GET /drives/{id}/root:/{chemin}
     * (https://learn.microsoft.com/en-us/graph/api/driveitem-get?view=graph-rest-1.0), avec son adresse de
     * téléchargement et la facette « malware »
     * (https://learn.microsoft.com/en-us/graph/api/resources/driveitem?view=graph-rest-1.0).
     */
    public static function fileRequest(string $driveId, string $folder, string $name): ?string
    {
        if ($name === '' || preg_match('#[/\\\\\x00-\x1F]#', $name) === 1) {
            return null;
        }
        $children = self::childrenRequest($driveId, $folder);
        $folder = self::normalizeLibraryFolder($folder);
        if ($children === null || $folder === null) {
            return null;
        }
        $path = array_map('rawurlencode', array_merge($folder === '' ? [] : explode('/', $folder), [$name]));

        return 'drives/' . $driveId . '/root:/' . implode('/', $path)
            . '?$select=id,name,size,lastModifiedDateTime,file,malware,@microsoft.graph.downloadUrl';
    }
}
