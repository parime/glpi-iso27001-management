<?php

/**
 * Issue #832 : VPN d'acces a distance piege (nom, suites TLS saisies librement), ecrit sans passer
 * par le formulaire. Fragment inclus par tests/security/setup.php xss.
 */

$out['flow_vpn'] = $insert('networkflows', [
    'name' => $canary, 'flow_type' => 'remote_access', 'source_label' => $canary,
    'destination_label' => $canary, 'protocol' => 'openvpn', 'ports' => '1194', 'is_active' => 1,
]);
$insert('networkflowvpns', [
    'plugin_grcmanager_networkflows_id' => $out['flow_vpn'], 'technology' => 'openvpn',
    'tls_versions' => 'tls10', 'tls_ciphers' => mb_substr($canary, 0, 255),
]);
