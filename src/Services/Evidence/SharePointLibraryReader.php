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

use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;

/**
 * Issue #1449 : lecture SEULE, par Microsoft Graph (connecteur Entra ID existant, #852 et #846),
 * des fichiers d'un dossier d'une bibliothèque SharePoint autorisée par l'administrateur. Seulement
 * des GET ; rien n'est écrit dans SharePoint ; aucun fichier n'est téléchargé : seuls le nom, la
 * taille et la date de modification sont lus. Permissions d'application : Sites.Read.All et
 * Files.Read.All (déjà demandées par la lecture des partages).
 *
 * Requêtes reprises de la documentation officielle de Microsoft Graph v1.0 :
 * - site par son chemin : GET /sites/{hostname}:/{server-relative-path}
 *   https://learn.microsoft.com/en-us/graph/api/site-getbypath?view=graph-rest-1.0
 * - bibliothèques de documents du site : GET /sites/{site-id}/drives (propriétés id et name)
 *   https://learn.microsoft.com/en-us/graph/api/drive-list?view=graph-rest-1.0
 * - éléments d'un dossier : GET /drives/{drive-id}/root:/{path-relative-to-root}:/children
 *   https://learn.microsoft.com/en-us/graph/api/driveitem-list-children?view=graph-rest-1.0
 * - propriétés name, size, lastModifiedDateTime ; facette « file » pour un fichier, « folder » pour
 *   un dossier : https://learn.microsoft.com/en-us/graph/api/resources/driveitem?view=graph-rest-1.0
 *
 * @phpstan-import-type Candidate from EvidenceSourceRules
 */
final class SharePointLibraryReader
{
    /** Code d'erreur : bibliothèque absente du site. */
    public const ERROR_LIBRARY = 'library_not_found';

    /** Pages lues au plus par dossier (200 éléments par page). */
    private const MAX_PAGES = 5;

    public function __construct(private readonly EntraGraphClient $client)
    {
    }

    /**
     * @return array{files: list<Candidate>, ignored: int, error: string}
     */
    public function read(string $site, string $library, string $folder, int $maxBytes): array
    {
        $out = ['files' => [], 'ignored' => 0, 'error' => ''];
        $siteRequest = EvidenceSourceRules::siteRequest($site);
        $library = EvidenceSourceRules::normalizeLibrary($library);
        $folderOk = EvidenceSourceRules::normalizeLibraryFolder($folder) !== null;
        if ($siteRequest === null || $library === null || !$folderOk) {
            return ['error' => EntraGraphClient::ERROR_INVALID] + $out;
        }
        $siteEntity = $this->client->fetchEntity(EntraGraphClient::V1 . $siteRequest);
        if ($siteEntity['error'] !== '') {
            return ['error' => $siteEntity['error']] + $out;
        }
        $siteId = is_string($siteEntity['item']['id'] ?? null) ? $siteEntity['item']['id'] : '';
        if ($siteId === '' || preg_match('/^[A-Za-z0-9.,_-]{1,300}$/', $siteId) !== 1) {
            return ['error' => EntraGraphClient::ERROR_INVALID] + $out;
        }
        $drives = $this->client->fetchCollection(
            EntraGraphClient::V1 . 'sites/' . rawurlencode($siteId) . '/drives?$select=id,name',
            self::MAX_PAGES
        );
        if ($drives['error'] !== '') {
            return ['error' => $drives['error']] + $out;
        }
        $driveId = '';
        foreach ($drives['items'] as $drive) {
            if (is_string($drive['name'] ?? null) && mb_strtolower($drive['name']) === mb_strtolower($library)) {
                $driveId = is_string($drive['id'] ?? null) ? $drive['id'] : '';
                break;
            }
        }
        $childrenRequest = EvidenceSourceRules::childrenRequest($driveId, $folder);
        if ($childrenRequest === null) {
            return ['error' => self::ERROR_LIBRARY] + $out;
        }
        $children = $this->client->fetchCollection(EntraGraphClient::V1 . $childrenRequest, self::MAX_PAGES);
        if ($children['error'] !== '') {
            return ['error' => $children['error']] + $out;
        }
        foreach (array_slice($children['items'], 0, EvidenceSourceRules::MAX_ENTRIES) as $item) {
            // Seulement les fichiers (facette « file ») : ni dossiers, ni autres éléments.
            if (!is_array($item['file'] ?? null) || isset($item['folder'])) {
                continue;
            }
            $name = is_string($item['name'] ?? null) ? $item['name'] : '';
            $size = is_int($item['size'] ?? null) ? $item['size'] : -1;
            $date = EvidenceSourceRules::fromIso(is_string($item['lastModifiedDateTime'] ?? null)
                ? $item['lastModifiedDateTime'] : '');
            if ($date === '' || !EvidenceSourceRules::acceptedFile($name, $size, $maxBytes)) {
                $out['ignored']++;
                continue;
            }
            $out['files'][] = ['name' => mb_substr($name, 0, 255), 'size' => $size, 'date' => $date];
        }

        return $out;
    }
}
