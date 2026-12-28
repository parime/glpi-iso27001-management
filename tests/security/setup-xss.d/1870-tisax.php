<?php

/**
 * Issue #1870 : description et justification piégées d'une question TISAX de A (registre, fiche).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$update('tisaxrequirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'no',
], (int) $ids['tisax_A']);
$out['tisax_xss'] = (int) $ids['tisax_A'];
