<?php

/**
 * Issue #615 : sous-traitant ultérieur et évaluation de transfert piégés du super-admin dans A (listes,
 * fiches, onglet Sécurité du fournisseur de A, onglet du traitement piégé, rapport).
 * Fragment inclus par tests/security/setup.php (jeu XSS).
 */

$out['subprocessor_xss'] = $insert('subprocessors', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'service' => $canary, 'data_concerned' => $canary,
    'comment' => $canary, 'suppliers_id' => (int) $ids['supplier_tab'], 'storage_country' => 'IN',
    'decision' => 'pending',
]);
$out['transfer_xss'] = $insert('transferassessments', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'tool_detail' => $canary, 'law_assessment' => $canary,
    'supplementary_measures' => $canary, 'comment' => $canary, 'destination_country' => 'IN',
    'plugin_grcmanager_processingactivities_id' => (int) $out['processing'],
    'plugin_grcmanager_subprocessors_id' => (int) $out['subprocessor_xss'],
    'suppliers_id' => (int) $ids['supplier_tab'], 'conclusion' => 'pending',
]);
