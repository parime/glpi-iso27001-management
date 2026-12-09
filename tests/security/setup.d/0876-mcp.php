<?php

/**
 * Issue #876 : serveur MCP en lecture seule. Fragment inclus par tests/security/setup.php (jeu de
 * données).
 *
 * - serveur activé (désactivé par défaut), tous les domaines exposés, débit par défaut ;
 * - jetons recréés à chaque passage (préfixe portal_token_, hors comparaison) : un jeton actif pour
 *   le lecteur de A et un pour l'administrateur, un jeton expiré et un jeton révoqué du lecteur ;
 * - compteurs de débit vidés : la matrice d'accès est relancée plusieurs fois.
 */

use GlpiPlugin\Grcmanager\Install\McpTables;
use GlpiPlugin\Grcmanager\McpToken;

\Config::setConfigurationValues('plugin:grcmanager', [
    McpTables::ENABLED_KEY => 1,
    McpTables::SCOPE_KEY   => json_encode(['risks', 'soa', 'evidence', 'incidents']),
    McpTables::RATE_KEY    => 60,
    McpTables::DAYS_KEY    => 90,
]);
$DB->delete(McpTables::TOKENS, ['name' => ['LIKE', '%securite%']]);
$DB->delete(McpTables::THROTTLES, ['id' => ['>', 0]]);

$mcpReader = (int) $ids['reader'];
$ids['portal_token_mcp_reader'] = McpToken::generate($mcpReader, 'Assistant lecteur securite', 30);
$ids['portal_token_mcp_admin'] = McpToken::generate(2, 'Assistant admin securite', 30);
$ids['portal_token_mcp_admin_id'] = McpToken::find($ids['portal_token_mcp_admin'])['id'] ?? 0;
$ids['portal_token_mcp_expired'] = McpToken::generate($mcpReader, 'Assistant expire securite', 30);
$DB->update(
    McpTables::TOKENS,
    ['date_expiration' => date('Y-m-d H:i:s', strtotime('-1 day'))],
    ['id' => McpToken::find($ids['portal_token_mcp_expired'])['id'] ?? 0]
);
$ids['portal_token_mcp_revoked'] = McpToken::generate($mcpReader, 'Assistant revoque securite', 30);
McpToken::revoke((int) (McpToken::find($ids['portal_token_mcp_revoked'])['id'] ?? 0), $mcpReader, false);
