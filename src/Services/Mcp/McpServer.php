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

namespace GlpiPlugin\Grcmanager\Services\Mcp;

use JsonException;
use stdClass;
use Throwable;

/**
 * Issue #876 : serveur MCP en lecture seule, transport « Streamable HTTP », sans GLPI (testable
 * seul). L'authentification, la limitation de débit, l'ouverture de la session GLPI et le journal
 * sont faits avant et après par McpEndpoint ; les outils viennent d'un McpToolProvider.
 *
 * Établi d'après la spécification officielle, sans divination :
 * - messages JSON-RPC 2.0, codes d'erreur, `_meta` exigés sur chaque requête moderne
 *   (protocolVersion, clientCapabilities), `resultType` des résultats :
 *   https://modelcontextprotocol.io/specification/2026-07-28/basic
 * - transport Streamable HTTP : un POST par message, réponse application/json, 202 pour une
 *   notification, 405 pour GET et DELETE, en-têtes MCP-Protocol-Version, Mcp-Method et Mcp-Name
 *   comparés au corps (erreur HeaderMismatch -32020, HTTP 400), méthode inconnue en 404 avec
 *   -32601 : https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http
 * - négociation de version par requête, UnsupportedProtocolVersionError (-32022, HTTP 400) avec
 *   les versions servies, serveur « double époque » qui répond aussi à `initialize` :
 *   https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning
 * - server/discover (supportedVersions, capabilities, instructions, ttlMs, cacheScope) :
 *   https://modelcontextprotocol.io/specification/2026-07-28/server/discover
 * - tools/list et tools/call, erreurs de protocole (-32602) et d'exécution (`isError`),
 *   structuredContent doublé d'un bloc texte : https://modelcontextprotocol.io/specification/2026-07-28/server/tools
 * - ressources (issue #1433) : resources/list, resources/templates/list et resources/read, capacité
 *   `resources` sans abonnement ni notification, résultats « cacheables » (ttlMs, cacheScope privé),
 *   ressource introuvable en -32602 (2026-07-28) ou -32002 (versions anciennes) :
 *   https://modelcontextprotocol.io/specification/2026-07-28/server/resources,
 *   https://modelcontextprotocol.io/specification/2026-07-28/server/utilities/caching et
 *   https://modelcontextprotocol.io/specification/2025-11-25/server/resources
 * - versions anciennes : `initialize` et `ping` de
 *   https://modelcontextprotocol.io/specification/2025-11-25/basic/lifecycle et
 *   https://modelcontextprotocol.io/specification/2025-11-25/basic/utilities/ping
 *
 * Ce que la spécification ne fixe pas (choix de ce serveur, écrits dans la PR) : le code HTTP
 * d'une erreur -32601 d'une version ancienne et d'une erreur -32602 sur les paramètres d'un outil
 * ou un curseur (200, réponse JSON-RPC normale ; seule l'absence d'un champ `_meta` obligatoire est
 * en 400, comme l'exige la spécification) ; aucune réponse en flux SSE
 * (toujours application/json, que la spécification autorise) ; pas de session (Mcp-Session-Id), ce
 * que les versions anciennes permettent (« MAY assign a session ID »).
 */
final class McpServer
{
    public const SERVER_NAME = 'glpi-grcmanager';

    /** Ressource introuvable dans les versions anciennes (2025-11-25 et avant). */
    public const LEGACY_RESOURCE_NOT_FOUND = -32002;

    /**
     * @param array{name: string, version: string, title?: string} $serverInfo
     */
    public function __construct(
        private readonly McpToolProvider $tools,
        private readonly array $serverInfo,
        private readonly string $instructions = '',
        private readonly ?McpResourceProvider $resources = null,
    ) {
    }

