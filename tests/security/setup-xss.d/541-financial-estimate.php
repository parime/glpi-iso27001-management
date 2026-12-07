<?php

/**
 * Issue #541 : action de traitement piegee du risque de A, chiffree : sa description est reprise
 * dans le tableau du retour sur investissement de l'onglet « Estimation financiere ».
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['financial_action_xss'] = $insert('risktreatmentactions', [
    'plugin_grcmanager_risks_id' => (int) $ids['risk'], 'entities_id' => (int) $ids['a'],
    'description' => $canary, 'users_id' => 2, 'status' => 'planned', 'cost' => 100, 'reduction_share' => 10,
]);
