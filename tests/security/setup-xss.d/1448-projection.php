<?php

/**
 * Issue #1448 (lot 2) : table piégée de l'Annexe A vers le NIST CSF (nom, code cible, relation), lue
 * par la projection de l'évaluation ISO 27001. Fragment inclus par tests/security/setup.php xss.
 */

$out['framework_projection'] = $insert('frameworkmappings', [
    'name' => $canary, 'source_framework' => 'iso27001', 'target_framework' => 'nist_csf',
    'source_reference' => '', 'licence' => '', 'comment' => '',
    'date_import' => date('Y-m-d H:i:s'),
]);
$insert('frameworkmappingentries', [
    'plugin_grcmanager_frameworkmappings_id' => $out['framework_projection'],
    'source_code' => 'A.5.1', 'target_code' => mb_substr($canary, 0, 50), 'relationship' => $canary,
    'comment' => '',
]);
