<?php

/**
 * Issue #1905 : motif de réouverture piégé dans l'historique d'une feuille de travail de l'audit piégé.
 * Fragment inclus par tests/security/setup.php xss.
 */

$line1905 = $insert('auditchecklistitems', [
    'plugin_grcmanager_audits_id' => $out['audit'], 'ref_type' => 'free', 'code' => 'S-1905',
    'label' => $canary, 'question' => $canary, 'comment' => $canary, 'result' => 'compliant', 'rank' => 2,
    'users_id_preparer' => 2,
]);
$insert('auditchecklistevents', [
    'plugin_grcmanager_audits_id' => $out['audit'], 'plugin_grcmanager_auditchecklistitems_id' => $line1905,
    'event' => 'reopened', 'users_id' => 2, 'reason' => $canary, 'date_creation' => date('Y-m-d H:i:s'),
]);
