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

namespace GlpiPlugin\Grcmanager\Services\Access;

/**
 * Issue #846, lot 2 : lecture SEULE, sur clic, des droits de SharePoint, OneDrive et Teams par
 * Microsoft Graph, avec le client et la configuration de la couverture MFA (#852).
 *
 * - SharePoint : sites du locataire (sauf les sites personnels), droits de la bibliothèque de
 *   documents et des éléments de premier niveau partagés.
 * - OneDrive : éléments de premier niveau partagés de chaque compte membre (un OneDrive sans
 *   partage n'est pas listé ; les droits du titulaire sont ignorés).
 * - Teams : équipes, propriétaires, membres et invités, visibilité publique.
 *
 * Permissions d'application à accorder (lecture seule) : Sites.Read.All, Files.Read.All,
 * User.Read.All, GroupMember.Read.All et Organization.Read.All. Seulement des GET ; au plus
 * MAX_REQUESTS requêtes par lecture, au-delà la lecture est incomplète et rien n'est remplacé
 * (import CSV à la place).
 *
 * #1086 : requêtes et champs repris de la documentation officielle de Microsoft Graph v1.0 :
 * - domaines vérifiés (Organization.Read.All) :
 *   https://learn.microsoft.com/en-us/graph/api/organization-get?view=graph-rest-1.0
 * - liste des sites : GET /sites/getAllSites, permission d'application Sites.Read.All, propriété
 *   isPersonalSite ; « sites?search=* » n'est pas documenté (la recherche prend des mots-clés) :
 *   https://learn.microsoft.com/en-us/graph/api/site-getallsites?view=graph-rest-1.0
 *   https://learn.microsoft.com/en-us/graph/api/resources/site?view=graph-rest-1.0
 *   https://learn.microsoft.com/en-us/graph/api/site-search?view=graph-rest-1.0
 * - éléments d'un dossier ($select et $top acceptés, 200 par page) et droits d'un élément
 *   (Files.Read.All) ; les droits listés sont les droits EFFECTIFS, hérités compris :
 *   https://learn.microsoft.com/en-us/graph/api/driveitem-list-children?view=graph-rest-1.0
 *   https://learn.microsoft.com/en-us/graph/api/driveitem-list-permissions?view=graph-rest-1.0
 * - « OneDrive for Business and SharePoint document libraries don't return the inheritedFrom
 *   property » : un droit hérité de la racine se reconnaît donc à ce qu'il figure déjà dans les
 *   droits de la racine (seuls les éléments de premier niveau sont lus, la racine est leur seul
 *   ancêtre) : https://learn.microsoft.com/en-us/graph/api/resources/permission?view=graph-rest-1.0
 * - les identités (identitySet, sharePointIdentitySet) n'ont pas d'adresse électronique : seulement
 *   id, displayName et, côté SharePoint, loginName. L'adresse et le type (membre ou invité) d'un
 *   compte sont lus dans l'annuaire par son id (User.Read.All) :
 *   https://learn.microsoft.com/en-us/graph/api/resources/identity?view=graph-rest-1.0
 *   https://learn.microsoft.com/en-us/graph/api/resources/sharepointidentity?view=graph-rest-1.0
 *   https://learn.microsoft.com/en-us/graph/api/user-get?view=graph-rest-1.0
 * - comptes : https://learn.microsoft.com/en-us/graph/api/user-list?view=graph-rest-1.0
 * - équipes : GET /groups?$filter=resourceProvisioningOptions/Any(x:x eq 'Team') ; propriétaires et
 *   membres : $select et $top seulement en requête avancée (ConsistencyLevel: eventual et $count) :
 *   https://learn.microsoft.com/en-us/graph/teams-list-all-teams
 *   https://learn.microsoft.com/en-us/graph/api/group-list-owners?view=graph-rest-1.0
 *   https://learn.microsoft.com/en-us/graph/api/group-list-members?view=graph-rest-1.0
 *
 * @phpstan-import-type Row from M365ShareRules
 * @phpstan-import-type Person from M365ShareRules
 */
final class M365ShareReader
{
    public const MAX_REQUESTS = 400;

    /** Éléments partagés lus au plus par bibliothèque. */
    public const MAX_SHARED_ITEMS = 25;

