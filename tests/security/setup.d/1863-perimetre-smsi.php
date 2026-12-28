<?php

/**
 * Issue #1863 : perimetre du SMSI. Fragment inclus par tests/security/setup.php (jeu de donnees).
 *
 * - un element inclus dans le perimetre de l'entite A (montre au lecteur de A) ;
 * - un element inclus dans le perimetre de l'entite B (jamais montre aux profils de A).
 */

$ids['isms_scope_item_A'] = $insertOnce('glpi_plugin_grcmanager_ismsscopeitems', [
    'entities_id' => $a, 'kind' => 'included', 'itemtype' => '', 'items_id' => 0,
    'label' => 'Perimetre securite A',
]);
$ids['isms_scope_item_B'] = $insertOnce('glpi_plugin_grcmanager_ismsscopeitems', [
    'entities_id' => $b, 'kind' => 'included', 'itemtype' => '', 'items_id' => 0,
    'label' => 'Perimetre securite B',
]);
