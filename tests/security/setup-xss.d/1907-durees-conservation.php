<?php

/**
 * Issue #1907 : ligne du référentiel des durées piégée, reliée au traitement piégé, document à échéance
 * piégé et son exception. Fragment inclus par tests/security/setup.php xss.
 */

$out['retention_category'] = (int) (new DocumentCategory())->import(['name' => 'Rubrique conservation xss']);
$out['retention_xss'] = $insert('retentionrules', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'reference' => $canary, 'start_point' => $canary,
    'comment' => $canary, 'duration_value' => 1, 'duration_unit' => 'day', 'source' => 'document',
    'documentcategories_id' => $out['retention_category'],
]);
$insert('retentionrules_processingactivities', [
    'plugin_grcmanager_retentionrules_id'       => (int) $out['retention_xss'],
    'plugin_grcmanager_processingactivities_id' => (int) $out['processing'],
]);
foreach (['retention_doc_due', 'retention_doc_exception'] as $key) {
    $DB->insert('glpi_documents', [
        'name' => $canary, 'entities_id' => (int) $ids['a'], 'date_creation' => '2015-01-05 10:00:00',
        'documentcategories_id' => $out['retention_category'],
    ]);
    $out[$key] = (int) $DB->insertId();
}
$insert('retentionexceptions', [
    'itemtype' => 'Document', 'items_id' => $out['retention_doc_exception'], 'reason_type' => 'other',
    'reason'   => $canary, 'users_id' => 2,
]);
