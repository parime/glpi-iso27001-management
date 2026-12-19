<?php

/**
 * Issue #1621 : exclusion piégée d'une CVE du parc (justification), sur le produit piégé du
 * catalogue, affichée par le filtre « Exclues ». Fragment inclus par tests/security/setup.php xss.
 */

$out['park_cve_exclusion'] = $insert('parkcveexclusions', [
    'plugin_grcmanager_canonicalproducts_id' => (int) $out['product'],
    'cve_id'                                 => 'CVE-2026-16211',
    'reason'                                 => 'false_positive_version',
    'comment'                                => $canary,
    'users_id'                               => 2,
    'date_creation'                          => date('Y-m-d H:i:s'),
]);
