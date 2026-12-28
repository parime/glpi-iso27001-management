<?php

/**
 * Issue #1872 : notes et justification piégées d'un critère BSI C5 de A (registre, fiche). Fragment
 * inclus par tests/security/setup.php (jeu XSS).
 */

$update('c5requirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['c5_A']);
$out['c5_xss'] = (int) $ids['c5_A'];
