<?php

/**
 * Issue #1876 : point ISO/IEC 27036 et note d'étape piégés de l'entité A. Fragment inclus par
 * tests/security/setup.php xss, vérifié par xss-check.d/1876-iso-27036.sh.
 */

$update('iso27036requirements', [
    'comment' => $canary, 'justification' => $canary, 'applicability' => 'partial',
], (int) $ids['iso27036_A']);
$DB->update(
    \GlpiPlugin\Grcmanager\Install\Iso27036Tables::STEPS,
    ['comment' => $canary],
    ['suppliers_id' => (int) $ids['iso27036_supplier_A']]
);
