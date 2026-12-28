<?php

/**
 * Issue #1880 : justification de l'exigence 4.5 piégée (entité racine) et contrôle associé d'une obligation
 * piégé (page des exigences, fiche et liste des obligations). Fragment inclus par
 * tests/security/setup.php xss, vérifié par xss-check.d/1880-iso-37301.sh.
 */

// Entité racine : celle que le super-admin du contrôle a ouverte.
$key1880 = ['entities_id' => 0, 'standard' => 'iso37301', 'code' => '4.5'];
$DB->updateOrInsert(
    \GlpiPlugin\Grcmanager\Install\StandardAssessmentTables::TABLE,
    $key1880 + ['status' => 'partial', 'comment' => $canary],
    $key1880
);
$obligation1880 = $DB->request([
    'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_complianceobligations', 'ORDER' => 'id', 'LIMIT' => 1,
])->current();
if (is_array($obligation1880)) {
    $update('complianceobligations', ['compliance_control' => $canary], (int) $obligation1880['id']);
}
$ids['obligation_1880'] = (int) ($obligation1880['id'] ?? 0);
