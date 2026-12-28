<?php

/**
 * Issue #1883 : notes et justification piégées d'un objectif CaRE de A (registre, fiche). Fragment inclus
 * par tests/security/setup.php (jeu XSS).
 */

$update('careobjectives', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['care_A']);
$out['care_xss'] = (int) $ids['care_A'];
