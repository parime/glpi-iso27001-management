<?php

/**
 * Issue #1864 : modifications du SMSI (exigence 6.3). Fragment inclus par tests/security/setup.php
 * (jeu de donnees).
 *
 * - modification proposee dans A, demandee par le super-admin, avec une tache de mise a jour ;
 * - modification dans B et sa tache (jamais montrees aux profils de A).
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['ismschange_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_ismschanges', [
        'name' => 'Modification fictive securite ' . $suffix, 'entities_id' => $entity, 'reason' => 'site',
        'status' => 'proposed', 'users_id_requester' => 2, 'date_planned' => date('Y-m-d', strtotime('+60 days')),
        'description' => 'Demenagement fictif securite ' . $suffix,
    ]);
    $ids['ismschangetask_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_ismschangetasks', [
        'plugin_grcmanager_ismschanges_id' => (int) $ids['ismschange_' . $suffix], 'entities_id' => $entity,
        'area' => 'risks', 'name' => 'Tache fictive securite ' . $suffix, 'status' => 'open',
    ]);
}
