<?php

/**
 * Issue #2013 : processus de A et de B choisis sur un constat des audits de certification. Fragment inclus
 * par tests/security/setup.php.
 */

foreach (['A' => [$a, 'audit_cert'], 'B' => [$b, 'audit_cert_B']] as $suffix => [$entityId, $auditKey]) {
    $ids['activity_2013_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\ResponsibilityActivity(), [
        'name'        => 'Processus constat securite ' . $suffix,
        'entities_id' => $entityId,
    ]);
    $ids['nc_process_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\Nonconformity(), [
        'title'                                        => 'Constat processus securite ' . $suffix,
        'plugin_grcmanager_audits_id'                  => (int) $ids[$auditKey],
        'plugin_grcmanager_responsibilityactivities_id' => (int) $ids['activity_2013_' . $suffix],
        'finding_type'                                 => 'nonconformity',
        'severity'                                     => 'minor',
        'status'                                       => 'open',
        'entities_id'                                  => $entityId,
    ]);
}
