<?php

/**
 * Issue #1879 : evaluation RED piegee (motif, conclusion, justification) du produit CRA piege
 * (1809-cra.php). Fragment inclus par tests/security/setup.php xss.
 */

$redTrap = ['plugin_grcmanager_craproducts_id' => $out['craproduct_xss']];
$insert('redprofiles', $redTrap + ['parts' => json_encode([
    '1' => ['applies' => 'yes', 'reason' => $canary, 'conclusion' => $canary],
])]);
$insert('redanswers', $redTrap + ['code' => 'ACM-1', 'status' => 'not_applicable', 'justification' => $canary]);
$redFrozen = (string) json_encode([
    'product' => ['name' => $canary, 'version' => $canary],
    'parts'   => ['1' => ['applies' => 'yes', 'reason' => $canary, 'conclusion' => $canary]],
    'answers' => ['ACM-1' => [
        'status' => 'compliant', 'justification' => $canary, 'document_name' => $canary, 'document_sha1' => '',
    ]],
]);
$insert('redversions', $redTrap + [
    'version' => 1, 'snapshot' => $redFrozen, 'sha256' => hash('sha256', $redFrozen),
]);
