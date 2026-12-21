<?php

/**
 * Issue #1688 : menace STRIDE et revue piégées sur l'application de A (onglet « Analyse des
 * menaces »). Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$appliance1688 = (int) ($ids['appliance_A'] ?? 0);
$DB->update('glpi_plugin_grcmanager_threats', [
    'component' => mb_substr($canary, 0, 255), 'description' => $canary, 'mitigation' => $canary,
], ['appliances_id' => $appliance1688]);
$DB->update('glpi_plugin_grcmanager_threatreviews', ['comment' => $canary], ['appliances_id' => $appliance1688]);
