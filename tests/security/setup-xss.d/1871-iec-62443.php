<?php

/**
 * Issue #1871 : notes et justification piégées d'une exigence IEC 62443 de A (registre, fiche). Fragment
 * inclus par tests/security/setup.php (jeu XSS).
 */

$update('iec62443requirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['iec62443_A']);
$out['iec62443_xss'] = (int) $ids['iec62443_A'];
