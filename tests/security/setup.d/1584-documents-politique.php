<?php

/**
 * Issue #1584 : « Politiques à lire » ne remet que les documents destinés au lecteur. Fragment inclus
 * par tests/security/setup.php (jeu de données), lu par access-matrix.d/1584-documents-politique.sh.
 *
 * Deux documents joints à « Politique brouillon securite » (setup.d/1555, campagne ouverte dont
 * iso-sans-droit est membre) : une annexe de lecture et une preuve déclarée sur la politique (onglet
 * « Validités des preuves »). Rien n'est recréé au second passage.
 */

$policyDocs = [];
foreach (['annex' => 'Annexe1584 lecteur', 'proof' => 'Preuve1584 reservee'] as $key => $name) {
    $policyDocs[$key] = $add(new Document(), ['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
    $giveFile((int) $policyDocs[$key]);
    $insertOnce('glpi_documents_items', [
        'documents_id' => $policyDocs[$key],
        'itemtype'     => \GlpiPlugin\Grcmanager\Policy::class,
        'items_id'     => (int) $ids['draft_policy'],
        'entities_id'  => 0,
        'is_recursive' => 1,
    ]);
}
$insertOnce('glpi_plugin_grcmanager_evidences', [
    'itemtype'     => \GlpiPlugin\Grcmanager\Policy::class,
    'items_id'     => (int) $ids['draft_policy'],
    'documents_id' => $policyDocs['proof'],
    'entities_id'  => 0,
    'is_recursive' => 1,
]);
$ids['policy_annex_document'] = $policyDocs['annex'];
$ids['policy_proof_document'] = $policyDocs['proof'];
