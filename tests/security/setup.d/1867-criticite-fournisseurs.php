<?php

/**
 * Issue #1867 : criticité inhérente et certifications des fournisseurs. Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/1867-criticite-fournisseurs.sh. Un fournisseur classé
 * et une pièce dans chaque entité (A et B). Rien n'est recréé au second passage.
 */

use GlpiPlugin\Grcmanager\Install\SupplierCriticalityTables;

foreach (['A' => $a, 'B' => $b] as $suffix1867 => $entity1867) {
    $supplier1867 = (int) $add(new Supplier(), [
        'name' => 'Fournisseur criticite ' . $suffix1867, 'entities_id' => $entity1867, 'is_recursive' => 0,
    ]);
    $ids['supplier_criticality_' . $suffix1867] = $supplier1867;
    if (countElementsInTable(SupplierCriticalityTables::CRITICALITIES, ['suppliers_id' => $supplier1867]) === 0) {
        $DB->insert(SupplierCriticalityTables::CRITICALITIES, [
            'suppliers_id'    => $supplier1867,
            'answers'         => (string) json_encode([
                'personal_data' => 3, 'system_access' => 3, 'substitutability' => 3,
            ]),
            'score'           => 100,
            'tier'            => 'critical',
            'tier_override'   => 'high',
            'override_reason' => 'Motif criticite ' . $suffix1867,
            'date_override'   => '2020-01-01 00:00:00',
        ]);
    }
    $ids['supplier_certification_' . $suffix1867] = $insertOnce(SupplierCriticalityTables::CERTIFICATIONS, [
        'entities_id'  => $entity1867,
        'suppliers_id' => $supplier1867,
        'type'         => 'iso27001',
        'name'         => 'Certificat criticite ' . $suffix1867,
    ]);
}
