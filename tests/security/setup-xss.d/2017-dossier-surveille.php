<?php

/**
 * Issue #2017 : dossier surveillé, nom de fichier et test d'intrusion piégés. Fragment inclus par
 * tests/security/setup.php.
 */

$entityScanFolder = (int) ($DB->request([
    'SELECT' => 'entities_id', 'FROM' => 'glpi_computers', 'WHERE' => ['id' => (int) $ids['computer_A']],
])->current()['entities_id'] ?? 0);
$out['scanfolder_event_xss'] = $insert('complianceevents', [
    'name' => $canary, 'event_type' => 'pentest', 'date_begin' => date('Y-m-d H:i:s'),
]);
$out['scanfolder_xss'] = $insert('scanfolders', [
    'entities_id' => $entityScanFolder, 'name' => mb_substr($canary, 0, 255), 'folder' => mb_substr($canary, 0, 255),
    'plugin_grcmanager_complianceevents_id' => $out['scanfolder_event_xss'], 'last_run' => date('Y-m-d H:i:s'),
    'last_error' => mb_substr($canary, 0, 32),
]);
$insert('scanfolderfiles', [
    'entities_id' => $entityScanFolder, 'plugin_grcmanager_scanfolders_id' => $out['scanfolder_xss'],
    'file_name' => mb_substr($canary, 0, 255), 'status' => mb_substr($canary, 0, 16),
    'reason' => mb_substr($canary, 0, 32), 'date_creation' => date('Y-m-d H:i:s'),
]);
$insert('scannerimports', [
    'entities_id' => $entityScanFolder, 'scanner' => mb_substr($canary, 0, 32), 'report_uuid' => 'xss-' . uniqid(),
    'task_name' => mb_substr($canary, 0, 255), 'file_name' => mb_substr($canary, 0, 255),
    'scan_start' => date('Y-m-d H:i:s'), 'date_import' => date('Y-m-d H:i:s'),
    'plugin_grcmanager_complianceevents_id' => $out['scanfolder_event_xss'],
]);
