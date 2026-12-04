<?php

/**
 * Issue #1254 : supervision (NMS) lue par le pilote OpManager. Fragment inclus par
 * tests/security/setup.php (jeu de données).
 */

// Issue #1254 : équipement OpManager (identifiant textuel, colonne source) et son alarme, par entité.
foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $hostId = 'opm-securite-' . $suffix . '.example.test';
    if (countElementsInTable('glpi_plugin_grcmanager_zabbixhosts', ['hostid' => $hostId]) === 0) {
        $DB->insert('glpi_plugin_grcmanager_zabbixhosts', [
            'entities_id' => $entity, 'is_recursive' => 0, 'source' => 'opmanager', 'hostid' => $hostId,
            'host' => $hostId, 'name' => 'Equipement OpManager securite ' . $suffix, 'is_monitored' => 1,
            'date_import' => date('Y-m-d H:i:s'),
        ]);
        $DB->insert('glpi_plugin_grcmanager_zabbixproblems', [
            'entities_id' => $entity, 'is_recursive' => 0, 'source' => 'opmanager',
            'eventid' => 'opm-91001-' . $suffix, 'hostid' => $hostId,
            'name' => 'Alarme OpManager securite ' . $suffix, 'severity' => 5, 'is_open' => 1,
            'date_problem' => date('Y-m-d H:i:s', time() - 3600), 'date_import' => date('Y-m-d H:i:s'),
        ]);
    }
}
