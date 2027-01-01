<?php

/**
 * Imports du registre des risques qui peuvent être annulés, un par entité. Fragment inclus par
 * tests/security/setup.php (jeu de données).
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['importjournal_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_importjournals', [
        'entities_id' => $entity, 'itemtype' => \GlpiPlugin\Grcmanager\Risk::class,
        'file_name' => 'registre-importe-' . $suffix . '.csv', 'created_count' => 1,
    ]);
}
