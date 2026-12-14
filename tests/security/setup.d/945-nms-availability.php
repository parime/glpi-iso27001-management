<?php

/**
 * Issue #945 : disponibilité des hôtes mesurée par la supervision. Fragment inclus par
 * tests/security/setup.php (jeu de données) ; rejouable : la valeur est posée, jamais ajoutée.
 */

// Hôtes Zabbix du fragment 836-zabbix : mesure par ping ICMP, valeur propre à chaque entité.
foreach (['9100001' => 99.5, '9100002' => 12.34] as $hostId => $rate) {
    $DB->update(
        'glpi_plugin_grcmanager_zabbixhosts',
        ['measured_availability' => $rate, 'availability_method' => 'icmp', 'availability_seconds' => 86400],
        ['hostid' => (string) $hostId]
    );
}
