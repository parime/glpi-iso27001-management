<?php

/**
 * Import du registre des risques au nom de fichier piégé, avec un risque piégé à supprimer et un autre aux
 * valeurs piégées à remettre. Fragment inclus par tests/security/setup.php.
 */

$journalRisk = $insert('risks', ['title' => mb_substr($canary, 0, 255), 'description' => $canary]);
$out['importjournal_xss'] = $insert('importjournals', [
    'entities_id' => 0, 'itemtype' => \GlpiPlugin\Grcmanager\Risk::class, 'file_name' => mb_substr($canary, 0, 255),
    'created_count' => 1, 'updated_count' => 1, 'date_creation' => date('Y-m-d H:i:s'),
]);
$insert('importjournalitems', [
    'plugin_grcmanager_importjournals_id' => $out['importjournal_xss'],
    'itemtype' => \GlpiPlugin\Grcmanager\Risk::class, 'items_id' => $journalRisk,
]);
$journalUpdated = $insert('risks', ['title' => mb_substr($canary, 0, 255), 'description' => $canary]);
$insert('importjournalitems', [
    'plugin_grcmanager_importjournals_id' => $out['importjournal_xss'],
    'itemtype'   => \GlpiPlugin\Grcmanager\Risk::class, 'items_id' => $journalUpdated,
    'old_values' => json_encode(['description' => ['old' => $canary . ' avant', 'new' => $canary]]),
]);
