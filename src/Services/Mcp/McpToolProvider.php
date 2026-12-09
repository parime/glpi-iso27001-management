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
 * Issue #876 : outils exposés par le serveur MCP. La liste dépend de l'appelant (périmètre réglé et
 * droits GLPI de l'utilisateur du jeton), ce que permet la spécification : « The set MAY vary by the
 * authorization presented on the request »
 * (https://modelcontextprotocol.io/specification/2026-07-28/server/tools).
 */
interface McpToolProvider
{
    /**
     * Définitions des outils visibles de l'appelant (objets Tool du schéma : name, title,
     * description, inputSchema, annotations), dans un ordre stable.
     *
     * @return list<array<string, mixed>>
     */
    public function tools(): array;

    /**
     * Exécute un outil de la liste. Une erreur que le modèle peut corriger (argument invalide,
     * fiche introuvable ou invisible) est levée en McpToolError, renvoyée en résultat `isError`.
     *
     * @param array<string, mixed> $arguments
     * @throws McpToolError
     */
    public function call(string $name, array $arguments): McpToolResult;
}
