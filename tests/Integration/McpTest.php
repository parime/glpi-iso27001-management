<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-iso27001-management
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Config;
use GlpiPlugin\Grcmanager\Install\McpTables;
use GlpiPlugin\Grcmanager\McpEndpoint;
use GlpiPlugin\Grcmanager\McpSettings;
use GlpiPlugin\Grcmanager\McpToken;
use GlpiPlugin\Grcmanager\McpTools;
use GlpiPlugin\Grcmanager\Risk;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use PluginGrcmanagerSecurityIncident;

/**
 * Issue #876 : serveur MCP en lecture seule. Ce qu'un utilisateur ne voit pas dans l'interface
 * (autre entité, droit absent, incident d'autrui) ne sort pas non plus par MCP ; jetons hachés,
 * révocables, à expiration ; serveur désactivé par défaut.
 */
final class McpTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    private static function tools(array $scopes = McpRules::SCOPES): McpTools
    {
        return new McpTools($scopes, date('Y-m-d'));
    }

    /**
     * @return list<string>
     */
    private static function toolNames(McpTools $tools): array
    {
        return array_column($tools->tools(), 'name');
    }

    private function limitToEntities(array $entities): void
    {
        $_SESSION['glpiactiveentities'] = $entities;
        $_SESSION['glpiactiveentities_string'] = self::entitiesString($entities);
        $_SESSION['glpiactive_entity'] = $entities[0];
    }

    public function testTheServerIsDisabledByDefaultAndIncidentsAreNotExposedByDefault(): void
    {
        Config::deleteConfigurationValues(McpSettings::CONTEXT, McpTables::CONFIG_KEYS);

        $settings = McpSettings::all();
        $this->assertFalse($settings['enabled']);
        $this->assertNotContains(McpRules::SCOPE_INCIDENTS, $settings['scopes']);
        $this->assertSame(McpRules::DEFAULT_RATE_LIMIT, $settings['rate_limit']);

        $response = McpEndpoint::process('POST', [], '{}', '192.0.2.10');
        $this->assertSame(404, $response->status, 'A disabled server does not even reveal that it exists.');
    }

    public function testRequestsWithoutAValidTokenAreRefused(): void
    {
        Config::setConfigurationValues(McpSettings::CONTEXT, [McpTables::ENABLED_KEY => 1]);
        $body = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';

        $this->assertSame(401, McpEndpoint::process('POST', [], $body, '192.0.2.11')->status);
        $forged = ['authorization' => 'Bearer glpigrc_1_' . str_repeat('0', 64)];
        $invalid = McpEndpoint::process('POST', $forged, $body, '192.0.2.11');
        $this->assertSame(401, $invalid->status);
        $this->assertStringContainsString('invalid_token', $invalid->headers['WWW-Authenticate'] ?? '');
        $this->assertSame(405, McpEndpoint::process('GET', [], '', '192.0.2.11')->status);
        $this->assertSame(
            403,
            McpEndpoint::process('POST', ['origin' => 'https://attacker.example'], $body, '192.0.2.11')->status,
            'A browser page of another site cannot call the server.'
        );
    }

    public function testTokensAreHashedRevocableAndExpire(): void
    {
        global $DB;

        $owner = $this->createTestUser('Mcp', 'Owner');
        $token = McpToken::generate($owner, 'Test assistant', 30);
        $this->assertMatchesRegularExpression('/^glpigrc_\d+_[0-9a-f]{64}$/', $token);

        $found = McpToken::find($token);
        $this->assertIsArray($found);
        $this->assertSame($owner, $found['users_id']);

        $row = $DB->request(['FROM' => McpTables::TOKENS, 'WHERE' => ['id' => $found['id']]])->current();
        $secret = substr($token, strrpos($token, '_') + 1);
        $this->assertSame(hash('sha256', $secret), $row['token_hash'], 'Only the hash is stored.');
        $this->assertStringNotContainsString($secret, (string) json_encode($row));
        $this->assertSame(
            date('Y-m-d', strtotime('+30 days')),
            substr((string) $row['date_expiration'], 0, 10)
        );

        $this->assertNull(McpToken::find(substr($token, 0, -1) . 'x'), 'A tampered token is refused.');

        $other = $this->createTestUser('Mcp', 'Other');
        $this->assertFalse(
            McpToken::revoke($found['id'], $other, false),
            'Nobody revokes the token of another user without the right.'
        );
        $this->assertTrue(McpToken::revoke($found['id'], $owner, false));
        $this->assertNull(McpToken::find($token), 'A revoked token is refused.');

        $expiring = McpToken::generate($owner, 'Expired assistant', 5);
        $DB->update(
            McpTables::TOKENS,
            ['date_expiration' => date('Y-m-d H:i:s', strtotime('-1 minute'))],
            ['id' => McpToken::find($expiring)['id'] ?? 0]
        );
        $this->assertNull(McpToken::find($expiring), 'An expired token is refused.');
    }

    public function testARiskOfAnotherEntityDoesNotLeak(): void
    {
        $marker = 'MCP876-' . random_int(100000, 999999);
        $entityA = $this->createTestEntity(0, 'MCP entity A ' . $marker);
        $entityB = $this->createTestEntity(0, 'MCP entity B ' . $marker);
        $common = ['category' => 'technical', 'status' => 'identified'];
        $riskA = (int) (new Risk())->add(['title' => $marker . ' A', 'entities_id' => $entityA] + $common);
        $riskB = (int) (new Risk())->add(['title' => $marker . ' B', 'entities_id' => $entityB] + $common);
        $this->assertGreaterThan(0, $riskA);
        $this->assertGreaterThan(0, $riskB);

        // Administrator: both risks.
        $all = self::tools()->call('grc_list_risks', ['search' => $marker])->data['items'];
        $this->assertEqualsCanonicalizing([$riskA, $riskB], array_column($all, 'id'));

        // User limited to entity A: only the risk of A, by the list and by the record.
        $this->limitToEntities([$entityA]);
        $tools = self::tools();
        $visible = $tools->call('grc_list_risks', ['search' => $marker])->data['items'];
        $this->assertSame([$riskA], array_column($visible, 'id'));
        $this->assertSame($riskA, $tools->call('grc_get_risk', ['id' => $riskA])->data['risk']['id']);

        try {
            $tools->call('grc_get_risk', ['id' => $riskB]);
            $this->fail('The risk of entity B must not be readable from entity A.');
        } catch (McpToolError $e) {
            $this->assertStringContainsString('not found or not visible', $e->getMessage());
        }
    }

    public function testAToolWithoutTheRightOrOutOfScopeIsNeitherListedNorCallable(): void
    {
        $_SESSION['glpiactiveprofile'][Risk::RIGHTNAME] = 0;
        $tools = self::tools();
        $this->assertNotContains('grc_list_risks', self::toolNames($tools));
        $this->expectException(McpToolError::class);
        $tools->call('grc_list_risks', []);
    }

    public function testADomainThatIsNotExposedGivesNoTool(): void
    {
        $names = self::toolNames(self::tools([McpRules::SCOPE_SOA]));
        $this->assertNotContains('grc_list_risks', $names);
        $this->assertNotContains('grc_list_security_incidents', $names);
        $this->assertNotContains('grc_list_evidence', $names);
    }

    public function testAnIncidentOfSomeoneElseStaysHiddenWithReadMy(): void
    {
        $marker = 'MCP876-' . random_int(100000, 999999);
        $incidentId = (int) (new PluginGrcmanagerSecurityIncident())->add([
            'name' => $marker, 'entities_id' => 0, 'content' => 'Test incident.',
        ]);
        $this->assertGreaterThan(0, $incidentId);

        $all = self::tools()->call('grc_list_security_incidents', ['search' => $marker])->data['items'];
        $this->assertSame([$incidentId], array_column($all, 'id'));

        $reader = $this->createTestUser('Mcp', 'Reader');
        $_SESSION['glpiID'] = $reader;
        $_SESSION['glpigroups'] = [];
        $right = PluginGrcmanagerSecurityIncident::$rightname;
        $_SESSION['glpiactiveprofile'][$right] = PluginGrcmanagerSecurityIncident::READMY;

        $tools = self::tools();
        $this->assertSame([], $tools->call('grc_list_security_incidents', ['search' => $marker])->data['items']);
        $this->expectException(McpToolError::class);
        $tools->call('grc_get_security_incident', ['id' => $incidentId]);
    }

    public function testInvalidArgumentsAreRefusedBeforeAnyRead(): void
    {
        $tools = self::tools();
        $invalid = [['limit' => 1000], ['unknown' => 1], ['status' => 'not-a-status'], ['cursor' => 'garbage']];
        foreach ($invalid as $arguments) {
            try {
                $tools->call('grc_list_risks', $arguments);
                $this->fail('Refused: ' . json_encode($arguments));
            } catch (McpToolError) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
