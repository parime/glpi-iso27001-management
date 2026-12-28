<?php

/**
 * Issue #1865 : commentaire piege de l'enveloppe de A et action piegee a chiffrer du risque de A, reprise
 * par la page des ressources et par l'onglet « Ressources » du risque. Fragment inclus par
 * tests/security/setup.php (jeu XSS).
 */

$update('ismsbudgets', ['comment' => $canary], (int) $ids['resource_budget_A']);
$out['resource_action_xss'] = $insert('risktreatmentactions', [
    'plugin_grcmanager_risks_id' => (int) $ids['risk'], 'entities_id' => (int) $ids['a'],
    'description' => $canary, 'users_id' => 2, 'status' => 'planned', 'due_date' => date('Y-m-d'),
]);
