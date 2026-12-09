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

/**
 * Issue #876 : constantes du protocole MCP (Model Context Protocol), reprises de la spécification
 * officielle, sans rien inventer.
 *
 * Sources (consultées le 08/12/2026) :
 * - spécification, dernière version stable 2026-07-28 :
 *   https://modelcontextprotocol.io/specification/2026-07-28/basic
 *   (messages JSON-RPC 2.0, codes d'erreur, champs `_meta` par requête) ;
 * - versions et compatibilité (versions « modernes » sans poignée de main, versions « anciennes »
 *   avec `initialize`) : https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning ;
 * - schéma de référence :
 *   https://github.com/modelcontextprotocol/specification/blob/main/schema/2026-07-28/schema.ts
 *   (LATEST_PROTOCOL_VERSION, HEADER_MISMATCH, MISSING_REQUIRED_CLIENT_CAPABILITY,
 *   UNSUPPORTED_PROTOCOL_VERSION, DiscoverResult, CacheableResult, ToolAnnotations) ;
 * - versions anciennes servies par compatibilité :
 *   https://modelcontextprotocol.io/specification/2025-11-25/basic/lifecycle (initialize).
 */
final class McpProtocol
{
    /** Version moderne : métadonnées dans chaque requête (`_meta`), pas de poignée de main. */
    /** Encodage JSON des réponses : UTF-8 lisible, octets invalides remplacés plutôt qu'une erreur. */
    public const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    public const MODERN_VERSIONS = ['2026-07-28'];

    /**
     * Versions anciennes (poignée de main `initialize`), de la plus récente à la plus ancienne. La
     * spécification permet à un serveur « double époque » de servir les deux (page Versioning,
     * « Backward Compatibility with Initialization-Based Versions »). 2025-03-26 est la version
     * présumée d'une requête sans en-tête MCP-Protocol-Version (page Streamable HTTP, « Protocol
     * Version Header »).
     */
    public const LEGACY_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    /** Version présumée d'une requête ancienne sans en-tête MCP-Protocol-Version. */
    public const LEGACY_DEFAULT_VERSION = '2025-03-26';

    public const JSONRPC = '2.0';

    /** Codes JSON-RPC 2.0 standard. */
    public const PARSE_ERROR = -32700;
    public const INVALID_REQUEST = -32600;
    public const METHOD_NOT_FOUND = -32601;
    public const INVALID_PARAMS = -32602;
    public const INTERNAL_ERROR = -32603;

    /** Codes définis par MCP 2026-07-28 (plage -32020 à -32099 réservée à la spécification). */
    public const HEADER_MISMATCH = -32020;
    public const MISSING_REQUIRED_CLIENT_CAPABILITY = -32021;
    public const UNSUPPORTED_PROTOCOL_VERSION = -32022;

    /**
     * Codes propres à ce serveur, hors de la plage réservée par JSON-RPC (-32768 à -32000), comme
     * le demande la spécification (« New error codes ... SHOULD be allocated outside the JSON-RPC
     * reserved range »). Ils accompagnent les réponses HTTP 401, 403, 413 et 429.
     */
    public const APP_UNAUTHORIZED = -31001;
    public const APP_FORBIDDEN = -31003;
    public const APP_TOO_LARGE = -31013;
    public const APP_RATE_LIMITED = -31029;

    /** Clés `_meta` réservées par la spécification. */
    public const META_PROTOCOL_VERSION = 'io.modelcontextprotocol/protocolVersion';
    public const META_CLIENT_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';
    public const META_CLIENT_INFO = 'io.modelcontextprotocol/clientInfo';
    public const META_SERVER_INFO = 'io.modelcontextprotocol/serverInfo';

    /** En-têtes du transport Streamable HTTP (noms insensibles à la casse : comparés en minuscules). */
    public const HEADER_PROTOCOL_VERSION = 'mcp-protocol-version';
    public const HEADER_METHOD = 'mcp-method';
    public const HEADER_NAME = 'mcp-name';

    /** Méthodes dont le nom (ou l'URI) est recopié dans l'en-tête Mcp-Name. */
    public const NAMED_METHODS = ['tools/call' => 'name', 'resources/read' => 'uri', 'prompts/get' => 'name'];

    /**
     * Toutes les versions servies, la plus récente d'abord (liste `supported` de
     * UnsupportedProtocolVersionError et `supportedVersions` de server/discover).
     *
     * @return list<string>
     */
    public static function supportedVersions(): array
    {
        return array_merge(self::MODERN_VERSIONS, self::LEGACY_VERSIONS);
    }
}
