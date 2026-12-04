<?php

/**
 * Issue #1254 : supervision (NMS) lue par le pilote OpManager. Fragment inclus par
 * tests/security/setup.php xss (données piégées).
 */

// Issue #1254 : équipement et alarme OpManager piégés (page de la supervision, preuve A.8.16).
$DB->update(
    'glpi_plugin_grcmanager_zabbixhosts',
    ['name' => mb_substr($canary, 0, 255)],
    ['hostid' => 'opm-securite-A.example.test']
);
$DB->update(
    'glpi_plugin_grcmanager_zabbixproblems',
    ['name' => mb_substr($canary, 0, 255)],
    ['eventid' => 'opm-91001-A']
);
