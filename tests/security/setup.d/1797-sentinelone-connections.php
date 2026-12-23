<?php

/**
 * Issue #1797 : deux connexions SentinelOne (sites fictifs, desactivees : jamais lues), pour la page
 * de configuration (onglet Connecteurs) et le filtre par site des vulnerabilites du parc. Fragment
 * inclus par tests/security/setup.php.
 */

$s1Connection = static fn (string $name, string $host): int => $insertOnce(
    'glpi_plugin_grcmanager_sentineloneconnections',
    [
        'name'        => $name,
        'url'         => 'https://' . $host,
        'api_token'   => (string) (new GLPIKey())->encrypt('cle-fictive-1797-' . $host),
        'entities_id' => 0,
        'is_active'   => 0,
    ]
);
$ids['s1_connection_A'] = $s1Connection('Site securite 1797 A', 's1-1797-a.example.test');
$ids['s1_connection_B'] = $s1Connection('Site securite 1797 B', 's1-1797-b.example.test');
