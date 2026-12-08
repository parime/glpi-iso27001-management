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

namespace GlpiPlugin\Grcmanager\Tests\Unit\Services\Access;

use GlpiPlugin\Grcmanager\Services\Access\EntraGraphClient;
use GlpiPlugin\Grcmanager\Services\Access\M365ShareReader;
use GlpiPlugin\Grcmanager\Services\Access\M365ShareRules;
use GlpiPlugin\Grcmanager\Services\Access\ShareAccessRules as Rules;
use PHPUnit\Framework\TestCase;

/**
 * Issue #846, lot 2 : droits SharePoint, OneDrive et Teams (règles pures, faux Microsoft Graph en
 * mémoire, aucun appel réseau). Assertions sur des codes, jamais sur des textes traduits.
 */
final class M365ShareRulesTest extends TestCase
{
    private const DOMAINS = ['exemple.test', 'exemple.onmicrosoft.com'];

    private const U1 = '11111111-aaaa-4aaa-8aaa-000000000001';
    private const U2 = '11111111-aaaa-4aaa-8aaa-000000000002';
    private const U3 = '11111111-aaaa-4aaa-8aaa-000000000003';

    private const CONTEXT = [
        'source' => 'sharepoint', 'server' => 'exemple.onmicrosoft.com', 'share' => 'Finance',
        'share_path' => 'https://exemple.sharepoint.com/sites/finance',
        'folder' => 'https://exemple.sharepoint.com/sites/finance', 'depth' => 0, 'is_protected' => false,
        'owner' => '',
    ];

    public function testRoleLevels(): void
    {
        $this->assertSame(Rules::LEVEL_FULL, M365ShareRules::roleLevel('owner'));
        $this->assertSame(Rules::LEVEL_FULL, M365ShareRules::roleLevel('sp.full control'));
        $this->assertSame(Rules::LEVEL_MODIFY, M365ShareRules::roleLevel('write'));
        $this->assertSame(Rules::LEVEL_MODIFY, M365ShareRules::roleLevel('edit'));
        $this->assertSame(Rules::LEVEL_READ, M365ShareRules::roleLevel('read'));
        $this->assertSame(Rules::LEVEL_READ, M365ShareRules::roleLevel('view'));
        $this->assertSame(Rules::LEVEL_OTHER, M365ShareRules::roleLevel(''));
    }

    public function testLinksBecomeAnonymousOrBroadAccounts(): void
    {
        $anonymous = M365ShareRules::permissionRows(
            ['roles' => ['read'], 'link' => ['scope' => 'anonymous', 'type' => 'view']],
            self::CONTEXT,
            self::DOMAINS
        );
        $this->assertCount(1, $anonymous);
        $this->assertSame(Rules::KIND_ANONYMOUS, $anonymous[0]['type']);
        $this->assertSame(Rules::SCOPE_LINK, $anonymous[0]['scope']);
        $this->assertSame([Rules::GAP_ANONYMOUS_LINK], Rules::aceGaps(['kind' => Rules::principalKind(
            $anonymous[0]['identity'],
            $anonymous[0]['sid'],
            $anonymous[0]['type']
        ), 'level' => $anonymous[0]['level'], 'scope' => $anonymous[0]['scope']]));

        $organization = M365ShareRules::permissionRows(
            ['roles' => ['write'], 'link' => ['scope' => 'organization', 'type' => 'edit']],
            self::CONTEXT,
            self::DOMAINS
        );
        $this->assertSame(Rules::KIND_BROAD, $organization[0]['type']);
        $this->assertSame(Rules::LEVEL_MODIFY, $organization[0]['level']);
        $this->assertSame([Rules::GAP_BROAD_WRITE], Rules::aceGaps([
            'kind' => Rules::principalKind('', '', $organization[0]['type']), 'level' => Rules::LEVEL_MODIFY,
        ]));
    }

