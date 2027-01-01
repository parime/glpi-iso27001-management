<?php

/**
 * Issue #2056 : document qui est un lien web, et document dont le fichier n'est plus sur le disque. Joints aux
 * deux politiques à lire du jeu de données : celle de glpi et celle d'iso-sans-droit. Fragment inclus par
 * tests/security/setup.php, lu par access-matrix.d/2056-documents-sans-fichier.sh. Rien n'est recréé au
 * second passage.
 */

$withoutFile = [
    'policy_link_document'    => ['Lien2056 lecteur', ['link' => 'https://politiques.exemple.test/2056']],
    'policy_missing_document' => ['Fichier2056 absent', [
        'filepath' => 'TXT/securite/absent-2056.txt', 'filename' => 'absent-2056.txt',
    ]],
];
foreach ($withoutFile as $key => [$name, $fields]) {
    $ids[$key] = $add(new Document(), ['name' => $name, 'entities_id' => 0, 'is_recursive' => 1]);
    // Chemin posé en base : Document::add() refuse un fichier qui n'existe pas.
    $DB->update('glpi_documents', $fields, ['id' => $ids[$key]]);
    foreach (['policy_ack', 'draft_policy'] as $policy) {
        $insertOnce('glpi_documents_items', [
            'documents_id' => $ids[$key],
            'itemtype'     => \GlpiPlugin\Grcmanager\Policy::class,
            'items_id'     => (int) $ids[$policy],
            'entities_id'  => 0,
            'is_recursive' => 1,
        ]);
    }
}