    /**
     * Traite un message reçu sur le point d'entrée MCP.
     *
     * @param array<string, string> $headers en-têtes de la requête, noms en minuscules
     */
    public function handle(string $httpMethod, array $headers, string $body): McpResponse
    {
        if (strtoupper($httpMethod) !== 'POST') {
            // GET (flux SSE des versions anciennes) et DELETE (fin de session) : non pris en charge.
            return new McpResponse(405, ['Allow' => 'POST']);
        }
        if (strlen($body) > McpRules::MAX_BODY_BYTES) {
            return McpResponse::error(413, McpProtocol::APP_TOO_LARGE, 'Request too large');
        }
        try {
            $object = json_decode($body, false, 64, JSON_THROW_ON_ERROR);
            $message = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return McpResponse::error(400, McpProtocol::PARSE_ERROR, 'Parse error: Invalid JSON');
        }
        // Un seul message JSON-RPC par POST (pas de lot) : un objet.
        if (!$object instanceof stdClass || !is_array($message)) {
            return McpResponse::error(400, McpProtocol::INVALID_REQUEST, 'Invalid Request');
        }
        $id = $message['id'] ?? null;
        $hasId = property_exists($object, 'id');
        if ($hasId && !is_string($id) && !is_int($id)) {
            // L'identifiant d'une requête MCP est une chaîne ou un entier, jamais null.
            return McpResponse::error(
                400,
                McpProtocol::INVALID_REQUEST,
                'Invalid Request: id must be a string or an integer'
            );
        }
        $method = $message['method'] ?? null;
        if (($message['jsonrpc'] ?? null) !== McpProtocol::JSONRPC || !is_string($method) || $method === '') {
            return McpResponse::error(400, McpProtocol::INVALID_REQUEST, 'Invalid Request', $hasId ? $id : null);
        }
        if (property_exists($object, 'params') && !$object->params instanceof stdClass) {
            return McpResponse::error(
                400,
                McpProtocol::INVALID_REQUEST,
                'Invalid Request: params must be an object',
                $hasId ? $id : null
            );
        }
        /** @var array<string, mixed> $params */
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        $paramsObject = property_exists($object, 'params') ? $object->params : new stdClass();

        if (!$hasId) {
            // Notification (notifications/initialized, notifications/cancelled...) : acceptée, sans
            // réponse (« the server MUST return HTTP status code 202 Accepted with no body »).
            return new McpResponse(202, [], '', $method);
        }
        /** @var string|int $id */
        try {
            $meta = is_array($params['_meta'] ?? null) ? $params['_meta'] : [];
            if (array_key_exists(McpProtocol::META_PROTOCOL_VERSION, $meta)) {
                return $this->handleModern($id, $method, $params, $paramsObject, $meta, $headers);
            }

            return $this->handleLegacy($id, $method, $params, $paramsObject, $headers);
        } catch (Throwable) {
            // Aucun détail interne dans la réponse.
            return McpResponse::error(500, McpProtocol::INTERNAL_ERROR, 'Internal error', $id, null, [], $method);
        }
    }

