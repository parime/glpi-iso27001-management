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

use GlpiPlugin\Grcmanager\Services\Mcp\McpProtocol;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;
use GlpiPlugin\Grcmanager\Services\Mcp\McpServer;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolError;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolProvider;
use GlpiPlugin\Grcmanager\Services\Mcp\McpToolResult;
use PHPUnit\Framework\TestCase;

/**
 * Issue #876 : protocole MCP, sur les messages d'exemple de la spécification officielle
 * (https://github.com/modelcontextprotocol/specification/tree/main/schema/2026-07-28/examples :
 * DiscoverRequest/server-discover-request.json, ListToolsRequest/list-tools-request.json,
 * CallToolRequest/call-tool-request.json, UnsupportedProtocolVersionError/unsupported-version.json,
 * HeaderMismatchError/header-mismatch.json, InvalidParamsError/*.json, ParseError/invalid-json.json)
 * et ceux des pages de la spécification (initialize de 2025-11-25).
 */
final class McpServerTest extends TestCase
{
    /** Exemple officiel DiscoverRequest/server-discover-request.json. */
    private const DISCOVER = '{"jsonrpc":"2.0","id":"discover-1","method":"server/discover","params":{"_meta":{'
        . '"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientInfo":'
        . '{"name":"ExampleClient","version":"1.0.0"},"io.modelcontextprotocol/clientCapabilities":{}}}}';

    /** Exemple officiel ListToolsRequest/list-tools-request.json. */
    private const LIST_TOOLS = '{"jsonrpc":"2.0","id":"list-tools-example","method":"tools/list","params":{"_meta":{'
        . '"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientInfo":'
        . '{"name":"ExampleClient","version":"1.0.0"},"io.modelcontextprotocol/clientCapabilities":{}}}}';

    /** Exemple officiel CallToolRequest/call-tool-request.json. */
    private const CALL_TOOL = '{"jsonrpc":"2.0","id":"call-tool-example","method":"tools/call","params":{"_meta":{'
        . '"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientInfo":'
        . '{"name":"ExampleClient","version":"1.0.0"},"io.modelcontextprotocol/clientCapabilities":{}},'
        . '"name":"get_weather","arguments":{"location":"New York"}}}';

    /** Requête initialize de la page Lifecycle (2025-11-25), capacités du client réduites. */
    private const INITIALIZE = '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25",'
        . '"capabilities":{"roots":{"listChanged":true},"sampling":{}},"clientInfo":{"name":"ExampleClient",'
        . '"title":"Example Client Display Name","version":"1.0.0"}}}';

    /** @var list<array{string, array<string, mixed>}> */
    private array $calls = [];

