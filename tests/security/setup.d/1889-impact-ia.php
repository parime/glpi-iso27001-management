<?php

/**
 * Issue #1889 : évaluations d'impact des systèmes d'IA. Un système à haut risque dans A et un dans B, avec
 * leur analyse des droits fondamentaux en brouillon ; celui de A est lié à un traitement dont l'AIPD ne se
 * lit qu'avec le droit du registre des traitements. Fragment inclus par tests/security/setup.php.
 */

$activity1889 = (int) $add(new \GlpiPlugin\Grcmanager\ProcessingActivity(), [
    'name' => 'Traitement impact IA securite A', 'entities_id' => $a, 'purpose' => 'Finalite fictive 1889',
]);
if (\GlpiPlugin\Grcmanager\Dpia::forActivity($activity1889) === null) {
    \GlpiPlugin\Grcmanager\Dpia::saveForm($activity1889, ['description' => 'Description AIPD 1889 securite A']);
}
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['aisystem_1889_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
        'name' => 'Systeme IA impact securite ' . $suffix, 'entities_id' => $entity, 'org_role' => 'deployer',
        'risk_category' => 'high', 'status' => 'evaluation', 'review_months' => 0,
        'plugin_grcmanager_processingactivities_id' => $suffix === 'A' ? $activity1889 : 0,
    ]);
    $insertOnce('glpi_plugin_grcmanager_aisystemimpacts', [
        'plugin_grcmanager_aisystems_id' => (int) $ids['aisystem_1889_' . $suffix],
        'kind'                           => 'fria',
        'answers'                        => (string) json_encode(['process' => 'Usage impact securite ' . $suffix]),
    ]);
}
