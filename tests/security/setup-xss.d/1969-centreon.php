<?php

/**
 * Issue #1969 : supervision (NMS) lue par le pilote Centreon. Fragment inclus par
 * tests/security/setup.php xss (données piégées) : le résultat d'une sonde est un texte non fiable.
 */

$DB->update(
    'glpi_plugin_grcmanager_zabbixhosts',
    ['name' => mb_substr($canary, 0, 255)],
    ['hostid' => '919691']
);
$DB->update(
    'glpi_plugin_grcmanager_zabbixproblems',
    ['name' => mb_substr($canary, 0, 255)],
    ['eventid' => 'h919691']
);
