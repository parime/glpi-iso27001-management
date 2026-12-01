<?php

/**
 * Issue #1181 : famille et sous-categorie piegees (libelle, code, declaration d'appetence) et risque
 * range dans la sous-categorie (page d'appetence, configuration, fiche et registre des risques).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['taxonomy_family'] = $insert('riskcategories', [
    'name' => $canary, 'code' => mb_substr($canary, 0, 32), 'is_family' => 1,
    'date_creation' => date('Y-m-d H:i:s'),
]);
$out['taxonomy_sub'] = $insert('riskcategories', [
    'name' => $canary, 'code' => mb_substr($canary, 0, 32),
    'plugin_grcmanager_riskcategories_id' => $out['taxonomy_family'],
    'category' => 'tx' . $out['taxonomy_family'],
    'appetite_level' => 'low', 'tolerance_level' => 'medium', 'statement' => $canary,
    'users_id_approval' => 2, 'date_approval' => date('Y-m-d H:i:s'),
    'date_creation' => date('Y-m-d H:i:s'),
]);
$out['taxonomy_risk'] = $insert('risks', [
    'title' => $canary, 'description' => $canary, 'entities_id' => (int) $ids['a'],
    'category' => 'tx' . $out['taxonomy_family'], 'plugin_grcmanager_riskcategories_id' => $out['taxonomy_sub'],
    'probability' => 'probable', 'impact' => 'high', 'risk_level' => 'high', 'computed_score' => 9,
    'appetite_position' => 'above_tolerance', 'velocity' => 'weeks', 'trend' => 'increasing',
    'status' => 'identified', 'date_creation' => date('Y-m-d H:i:s'),
]);
