<?php

/**
 * Issue #2060 : action confiée au gestionnaire et vérification prévue sur les constats de A et de B.
 * Fragment inclus par tests/security/setup.php.
 */

foreach (['A', 'B'] as $suffix2060) {
    $finding2060 = (int) $ids['nc_' . $suffix2060];
    $ids['nc_action_' . $suffix2060] = $insertOnce(\GlpiPlugin\Grcmanager\NonconformityAction::TABLE, [
        'plugin_grcmanager_nonconformities_id' => $finding2060, 'action_type' => 'corrective',
        'description' => 'Action constat securite ' . $suffix2060, 'users_id' => $manager,
        'due_date' => date('Y-m-d', strtotime('-3 days')), 'action_status' => 'planned',
    ]);
    $ids['nc_review_' . $suffix2060] = $insertOnce(\GlpiPlugin\Grcmanager\EffectivenessReview::TABLE, [
        'plugin_grcmanager_nonconformities_id' => $finding2060, 'criterion' => 'Critere securite ' . $suffix2060,
        'planned_date' => date('Y-m-d'), 'users_id_reviewer' => $manager, 'result' => '',
    ]);
}
