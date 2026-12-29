<?php

/**
 * Issue #1881 : justifications piégées (entité racine) d'une mesure Sapin II et d'une exigence
 * d'ISO 37001. Fragment inclus par tests/security/setup.php xss, vérifié par
 * xss-check.d/1881-anticorruption.sh.
 */

// Entité racine : celle que le super-admin du contrôle a ouverte.
foreach (['sapin2' => '17.3', 'iso37001' => '8.2'] as $standard1881 => $code1881) {
    $key1881 = ['entities_id' => 0, 'standard' => $standard1881, 'code' => $code1881];
    $DB->updateOrInsert(
        \GlpiPlugin\Grcmanager\Install\StandardAssessmentTables::TABLE,
        $key1881 + ['status' => 'partial', 'comment' => $canary],
        $key1881
    );
}
