<?php

/**
 * Issue #1907, lot 2 : procès-verbal piégé (ligne du référentiel recopiée), et aperçu piégé du super-admin
 * qui nomme un document piégé. Fragment inclus par tests/security/setup.php xss.
 */

$disposalSnapshot = json_encode([
    'name' => $canary, 'reference' => $canary, 'duration_value' => 1, 'duration_unit' => 'year',
]);
foreach (['report' => 'done', 'preview' => 'preview'] as $key => $status) {
    $out['disposal_' . $key] = $insert('retentiondisposals', [
        'entities_id' => 0, 'users_id' => 2, 'action' => 'trash', 'status' => $status,
        'rule_snapshot' => $disposalSnapshot, 'date_creation' => date('Y-m-d H:i:s'),
        'date_execution' => $status === 'done' ? date('Y-m-d H:i:s') : null,
    ]);
}
$DB->insert('glpi_documents', ['name' => $canary, 'entities_id' => 0]);
$disposalDocument = (int) $DB->insertId();
// Type d'objet inconnu : son nom technique est affiché dans l'aperçu.
$DB->insert('glpi_documents_items', [
    'documents_id' => $disposalDocument, 'itemtype' => 'Plugin' . $canary, 'items_id' => 1,
]);
$insert('retentiondisposals_items', [
    'plugin_grcmanager_retentiondisposals_id' => (int) $out['disposal_preview'],
    'itemtype' => 'Document', 'items_id' => $disposalDocument, 'due_date' => '2016-01-05',
]);