    private const V1 = EntraGraphClient::V1;

    private const ITEM_SELECT = '?$select=id,name,webUrl,shared,parentReference&$top=200';

    private const USER_SELECT = '?$select=id,userPrincipalName,mail,userType';

    private const TEAM_QUERY = '?$filter=' . EntraGraphClient::TEAM_FILTER . '&$select=id,displayName,visibility,mail'
        . '&$top=100';

    private const MEMBER_QUERY = '?$select=id,displayName,userPrincipalName,mail,userType&$top=100&$count=true';

    private const GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** Requête avancée exigée par $select et $top sur les propriétaires et les membres d'un groupe. */
    private const ADVANCED = ['ConsistencyLevel' => 'eventual'];

    /** @var list<string> */
    private array $domains = [];

    /**
     * Comptes de l'annuaire déjà lus, par id (null : absent de l'annuaire).
     *
     * @var array<string, Person|null>
     */
    private array $people = [];

    private string $error = '';

    public function __construct(private readonly EntraGraphClient $client, private readonly string $server)
    {
    }

    /**
     * @return array{rows: list<Row>, error: string}
     */
    public function read(string $source): array
    {
        if (!M365ShareRules::isSource($source)) {
            return ['rows' => [], 'error' => EntraGraphClient::ERROR_INVALID];
        }
        $this->error = '';
        $organization = $this->collection(self::V1 . 'organization?$select=verifiedDomains', 1);
        if ($organization === null) {
            return $this->result([]);
        }
        foreach ($organization as $org) {
            foreach (is_array($org['verifiedDomains'] ?? null) ? $org['verifiedDomains'] : [] as $domain) {
                if (is_array($domain) && is_string($domain['name'] ?? null)) {
                    $this->domains[] = mb_strtolower($domain['name']);
                }
            }
        }
        $rows = match ($source) {
            M365ShareRules::SOURCE_SHAREPOINT => $this->sharePoint(),
            M365ShareRules::SOURCE_ONEDRIVE   => $this->oneDrive(),
            default                           => $this->teams(),
        };

        return $this->result($rows);
    }

    /**
     * Résultat de la lecture : en cas d'erreur (posée par collection()), aucune ligne.
     *
     * @param list<Row> $rows
     * @return array{rows: list<Row>, error: string}
     */
    private function result(array $rows): array
    {
        return $this->error !== '' ? ['rows' => [], 'error' => $this->error] : ['rows' => $rows, 'error' => ''];
    }

    /**
     * @return list<Row>
     */
    private function sharePoint(): array
    {
        $rows = [];
        $names = [];
        foreach ($this->collection(self::V1 . 'sites/getAllSites', 20) ?? [] as $site) {
            $id = self::text($site['id'] ?? '');
            // Sites personnels (OneDrive) : lus par la source OneDrive.
            if ($id === '' || ($site['isPersonalSite'] ?? false) === true) {
                continue;
            }
            $url = self::text($site['webUrl'] ?? '');
            $name = self::text($site['displayName'] ?? '') ?: self::text($site['name'] ?? '') ?: $url;
            // Deux sites du même nom : l'adresse les distingue.
            $name = isset($names[mb_strtolower($name)]) ? $name . ' (' . $url . ')' : $name;
            $names[mb_strtolower($name)] = true;
            $context = [
                'source'       => M365ShareRules::SOURCE_SHAREPOINT,
                'server'       => $this->server,
                'share'        => mb_substr($name, 0, 255),
                'share_path'   => mb_substr($url, 0, 1000),
                'folder'       => mb_substr($url, 0, 1000),
                'depth'        => 0,
                'is_protected' => false,
                'owner'        => '',
            ];
            $drive = self::V1 . 'sites/' . rawurlencode($id) . '/drive/root';
            $siteRows = $this->driveRows($drive, $context, '');
            if ($siteRows === null) {
                break;
            }
            $rows = array_merge($rows, $siteRows);
        }

        return $rows;
    }

