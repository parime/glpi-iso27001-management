<?php

/**
 * Issue #1410 : logiciel et gravite pieges (valeurs lues dans Defender for Endpoint) sur la
 * vulnerabilite Defender suivie de l'ordinateur A. Fragment inclus par tests/security/setup.php xss.
 */

$update('endpointvulnerabilities', [
    'applications' => json_encode([$canary], JSON_UNESCAPED_UNICODE),
    'severity'     => mb_substr($canary, 0, 20),
], (int) $ids['defender_vuln_A']);
