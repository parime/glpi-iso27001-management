<?php

/**
 * Issue #1866 : plan de communication (exigence 7.4). Fragment inclus par tests/security/setup.php
 * (jeu de donnees) : une communication et son occurrence ouverte dans A, autant dans B (jamais
 * montrees aux profils de A). L'emetteur est le super-admin.
 */

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $ids['ismscommunication_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_ismscommunications', [
        'name' => 'Communication fictive securite ' . $suffix, 'entities_id' => $entity, 'users_id' => 2,
        'direction' => 'internal', 'channel' => 'meeting', 'is_active' => 0,
    ]);
    $table = 'glpi_plugin_grcmanager_ismscommunicationoccurrences';
    $ids['ismscommunicationoccurrence_' . $suffix] = $insertOnce($table, [
        'plugin_grcmanager_ismscommunications_id' => (int) $ids['ismscommunication_' . $suffix],
        'entities_id' => $entity, 'date_due' => date('Y-m-d', strtotime('+5 days')), 'status' => 'open',
        'comment' => 'Occurrence fictive securite ' . $suffix,
    ]);
}