    public function testSpecificPeopleLinkGivesOneRowPerPersonAndFlagsGuests(): void
    {
        // #1086 : une identité Graph n'a que id, displayName (et loginName côté SharePoint) ; l'adresse
        // et le type invité viennent de l'annuaire (GET /users/{id}).
        $directory = static fn (string $id): ?array => match ($id) {
            self::U1 => ['upn' => 'interne@exemple.test', 'mail' => '', 'guest' => false],
            self::U2 => ['upn' => 'p_partenaire.test#EXT#@exemple.onmicrosoft.com', 'mail' => '', 'guest' => true],
            self::U3 => ['upn' => '', 'mail' => 'q@ailleurs.test', 'guest' => false],
            default  => null,
        };
        $rows = M365ShareRules::permissionRows([
            'roles'                 => ['write'],
            'link'                  => ['scope' => 'users', 'type' => 'edit'],
            'grantedToIdentitiesV2' => [
                ['user' => ['id' => self::U1, 'displayName' => 'Interne'], 'siteUser' => ['id' => '7']],
                ['user' => ['id' => self::U2, 'displayName' => 'Partenaire']],
                ['user' => ['id' => self::U3, 'displayName' => 'Autre domaine']],
                ['siteUser' => [
                    'displayName' => 'Invite', 'loginName' => 'i:0#.f|membership|x_autre.test#ext#@exemple',
                ]],
                ['user' => ['id' => 'inconnu', 'displayName' => 'Sans annuaire']],
            ],
        ], self::CONTEXT, self::DOMAINS, $directory);
        $this->assertSame(
            ['user', Rules::KIND_EXTERNAL, Rules::KIND_EXTERNAL, Rules::KIND_EXTERNAL, 'user'],
            array_column($rows, 'type')
        );
        $this->assertSame('interne@exemple.test', $rows[0]['identity']);
        $this->assertSame('q@ailleurs.test', $rows[2]['identity']);
        $this->assertSame('Sans annuaire', $rows[4]['identity'], 'Sans annuaire : le nom affiché.');
        // Un champ « email » non documenté dans une identité n'est pas lu.
        $undocumented = M365ShareRules::permissionRows(
            ['roles' => ['read'], 'grantedToV2' => ['user' => [
                'id' => 'x', 'displayName' => 'Nom', 'email' => 'e@b.test',
            ]]],
            self::CONTEXT,
            self::DOMAINS
        );
        $this->assertSame(['Nom', 'user'], [$undocumented[0]['identity'], $undocumented[0]['type']]);
        $gaps = Rules::aceGaps(['kind' => Rules::KIND_EXTERNAL, 'level' => 'modify']);
        $this->assertSame([Rules::GAP_EXTERNAL_GUEST], $gaps);
    }

    public function testDirectPermissionsAndEveryoneGroups(): void
    {
        $group = M365ShareRules::permissionRows(
            ['roles' => ['write'], 'grantedToV2' => ['siteGroup' => ['id' => '5', 'displayName' => 'Finance Members']]],
            self::CONTEXT,
            self::DOMAINS
        );
        $this->assertSame('group', $group[0]['type']);
        $this->assertSame(Rules::SCOPE_SHARE, $group[0]['scope']);
        $everyone = M365ShareRules::permissionRows(
            ['roles' => ['read'], 'grantedToV2' => ['siteUser' => [
                'displayName' => 'Everyone except external users',
                'loginName'   => 'c:0-.f|rolemanager|spo-grid-all-users/x',
            ]]],
            self::CONTEXT,
            self::DOMAINS
        );
        $this->assertSame(Rules::KIND_BROAD, $everyone[0]['type']);
        // Invitation pas encore acceptée.
        $invited = M365ShareRules::permissionRows(
            ['roles' => ['read'], 'invitation' => ['email' => 'quelqu.un@ailleurs.test']],
            self::CONTEXT,
            self::DOMAINS
        );
        $this->assertSame(Rules::KIND_EXTERNAL, $invited[0]['type']);
    }

