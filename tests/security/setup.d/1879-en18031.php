<?php

/**
 * Issue #1879 : evaluation RED (EN 18031) des produits CRA de A et de B (1809-cra.php, lu avant ce
 * fragment). Fragment inclus par tests/security/setup.php (jeu de donnees).
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('en18031', true);
foreach (['A', 'B'] as $side) {
    $insertOnce('glpi_plugin_grcmanager_redprofiles', [
        'plugin_grcmanager_craproducts_id' => $ids['craproduct_' . $side],
        'parts'                            => json_encode([
            '1' => ['applies' => 'yes', 'reason' => 'Motif RED securite ' . $side],
        ]),
    ]);
}
