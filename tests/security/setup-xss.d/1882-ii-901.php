<?php

/**
 * Issue #1882 : notes et justification piégées d'une règle II 901 de A (registre, fiche). Fragment inclus
 * par tests/security/setup.php (jeu XSS).
 */

$update('ii901requirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['ii901_A']);
$out['ii901_xss'] = (int) $ids['ii901_A'];
