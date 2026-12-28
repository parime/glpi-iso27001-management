<?php

/**
 * Issue #1899 : registre des communications de données. Une demande d'autorité dans A, née d'un ticket de
 * A, et une dans B. Données fictives, rien n'est recréé au second passage. Fragment inclus par
 * tests/security/setup.php.
 */

$ids['disclosure_ticket'] = $add(new Ticket(), [
    'name'        => 'Ticket communication securite A',
    'entities_id' => (int) $a,
    'content'     => 'Demande fictive de donnees',
]);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['disclosure_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_datadisclosures', [
        'name'               => 'Communication securite ' . $suffix,
        'entities_id'        => (int) $entity,
        'recipient_type'     => 'authority',
        'recipient_name'     => 'Autorite fictive ' . $suffix,
        'legal_ground'       => 'binding_request',
        'decision'           => 'approved',
        'users_id_validator' => 2,
        'decision_date'      => '2026-02-05',
        'date_disclosed'     => '2026-02-10',
        'tickets_id'         => $suffix === 'A' ? (int) $ids['disclosure_ticket'] : 0,
    ]);
}
