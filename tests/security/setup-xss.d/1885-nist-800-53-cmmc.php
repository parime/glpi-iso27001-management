<?php

/**
 * Issue #1885 : note d'une exigence du CMMC piégée (entité racine, celle du super-admin du contrôle).
 * Fragment inclus par tests/security/setup.php xss, vérifié par xss-check.d/1885-nist-800-53-cmmc.sh.
 */

$key1885 = ['entities_id' => 0, 'standard' => 'cmmc', 'code' => 'AC.L1-b.1.i'];
$DB->updateOrInsert(
    \GlpiPlugin\Grcmanager\Install\StandardAssessmentTables::TABLE,
    $key1885 + ['status' => 'non_compliant', 'comment' => $canary],
    $key1885
);
