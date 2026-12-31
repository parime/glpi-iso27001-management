<?php

/**
 * Issue #2005 : constats de l'organisme dont le plan d'actions reste à envoyer (audits de certification
 * de A et de B) et processus métier de A et de B. Fragment inclus par tests/security/setup.php.
 */

foreach (['A' => [$a, 'audit_cert'], 'B' => [$b, 'audit_cert_B']] as $suffix => [$entityId, $auditKey]) {
    $ids['nc_response_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\Nonconformity(), [
        'title'                       => 'Constat organisme securite ' . $suffix,
        'plugin_grcmanager_audits_id' => (int) $ids[$auditKey],
        'finding_type'                => 'nonconformity',
        'severity'                    => 'minor',
        'status'                      => 'open',
        'entities_id'                 => $entityId,
    ]);
    $ids['process_2005_' . $suffix] = $add(new \GlpiPlugin\Grcmanager\BusinessProcess(), [
        'name'        => 'Processus audite securite ' . $suffix,
        'entities_id' => $entityId,
    ]);
}
