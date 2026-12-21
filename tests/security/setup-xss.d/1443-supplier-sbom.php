<?php

/**
 * Issue #1443 : SBOM et déclaration VEX piégés pour le fournisseur de A (onglet « SBOM et VEX » de
 * la fiche Fournisseur, encadré de l'onglet « Sécurité »). Fragment inclus par
 * tests/security/setup.php (jeu XSS).
 */

$supplierSbomA = (int) ($ids['supplier_sbom_A_sbom'] ?? 0);
$update('sboms', [
    'product_name' => mb_substr($canary, 0, 255), 'product_purl' => mb_substr($canary, 0, 512),
    'product_cpe' => mb_substr($canary, 0, 512), 'document_name' => mb_substr($canary, 0, 255),
    'match_status' => mb_substr($canary, 0, 16), 'match_method' => mb_substr($canary, 0, 16),
], $supplierSbomA);
$DB->update('glpi_plugin_grcmanager_sbomcomponents', [
    'name' => mb_substr($canary, 0, 255), 'supplier' => mb_substr($canary, 0, 255),
], ['plugin_grcmanager_sboms_id' => $supplierSbomA]);
$DB->update('glpi_plugin_grcmanager_vexstatements', [
    'detail' => $canary, 'product_key' => mb_substr($canary, 0, 255), 'component' => mb_substr($canary, 0, 512),
], ['suppliers_id' => (int) ($ids['supplier_tab'] ?? 0)]);
