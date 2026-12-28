<?php

/**
 * Issue #1892 : modele, version, validation et jeu de donnees d'IA dans A et dans B ; un systeme de A utilise
 * aussi le modele de B, que les profils limites a A ne doivent pas voir nomme. Fragment inclus par
 * tests/security/setup.php ; systeme propre a ce test.
 */

use GlpiPlugin\Grcmanager\Install\AiResourceTables;

$ids['aisystem_1892'] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
    'name' => 'Systeme IA modeles securite A', 'entities_id' => $a, 'org_role' => 'deployer',
    'risk_category' => 'minimal', 'status' => 'approved', 'review_months' => 0,
]);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['aimodel_' . $suffix] = $insertOnce(AiResourceTables::MODELS, [
        'name' => 'Modele IA fictif securite ' . $suffix, 'entities_id' => $entity,
    ]);
    $ids['aimodelversion_' . $suffix] = $insertOnce(AiResourceTables::VERSIONS, [
        'name' => 'Version securite ' . $suffix, 'date_production' => date('Y-m-d', strtotime('-30 days')),
        'plugin_grcmanager_aimodels_id' => (int) $ids['aimodel_' . $suffix],
    ]);
    $insertOnce(AiResourceTables::RECORDS, [
        'plugin_grcmanager_aimodelversions_id' => (int) $ids['aimodelversion_' . $suffix],
        'kind' => 'validation', 'criteria' => 'Criteres securite ' . $suffix, 'result' => 'passed',
        'date_done' => date('Y-m-d', strtotime('-31 days')),
    ]);
    $ids['aidataset_' . $suffix] = $insertOnce(AiResourceTables::DATASETS, [
        'name' => 'Jeu de donnees IA securite ' . $suffix, 'entities_id' => $entity, 'personal_data' => 'no',
    ]);
    $insertOnce(AiResourceTables::LINKS, [
        'plugin_grcmanager_aisystems_id'       => (int) $ids['aisystem_1892'],
        'plugin_grcmanager_aimodels_id'        => (int) $ids['aimodel_' . $suffix],
        'plugin_grcmanager_aimodelversions_id' => (int) $ids['aimodelversion_' . $suffix],
    ]);
}
