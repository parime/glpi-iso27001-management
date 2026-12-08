<?php

/**
 * Issue #885 : demande de modification de cotation piegee (motif) sur le risque de A, avec une
 * decision piegee (commentaire du valideur), reprises par l'onglet « Validation de la cotation ».
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['rating_request_xss'] = $insert('riskratingrequests', [
    'plugin_grcmanager_risks_id' => (int) $ids['rating_risk_A'], 'entities_id' => (int) $ids['a'],
    'users_id' => 2, 'status' => 'rejected', 'current_step' => 1, 'total_steps' => 1,
    'step_groups' => (string) json_encode([(int) $ids['rating_group']]),
    'changes' => (string) json_encode(['impact' => ['before' => 'medium', 'after' => 'high']]),
    'levels' => '', 'comment' => $canary, 'date_creation' => '2026-10-02 10:00:00',
    'date_decision' => '2026-10-03 10:00:00',
]);
$out['rating_decision_xss'] = $insert('riskratingdecisions', [
    'plugin_grcmanager_riskratingrequests_id' => (int) $out['rating_request_xss'], 'step' => 1,
    'groups_id' => (int) $ids['rating_group'], 'users_id' => 2, 'decision' => 'rejected',
    'comment' => $canary, 'date_creation' => '2026-10-03 10:00:00',
]);
