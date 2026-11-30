<?php

/**
 * Issue #1206 : applications et criticite piegees (valeurs lues dans SentinelOne) sur la vulnerabilite
 * suivie de l'ordinateur A. Fragment inclus par tests/security/setup.php xss.
 */

$update('endpointvulnerabilities', [
    'applications' => json_encode([$canary], JSON_UNESCAPED_UNICODE),
    'severity'     => mb_substr($canary, 0, 20),
    'score'        => null,
], (int) $ids['endpoint_vuln_A']);
