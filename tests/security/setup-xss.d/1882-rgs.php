<?php

/**
 * Issue #1882 : notes et justification piégées d'une exigence RGS de A (registre, fiche). Fragment inclus
 * par tests/security/setup.php (jeu XSS).
 */

$update('rgsrequirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['rgs_A']);
$out['rgs_xss'] = (int) $ids['rgs_A'];
