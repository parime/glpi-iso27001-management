<?php

/**
 * Issue #1874 : notes, justification et mesure compensatoire piégées d'une mesure ENS de A (registre,
 * fiche). Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$update('ensrequirements', [
    'comment' => $canary, 'justification' => $canary, 'compensation' => $canary, 'applicability' => 'partial',
], (int) $ids['ens_A']);
$out['ens_xss'] = (int) $ids['ens_A'];
