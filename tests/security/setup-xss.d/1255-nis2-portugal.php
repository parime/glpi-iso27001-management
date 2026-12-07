<?php

/**
 * Issue #1255 : notes et justification piégées d'une exigence NIS2 Portugal de A (registre, fiche,
 * exports). Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$update('dl125requirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['dl125_A']);
$out['dl125_xss'] = (int) $ids['dl125_A'];
