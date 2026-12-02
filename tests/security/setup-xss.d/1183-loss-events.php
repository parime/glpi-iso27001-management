<?php

/**
 * Issue #1183 : evenement de perte piege du super-admin dans A, sur le risque et l'incident de A
 * (registre, fiche, onglets du risque et de l'incident).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['lossevent_xss'] = $insert('lossevents', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'description' => $canary, 'event_type' => 'loss',
    'event_date' => date('Y-m-d'), 'amount' => 10, 'plugin_grcmanager_risks_id' => (int) $ids['risk'],
    'plugin_grcmanager_securityincidents_id' => (int) $ids['incident_A'], 'users_id' => 2,
]);
