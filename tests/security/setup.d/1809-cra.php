<?php

/**
 * Issue #1809 : produits du Cyber Resilience Act. Fragment inclus par tests/security/setup.php (jeu
 * de donnees). Le referentiel CRA est coche par 1037-menu-sections (lu avant ce fragment), pour que la
 * liste des pages du menu soit la meme a chaque passage.
 *
 * - produit de A, lie a l'application de A, avec une exigence evaluee (registre, fiche, onglets) ;
 * - produit de B, lie a l'application de B (jamais montre aux profils de A).
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('cra', true);
$ids['craproduct_A'] = $insertOnce('glpi_plugin_grcmanager_craproducts', [
    'name' => 'Produit CRA fictif securite A', 'entities_id' => $a, 'product_version' => '1.0.0',
    'appliances_id' => (int) $ids['appliance_A'], 'support_end_date' => '2031-12-31',
    'vulnerability_contact' => 'security@example.com',
]);
$ids['craproduct_B'] = $insertOnce('glpi_plugin_grcmanager_craproducts', [
    'name' => 'Produit CRA fictif securite B', 'entities_id' => $b, 'appliances_id' => (int) $ids['appliance_B'],
]);
$ids['craproduct_appliance_A'] = (int) $ids['appliance_A'];
$ids['craproduct_appliance_B'] = (int) $ids['appliance_B'];
$insertOnce('glpi_plugin_grcmanager_craassessments', [
    'plugin_grcmanager_craproducts_id' => $ids['craproduct_A'], 'code' => 'II.1', 'status' => 'partial',
    'justification' => 'SBOM partiel securite',
]);
