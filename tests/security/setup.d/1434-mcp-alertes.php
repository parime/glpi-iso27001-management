<?php

/**
 * Issue #876 : serveur MCP, fiches créées depuis une alerte interne et noms de personnes. Fragment
 * inclus par tests/security/setup.php (jeu de données), après 1433-mcp-domains.php ; lu par
 * access-matrix.d/1434-mcp-alertes.sh.
 * - risque et incident de l'entité A issus d'une alerte interne : lisibles à l'écran par le
 *   super-admin (et le risque par le lecteur de A), jamais par le serveur MCP ;
 * - noms de personnes masqués (réglage par défaut).
 */

use GlpiPlugin\Grcmanager\Install\McpTables;

\Config::setConfigurationValues('plugin:grcmanager', [McpTables::NAMES_KEY => 0]);
$ids['mcp_alert_risk'] = $add(new \GlpiPlugin\Grcmanager\Risk(), [
    'title' => 'Alerte MCP risque securite', 'entities_id' => $a, 'users_id' => (int) $ids['manager'],
]);
$ids['mcp_alert_incident'] = $add(new PluginGrcmanagerSecurityIncident(), [
    'name' => 'Alerte MCP incident securite', 'content' => 'Situation fictive', 'entities_id' => $a,
]);
$ids['mcp_owned_risk'] = $add(new \GlpiPlugin\Grcmanager\Risk(), [
    'title' => 'Proprietaire MCP risque securite', 'entities_id' => $a, 'users_id' => (int) $ids['manager'],
]);
$insertOnce('glpi_plugin_grcmanager_whistleblowreports', [
    'name'        => 'Signalement MCP securite',
    'entities_id' => $a,
    'status'      => 'received',
    'code_hash'   => hash('sha256', 'signalement-mcp-' . $ids['mcp_alert_risk'] . '-' . $ids['mcp_alert_incident']),
    'plugin_grcmanager_risks_id'             => $ids['mcp_alert_risk'],
    'plugin_grcmanager_securityincidents_id' => $ids['mcp_alert_incident'],
]);
// Second degré : non-conformité rattachée à l'incident issu de l'alerte.
$ids['mcp_alert_nc'] = $add(new \GlpiPlugin\Grcmanager\Nonconformity(), [
    'title' => 'Alerte MCP ecart securite', 'description' => 'Situation fictive', 'severity' => 'minor',
    'status' => 'open', 'entities_id' => $a,
    'plugin_grcmanager_securityincidents_id' => $ids['mcp_alert_incident'],
]);
