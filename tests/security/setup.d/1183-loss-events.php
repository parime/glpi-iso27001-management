<?php

/**
 * Issue #1183 : base des evenements de perte. Fragment inclus par tests/security/setup.php (jeu de
 * donnees).
 *
 * - perte dans A, sur le risque de A et l'incident de A (registre, onglets du risque et de l'incident) ;
 * - perte dans B, sur le risque de B (jamais montree aux profils de A).
 */

$ids['lossevent_A'] = $insertOnce('glpi_plugin_grcmanager_lossevents', [
    'name' => 'Perte fictive securite A', 'entities_id' => $a, 'event_type' => 'loss',
    'event_date' => date('Y-m-d', strtotime('-30 days')), 'amount' => 1500,
    'plugin_grcmanager_risks_id' => (int) $ids['risk'],
    'plugin_grcmanager_securityincidents_id' => (int) $ids['incident_A'], 'users_id' => 2,
]);
$ids['lossevent_B'] = $insertOnce('glpi_plugin_grcmanager_lossevents', [
    'name' => 'Perte fictive securite B', 'entities_id' => $b, 'event_type' => 'loss',
    'event_date' => date('Y-m-d', strtotime('-30 days')), 'amount' => 2500,
    'plugin_grcmanager_risks_id' => (int) $ids['risk_B'], 'users_id' => 2,
]);