    /**
     * Requête « moderne » (2026-07-28) : sans état, métadonnées dans `_meta`.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $meta
     * @param array<string, string> $headers
     */
    private function handleModern(
        string|int $id,
        string $method,
        array $params,
        stdClass $paramsObject,
        array $meta,
        array $headers
    ): McpResponse {
        // Valeur du corps : une chaîne attendue ; toute autre valeur est traitée comme une version vide.
        $bodyVersion = $meta[McpProtocol::META_PROTOCOL_VERSION];
        $version = is_string($bodyVersion) ? $bodyVersion : '';
        $headerVersion = $headers[McpProtocol::HEADER_PROTOCOL_VERSION] ?? null;
        if ($headerVersion === null || !McpRules::validHeaderValue($headerVersion) || $headerVersion !== $version) {
            return McpResponse::error(400, McpProtocol::HEADER_MISMATCH, sprintf(
                'Header mismatch: MCP-Protocol-Version header value %s does not match body value %s',
                self::quote($headerVersion),
                self::quote($version)
            ), $id, null, [], $method);
        }
        if (!in_array($version, McpProtocol::MODERN_VERSIONS, true)) {
            $code = McpProtocol::UNSUPPORTED_PROTOCOL_VERSION;

            return McpResponse::error(400, $code, 'Unsupported protocol version', $id, [
                'supported' => McpProtocol::supportedVersions(),
                'requested' => $version,
            ], [], $method);
        }
        $metaObject = $paramsObject->_meta ?? null;
        $capabilities = $metaObject instanceof stdClass
            ? ($metaObject->{McpProtocol::META_CLIENT_CAPABILITIES} ?? null)
            : null;
        if (!$capabilities instanceof stdClass) {
            // Champ obligatoire absent : requête mal formée, -32602 et HTTP 400.
            return McpResponse::error(400, McpProtocol::INVALID_PARAMS, sprintf(
                'Invalid params: missing required _meta field %s',
                McpProtocol::META_CLIENT_CAPABILITIES
            ), $id, null, [], $method);
        }
        $headerMethod = $headers[McpProtocol::HEADER_METHOD] ?? null;
        if ($headerMethod !== $method) {
            return McpResponse::error(400, McpProtocol::HEADER_MISMATCH, sprintf(
                'Header mismatch: Mcp-Method header value %s does not match body value %s',
                self::quote($headerMethod),
                self::quote($method)
            ), $id, null, [], $method);
        }
        if (isset(McpProtocol::NAMED_METHODS[$method])) {
            $field = McpProtocol::NAMED_METHODS[$method];
            $bodyName = $params[$field] ?? null;
            if (is_string($bodyName)) {
                $rawHeader = $headers[McpProtocol::HEADER_NAME] ?? null;
                $headerName = $rawHeader === null ? null : McpRules::decodeHeaderValue($rawHeader);
                if ($headerName !== $bodyName) {
                    return McpResponse::error(400, McpProtocol::HEADER_MISMATCH, sprintf(
                        'Header mismatch: Mcp-Name header value %s does not match body value %s',
                        self::quote($headerName),
                        self::quote($bodyName)
                    ), $id, null, [], $method);
                }
            }
        }

        return match ($method) {
            'server/discover' => $this->result($id, $method, [
                'supportedVersions' => McpProtocol::supportedVersions(),
                'capabilities'      => $this->capabilities(new stdClass(), new stdClass()),
                'instructions'      => $this->instructions,
                'ttlMs'             => 300000,
                'cacheScope'        => 'private',
            ], true),
            'tools/list' => $this->listTools($id, $method, $params, true),
            'tools/call' => $this->callTool($id, $method, $params, $paramsObject, true),
            'resources/list', 'resources/templates/list', 'resources/read' => $this->resources === null
                ? self::methodNotFound(404, $id, $method)
                : $this->resourceRequest($id, $method, $params, true),
            default => self::methodNotFound(404, $id, $method),
        };
    }

    /**
     * Requête d'une version ancienne (poignée de main `initialize`).
     *
     * @param array<string, mixed> $params
     * @param array<string, string> $headers
     */
    private function handleLegacy(
        string|int $id,
        string $method,
        array $params,
        stdClass $paramsObject,
        array $headers
    ): McpResponse {
        if ($method === 'initialize') {
            $requested = $params['protocolVersion'] ?? null;
            // « If the server supports the requested protocol version, it MUST respond with the same
            // version. Otherwise, the server MUST respond with another protocol version it supports.
            // This SHOULD be the latest version supported by the server. »
            $version = is_string($requested) && in_array($requested, McpProtocol::LEGACY_VERSIONS, true)
                ? $requested
                : McpProtocol::LEGACY_VERSIONS[0];

            return $this->result($id, $method, [
                'protocolVersion' => $version,
                'capabilities'    => $this->capabilities(['listChanged' => false], new stdClass()),
                'serverInfo'      => $this->serverInfo,
                'instructions'    => $this->instructions,
            ], false);
        }
        $headerVersion = $headers[McpProtocol::HEADER_PROTOCOL_VERSION] ?? McpProtocol::LEGACY_DEFAULT_VERSION;
        if (!in_array($headerVersion, McpProtocol::LEGACY_VERSIONS, true)) {
            // « If the server receives a request with an invalid or unsupported MCP-Protocol-Version,
            // it MUST respond with 400 Bad Request » (2025-11-25, transports). Une version moderne
            // sans `_meta` est aussi refusée : il manque les champs obligatoires.
            $reason = 'Bad Request: unsupported or incomplete protocol version';

            return McpResponse::error(400, McpProtocol::INVALID_REQUEST, $reason, $id, [
                'supported' => McpProtocol::supportedVersions(),
                'requested' => McpRules::validHeaderValue($headerVersion) ? $headerVersion : '',
            ], [], $method);
        }

        return match ($method) {
            'ping'       => $this->result($id, $method, [], false),
            'tools/list' => $this->listTools($id, $method, $params, false),
            'tools/call' => $this->callTool($id, $method, $params, $paramsObject, false),
            'resources/list', 'resources/templates/list', 'resources/read' => $this->resources === null
                ? self::methodNotFound(200, $id, $method)
                : $this->resourceRequest($id, $method, $params, false),
            default      => self::methodNotFound(200, $id, $method),
        };
    }

