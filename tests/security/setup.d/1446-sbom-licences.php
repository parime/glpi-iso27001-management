<?php

/**
 * Issue #1446 : composant à licence AGPL dans la nomenclature de A et dans celle de B (à examiner
 * sans règle), et dérogation de B rattachée au composant de B. Fragment inclus par
 * tests/security/setup.php (jeu de données).
 */

// Les fragments sont lus dans l'ordre des noms : 869-sbom.php (qui crée les nomenclatures de A et de B)
// vient après celui-ci. Il est donc lu d'abord ici ; relu ensuite, il ne recrée rien.
require_once __DIR__ . '/869-sbom.php';

foreach (['A', 'B'] as $suffix) {
    $sbomId = (int) ($ids['sbom_' . $suffix] ?? 0);
    $name = 'Composant licence securite ' . $suffix;
    $exists = $DB->request([
        'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_sbomcomponents',
        'WHERE' => ['plugin_grcmanager_sboms_id' => $sbomId, 'name' => $name],
    ])->current();
    if ($sbomId > 0 && $exists === null) {
        $DB->insert('glpi_plugin_grcmanager_sbomcomponents', [
            'plugin_grcmanager_sboms_id' => $sbomId, 'bom_ref' => 'licence-' . $suffix, 'name' => $name,
            'version' => '2.0', 'type' => 'library', 'licenses' => 'AGPL-3.0-only',
        ]);
    }
}
$link = $DB->request([
    'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_sbomlicensewaivers',
    'WHERE' => ['appliances_id' => (int) $ids['appliance_B'], 'component' => 'Composant licence securite B'],
])->current();
if ($link === null) {
    $DB->insert('glpi_plugin_grcmanager_sbomlicensewaivers', [
        'appliances_id' => (int) $ids['appliance_B'], 'component' => 'Composant licence securite B',
        'component_version' => '', 'plugin_grcmanager_waivers_id' => (int) ($ids['waiver_B'] ?? 0),
        'date_creation' => date('Y-m-d H:i:s'),
    ]);
    $ids['sbomlicensewaiver_B'] = (int) $DB->insertId();
} else {
    $ids['sbomlicensewaiver_B'] = (int) $link['id'];
}
