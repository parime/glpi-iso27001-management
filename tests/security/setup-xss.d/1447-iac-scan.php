<?php

/**
 * Issue #1447 : rapport et constat d'infrastructure as code piégés sur l'application de A (page
 * « Sécurité du code », onglet de l'application, preuve A.8.9). Fragment inclus par
 * tests/security/setup.php (jeu XSS).
 */

$appliance1447 = (int) ($ids['appliance_A'] ?? 0);
$DB->update('glpi_plugin_grcmanager_iacimports', [
    'tool_label' => mb_substr($canary, 0, 64), 'file_name' => mb_substr($canary, 0, 255),
], ['appliances_id' => $appliance1447]);
$DB->update('glpi_plugin_grcmanager_iacfindings', [
    'title' => mb_substr($canary, 0, 255), 'file_path' => mb_substr($canary, 0, 255),
    'resource' => mb_substr($canary, 0, 255), 'message' => mb_substr($canary, 0, 255),
    'rule_id' => mb_substr($canary, 0, 128), 'url' => $canary,
], ['appliances_id' => $appliance1447]);
$out['control_a89'] = (int) ($DB->request([
    'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_controls', 'WHERE' => ['code' => 'A.8.9'], 'LIMIT' => 1,
])->current()['id'] ?? 0);
