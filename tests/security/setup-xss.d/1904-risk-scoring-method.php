<?php

/**
 * Issue #1904 : calcul piege (justification, motif, source) sur le risque piege de A.
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$insert('riskscoringassessments', [
    'plugin_grcmanager_risks_id' => (int) $ids['risk'], 'method' => 'cvss',
    'inputs' => (string) json_encode(['vector' => $canary]), 'result' => '{}', 'justification' => $canary,
    'reason' => $canary, 'status' => 'applied', 'users_id' => 2, 'date_creation' => date('Y-m-d H:i:s'),
]);
