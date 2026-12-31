<?php

/**
 * Issue #2017 : dossiers surveillés des rapports de tests d'intrusion. Fragment inclus par
 * tests/security/setup.php (jeu de données).
 */

// Issue #2017 : un dossier et une ligne de journal par entité ; aucun dossier actif, rien n'est lu.
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['scanfolder_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_scanfolders', [
        'entities_id' => $entity, 'name' => 'Dossier surveille securite ' . $suffix,
        'folder' => '/srv/grc-securite/' . $suffix, 'after_read' => 'keep', 'is_active' => 0,
    ]);
    $insertOnce('glpi_plugin_grcmanager_scanfolderfiles', [
        'entities_id' => $entity, 'plugin_grcmanager_scanfolders_id' => $ids['scanfolder_' . $suffix],
        'file_name' => 'rapport-surveille-' . $suffix . '.xml', 'status' => 'refused', 'reason' => 'incomplete',
    ]);
}
