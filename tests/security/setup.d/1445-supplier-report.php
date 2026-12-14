<?php

/**
 * Issue #1445 : signalement par les fournisseurs. Fragment inclus par tests/security/setup.php (jeu
 * de données), lu par access-matrix.d/1445-supplier-report.sh.
 *
 * Fonction activée pour les tests (désactivée par défaut). Fournisseur de A (celui de l'onglet
 * Sécurité, 1040) et fournisseur de B. Liens recréés à chaque passage (clés portal_token_*, comme ceux
 * du questionnaire, que la relance du jeu de données ne compare pas) : actif, expiré, révoqué et
 * réservé au test de limitation de débit sur A. Une déclaration de A et une de B, retrouvées et remises
 * « à trier » à chaque passage (mêmes identifiants) ; les autres déclarations de ces fournisseurs
 * (envoyées par la matrice) sont supprimées. Seule l'empreinte des jetons est gardée.
 */

\Config::setConfigurationValues('plugin:grcmanager', ['supplier_report_enabled' => 1]);
$DB->delete('glpi_plugin_grcmanager_supplierportalthrottles', ['id' => ['>', 0]]);
$ids['supplier_report_B'] = $add(new Supplier(), [
    'name' => 'Fournisseur signalement B', 'entities_id' => $b, 'is_recursive' => 0,
]);
$reportSuppliers = [$a => (int) $ids['supplier_tab'], $b => (int) $ids['supplier_report_B']];
foreach ($reportSuppliers as $supplierId) {
    $DB->delete('glpi_plugin_grcmanager_supplierreportlinks', ['suppliers_id' => $supplierId]);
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
$ids['portal_token_report_A'] = $reportLink($a, (int) $ids['supplier_tab']);
$ids['portal_token_report_rate'] = $reportLink($a, (int) $ids['supplier_tab']);
$ids['portal_token_report_expired'] = $reportLink($a, (int) $ids['supplier_tab'], [
    'date_expiration' => date('Y-m-d H:i:s', strtotime('-1 hour')),
]);
$ids['portal_token_report_revoked'] = $reportLink($a, (int) $ids['supplier_tab'], [
    'is_revoked' => 1, 'date_revoked' => date('Y-m-d H:i:s'),
]);
foreach ($reportSuppliers as $entity => $supplierId) {
    $suffix = $entity === $a ? 'A' : 'B';
    $name = 'Signalement fournisseur ' . $suffix;
    $existing = $DB->request([
        'SELECT' => ['id'],
        'FROM'   => 'glpi_plugin_grcmanager_supplierreports',
        'WHERE'  => ['suppliers_id' => $supplierId, 'name' => $name],
        'ORDER'  => 'id',
        'LIMIT'  => 1,
    ])->current();
    $fields = [
        'entities_id'      => $entity,
        'kind'             => 'risk',
        'description'      => 'Declaration fictive ' . $suffix,
        'status'           => 'new',
        'decision_comment' => '',
        'users_id_decision' => 0,
        'date_decision'    => null,
        'plugin_grcmanager_supplierrisks_id'     => 0,
        'plugin_grcmanager_securityincidents_id' => 0,
    ];
    if (is_array($existing)) {
        $reportId = (int) $existing['id'];
        $DB->update('glpi_plugin_grcmanager_supplierreports', $fields, ['id' => $reportId]);
    } else {
        $DB->insert('glpi_plugin_grcmanager_supplierreports', $fields + [
            'suppliers_id' => $supplierId, 'name' => $name, 'date_creation' => date('Y-m-d H:i:s'),
        ]);
        $reportId = (int) $DB->insertId();
    }
    $DB->delete('glpi_plugin_grcmanager_supplierreports', [
        'suppliers_id' => $supplierId, 'NOT' => ['id' => $reportId],
    ]);
    $ids['supplier_report_' . $suffix . '_report'] = $reportId;
}
