<?php

/**
 * Issue #1907 : durées de conservation. Une ligne commune (entité racine, sous-entités comprises) qui suit
 * une rubrique de documents, une ligne dans A et une dans B ; un ancien document de cette rubrique dans
 * chaque entité. Fragment inclus par tests/security/setup.php (jeu de données), lu par
 * access-matrix.d/1907-durees-conservation.sh. Données fictives, rien n'est recréé au second passage.
 */

$retentionCategory = $add(new DocumentCategory(), ['name' => 'Rubrique conservation securite']);
$ids['retention_root'] = $insertOnce('glpi_plugin_grcmanager_retentionrules', [
    'name' => 'Conservation commune securite', 'entities_id' => 0, 'is_recursive' => 1, 'duration_value' => 1,
    'duration_unit' => 'year', 'final_action' => 'review', 'source' => 'document',
    'documentcategories_id' => $retentionCategory,
]);
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['retention_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_retentionrules', [
        'name' => 'Conservation securite ' . $suffix, 'entities_id' => $entity, 'duration_value' => 5,
        'duration_unit' => 'year',
    ]);
    $ids['retention_doc_' . $suffix] = $insertOnce('glpi_documents', [
        'name' => 'Document echu securite ' . $suffix, 'entities_id' => $entity,
        'documentcategories_id' => $retentionCategory, 'date_creation' => '2015-01-05 10:00:00',
    ]);
}
