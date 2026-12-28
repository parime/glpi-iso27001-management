<?php

/**
 * Issue #1892 : textes pieges d'un modele, de sa version, de sa validation et d'un jeu de donnees d'IA, lies
 * au systeme du jeu de donnees. Fragment inclus par tests/security/setup.php (mode xss).
 */

$out['aimodel_xss'] = $insert('aimodels', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'license' => $canary, 'description' => $canary,
    'comment' => $canary,
]);
$out['aimodelversion_xss'] = $insert('aimodelversions', [
    'plugin_grcmanager_aimodels_id' => (int) $out['aimodel_xss'], 'name' => $canary, 'changes' => $canary,
    'date_production' => date('Y-m-d'),
]);
$insert('aimodelvalidations', [
    'plugin_grcmanager_aimodelversions_id' => (int) $out['aimodelversion_xss'], 'kind' => 'validation',
    'criteria' => $canary, 'comment' => $canary, 'result' => 'failed', 'date_done' => date('Y-m-d'),
]);
$out['aidataset_xss'] = $insert('aidatasets', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'version' => $canary, 'provenance' => $canary,
    'quality_checks' => $canary, 'bias_checks' => $canary, 'comment' => $canary,
]);
$insert('aisystemresources', [
    'plugin_grcmanager_aisystems_id'       => (int) $ids['aisystem_1892'],
    'plugin_grcmanager_aimodels_id'        => (int) $out['aimodel_xss'],
    'plugin_grcmanager_aimodelversions_id' => (int) $out['aimodelversion_xss'],
]);
$insert('aisystemresources', [
    'plugin_grcmanager_aisystems_id'  => (int) $ids['aisystem_1892'],
    'plugin_grcmanager_aidatasets_id' => (int) $out['aidataset_xss'], 'purpose' => 'training',
]);
