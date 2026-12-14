<?php

/**
 * Issue #615 : sous-traitants ultérieurs et évaluations des transferts hors EEE. Fragment inclus par
 * tests/security/setup.php (jeu de données), lu par access-matrix.d/615-sous-traitants-transferts.sh.
 *
 * - un sous-traitant ultérieur du fournisseur de A (setup.d/1040) dans A, un dans B (super-admin seul) ;
 * - une évaluation de transfert dans A, sur le traitement de A, et une dans B.
 * Données fictives, rien n'est recréé au second passage.
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['subprocessor_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_subprocessors', [
        'name' => 'Sous-traitant ulterieur securite ' . $suffix, 'entities_id' => $entity,
        'suppliers_id' => (int) $ids['supplier_tab'], 'service' => 'Support fictif',
        'processing_country' => 'IN', 'storage_country' => 'IN', 'authorization_type' => 'general',
        'decision' => 'accepted',
    ]);
    $ids['transfer_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_transferassessments', [
        'name' => 'Evaluation transfert securite ' . $suffix, 'entities_id' => $entity,
        'plugin_grcmanager_processingactivities_id' => $suffix === 'A' ? (int) $ids['processing_A'] : 0,
        'destination_country' => 'IN', 'transfer_tool' => 'scc', 'conclusion' => 'acceptable',
        'assessment_date' => date('Y-m-d'), 'users_id' => 2,
    ]);
}
