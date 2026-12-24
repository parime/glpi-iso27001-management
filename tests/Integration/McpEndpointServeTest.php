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

namespace GlpiPlugin\Grcmanager\Tests\Integration;

use Config;
use GlpiPlugin\Grcmanager\Install\McpTables;
use GlpiPlugin\Grcmanager\McpEndpoint;
use GlpiPlugin\Grcmanager\McpSettings;
use GlpiPlugin\Grcmanager\McpToken;
use GlpiPlugin\Grcmanager\Services\Mcp\McpProtocol;
use User;

/**
 * Issue #876 (couverture) : point d'entrée du serveur MCP. serve() lit la requête dans $_SERVER
 * (en-têtes HTTP_*, Content-Type, Authorization relayé par le serveur web) et écrit la réponse ;
 * process() avec un jeton valide ouvre la session de son propriétaire, appelle l'outil, trace
 * l'appel au journal de GLPI et compte l'appel ; un compte désactivé est refusé. Aucune assertion
 * sur un libellé traduit.
 */
final class McpEndpointServeTest extends GrcmanagerIntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $savedSession = [];

    /** @var array<string, mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSession = $_SESSION;
        $this->savedServer = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        $_SESSION = $this->savedSession;
        parent::tearDown();
    }

    private static function ip(): string
    {
        return '203.0.113.' . random_int(1, 254) . '-' . bin2hex(random_bytes(4));
    }

    private function enable(bool $enabled = true): void
    {
        Config::setConfigurationValues(McpSettings::CONTEXT, [McpTables::ENABLED_KEY => $enabled ? 1 : 0]);
    }

    private function serve(): string
    {
        ob_start();
        try {
            McpEndpoint::serve();
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function securityEvents(): int
    {
        return countElementsInTable('glpi_events', ['type' => McpToken::class, 'service' => 'security']);
    }

    /** Appel de l'outil « état de la SoA » au format du protocole. */
    private static function soaCall(): array
    {
        $version = McpProtocol::MODERN_VERSIONS[0];
        $headers = [
            McpProtocol::HEADER_PROTOCOL_VERSION => $version,
            McpProtocol::HEADER_METHOD           => 'tools/call',
            McpProtocol::HEADER_NAME             => 'grc_soa_status',
        ];
        $body = (string) json_encode([
            'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call',
            'params'  => [
                'name' => 'grc_soa_status', 'arguments' => new \stdClass(),
                '_meta' => [
                    McpProtocol::META_PROTOCOL_VERSION    => $version,
                    McpProtocol::META_CLIENT_CAPABILITIES => new \stdClass(),
                    McpProtocol::META_CLIENT_INFO         => ['name' => 'phpunit', 'version' => '1'],
                ],
            ],
        ]);

        return [$headers, $body];
    }

    public function testServeReadsTheRequestAndWritesTheResponse(): void
    {
        // Serveur désactivé : 404 sans corps.
        $this->enable(false);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $this->assertSame('', $this->serve());

        // Activé : une requête GET n'est pas acceptée (405, sans corps).
        $this->enable();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['CONTENT_TYPE'] = 'application/json';
        $this->assertSame('', $this->serve());

        // Origine d'un autre site : refus JSON-RPC écrit dans la réponse.
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['HTTP_ORIGIN'] = 'https://site-tiers.example';
        $refused = json_decode($this->serve(), true);
        $this->assertSame(McpProtocol::APP_FORBIDDEN, $refused['error']['code'] ?? null);

        // Jeton relayé par le serveur web (REDIRECT_HTTP_AUTHORIZATION) : reconnu comme faux, 401.
        unset($_SERVER['HTTP_ORIGIN']);
        $_SERVER['REMOTE_ADDR'] = self::ip();
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer glpigrc_1_' . str_repeat('b', 64);
        $events = $this->securityEvents();
        $unauthorized = json_decode($this->serve(), true);
        $this->assertSame(McpProtocol::APP_UNAUTHORIZED, $unauthorized['error']['code'] ?? null);
        $this->assertSame($events + 1, $this->securityEvents(), 'Jeton faux tracé.');
    }

    public function testValidTokenCallsTheToolWithTheRightsOfItsOwner(): void
    {
        $this->enable();
        $token = McpToken::generate((int) $_SESSION['glpiID'], 'PHPU assistant appel', 30);
        $found = McpToken::find($token);
        $this->assertIsArray($found);
        $events = $this->securityEvents();
        [$headers, $body] = self::soaCall();

        $response = McpEndpoint::process('POST', $headers + ['authorization' => 'Bearer ' . $token], $body, self::ip());
        $_SESSION = $this->savedSession;

        $this->assertSame(200, $response->status);
        $this->assertSame('grc_soa_status', $response->tool);
        $this->assertFalse($response->toolError);
        $this->assertSame(3, $response->decoded()['id']);
        $this->assertSame($events + 1, $this->securityEvents(), 'Appel tracé au journal de GLPI.');
        $this->assertSame(1, (int) McpToken::find($token)['call_count'], 'Appel compté.');
    }

    public function testTokenOfADisabledAccountIsRefused(): void
    {
        $this->enable();
        $user = new User();
        $usersId = (int) $user->add(['name' => 'phpu-mcp-' . bin2hex(random_bytes(3)), 'is_active' => 1]);
        $this->assertGreaterThan(0, $usersId);
        $token = McpToken::generate($usersId, 'PHPU assistant compte désactivé', 30);
        $this->assertTrue($user->update(['id' => $usersId, 'is_active' => 0]));
        [$headers, $body] = self::soaCall();

        $response = McpEndpoint::process('POST', $headers + ['authorization' => 'Bearer ' . $token], $body, self::ip());
        $_SESSION = $this->savedSession;

        $this->assertSame(403, $response->status);
        $this->assertSame(McpProtocol::APP_FORBIDDEN, $response->decoded()['error']['code'] ?? null);
    }
}
