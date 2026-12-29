<?php

/**
 * Issue #1886 : notes et justification piégées d'une exigence Swift CSCF de A (registre, fiche).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$update('swiftrequirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['swift_A']);
$out['swift_xss'] = (int) $ids['swift_A'];
