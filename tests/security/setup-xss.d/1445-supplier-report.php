<?php

/**
 * Issue #1445 : signalement de fournisseur piégé (titre, description, contact, motif du rejet)
 * rattaché au fournisseur de l'onglet Sécurité (1040), un nouveau et un déjà trié, sur la file de tri
 * et l'onglet de la fiche Fournisseur. Fragment inclus par tests/security/setup.php xss.
 */

\Config::setConfigurationValues('plugin:grcmanager', ['supplier_report_enabled' => 1]);
foreach (['new', 'rejected'] as $status) {
    $out['supplier_report_' . $status] = $insert('supplierreports', [
        'entities_id'       => 0,
        'suppliers_id'      => (int) $ids['supplier_tab'],
        'kind'              => 'incident',
        'name'              => $canary,
        'description'       => $canary,
        'contact'           => $canary,
        'severity'          => 'high',
        'status'            => $status,
        'decision_comment'  => $status === 'rejected' ? $canary : '',
        'users_id_decision' => $status === 'rejected' ? 2 : 0,
        'date_decision'     => $status === 'rejected' ? date('Y-m-d H:i:s') : null,
        'date_creation'     => date('Y-m-d H:i:s'),
    ]);
}
