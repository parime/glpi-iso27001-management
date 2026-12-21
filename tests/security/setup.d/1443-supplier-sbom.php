<?php

/**
 * Issue #1443 : SBOM et VEX reçus d'un fournisseur (onglet « SBOM et VEX » de la fiche Fournisseur).
 * Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1443-supplier-sbom.sh. Un SBOM avec un composant, une vulnérabilité citée et une
 * déclaration VEX pour le fournisseur de A (setup.d/1040-supplier-security.php) et pour un fournisseur
 * de B créé ici. Dates fixes ; rien n'est recréé au second passage.
 */

$ids['supplier_sbom_B'] = $add(new Supplier(), [
    'name' => 'Fournisseur SBOM securite B', 'entities_id' => $b, 'is_recursive' => 0,
]);
foreach (['A' => (int) $ids['supplier_tab'], 'B' => (int) $ids['supplier_sbom_B']] as $suffix => $supplierId) {
    $sbom = $DB->request([
        'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_sboms', 'WHERE' => ['suppliers_id' => $supplierId],
    ])->current();
    if ($sbom === null) {
        $DB->insert('glpi_plugin_grcmanager_sboms', [
            'suppliers_id' => $supplierId, 'product_version' => '4.2.' . $suffix,
            'product_key' => 'pkg:generic/fournisseur/produit-' . strtolower($suffix),
            'product_name' => 'Produit fournisseur ' . $suffix,
            'product_purl' => 'pkg:generic/fournisseur/produit-' . strtolower($suffix) . '@4.2',
            'match_status' => 'not_found', 'format' => 'cyclonedx', 'spec_version' => '1.6',
            'document_name' => 'SBOM fournisseur ' . $suffix, 'file_name' => 'sbom.cdx.xml',
            'components' => 1, 'date_creation' => '2026-01-15 10:00:00',
        ]);
        $ids['supplier_sbom_' . $suffix . '_sbom'] = (int) $DB->insertId();
        $DB->insert('glpi_plugin_grcmanager_sbomcomponents', [
            'plugin_grcmanager_sboms_id' => $ids['supplier_sbom_' . $suffix . '_sbom'],
            'bom_ref' => 'fref-' . $suffix, 'name' => 'Composant SBOM fournisseur ' . $suffix, 'version' => '1.0',
            'type' => 'library',
        ]);
        $DB->insert('glpi_plugin_grcmanager_sbomvulnerabilities', [
            'plugin_grcmanager_sboms_id' => $ids['supplier_sbom_' . $suffix . '_sbom'],
            'plugin_grcmanager_sbomcomponents_id' => (int) $DB->insertId(), 'vulnerability_id' => 'CVE-2024-1443',
        ]);
        $DB->insert('glpi_plugin_grcmanager_vexstatements', [
            'suppliers_id' => $supplierId, 'vulnerability_id' => 'CVE-2024-1443', 'component' => 'fref-' . $suffix,
            'status' => 'not_affected', 'detail' => 'Declaration VEX fournisseur ' . $suffix, 'source' => 'csaf',
            'date_mod' => '2026-01-15 10:00:00',
        ]);
    } else {
        $ids['supplier_sbom_' . $suffix . '_sbom'] = (int) $sbom['id'];
    }
    $vex = $DB->request([
        'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_vexstatements', 'WHERE' => ['suppliers_id' => $supplierId],
        'ORDER' => 'id', 'LIMIT' => 1,
    ])->current();
    $ids['supplier_sbom_' . $suffix . '_vex'] = $vex !== null ? (int) $vex['id'] : 0;
}
