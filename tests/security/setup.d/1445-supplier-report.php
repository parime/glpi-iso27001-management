<?php

/**
 * Issue #1445 : signalement par les fournisseurs. Fragment inclus par tests/security/setup.php (jeu
 * de données), lu par access-matrix.d/1445-supplier-report.sh.
 *
 * Fonction activée pour les tests (désactivée par défaut). Fournisseur de A (celui de l'onglet
 * Sécurité, 1040) et fournisseur de B ; liens et signalements recréés à chaque passage : lien actif,
 * expiré, révoqué et réservé au test de limitation de débit sur A, une déclaration nouvelle dans A et
 * une dans B. Les liens sont posés directement (entité choisie), seule l'empreinte du jeton est gardée.
 */

\Config::setConfigurationValues('plugin:grcmanager', ['supplier_report_enabled' => 1]);
$DB->delete('glpi_plugin_grcmanager_supplierportalthrottles', ['id' => ['>', 0]]);
$ids['supplier_report_B'] = $add(new Supplier(), [
    'name' => 'Fournisseur signalement B', 'entities_id' => $b, 'is_recursive' => 0,
]);
$reportSuppliers = [$a => (int) $ids['supplier_tab'], $b => (int) $ids['supplier_report_B']];
foreach ($reportSuppliers as $supplierId) {
    $DB->delete('glpi_plugin_grcmanager_supplierreportlinks', ['suppliers_id' => $supplierId]);
    $DB->delete('glpi_plugin_grcmanager_supplierreports', ['suppliers_id' => $supplierId]);
}
$reportLink = static function (int $entity, int $supplierId, array $fields = []) use ($DB): string {
    $token = \GlpiPlugin\Grcmanager\Services\Risk\SupplierPortalRules::generateToken();
    $DB->insert('glpi_plugin_grcmanager_supplierreportlinks', $fields + [
        'entities_id'     => $entity,
        'suppliers_id'    => $supplierId,
        'token_hash'      => hash('sha256', $token),
        'max_uses'        => 5,
        'date_expiration' => date('Y-m-d H:i:s', strtotime('+7 days')),
        'date_creation'   => date('Y-m-d H:i:s'),
    ]);

    return $token;
};
$ids['report_token_A'] = $reportLink($a, (int) $ids['supplier_tab']);
$ids['report_token_rate'] = $reportLink($a, (int) $ids['supplier_tab']);
$ids['report_token_expired'] = $reportLink($a, (int) $ids['supplier_tab'], [
    'date_expiration' => date('Y-m-d H:i:s', strtotime('-1 hour')),
]);
$ids['report_token_revoked'] = $reportLink($a, (int) $ids['supplier_tab'], [
    'is_revoked' => 1, 'date_revoked' => date('Y-m-d H:i:s'),
]);
foreach ($reportSuppliers as $entity => $supplierId) {
    $suffix = $entity === $a ? 'A' : 'B';
    $DB->insert('glpi_plugin_grcmanager_supplierreports', [
        'entities_id'   => $entity,
        'suppliers_id'  => $supplierId,
        'kind'          => 'risk',
        'name'          => 'Signalement fournisseur ' . $suffix,
        'description'   => 'Declaration fictive ' . $suffix,
        'status'        => 'new',
        'date_creation' => date('Y-m-d H:i:s'),
    ]);
    $ids['supplier_report_' . $suffix . '_report'] = (int) $DB->insertId();
}
