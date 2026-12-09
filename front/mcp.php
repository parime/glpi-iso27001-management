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

// Issue #876 : point d'entrée MCP (Model Context Protocol, transport Streamable HTTP) pour un
// assistant IA choisi par l'utilisateur. Lecture seule, désactivé par défaut (404). Page sans
// session ni cookie (ressource sans état, setup.php) : elle s'authentifie par le jeton personnel
// MCP (McpToken) envoyé dans l'en-tête Authorization, puis applique les droits et les entités de
// l'utilisateur du jeton. Voir GlpiPlugin\Grcmanager\McpEndpoint.

\GlpiPlugin\Grcmanager\McpEndpoint::serve();
