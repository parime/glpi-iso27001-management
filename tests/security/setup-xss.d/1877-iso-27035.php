<?php

/**
 * Issue #1877 : notes et justification piégées d'un point ISO/IEC 27035 de A (fiche). Fragment inclus
 * par tests/security/setup.php (jeu XSS).
 */

$update('iso27035requirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['iso27035_A']);
$out['iso27035_xss'] = (int) $ids['iso27035_A'];