    /**
     * Capacités annoncées : outils, et ressources si un fournisseur de ressources est branché.
     *
     * @param array<string, mixed>|stdClass $tools
     * @return array<string, mixed>
     */
    private function capabilities(array|stdClass $tools, stdClass $resources): array
    {
        $capabilities = ['tools' => $tools];
        if ($this->resources !== null) {
            // Ni `subscribe` ni `listChanged` : « Servers that support neither ... may omit both fields ».
            $capabilities['resources'] = $resources;
        }

        return $capabilities;
    }

    /**
     * resources/list, resources/templates/list et resources/read (issue #1433).
     *
     * @param array<string, mixed> $params
     */
    private function resourceRequest(string|int $id, string $method, array $params, bool $modern): McpResponse
    {
        /** @var McpResourceProvider $resources */
        $resources = $this->resources;
        if ($method !== 'resources/read') {
            if (array_key_exists('cursor', $params) && $params['cursor'] !== null) {
                // Toute la liste tient en une page : tout curseur est invalide.
                return McpResponse::error(200, McpProtocol::INVALID_PARAMS, 'Invalid cursor', $id, null, [], $method);
            }
            $result = $method === 'resources/list'
                ? ['resources' => $resources->resources()]
                : ['resourceTemplates' => $resources->resourceTemplates()];
            if ($modern) {
                // CacheableResult : la liste dépend des droits de l'appelant, cache privé.
                $result += ['ttlMs' => 60000, 'cacheScope' => 'private'];
            }

            return $this->result($id, $method, $result, $modern);
        }
        $uri = $params['uri'] ?? null;
        if (!is_string($uri) || $uri === '') {
            return self::invalidParams("Invalid params for resources/read: 'uri' must be a string", $id, $method);
        }
        $read = $resources->read($uri);
        if ($read === null) {
            // Introuvable, inconnue ou invisible : même réponse. Code -32602 en 2026-07-28 (« servers
            // MUST return a JSON-RPC error with code -32602 »), -32002 avant (2025-11-25).
            $code = $modern ? McpProtocol::INVALID_PARAMS : self::LEGACY_RESOURCE_NOT_FOUND;

            return McpResponse::error(200, $code, 'Resource not found', $id, ['uri' => self::clean($uri)], [], $method)
                ->withCall(self::clean($uri), 0, true);
        }
        if (array_sum(array_map('strlen', array_column($read['contents'], 'text'))) > McpRules::MAX_RESULT_BYTES) {
            $reason = 'Resource too large: use the matching tool with a lower limit';

            return McpResponse::error(200, McpProtocol::INTERNAL_ERROR, $reason, $id, null, [], $method)
                ->withCall($uri, 0, true);
        }
        $result = ['contents' => $read['contents']];
        if ($modern) {
            // Contenu propre à l'utilisateur et vivant : aussitôt périmé, jamais partagé.
            $result += ['ttlMs' => 0, 'cacheScope' => 'private'];
        }

        return $this->result($id, $method, $result, $modern)->withCall($uri, $read['count'], false);
    }

    /**
     * URI recopiée dans une erreur ou le journal : 200 caractères imprimables au plus.
     */
    private static function clean(string $value): string
    {
        $clean = preg_replace('/[^\x20-\x7E]/', '?', mb_substr($value, 0, 200));

        return is_string($clean) ? $clean : '';
    }

