<?php

/**
 * Issue #1884 : notes et justification piégées d'une exigence Cyber Essentials de A (registre, fiche).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$update('cerequirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['ce_A']);
$out['ce_xss'] = (int) $ids['ce_A'];
