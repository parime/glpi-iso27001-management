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
 * Issue #1433 : ressources exposées par le serveur MCP (resources/list, resources/templates/list,
 * resources/read), d'après https://modelcontextprotocol.io/specification/2026-07-28/server/resources
 * et, pour les versions anciennes, https://modelcontextprotocol.io/specification/2025-11-25/server/resources.
 *
 * Comme les outils, la liste dépend de l'appelant (« The set MAY vary by the authorization presented
 * on the request ») ; une ressource introuvable et une ressource invisible donnent la même réponse.
 */
interface McpResourceProvider
{
    /**
     * Ressources fixes visibles de l'appelant (objets Resource : uri, name, title, description,
     * mimeType), dans un ordre stable.
     *
     * @return list<array<string, mixed>>
     */
    public function resources(): array;

    /**
     * Modèles de ressources (objets ResourceTemplate : uriTemplate RFC 6570, name, title,
     * description, mimeType), dans un ordre stable.
     *
     * @return list<array<string, mixed>>
     */
    public function resourceTemplates(): array;

    /**
     * Contenu d'une ressource (liste de TextResourceContents : uri, mimeType, text), ou null si elle
     * n'existe pas ou n'est pas visible.
     *
     * @return array{contents: list<array<string, string>>, count: int}|null
     */
    public function read(string $uri): ?array;
}
