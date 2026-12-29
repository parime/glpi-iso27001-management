<?php

/**
 * Issue #1890 : obligations AI Act d'un systeme d'IA a haut risque. Un systeme dans A et un dans B, chacun
 * avec une obligation justifiee, et un systeme de A a risque minimal (aucun onglet). Fragment inclus par
 * tests/security/setup.php ; systemes propres a ce test (621 est charge apres).
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['aisystem_1890_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
        'name' => 'Systeme IA obligations securite ' . $suffix, 'entities_id' => $entity, 'org_role' => 'deployer',
        'risk_category' => 'high', 'status' => 'approved', 'review_months' => 0,
    ]);
    $insertOnce(\GlpiPlugin\Grcmanager\Install\AiSystemObligationTables::OBLIGATIONS, [
        'plugin_grcmanager_aisystems_id' => (int) $ids['aisystem_1890_' . $suffix],
        'code'                           => 'use_instructions',
        'status'                         => 'done',
        'justification'                  => 'Justification obligations securite ' . $suffix,
    ]);
}
$ids['aisystem_1890_min'] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
    'name' => 'Systeme IA minimal securite', 'entities_id' => $a, 'org_role' => 'deployer',
    'risk_category' => 'minimal', 'status' => 'approved', 'review_months' => 0,
]);
