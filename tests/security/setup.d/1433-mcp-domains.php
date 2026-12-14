<?php

/**
 * Issue #1433 : serveur MCP, domaines audits, fournisseurs et continuité. Fragment inclus par
 * tests/security/setup.php (jeu de données), après 0876-mcp.php ; lu par
 * access-matrix.d/1433-mcp-domains.sh.
 *
 * - tous les domaines exposés, y compris ceux de l'issue #1433 ;
 * - un jeton pour le profil sans droit et un pour le profil sans registres sensibles (préfixe
 *   portal_token_, hors comparaison ; noms en « securite », supprimés par 0876-mcp.php au passage
 *   suivant) : le premier n'obtient aucun outil d'audit, le second les audits mais ni les
 *   fournisseurs ni la continuité.
 *
 * Les audits, constats, fournisseurs, plans et processus de A et de B existent déjà (setup.php,
 * 1040-supplier-security.php, 1083-continuity-plans.php) : rien n'est recréé ici.
 */

use GlpiPlugin\Grcmanager\Install\McpTables;
use GlpiPlugin\Grcmanager\McpToken;
use GlpiPlugin\Grcmanager\Services\Mcp\McpRules;

\Config::setConfigurationValues('plugin:grcmanager', [McpTables::SCOPE_KEY => json_encode(McpRules::SCOPES)]);

$ids['portal_token_mcp_none'] = McpToken::generate((int) $noRight, 'Assistant sans droit securite', 30);
$ids['portal_token_mcp_general'] = McpToken::generate((int) $general, 'Assistant general securite', 30);
