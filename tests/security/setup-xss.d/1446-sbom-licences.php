<?php

/**
 * Issue #1446 : composant à licence piégé dans la nomenclature de A et dérogation rattachée
 * (onglet « SBOM et VEX »). Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$DB->update('glpi_plugin_grcmanager_sbomcomponents', [
    'name' => mb_substr($canary, 0, 255), 'licenses' => mb_substr($canary, 0, 255),
], ['plugin_grcmanager_sboms_id' => (int) ($ids['sbom_A'] ?? 0), 'bom_ref' => 'licence-A']);
$DB->delete('glpi_plugin_grcmanager_sbomlicensewaivers', [
    'appliances_id' => (int) $ids['appliance_A'], 'component' => mb_substr($canary, 0, 255),
]);
$DB->insert('glpi_plugin_grcmanager_sbomlicensewaivers', [
    'appliances_id' => (int) $ids['appliance_A'], 'component' => mb_substr($canary, 0, 255),
    'component_version' => mb_substr($canary, 0, 100), 'plugin_grcmanager_waivers_id' => (int) ($ids['waiver_B'] ?? 0),
    'date_creation' => date('Y-m-d H:i:s'),
]);
