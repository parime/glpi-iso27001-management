<?php

/**
 * Issue #1797 : deux connexions SentinelOne de sites fictifs (onglet Connecteurs de la configuration,
 * filtre par site des vulnerabilites du parc). Desactivees et incompletes (A : cle sans adresse,
 * B : adresse sans cle) : jamais lues, et le connecteur reste non configure, comme sans elles,
 * pour les autres pages. Fragment inclus par tests/security/setup.php.
 */

$s1Connection = static fn (string $name, string $url, string $key): int => $insertOnce(
    'glpi_plugin_grcmanager_sentineloneconnections',
    [
        'name'        => $name,
        'url'         => $url,
        'api_token'   => $key === '' ? '' : (string) (new GLPIKey())->encrypt($key),
        'entities_id' => 0,
        'is_active'   => 0,
    ]
);
$ids['s1_connection_A'] = $s1Connection('Site securite 1797 A', '', 'cle-fictive-1797-a');
$ids['s1_connection_B'] = $s1Connection('Site securite 1797 B', 'https://s1-1797-b.example.test', '');
