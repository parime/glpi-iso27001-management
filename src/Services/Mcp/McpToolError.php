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

use RuntimeException;

/**
 * Issue #876 : « Tool Execution Error » de la spécification (argument invalide, fiche introuvable) :
 * renvoyée dans le résultat avec `isError: true`, pour que le modèle corrige son appel
 * (https://modelcontextprotocol.io/specification/2026-07-28/server/tools#error-handling).
 */
final class McpToolError extends RuntimeException
{
}
