<?php

/**
 * Issue #2060 : action et vérifications d'efficacité piégées (prévue et conclue) de la non-conformité
 * piégée. Fragment inclus par tests/security/setup.php xss.
 */

$out['nc_action'] = $insert('nonconformityactions', [
    'plugin_grcmanager_nonconformities_id' => $out['nonconformity'], 'action_type' => 'corrective',
    'description' => $canary, 'users_id' => 2, 'action_status' => 'planned',
]);
foreach (['' => null, 'ineffective' => date('Y-m-d')] as $result2060 => $date2060) {
    $insert('effectivenessreviews', [
        'plugin_grcmanager_nonconformities_id' => $out['nonconformity'], 'criterion' => $canary,
        'planned_date' => date('Y-m-d'), 'users_id_reviewer' => 2, 'result' => $result2060,
        'comment' => $canary, 'review_date' => $date2060, 'users_id_recorder' => 2,
    ]);
}