    /**
     * @return list<Row>
     */
    private function oneDrive(): array
    {
        $rows = [];
        $users = $this->collection(self::V1 . 'users?$select=id,displayName,userPrincipalName,userType&$top=200', 20);
        foreach ($users ?? [] as $user) {
            $id = self::text($user['id'] ?? '');
            $upn = self::text($user['userPrincipalName'] ?? '');
            if ($id === '' || $upn === '' || mb_strtolower(self::text($user['userType'] ?? '')) === 'guest') {
                continue;
            }
            $name = 'OneDrive - ' . (self::text($user['displayName'] ?? '') ?: $upn);
            $context = [
                'source'       => M365ShareRules::SOURCE_ONEDRIVE,
                'server'       => $this->server,
                'share'        => mb_substr($name, 0, 255),
                'share_path'   => '',
                'folder'       => '',
                'depth'        => 0,
                'is_protected' => false,
                'owner'        => mb_substr($upn, 0, 255),
            ];
            $root = self::V1 . 'users/' . rawurlencode($id) . '/drive/root';
            $driveRows = $this->driveRows($root, $context, $upn, false);
            if ($driveRows === null) {
                break;
            }
            $rows = array_merge($rows, $driveRows);
        }

        return $rows;
    }

    /**
     * @return list<Row>
     */
    private function teams(): array
    {
        $rows = [];
        foreach ($this->collection(self::V1 . 'groups' . self::TEAM_QUERY, 20) ?? [] as $team) {
            $id = self::text($team['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $base = self::V1 . 'groups/' . rawurlencode($id);
            $owners = $this->collection($base . '/owners' . self::MEMBER_QUERY, 5, self::ADVANCED);
            $members = $owners === null
                ? null
                : $this->collection($base . '/members' . self::MEMBER_QUERY, 20, self::ADVANCED);
            if ($owners === null || $members === null) {
                break;
            }
            $rows = array_merge(
                $rows,
                M365ShareRules::teamRows($this->server, $team, $owners, $members, $this->domains)
            );
        }

        return $rows;
    }

    /**
     * Droits d'une bibliothèque : ceux de la racine ($withRoot), puis ceux des éléments de premier
     * niveau partagés, moins ceux déjà présents sur la racine (droits hérités, cf. en-tête). Null si
     * la lecture doit s'arrêter ; bibliothèque absente : liste vide.
     *
     * @param array{source: string, server: string, share: string, share_path: string, folder: string,
     *     depth: int, is_protected: bool, owner: string} $context
     * @return list<Row>|null
     */
    private function driveRows(string $root, array $context, string $driveOwner, bool $withRoot = true): ?array
    {
        $rows = [];
        $rootRows = null;
        if ($withRoot) {
            $rootRows = $this->permissionRows($root . '/permissions', $context);
            if ($rootRows === null) {
                return $this->error === EntraGraphClient::ERROR_NOT_FOUND ? $this->skip() : null;
            }
            $rows = $rootRows;
        }
        $children = $this->collection($root . '/children' . self::ITEM_SELECT, 1);
        if ($children === null) {
            return $this->error === EntraGraphClient::ERROR_NOT_FOUND ? $this->skip($rows) : null;
        }
        $shared = 0;
        foreach ($children as $item) {
            $itemId = self::text($item['id'] ?? '');
            $parent = is_array($item['parentReference'] ?? null) ? $item['parentReference'] : [];
            $driveId = self::text($parent['driveId'] ?? '');
            if (!isset($item['shared']) || $itemId === '' || $driveId === '' || ++$shared > self::MAX_SHARED_ITEMS) {
                continue;
            }
            if ($rootRows === null) {
                // OneDrive : droits de la racine lus seulement pour reconnaître les droits hérités.
                $rootRows = $this->permissionRows($root . '/permissions', $context);
                if ($rootRows === null) {
                    if ($this->error !== EntraGraphClient::ERROR_NOT_FOUND) {
                        return null;
                    }
                    $this->error = '';
                    $rootRows = [];
                }
            }
            $inherited = [];
            foreach ($rootRows as $row) {
                $inherited[self::rowKey($row)] = true;
            }
            $itemUrl = self::text($item['webUrl'] ?? '') ?: self::text($item['name'] ?? '');
            $itemContext = ['folder' => mb_substr($itemUrl, 0, 1000), 'depth' => 1, 'is_protected' => true] + $context;
            $itemRows = $this->permissionRows(
                self::V1 . 'drives/' . rawurlencode($driveId) . '/items/' . rawurlencode($itemId) . '/permissions',
                $itemContext
            );
            if ($itemRows === null) {
                if ($this->error === EntraGraphClient::ERROR_NOT_FOUND) {
                    $this->error = '';
                    continue;
                }

                return null;
            }
            foreach ($itemRows as $row) {
                // Droit déjà présent sur la racine : hérité, déjà compté.
                if (isset($inherited[self::rowKey($row)])) {
                    continue;
                }
                // OneDrive : le titulaire est propriétaire de tous ses fichiers, ce n'est pas un écart.
                if ($driveOwner !== '' && mb_strtolower($row['identity']) === mb_strtolower($driveOwner)) {
                    continue;
                }
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Lignes de droits d'une collection de permissions Graph, null en cas d'erreur.
     *
     * @param array{source: string, server: string, share: string, share_path: string, folder: string,
     *     depth: int, is_protected: bool, owner: string} $context
     * @return list<Row>|null
     */
    private function permissionRows(string $url, array $context): ?array
    {
        $permissions = $this->collection($url, 5);
        if ($permissions === null) {
            return null;
        }
        $rows = [];
        foreach ($permissions as $permission) {
            $rows = array_merge(
                $rows,
                M365ShareRules::permissionRows($permission, $context, $this->domains, $this->directory(...))
            );
        }

        return $this->error !== '' ? null : $rows;
    }

    /**
     * Compte de l'annuaire par son id Entra ID (GET /users/{id}?$select=…), lu une fois par lecture.
     * Null si l'id n'est pas un id Entra ID (un id SharePoint, par exemple), si le compte est absent
     * de l'annuaire, ou en cas d'erreur (posée dans $this->error).
     *
     * @return Person|null
     */
    private function directory(string $id): ?array
    {
        if (preg_match(self::GUID, $id) !== 1 || $this->error !== '') {
            return null;
        }
        if (array_key_exists($id, $this->people)) {
            return $this->people[$id];
        }
        if ($this->client->requests() >= self::MAX_REQUESTS) {
            $this->error = EntraGraphClient::ERROR_TOO_LARGE;

            return null;
        }
        $result = $this->client->fetchEntity(self::V1 . 'users/' . rawurlencode($id) . self::USER_SELECT);
        if ($result['error'] !== '' && $result['error'] !== EntraGraphClient::ERROR_NOT_FOUND) {
            $this->error = $result['error'];

            return null;
        }
        $user = $result['item'];
        $this->people[$id] = $result['error'] === '' ? [
            'upn'   => self::text($user['userPrincipalName'] ?? ''),
            'mail'  => self::text($user['mail'] ?? ''),
            'guest' => mb_strtolower(self::text($user['userType'] ?? '')) === 'guest',
        ] : null;

        return $this->people[$id];
    }

    /**
     * Clé d'un droit pour reconnaître un droit hérité : même principal, mêmes droits, même portée.
     *
     * @param Row $row
     */
    private static function rowKey(array $row): string
    {
        return implode("\n", [
            mb_strtolower($row['identity']), $row['sid'], $row['type'], $row['scope'], $row['rights'],
        ]);
    }

    /**
     * Ressource absente (site sans bibliothèque, compte sans OneDrive) : on passe à la suivante.
     *
     * @param list<Row> $rows
     * @return list<Row>
     */
    private function skip(array $rows = []): array
    {
        $this->error = '';

        return $rows;
    }

    /**
     * Collection complète, ou null en cas d'erreur (posée dans $this->error) ou de budget épuisé.
     *
     * @param array<string, string> $headers
     * @return list<array<string, mixed>>|null
     */
    private function collection(string $url, int $maxPages, array $headers = []): ?array
    {
        $left = self::MAX_REQUESTS - $this->client->requests();
        if ($left <= 0) {
            $this->error = EntraGraphClient::ERROR_TOO_LARGE;

            return null;
        }
        $result = $this->client->fetchCollection($url, min($maxPages, $left), $headers);
        if ($result['error'] !== '') {
            $this->error = $result['error'];

            return null;
        }
        if (!$result['complete']) {
            $this->error = EntraGraphClient::ERROR_TOO_LARGE;

            return null;
        }

        return $result['items'];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
