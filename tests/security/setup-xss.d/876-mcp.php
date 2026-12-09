<?php

/**
 * Issue #876 : jeton MCP de l'administrateur au nom piégé (liste « Your tokens » et « All tokens »
 * du bloc Assistant IA (MCP), onglet Connecteurs). Fragment inclus par tests/security/setup.php xss.
 */

use GlpiPlugin\Grcmanager\Install\McpTables;
use GlpiPlugin\Grcmanager\McpToken;

\Config::setConfigurationValues('plugin:grcmanager', [McpTables::ENABLED_KEY => 1]);
$DB->delete(McpTables::TOKENS, ['name' => $canary]);
McpToken::generate(2, $canary, 5);