    /**
     * @param array<string, mixed> $params
     */
    private function listTools(string|int $id, string $method, array $params, bool $modern): McpResponse
    {
        if (array_key_exists('cursor', $params) && $params['cursor'] !== null) {
            // Toute la liste tient en une page : aucun curseur n'a été donné, tout curseur est invalide.
            return McpResponse::error(200, McpProtocol::INVALID_PARAMS, 'Invalid cursor', $id, null, [], $method);
        }
        $result = ['tools' => $this->tools->tools()];
        if ($modern) {
            // CacheableResult : la liste dépend des droits de l'appelant, cache privé.
            $result += ['ttlMs' => 60000, 'cacheScope' => 'private'];
        }

        return $this->result($id, $method, $result, $modern);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function callTool(
        string|int $id,
        string $method,
        array $params,
        stdClass $paramsObject,
        bool $modern
    ): McpResponse {
        $name = $params['name'] ?? null;
        if (!is_string($name) || $name === '') {
            return self::invalidParams("Invalid params for tools/call: 'name' must be a string", $id, $method);
        }
        if (property_exists($paramsObject, 'arguments') && !$paramsObject->arguments instanceof stdClass) {
            return self::invalidParams("Invalid params for tools/call: 'arguments' must be an object", $id, $method);
        }
        $known = array_map(static fn (array $tool): string => (string) $tool['name'], $this->tools->tools());
        if (!in_array($name, $known, true)) {
            // Outil inconnu, hors du périmètre réglé ou hors des droits : même réponse, rien ne
            // permet de distinguer un outil masqué d'un outil qui n'existe pas.
            return self::invalidParams('Unknown tool: ' . $name, $id, $method)
                ->withCall($name, null, true);
        }
        /** @var array<string, mixed> $arguments */
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        try {
            $output = $this->tools->call($name, $arguments);
        } catch (McpToolError $error) {
            return $this->result($id, $method, [
                'content' => [['type' => 'text', 'text' => $error->getMessage()]],
                'isError' => true,
            ], $modern)->withCall($name, 0, true);
        }
        $text = (string) json_encode($output->data, McpProtocol::JSON_FLAGS);
        if (strlen($text) > McpRules::MAX_RESULT_BYTES) {
            return $this->result($id, $method, [
                'content' => [['type' => 'text', 'text' => 'Result too large: use a lower limit or more filters.']],
                'isError' => true,
            ], $modern)->withCall($name, 0, true);
        }

        return $this->result($id, $method, [
            // « a tool that returns structured content SHOULD also return the serialized JSON in a
            // TextContent block ».
            'content'           => [['type' => 'text', 'text' => $text]],
            'structuredContent' => $output->data === [] ? new stdClass() : $output->data,
            'isError'           => false,
        ], $modern)->withCall($name, $output->count, false);
    }

    /**
     * @param array<string, mixed> $result
     */
    private function result(string|int $id, string $method, array $result, bool $modern): McpResponse
    {
        if ($modern) {
            // `resultType` est obligatoire en 2026-07-28 ; serverInfo conseillé dans `_meta`.
            $result = ['resultType' => 'complete'] + $result
                + ['_meta' => [McpProtocol::META_SERVER_INFO => $this->serverInfo]];
        }

        return McpResponse::json(200, [
            'jsonrpc' => McpProtocol::JSONRPC,
            'id'      => $id,
            'result'  => $result === [] ? new stdClass() : $result,
        ], [], $method);
    }

    private static function quote(?string $value): string
    {
        if ($value === null) {
            return '(missing)';
        }
        $clean = preg_replace('/[^\x20-\x7E]/', '?', mb_substr($value, 0, 100));

        return "'" . (is_string($clean) ? $clean : '') . "'";
    }

    private static function methodNotFound(int $status, string|int $id, string $method): McpResponse
    {
        return McpResponse::error($status, McpProtocol::METHOD_NOT_FOUND, 'Method not found', $id, null, [], $method);
    }

    /**
     * Paramètres invalides d'un appel : réponse JSON-RPC en HTTP 200 (erreur du message, pas du transport).
     */
    private static function invalidParams(string $message, string|int $id, string $method): McpResponse
    {
        return McpResponse::error(200, McpProtocol::INVALID_PARAMS, $message, $id, null, [], $method);
    }
}
