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
 * des GET ; rien n'est écrit dans SharePoint ; read() ne télécharge aucun fichier : seuls le nom, la
 * taille et la date de modification sont lus. Permissions d'application : Sites.Read.All et
 * Files.Read.All (déjà demandées par la lecture des partages).
 *
 * Issue #2021 : le dossier est lu jusqu'à sa dernière page. La documentation admet $orderby sur cette
 * liste mais ne dit pas quelles propriétés se trient : le tri n'est pas utilisé. Un dossier plus grand
 * que la limite de pages est une erreur affichée, jamais une réponse incomplète. fetchFile() télécharge
 * le fichier proposé, seulement quand une personne clique sur l'import.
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
 * - fichier par son chemin : GET /drives/{drive-id}/root:/{item-path}
 *   https://learn.microsoft.com/en-us/graph/api/driveitem-get?view=graph-rest-1.0
 * - téléchargement par @microsoft.graph.downloadUrl (même adresse que la redirection de /content) :
 *   https://learn.microsoft.com/en-us/graph/api/driveitem-get-content?view=graph-rest-1.0
 *
 * @phpstan-import-type Candidate from EvidenceSourceRules
 */
final class SharePointLibraryReader
{
    /** Code d'erreur : bibliothèque absente du site. */
    public const ERROR_LIBRARY = 'library_not_found';

    /** Issue #2021 : le fichier proposé n'est plus là, ou a changé depuis la proposition. */
    public const ERROR_CHANGED = 'file_changed';

    /** Issue #2021 : fichier signalé par Microsoft comme contenant un logiciel malveillant. */
    public const ERROR_MALWARE = 'file_malware';

    /** Issue #2021 : fichier au-delà de la taille maximale. */
    public const ERROR_FILE_SIZE = 'file_too_large';

    public function __construct(private readonly EntraGraphClient $client)
    {
    }

    /**
     * Fichier le plus récent du dossier (liste vide s'il n'y en a pas) et nombre de fichiers écartés.
     *
     * @return array{files: list<Candidate>, ignored: int, error: string}
     */
    public function read(
        string $site,
        string $library,
        string $folder,
        int $maxBytes,
        int $maxPages = EntraGraphClient::MAX_PAGES
    ): array {
        $out = ['files' => [], 'ignored' => 0, 'error' => ''];
        if (EvidenceSourceRules::normalizeLibraryFolder($folder) === null) {
            return ['error' => EntraGraphClient::ERROR_INVALID] + $out;
        }
        $drive = $this->drive($site, $library);
        if ($drive['error'] !== '') {
            return ['error' => $drive['error']] + $out;
        }
        $childrenRequest = EvidenceSourceRules::childrenRequest($drive['id'], $folder);
        if ($childrenRequest === null) {
            return ['error' => self::ERROR_LIBRARY] + $out;
        }
        $newest = null;
        $ignored = 0;
        $children = $this->client->eachPage(
            EntraGraphClient::V1 . $childrenRequest,
            static function (array $items) use (&$newest, &$ignored, $maxBytes): void {
                foreach ($items as $item) {
                    // Seulement les fichiers (facette « file ») : ni dossiers, ni autres éléments.
                    if (!is_array($item['file'] ?? null) || isset($item['folder'])) {
                        continue;
                    }
                    $file = self::candidate($item);
                    if ($file === null || !EvidenceSourceRules::acceptedFile($file['name'], $file['size'], $maxBytes)) {
                        $ignored++;
                        continue;
                    }
                    $newest = EvidenceSourceRules::newest($newest === null ? [$file] : [$newest, $file]);
                }
            },
            $maxPages
        );
        if ($children['error'] !== '' || !$children['complete'] || $children['refused_link']) {
            return ['error' => $children['error'] ?: EntraGraphClient::ERROR_TOO_LARGE] + $out;
        }

        return ['files' => $newest === null ? [] : [$newest], 'ignored' => $ignored, 'error' => ''];
    }