    public function testTeamRows(): void
    {
        $rows = M365ShareRules::teamRows(
            'exemple.onmicrosoft.com',
            ['id' => 't1', 'displayName' => 'Projet Atlas', 'visibility' => 'Public', 'mail' => 'atlas@exemple.test'],
            [['id' => 'o1', 'userPrincipalName' => 'chef@exemple.test', 'userType' => 'Member']],
            [
                ['id' => 'o1', 'userPrincipalName' => 'chef@exemple.test', 'userType' => 'Member'],
                ['id' => 'm1', 'userPrincipalName' => 'membre@exemple.test', 'userType' => 'Member'],
                [
                    'id' => 'g1', 'userPrincipalName' => 'c_partenaire.test#EXT#@exemple.onmicrosoft.com',
                    'mail' => 'c@partenaire.test', 'userType' => 'Guest',
                ],
            ],
            self::DOMAINS
        );
        $this->assertCount(4, $rows);
        $this->assertSame(
            [Rules::LEVEL_FULL, Rules::LEVEL_MODIFY, Rules::LEVEL_MODIFY, Rules::LEVEL_MODIFY],
            array_column($rows, 'level')
        );
        $this->assertSame(['user', 'user', Rules::KIND_EXTERNAL, Rules::KIND_BROAD], array_column($rows, 'type'));
        $this->assertSame('chef@exemple.test', $rows[0]['owner']);
        // Un membre nommé d'une équipe n'est pas un « droit nominatif ».
        $member = ['kind' => Rules::KIND_USER, 'level' => 'modify', 'scope' => Rules::SCOPE_MEMBER];
        $this->assertSame([], Rules::aceGaps($member));
        $this->assertSame([Rules::GAP_DIRECT_USER], Rules::aceGaps(['scope' => Rules::SCOPE_LINK] + $member));
    }

    public function testParseCsv(): void
    {
        $raw = (string) file_get_contents(dirname(__DIR__, 4) . '/resources/m365-share-access-example.csv');
        $parsed = M365ShareRules::parseCsv($raw);
        $this->assertSame([], $parsed['errors']);
        $this->assertCount(7, $parsed['rows']);
        $this->assertSame(
            ['sharepoint', 'sharepoint', 'sharepoint', 'sharepoint', 'onedrive', 'teams', 'teams'],
            array_column($parsed['rows'], 'source')
        );
        $this->assertSame(
            [
                'group', Rules::KIND_BROAD, Rules::KIND_ANONYMOUS, Rules::KIND_EXTERNAL, Rules::KIND_BROAD, 'user',
                Rules::KIND_EXTERNAL,
            ],
            array_column($parsed['rows'], 'type')
        );
        $this->assertSame([0, 0, 1, 1, 1, 0, 0], array_column($parsed['rows'], 'depth'));
        $this->assertSame(Rules::SCOPE_MEMBER, $parsed['rows'][6]['scope']);
        $this->assertSame(Rules::SCOPE_LINK, $parsed['rows'][2]['scope']);
        $this->assertSame(['missing_site'], M365ShareRules::parseCsv("Identity,Roles\na,read\n")['errors']);
        $this->assertSame(['missing_rights'], M365ShareRules::parseCsv("Site,Identity\na,b\n")['errors']);
    }

