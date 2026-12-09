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

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Tests\Services\Mcp;

use GlpiPlugin\Grcmanager\Services\Mcp\McpServer;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolProvider;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolResources;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolResult;
use PHPUnit\Framework\TestCase;

/**
 * Issue #1433 : ressources MCP adossées aux outils, d'après
 * https://modelcontextprotocol.io/specification/2026-07-28/server/resources (resources/list,
 * resources/templates/list, resources/read, erreur -32602 « Resource not found »),
 * https://modelcontextprotocol.io/specification/2026-07-28/server/utilities/caching (ttlMs et
 * cacheScope obligatoires sur ces trois résultats) et, pour les versions anciennes,
 * https://modelcontextprotocol.io/specification/2025-11-25/server/resources (erreur -32002).
 */
final class McpResourcesTest extends TestCase
{
    private const META = '"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28",'
        . '"io.modelcontextprotocol/clientInfo":{"name":"ExampleClient","version":"1.0.0"},'
        . '"io.modelcontextprotocol/clientCapabilities":{}}';

    /** @var list<string> outils visibles du faux fournisseur */
    private array $visible = ['grc_get_audit', 'grc_list_findings'];

    private function provider(): McpToolProvider
    {
        $visible = $this->visible;

        return new class ($visible) implements McpToolProvider {
            /**
             * @param list<string> $visible
             */
            public function __construct(private readonly array $visible)
            {
            }

            public function tools(): array
            {
                return array_map(static fn (string $name): array => [
                    'name' => $name, 'inputSchema' => ['type' => 'object'],
                ], $this->visible);
            }

            public function call(string $name, array $arguments): McpToolResult
            {
                if ($name === 'grc_get_audit' && ($arguments['id'] ?? 0) !== 7) {
                    throw new McpToolError('Audit not found or not visible with your rights.');
                }

                return new McpToolResult(['tool' => $name, 'arguments' => $arguments], 1);
            }
        };
    }

    private function server(): McpServer
    {
        $tools = $this->provider();

        $info = ['name' => 'glpi-grcmanager', 'version' => '9.9.9'];

        return new McpServer($tools, $info, '', new McpToolResources($tools));
    }

    /**
     * @return array<string, mixed>
     */
    private function modern(string $method, string $params = '', ?string $name = null): array
    {
        $headers = ['mcp-protocol-version' => '2026-07-28', 'mcp-method' => $method];
        if ($name !== null) {
            $headers['mcp-name'] = $name;
        }
        $body = '{"jsonrpc":"2.0","id":1,"method":"' . $method . '","params":{' . self::META
            . ($params !== '' ? ',' . $params : '') . '}}';
        $response = $this->server()->handle('POST', $headers, $body);
        $decoded = json_decode($response->body, true);
        $this->assertIsArray($decoded, $response->body);

        return ['status' => $response->status, 'body' => $decoded, 'tool' => $response->tool];
    }

    public function testTheResourcesCapabilityIsDeclared(): void
    {
        $discover = $this->modern('server/discover')['body']['result'];
        $this->assertArrayHasKey('resources', $discover['capabilities']);
        $legacy = $this->server()->handle('POST', [], '{"jsonrpc":"2.0","id":1,"method":"initialize","params":'
            . '{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"c","version":"1"}}}');
        $this->assertStringContainsString('"resources":{}', $legacy->body);
    }

    public function testOnlyTheResourcesOfVisibleToolsAreListed(): void
    {
        $result = $this->modern('resources/list')['body']['result'];
        $this->assertSame('complete', $result['resultType']);
        $this->assertSame(['grcmanager://audits/open-findings'], array_column($result['resources'], 'uri'));
        $this->assertSame('application/json', $result['resources'][0]['mimeType']);
        $this->assertSame('private', $result['cacheScope']);
        $this->assertSame(60000, $result['ttlMs']);

        $templates = $this->modern('resources/templates/list')['body']['result'];
        $this->assertSame(['grcmanager://audits/{id}'], array_column($templates['resourceTemplates'], 'uriTemplate'));
        $this->assertSame('private', $templates['cacheScope']);

        $this->visible = [];
        $this->assertSame([], $this->modern('resources/list')['body']['result']['resources']);
    }