    /**
     * Issue #2021 : contenu du fichier proposé, s'il est toujours celui qui a été proposé (même nom, même
     * date) et dans la limite de taille.
     *
     * @return array{content: string, error: string}
     */
    public function fetchFile(
        string $site,
        string $library,
        string $folder,
        string $name,
        string $date,
        int $maxBytes
    ): array {
        $drive = $this->drive($site, $library);
        if ($drive['error'] !== '') {
            return ['content' => '', 'error' => $drive['error']];
        }
        $request = EvidenceSourceRules::fileRequest($drive['id'], $folder, $name);
        if ($request === null) {
            return ['content' => '', 'error' => self::ERROR_LIBRARY];
        }
        $entity = $this->client->fetchEntity(EntraGraphClient::V1 . $request);
        if ($entity['error'] !== '') {
            $gone = $entity['error'] === EntraGraphClient::ERROR_NOT_FOUND;

            return ['content' => '', 'error' => $gone ? self::ERROR_CHANGED : $entity['error']];
        }
        $item = $entity['item'];
        $file = self::candidate($item);
        if (!is_array($item['file'] ?? null) || $file === null || $file['date'] !== $date) {
            return ['content' => '', 'error' => self::ERROR_CHANGED];
        }
        if (isset($item['malware'])) {
            return ['content' => '', 'error' => self::ERROR_MALWARE];
        }
        if (!EvidenceSourceRules::acceptedFile($file['name'], $file['size'], $maxBytes)) {
            return ['content' => '', 'error' => self::ERROR_FILE_SIZE];
        }
        $url = $item['@microsoft.graph.downloadUrl'] ?? null;

        $download = $this->client->download(is_string($url) ? $url : '', $maxBytes);

        return $download['error'] === EntraGraphClient::ERROR_TOO_LARGE
            ? ['content' => '', 'error' => self::ERROR_FILE_SIZE]
            : $download;
    }

    /**
     * @param array<string, mixed> $item élément « driveItem »
     * @return Candidate|null
     */
    private static function candidate(array $item): ?array
    {
        $name = is_string($item['name'] ?? null) ? $item['name'] : '';
        $modified = $item['lastModifiedDateTime'] ?? null;
        $date = EvidenceSourceRules::fromIso(is_string($modified) ? $modified : '');
        if ($name === '' || $date === '' || !is_int($item['size'] ?? null)) {
            return null;
        }

        return ['name' => mb_substr($name, 0, 255), 'size' => $item['size'], 'date' => $date];
    }

    /**
     * Identifiant de la bibliothèque (« drive ») dans le site.
     *
     * @return array{id: string, error: string}
     */
    private function drive(string $site, string $library): array
    {
        $siteRequest = EvidenceSourceRules::siteRequest($site);
        $library = EvidenceSourceRules::normalizeLibrary($library);
        if ($siteRequest === null || $library === null) {
            return ['id' => '', 'error' => EntraGraphClient::ERROR_INVALID];
        }
        $siteEntity = $this->client->fetchEntity(EntraGraphClient::V1 . $siteRequest);
        if ($siteEntity['error'] !== '') {
            return ['id' => '', 'error' => $siteEntity['error']];
        }
        $siteId = is_string($siteEntity['item']['id'] ?? null) ? $siteEntity['item']['id'] : '';
        if ($siteId === '' || preg_match('/^[A-Za-z0-9.,_-]{1,300}$/', $siteId) !== 1) {
            return ['id' => '', 'error' => EntraGraphClient::ERROR_INVALID];
        }
        $drives = $this->client->fetchCollection(
            EntraGraphClient::V1 . 'sites/' . rawurlencode($siteId) . '/drives?$select=id,name'
        );
        if ($drives['error'] !== '') {
            return ['id' => '', 'error' => $drives['error']];
        }
        foreach ($drives['items'] as $drive) {
            if (is_string($drive['name'] ?? null) && mb_strtolower($drive['name']) === mb_strtolower($library)) {
                return is_string($drive['id'] ?? null) && $drive['id'] !== ''
                    ? ['id' => $drive['id'], 'error' => '']
                    : ['id' => '', 'error' => self::ERROR_LIBRARY];
            }
        }

        return ['id' => '', 'error' => self::ERROR_LIBRARY];
    }
}
