<?php

/**
 * Issue #1783 : document de lecture joint à « Politique retiree 1783 » (setup.d/1783-mes-politiques,
 * diffusée à iso-sans-droit puis archivée). Fragment inclus par tests/security/setup.php, lu par
 * access-matrix.d/1783-politique-retiree.sh : le public d'une politique retirée ne le télécharge plus.
 * Rien n'est recréé au second passage.
 */

$ids['withdrawn_policy_document'] = $add(new Document(), [
    'name'         => 'Annexe1783 retiree',
    'entities_id'  => 0,
    'is_recursive' => 1,
]);
$giveFile((int) $ids['withdrawn_policy_document']);
$insertOnce('glpi_documents_items', [
    'documents_id' => $ids['withdrawn_policy_document'],
    'itemtype'     => \GlpiPlugin\Grcmanager\Policy::class,
    'items_id'     => (int) $ids['library_withdrawn_policy'],
    'entities_id'  => 0,
    'is_recursive' => 1,
]);
