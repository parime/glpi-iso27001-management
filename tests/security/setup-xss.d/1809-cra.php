<?php

/**
 * Issue #1809 : produit CRA piege (nom, version, adresse de signalement, commentaire) et evaluation
 * piegee (justification), lie a l'application de A. Fragment inclus par tests/security/setup.php xss.
 */

$out['craproduct_xss'] = $insert('craproducts', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'product_version' => mb_substr($canary, 0, 100),
    'vulnerability_contact' => $canary, 'cvd_policy_url' => $canary, 'comment' => $canary,
    'appliances_id' => (int) $ids['appliance_A'],
]);
$insert('craassessments', [
    'plugin_grcmanager_craproducts_id' => $out['craproduct_xss'], 'code' => 'I.2.g', 'status' => 'not_applicable',
    'justification' => $canary,
]);
