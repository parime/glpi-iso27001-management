<?php

/**
 * Issue #1903 : analyses de risque ciblées de PCI DSS. Fragment inclus par tests/security/setup.php (jeu
 * de donnees). Le referentiel PCI DSS est coche par 1037-menu-sections (lu avant ce fragment).
 *
 * - analyse de A, liee au risque de A (titre reserve aux profils qui lisent les risques) ;
 * - analyse de B (jamais montree aux profils de A).
 * Approbateur des deux : le super-admin (id 2).
 */

\GlpiPlugin\Grcmanager\Services\Control\FrameworkConfig::setEnabled('pci_dss', true);
$pciRow = [
    'tra_type' => 'frequency', 'requirement' => '10.4.2.1', 'assets' => 'Journaux', 'threats' => 'Intrus',
    'likelihood_factors' => 'Peu de systemes', 'decision' => 'Chaque semaine', 'justification' => 'Suffisant',
    'analysis_date' => '2026-01-15', 'next_review_date' => '2027-01-15', 'users_id_owner' => 2,
    'users_id_approver' => 2,
];
$ids['pcitra_A'] = $insertOnce('glpi_plugin_grcmanager_pcitras', [
    'name' => 'Analyse PCI fictive securite A', 'entities_id' => $a,
    'plugin_grcmanager_risks_id' => (int) $ids['risk'],
] + $pciRow);
$ids['pcitra_B'] = $insertOnce('glpi_plugin_grcmanager_pcitras', [
    'name' => 'Analyse PCI fictive securite B', 'entities_id' => $b,
] + $pciRow);
