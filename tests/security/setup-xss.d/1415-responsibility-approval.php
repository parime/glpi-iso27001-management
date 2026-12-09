<?php

/**
 * Issue #1415 : version piégée de la matrice des responsabilités, en attente de la réponse de glpi :
 * motif, message, copie figée et changements paraissent sur la page d'approbation (bloc « à
 * approuver » et historique). Fragment inclus par tests/security/setup.php xss.
 */

$frozen = json_encode(['activities' => [[
    'id' => 999999, 'label' => $canary, 'sensitive' => false,
    'assignments' => [['itemtype' => 'User', 'items_id' => 2, 'name' => $canary, 'role' => 'accountable']],
]]], JSON_UNESCAPED_UNICODE);
$out['responsibility_version'] = $insert('responsibilityversions', [
    'entities_id' => 0, 'is_recursive' => 1, 'version' => 999, 'status' => 'pending',
    'fingerprint' => hash('sha256', $canary), 'snapshot' => $frozen,
    'changes' => json_encode([
        'activities_added' => [$canary], 'activities_removed' => [],
        'added' => [['activity' => $canary, 'name' => $canary, 'itemtype' => 'User', 'role' => 'accountable']],
        'removed' => [],
    ], JSON_UNESCAPED_UNICODE),
    'reason' => $canary, 'comment' => $canary, 'users_id' => 2,
    'date_next_review' => '2099-01-01',
]);
$insert('responsibilityversions_users', [
    'plugin_grcmanager_responsibilityversions_id' => $out['responsibility_version'],
    'users_id' => 2, 'status' => 'pending',
]);
