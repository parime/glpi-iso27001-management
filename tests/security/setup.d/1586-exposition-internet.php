<?php

/**
 * Issue #1586 : dans l'onglet Classification, l'exposition à Internet déduite de la matrice des flux
 * est réservée au droit de la matrice. Fragment inclus par tests/security/setup.php (jeu de données),
 * lu par access-matrix.d/1586-exposition-internet.sh.
 *
 * Un flux de publication vers Internet de la matrice de A vise « PC garantie securite A » (repris de
 * setup.d/1556-flux-cartographie.php), sans exposition saisie sur l'actif. Rien n'est recréé au second
 * passage.
 */

$insertOnce('glpi_plugin_grcmanager_networkflows', [
    'name' => 'Publication 1586 securite', 'flow_type' => 'internet_publication', 'entities_id' => $a,
    'source_itemtype' => '', 'source_items_id' => 0,
    'destination_itemtype' => 'Computer', 'destination_items_id' => (int) $ids['computer_flow_A'],
    'protocol' => 'tcp', 'ports' => '443', 'is_active' => 1,
]);
