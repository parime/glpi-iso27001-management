<?php

/**
 * Issue #1448 : table de correspondance piégée (nom, source, licence, commentaire, codes et
 * commentaire d'un couple), de NIS2 vers le NIST CSF. Fragment inclus par tests/security/setup.php xss.
 */

$out['framework_mapping'] = $insert('frameworkmappings', [
    'name' => $canary, 'source_framework' => 'nis2', 'target_framework' => 'nist_csf',
    'source_reference' => $canary, 'licence' => $canary, 'comment' => $canary,
    'date_import' => date('Y-m-d H:i:s'),
]);
$insert('frameworkmappingentries', [
    'plugin_grcmanager_frameworkmappings_id' => $out['framework_mapping'],
    'source_code' => '21.2.a', 'target_code' => mb_substr($canary, 0, 50), 'relationship' => 'partial',
    'comment' => $canary,
]);
$insert('frameworkmappingentries', [
    'plugin_grcmanager_frameworkmappings_id' => $out['framework_mapping'],
    'source_code' => mb_substr($canary, 0, 50), 'target_code' => 'GV.RM-01', 'relationship' => $canary,
    'comment' => '',
]);
