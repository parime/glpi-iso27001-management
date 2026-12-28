<?php

/**
 * Issue #1895 : mise en conformité (classe, déclaration, documentation technique) des produits CRA de A et de
 * B créés par 1809-cra.php. Fragment inclus par tests/security/setup.php.
 */

foreach (['A', 'B'] as $suffix) {
    $ids['craconformity_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_craconformities', [
        'plugin_grcmanager_craproducts_id' => (int) $ids['craproduct_' . $suffix],
        'category'                         => 'none',
        'core_functionality'               => 'Fonction CRA securite ' . $suffix,
        'class_reason'                     => 'Motif CRA securite ' . $suffix,
        'manufacturer_name'                => 'Fabricant CRA securite ' . $suffix,
    ]);
    $insertOnce('glpi_plugin_grcmanager_cradocsections', [
        'plugin_grcmanager_craproducts_id' => (int) $ids['craproduct_' . $suffix],
        'code'                             => 'VII.1.a',
        'status'                           => 'in_progress',
        'justification'                    => 'Dossier CRA securite ' . $suffix,
    ]);
}