    private function server(): McpServer
    {
        $test = $this;
        $provider = new class ($test) implements McpToolProvider {
            public function __construct(private readonly McpServerTest $test)
            {
            }

            public function tools(): array
            {
                return [[
                    'name'        => 'get_weather',
                    'title'       => 'Weather Information Provider',
                    'description' => 'Get current weather information for a location',
                    'inputSchema' => [
                        'type'       => 'object',
                        'properties' => ['location' => ['type' => 'string', 'description' => 'City name or zip code']],
                        'required'   => ['location'],
                    ],
                    'annotations' => ['readOnlyHint' => true],
                ]];
            }

            public function call(string $name, array $arguments): McpToolResult
            {
                $this->test->recordCall($name, $arguments);
                if (($arguments['location'] ?? '') === '') {
                    throw new McpToolError('Invalid location: give a city name.');
                }

                return new McpToolResult(['items' => [['city' => $arguments['location'], 'temperature' => 22.5]]], 1);
            }
        };

        return new McpServer($provider, ['name' => 'glpi-grcmanager', 'version' => '9.9.9'], 'Read-only GRC data.');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function recordCall(string $name, array $arguments): void
    {
        $this->calls[] = [$name, $arguments];
    }

    /**
     * En-têtes d'une requête moderne conforme (MCP-Protocol-Version, Mcp-Method, Mcp-Name).
     *
     * @return array<string, string>
     */
    private static function modernHeaders(string $method, ?string $name = null): array
    {
        $headers = [
            'content-type'         => 'application/json',
            'accept'               => 'application/json, text/event-stream',
            'mcp-protocol-version' => '2026-07-28',
            'mcp-method'           => $method,
        ];
        if ($name !== null) {
            $headers['mcp-name'] = $name;
        }

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $body): array
    {
        $decoded = json_decode($body, true);
        self::assertIsArray($decoded, $body);

        return $decoded;
    }

    public function testServerDiscoverAnswersWithTheVersionsAndCapabilities(): void
    {
        $response = $this->server()->handle('POST', self::modernHeaders('server/discover'), self::DISCOVER);
        $this->assertSame(200, $response->status);
        $this->assertSame('application/json', $response->headers['Content-Type']);
        $body = self::decode($response->body);
        $this->assertSame('2.0', $body['jsonrpc']);
        $this->assertSame('discover-1', $body['id']);
        $this->assertSame('complete', $body['result']['resultType']);
        $this->assertContains('2026-07-28', $body['result']['supportedVersions']);
        $this->assertContains('2025-11-25', $body['result']['supportedVersions']);
        $this->assertArrayHasKey('tools', $body['result']['capabilities']);
        $this->assertSame('private', $body['result']['cacheScope']);
        $this->assertIsInt($body['result']['ttlMs']);
        $this->assertSame('glpi-grcmanager', $body['result']['_meta']['io.modelcontextprotocol/serverInfo']['name']);
        // `capabilities.tools` est un objet JSON, jamais une liste.
        $this->assertStringContainsString('"tools":{}', $response->body);
    }

    public function testToolsListReturnsTheToolsOfTheCaller(): void
    {
        $response = $this->server()->handle('POST', self::modernHeaders('tools/list'), self::LIST_TOOLS);
        $this->assertSame(200, $response->status);
        $body = self::decode($response->body);
        $this->assertSame('list-tools-example', $body['id']);
        $this->assertSame('complete', $body['result']['resultType']);
        $this->assertSame(['get_weather'], array_column($body['result']['tools'], 'name'));
        $this->assertArrayNotHasKey('nextCursor', $body['result'], 'Une seule page.');
        $this->assertSame('private', $body['result']['cacheScope']);
    }

    public function testToolsCallReturnsStructuredContentAndItsTextCopy(): void
    {
        $response = $this->server()->handle('POST', self::modernHeaders('tools/call', 'get_weather'), self::CALL_TOOL);
        $this->assertSame(200, $response->status);
        $body = self::decode($response->body);
        $this->assertSame('call-tool-example', $body['id']);
        $this->assertFalse($body['result']['isError']);
        $this->assertSame('New York', $body['result']['structuredContent']['items'][0]['city']);
        $this->assertSame('text', $body['result']['content'][0]['type']);
        $text = json_decode($body['result']['content'][0]['text'], true);
        $this->assertSame($body['result']['structuredContent'], $text);
        $this->assertSame([['get_weather', ['location' => 'New York']]], $this->calls);
        $this->assertSame('get_weather', $response->tool);
        $this->assertSame(1, $response->resultCount);
        $this->assertSame('tools/call', $response->method);
    }

    public function testToolExecutionErrorIsAResultWithIsError(): void
    {
        $body = str_replace('"New York"', '""', self::CALL_TOOL);
        $response = $this->server()->handle('POST', self::modernHeaders('tools/call', 'get_weather'), $body);
        $this->assertSame(200, $response->status);
        $decoded = self::decode($response->body);
        $this->assertTrue($decoded['result']['isError']);
        $this->assertSame('Invalid location: give a city name.', $decoded['result']['content'][0]['text']);
        $this->assertTrue($response->toolError);
    }

    public function testAnOversizedResultIsRefusedWithoutItsContent(): void
    {
        $tools = new class implements McpToolProvider {
            public function tools(): array
            {
                return [['name' => 'get_weather', 'inputSchema' => ['type' => 'object']]];
            }

            public function call(string $name, array $arguments): McpToolResult
            {
                return new McpToolResult(['text' => str_repeat('x', McpRules::MAX_RESULT_BYTES)], 1);
            }
        };
        $server = new McpServer($tools, ['name' => 'test', 'version' => '1']);
        $response = $server->handle('POST', self::modernHeaders('tools/call', 'get_weather'), self::CALL_TOOL);
        $this->assertSame(200, $response->status);
        $this->assertTrue($response->toolError);
        $this->assertSame(0, $response->resultCount);
        $this->assertTrue(self::decode($response->body)['result']['isError']);
        $this->assertLessThan(2000, strlen($response->body));
    }

    public function testUnknownToolIsAProtocolError(): void
    {
        // InvalidParamsError/unknown-tool.json : -32602 « Unknown tool: invalid_tool_name ».
        $body = str_replace('"get_weather"', '"invalid_tool_name"', self::CALL_TOOL);
        $response = $this->server()->handle('POST', self::modernHeaders('tools/call', 'invalid_tool_name'), $body);
        $decoded = self::decode($response->body);
        $this->assertSame(-32602, $decoded['error']['code']);
        $this->assertSame('Unknown tool: invalid_tool_name', $decoded['error']['message']);
        $this->assertSame([], $this->calls, 'Aucun outil exécuté.');
    }

    public function testArgumentsMustBeAnObject(): void
    {
        // InvalidParamsError/malformed-tool-call.json.
        $body = str_replace('{"location":"New York"}', '["New York"]', self::CALL_TOOL);
        $response = $this->server()->handle('POST', self::modernHeaders('tools/call', 'get_weather'), $body);
        $decoded = self::decode($response->body);
        $this->assertSame(-32602, $decoded['error']['code']);
        $this->assertSame("Invalid params for tools/call: 'arguments' must be an object", $decoded['error']['message']);
    }

    public function testUnsupportedVersionListsTheSupportedVersions(): void
    {
        // UnsupportedProtocolVersionError/unsupported-version.json : -32022, data.supported, data.requested.
        $body = str_replace('"2026-07-28"', '"1900-01-01"', self::LIST_TOOLS);
        $headers = ['mcp-protocol-version' => '1900-01-01'] + self::modernHeaders('tools/list');
        $response = $this->server()->handle('POST', $headers, $body);
        $this->assertSame(400, $response->status);
        $decoded = self::decode($response->body);
        $this->assertSame(-32022, $decoded['error']['code']);
        $this->assertSame('Unsupported protocol version', $decoded['error']['message']);
        $this->assertSame('1900-01-01', $decoded['error']['data']['requested']);
        $this->assertSame(McpProtocol::supportedVersions(), $decoded['error']['data']['supported']);
    }

    public function testHeadersMustMatchTheBody(): void
    {
        // HeaderMismatchError/header-mismatch.json : -32020 et HTTP 400.
        $server = $this->server();
        $cases = [
            'version absente' => array_diff_key(self::modernHeaders('tools/list'), ['mcp-protocol-version' => 1]),
            'version fausse'  => ['mcp-protocol-version' => '2025-11-25'] + self::modernHeaders('tools/list'),
            'méthode absente' => array_diff_key(self::modernHeaders('tools/list'), ['mcp-method' => 1]),
            'méthode fausse'  => self::modernHeaders('tools/call'),
        ];
        foreach ($cases as $label => $headers) {
            $response = $server->handle('POST', $headers, self::LIST_TOOLS);
            $this->assertSame(400, $response->status, $label);
            $this->assertSame(-32020, self::decode($response->body)['error']['code'], $label);
        }
        $response = $server->handle('POST', self::modernHeaders('tools/call', 'foo'), self::CALL_TOOL);
        $this->assertSame(400, $response->status);
        $this->assertSame(
            "Header mismatch: Mcp-Name header value 'foo' does not match body value 'get_weather'",
            self::decode($response->body)['error']['message']
        );
        $response = $server->handle('POST', self::modernHeaders('tools/call'), self::CALL_TOOL);
        $this->assertSame(-32020, self::decode($response->body)['error']['code'], 'Mcp-Name absent.');
        $this->assertSame([], $this->calls);
        // Valeur encodée en Base64 (« =?base64?...?= ») : décodée avant comparaison.
        $encoded = '=?base64?' . base64_encode('get_weather') . '?=';
        $response = $server->handle('POST', self::modernHeaders('tools/call', $encoded), self::CALL_TOOL);
        $this->assertSame(200, $response->status);
    }

    public function testMissingRequiredMetaIsInvalidParams(): void
    {
        $body = str_replace(',"io.modelcontextprotocol/clientCapabilities":{}', '', self::LIST_TOOLS);
        $response = $this->server()->handle('POST', self::modernHeaders('tools/list'), $body);
        $this->assertSame(400, $response->status);
        $this->assertSame(-32602, self::decode($response->body)['error']['code']);
    }

    public function testUnknownMethodIsNotFound(): void
    {
        $body = str_replace('"tools/list"', '"prompts/list"', self::LIST_TOOLS);
        $response = $this->server()->handle('POST', self::modernHeaders('prompts/list'), $body);
        $this->assertSame(404, $response->status);
        $this->assertSame(-32601, self::decode($response->body)['error']['code']);
    }

    public function testMalformedMessages(): void
    {
        $server = $this->server();
        // ParseError/invalid-json.json.
        $response = $server->handle('POST', [], '{"jsonrpc":"2.0",');
        $this->assertSame(400, $response->status);
        $decoded = self::decode($response->body);
        $this->assertSame(-32700, $decoded['error']['code']);
        $this->assertSame('Parse error: Invalid JSON', $decoded['error']['message']);
        $this->assertArrayNotHasKey('id', $decoded, 'Identifiant illisible : omis.');
        foreach (
            [
                'lot' => '[' . self::LIST_TOOLS . ']',
                'scalaire' => '42',
                'id null' => '{"jsonrpc":"2.0","id":null,"method":"ping"}',
                'version JSON-RPC' => '{"jsonrpc":"1.0","id":1,"method":"ping"}',
                'méthode absente' => '{"jsonrpc":"2.0","id":1}',
                'params en liste' => '{"jsonrpc":"2.0","id":1,"method":"ping","params":[1]}',
            ] as $label => $body
        ) {
            $response = $server->handle('POST', [], $body);
            $this->assertSame(400, $response->status, $label);
            $this->assertSame(-32600, self::decode($response->body)['error']['code'], $label);
        }
        $response = $server->handle('POST', [], str_repeat(' ', 70000) . '{}');
        $this->assertSame(413, $response->status, 'Message trop gros.');
    }

    public function testOnlyPostIsAccepted(): void
    {
        foreach (['GET', 'DELETE', 'PUT'] as $method) {
            $response = $this->server()->handle($method, [], '');
            $this->assertSame(405, $response->status, $method);
            $this->assertSame('POST', $response->headers['Allow']);
            $this->assertSame('', $response->body);
        }
    }

    public function testNotificationsAreAcceptedWithoutBody(): void
    {
        $response = $this->server()->handle('POST', [], '{"jsonrpc":"2.0","method":"notifications/initialized"}');
        $this->assertSame(202, $response->status);
        $this->assertSame('', $response->body);
    }

    public function testLegacyInitializeNegotiatesTheVersion(): void
    {
        $server = $this->server();
        $response = $server->handle('POST', ['content-type' => 'application/json'], self::INITIALIZE);
        $this->assertSame(200, $response->status);
        $body = self::decode($response->body);
        $this->assertSame(1, $body['id']);
        $this->assertSame('2025-11-25', $body['result']['protocolVersion']);
        $this->assertSame('glpi-grcmanager', $body['result']['serverInfo']['name']);
        $this->assertFalse($body['result']['capabilities']['tools']['listChanged']);
        $this->assertArrayNotHasKey('resultType', $body['result'], 'Pas de resultType avant 2026-07-28.');
        $this->assertArrayNotHasKey('Mcp-Session-Id', $response->headers, 'Aucune session.');
        // Version demandée servie telle quelle, inconnue : la plus récente des anciennes.
        $older = $server->handle('POST', [], str_replace('2025-11-25', '2025-06-18', self::INITIALIZE));
        $this->assertSame('2025-06-18', self::decode($older->body)['result']['protocolVersion']);
        $unknown = $server->handle('POST', [], str_replace('2025-11-25', '2024-11-05', self::INITIALIZE));
        $this->assertSame('2025-11-25', self::decode($unknown->body)['result']['protocolVersion']);
    }

    public function testLegacyRequestsAfterInitialize(): void
    {
        $server = $this->server();
        $headers = ['mcp-protocol-version' => '2025-11-25'];
        $ping = $server->handle('POST', $headers, '{"jsonrpc":"2.0","id":"p","method":"ping"}');
        $this->assertSame('{"jsonrpc":"2.0","id":"p","result":{}}', $ping->body);
        $list = self::decode($server->handle('POST', $headers, '{"jsonrpc":"2.0","id":2,"method":"tools/list"}')->body);
        $this->assertSame(['get_weather'], array_column($list['result']['tools'], 'name'));
        $this->assertArrayNotHasKey('resultType', $list['result']);
        $call = self::decode($server->handle(
            'POST',
            $headers,
            '{"jsonrpc":"2.0","id":3,"method":"tools/call",'
            . '"params":{"name":"get_weather","arguments":{"location":"Lyon"}}}'
        )->body);
        $this->assertSame('Lyon', $call['result']['structuredContent']['items'][0]['city']);
        // Sans en-tête : version 2025-03-26 présumée, servie.
        $this->assertSame(200, $server->handle('POST', [], '{"jsonrpc":"2.0","id":4,"method":"ping"}')->status);
        // Version inconnue dans l'en-tête : 400.
        $ping = '{"jsonrpc":"2.0","id":5,"method":"ping"}';
        $bad = $server->handle('POST', ['mcp-protocol-version' => '2099-01-01'], $ping);
        $this->assertSame(400, $bad->status);
        // Version moderne sans `_meta` : champs obligatoires absents, refusée.
        $modern = $server->handle('POST', ['mcp-protocol-version' => '2026-07-28'], $ping);
        $this->assertSame(400, $modern->status);
        $unknown = $server->handle('POST', $headers, '{"jsonrpc":"2.0","id":7,"method":"resources/list"}');
        $this->assertSame(-32601, self::decode($unknown->body)['error']['code']);
        $list = '{"jsonrpc":"2.0","id":8,"method":"tools/list","params":{"cursor":"x"}}';
        $cursor = $server->handle('POST', $headers, $list);
        $this->assertSame('Invalid cursor', self::decode($cursor->body)['error']['message']);
    }

    public function testNoWriteMethodExists(): void
    {
        $server = $this->server();
        foreach (['resources/write', 'tools/create', 'prompts/get', 'sampling/createMessage'] as $method) {
            $json = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method]) ?: '';
            $response = $server->handle('POST', [], $json);
            $this->assertSame(-32601, self::decode($response->body)['error']['code'], $method);
        }
    }
}