    /**
     * Faux Microsoft Graph : réponses reprises des exemples de la documentation (collections dans
     * « value », un objet seul pour GET /users/{id}). Le suffixe le plus long l'emporte.
     *
     * @param array<string, list<array<string, mixed>>|array{'@entity': array<string, mixed>}|int> $routes
     *     fin d'adresse => éléments, objet seul (« @entity ») ou statut HTTP
     * @param list<array{url: string, headers: array<string, string>}> $seen requêtes GET reçues
     */
    private static function client(array $routes, int &$gets = 0, array &$seen = []): EntraGraphClient
    {
        uksort($routes, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return new EntraGraphClient(
            'exemple.onmicrosoft.com',
            '11111111-2222-3333-4444-555555555555',
            'secret-fictif',
            static function (
                string $method,
                string $url,
                array $headers,
                ?string $body
            ) use (
                $routes,
                &$gets,
                &$seen
            ): array {
                if ($method === 'POST') {
                    return ['status' => 200, 'body' => '{"access_token":"jeton-fictif"}', 'retry_after' => 0];
                }
                $gets++;
                $seen[] = ['url' => $url, 'headers' => $headers];
                $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));
                foreach ($routes as $suffix => $answer) {
                    if (str_ends_with($path, (string) $suffix)) {
                        if (is_int($answer)) {
                            return ['status' => $answer, 'body' => '', 'retry_after' => 0];
                        }
                        $json = isset($answer['@entity']) ? $answer['@entity'] : ['value' => $answer];

                        return ['status' => 200, 'retry_after' => 0, 'body' => (string) json_encode($json)];
                    }
                }

                return ['status' => 200, 'body' => '{"value":[]}', 'retry_after' => 0];
            }
        );
    }

    public function testReaderSharePoint(): void
    {
        $gets = 0;
        $members = ['roles' => ['write'], 'grantedToV2' => ['siteGroup' => ['id' => '5', 'displayName' => 'Members']]];
        $client = self::client([
            '/organization'       => [['verifiedDomains' => [['name' => 'exemple.test']]]],
            // #1086 : GET /sites/getAllSites (et non sites?search=*), sites personnels par isPersonalSite.
            '/sites/getAllSites'  => [
                [
                    'id' => 's1', 'name' => 'Finance', 'isPersonalSite' => false,
                    'webUrl' => 'https://exemple.sharepoint.com/sites/finance',
                ],
                [
                    'id' => 's2', 'name' => 'Paul', 'isPersonalSite' => true,
                    'webUrl' => 'https://exemple-my.sharepoint.com/personal/paul',
                ],
                ['id' => 's3', 'name' => 'Vide', 'webUrl' => 'https://exemple.sharepoint.com/sites/vide'],
            ],
            '/sites/s1/drive/root/permissions' => [$members],
            '/sites/s1/drive/root/children' => [
                [
                    'id' => 'i1', 'name' => 'Budget', 'webUrl' => 'https://exemple.sharepoint.com/sites/finance/Budget',
                    'shared' => ['scope' => 'anonymous'], 'parentReference' => ['driveId' => 'd1'],
                ],
                ['id' => 'i2', 'name' => 'Prive', 'parentReference' => ['driveId' => 'd1']],
            ],
            // Droits effectifs : celui de la racine revient, sans inheritedFrom (SharePoint ne le renvoie pas).
            '/drives/d1/items/i1/permissions' => [
                ['roles' => ['read'], 'link' => ['scope' => 'anonymous', 'type' => 'view']],
                $members,
                ['roles' => ['read'], 'grantedToV2' => ['user' => ['id' => self::U2, 'displayName' => 'Partenaire']]],
            ],
            '/users/' . self::U2 => ['@entity' => [
                'id' => self::U2, 'userPrincipalName' => 'p_partenaire.test#EXT#@exemple.onmicrosoft.com',
                'mail' => 'p@partenaire.test', 'userType' => 'Guest',
            ]],
            '/sites/s3/drive/root/permissions' => 404,
        ], $gets);
        $read = (new M365ShareReader($client, 'exemple.onmicrosoft.com'))->read(M365ShareRules::SOURCE_SHAREPOINT);
        $this->assertSame('', $read['error']);
        $this->assertSame(
            ['group', Rules::KIND_ANONYMOUS, Rules::KIND_EXTERNAL],
            array_column($read['rows'], 'type'),
            'Le droit hérité de la racine n\'est compté qu\'une fois.'
        );
        $this->assertSame([0, 1, 1], array_column($read['rows'], 'depth'));
        $this->assertTrue($read['rows'][1]['is_protected']);
        $this->assertFalse($read['rows'][1]['is_inherited']);
        $this->assertSame('p_partenaire.test#EXT#@exemple.onmicrosoft.com', $read['rows'][2]['identity']);
        $this->assertSame(7, $gets, 'Le site personnel est ignoré, le site sans bibliothèque passé.');
    }

    public function testReaderOneDriveIgnoresTheOwnerAndInheritedRights(): void
    {
        $owner = ['roles' => ['owner'], 'grantedToV2' => ['user' => ['id' => self::U1, 'displayName' => 'Alice']]];
        $client = self::client([
            '/organization' => [['verifiedDomains' => [['name' => 'exemple.test']]]],
            '/users'        => [
                ['id' => self::U1, 'displayName' => 'Alice', 'userPrincipalName' => 'alice@exemple.test'],
                ['id' => self::U2, 'userPrincipalName' => 'x#EXT#@exemple.onmicrosoft.com', 'userType' => 'Guest'],
            ],
            '/users/' . self::U1 => ['@entity' => [
                'id' => self::U1, 'userPrincipalName' => 'alice@exemple.test', 'userType' => 'Member',
            ]],
            '/users/' . self::U1 . '/drive/root/children' => [
                ['id' => 'f1', 'name' => 'Notes', 'shared' => [], 'parentReference' => ['driveId' => 'od1']],
            ],
            '/users/' . self::U1 . '/drive/root/permissions' => [$owner],
            '/drives/od1/items/f1/permissions' => [
                $owner,
                ['roles' => ['write'], 'link' => ['scope' => 'organization', 'type' => 'edit']],
            ],
        ]);
        $read = (new M365ShareReader($client, 'exemple.onmicrosoft.com'))->read(M365ShareRules::SOURCE_ONEDRIVE);
        $this->assertSame('', $read['error']);
        $this->assertSame([Rules::KIND_BROAD], array_column($read['rows'], 'type'));
        $this->assertSame('alice@exemple.test', $read['rows'][0]['owner']);
    }

    public function testReaderTeamsAndErrors(): void
    {
        $gets = 0;
        $seen = [];
        $client = self::client([
            '/groups'          => [['id' => 't1', 'displayName' => 'Atlas', 'visibility' => 'Private']],
            '/groups/t1/owners' => [['id' => 'o1', 'userPrincipalName' => 'chef@exemple.test']],
            '/groups/t1/members' => [
                ['id' => 'g1', 'userPrincipalName' => 'x#EXT#@exemple.onmicrosoft.com', 'userType' => 'Guest'],
            ],
        ], $gets, $seen);
        $read = (new M365ShareReader($client, 'exemple.onmicrosoft.com'))->read(M365ShareRules::SOURCE_TEAMS);
        $this->assertSame(['user', Rules::KIND_EXTERNAL], array_column($read['rows'], 'type'));
        // #1086 : liste des équipes telle que documentée ; propriétaires et membres en requête avancée.
        $groups = $seen[1];
        $this->assertStringContainsString(
            "resourceProvisioningOptions/Any(x:x eq 'Team')",
            rawurldecode($groups['url'])
        );
        $this->assertArrayNotHasKey('ConsistencyLevel', $groups['headers']);
        foreach ([$seen[2], $seen[3]] as $relation) {
            $this->assertSame('eventual', $relation['headers']['ConsistencyLevel'] ?? '');
            $this->assertStringContainsString('$count=true', $relation['url']);
        }

        $forbidden = self::client(['/sites/getAllSites' => 403]);
        $read = (new M365ShareReader($forbidden, 'exemple.onmicrosoft.com'))->read(M365ShareRules::SOURCE_SHAREPOINT);
        $this->assertSame(EntraGraphClient::ERROR_FORBIDDEN, $read['error']);
        $this->assertSame([], $read['rows']);

        $unknown = (new M365ShareReader($forbidden, 'exemple.onmicrosoft.com'))->read('ftp');
        $this->assertSame(EntraGraphClient::ERROR_INVALID, $unknown['error']);
    }

    public function testCollectionStaysOnGraph(): void
    {
        $client = self::client([]);
        $result = $client->fetchCollection('https://ailleurs.test/v1.0/sites');
        $this->assertSame(EntraGraphClient::ERROR_INVALID, $result['error']);
        $this->assertSame(0, $client->requests());
    }
}