    public function testReadingAResourceCallsItsTool(): void
    {
        $uri = 'grcmanager://audits/7';
        $read = $this->modern('resources/read', '"uri":"' . $uri . '"', $uri);
        $this->assertSame(200, $read['status']);
        $content = $read['body']['result']['contents'][0];
        $this->assertSame($uri, $content['uri']);
        $this->assertSame('application/json', $content['mimeType']);
        $this->assertSame(['tool' => 'grc_get_audit', 'arguments' => ['id' => 7]], json_decode($content['text'], true));
        $this->assertSame(0, $read['body']['result']['ttlMs'], 'Données vivantes : aussitôt périmées.');
        $this->assertSame('private', $read['body']['result']['cacheScope']);
        $this->assertSame($uri, $read['tool'], 'Lecture tracée au journal.');

        $fixed = 'grcmanager://audits/open-findings';
        $list = $this->modern('resources/read', '"uri":"' . $fixed . '"', $fixed)['body']['result']['contents'][0];
        $this->assertSame(['open' => true, 'limit' => 50], json_decode($list['text'], true)['arguments']);
    }

    public function testAnInvisibleOrUnknownResourceIsNotFound(): void
    {
        $uris = ['grcmanager://audits/8', 'grcmanager://suppliers', 'grcmanager://audits/0', 'file:///etc/passwd'];
        foreach ($uris as $uri) {
            $read = $this->modern('resources/read', '"uri":' . json_encode($uri), $uri);
            $this->assertSame(200, $read['status'], $uri);
            $this->assertSame(-32602, $read['body']['error']['code'], $uri);
            $this->assertSame('Resource not found', $read['body']['error']['message'], $uri);
            $this->assertSame($uri, $read['body']['error']['data']['uri'], $uri);
            $this->assertArrayNotHasKey('result', $read['body'], 'Jamais de liste de contenus vide.');
        }
        $legacy = $this->server()->handle(
            'POST',
            ['mcp-protocol-version' => '2025-11-25'],
            '{"jsonrpc":"2.0","id":2,"method":"resources/read","params":{"uri":"grcmanager://audits/8"}}'
        );
        $this->assertSame(-32002, json_decode($legacy->body, true)['error']['code'], 'Code des versions anciennes.');
    }

    public function testInvalidRequestsAreRefused(): void
    {
        $this->assertSame(-32602, $this->modern('resources/read', '"uri":42')['body']['error']['code']);
        $this->assertSame(-32602, $this->modern('resources/list', '"cursor":"x"')['body']['error']['code']);
        $mismatch = $this->modern('resources/read', '"uri":"grcmanager://audits/7"', 'grcmanager://audits/8');
        $this->assertSame(400, $mismatch['status']);
        $this->assertSame(-32020, $mismatch['body']['error']['code'], 'Mcp-Name comparé à l\'URI du corps.');
    }

    public function testUrisAreMatchedExactly(): void
    {
        $this->assertSame(['grc_get_audit', ['id' => 12]], McpToolResources::resolve('grcmanager://audits/12'));
        $this->assertSame(
            ['grc_list_continuity_plans', ['limit' => 50]],
            McpToolResources::resolve('grcmanager://continuity/plans')
        );
        foreach (
            [
                'grcmanager://audits/12/', 'GRCMANAGER://audits/12', 'grcmanager://audits/012',
                'grcmanager://audits/1%32', 'grcmanager://audits/99999999999', 'grcmanager://audits/12?x=1',
                'grcmanager://audits/' . str_repeat('1', 300), "grcmanager://audits/12\n",
            ] as $uri
        ) {
            $this->assertNull(McpToolResources::resolve($uri), $uri);
        }
    }
}
