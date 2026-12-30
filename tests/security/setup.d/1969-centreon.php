<?php

/**
 * Issue #1969 : supervision (NMS) lue par le pilote Centreon. Fragment inclus par
 * tests/security/setup.php (jeu de données).
 */

// Hôte Centreon en maintenance (colonne source) et son problème, par entité.
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $hostId = '91969' . ($suffix === 'A' ? '1' : '2');
    if (countElementsInTable('glpi_plugin_grcmanager_zabbixhosts', ['hostid' => $hostId]) === 0) {
        $DB->insert('glpi_plugin_grcmanager_zabbixhosts', [
            'entities_id' => $entity, 'is_recursive' => 0, 'source' => 'centreon', 'hostid' => $hostId,
            'host' => 'centreon-securite-' . $suffix, 'name' => 'Hote Centreon securite ' . $suffix,
            'is_monitored' => 1, 'is_in_maintenance' => 1, 'date_import' => date('Y-m-d H:i:s'),
        ]);
        $DB->insert('glpi_plugin_grcmanager_zabbixproblems', [
            'entities_id' => $entity, 'is_recursive' => 0, 'source' => 'centreon',
            'eventid' => 'h' . $hostId, 'hostid' => $hostId,
            'name' => 'Probleme Centreon securite ' . $suffix, 'severity' => 5, 'is_open' => 1,
            'is_in_maintenance' => 1, 'date_problem' => date('Y-m-d H:i:s', time() - 3600),
            'date_import' => date('Y-m-d H:i:s'),
        ]);
    }
}
