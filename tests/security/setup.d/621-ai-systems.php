<?php

/**
 * Issue #621 : registre des systemes d'IA. Fragment inclus par tests/security/setup.php (jeu de
 * donnees). Le referentiel AI Act est active par setup.php, avant les fragments (le registre suit
 * son activation et 1037-menu-sections, charge avant ce fragment, releve les ecrans du menu).
 *
 * - systeme de A, lie a l'application et au fournisseur communs (registre, fiche, onglets) ;
 * - systeme de B, lie a l'application de B (jamais montre aux profils de A).
 */

$ids['aisystem_A'] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
    'name' => 'Systeme IA fictif securite A', 'entities_id' => $a, 'org_role' => 'deployer',
    'risk_category' => 'minimal', 'status' => 'approved', 'appliances_id' => (int) $ids['appliance_A'],
    'suppliers_id' => (int) $ids['supplier'], 'review_months' => 12,
    'last_review_date' => date('Y-m-d', strtotime('-30 days')),
]);
$ids['aisystem_B'] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
    'name' => 'Systeme IA fictif securite B', 'entities_id' => $b, 'org_role' => 'provider',
    'risk_category' => 'high', 'status' => 'evaluation', 'appliances_id' => (int) $ids['appliance_B'],
    'review_months' => 12,
]);
