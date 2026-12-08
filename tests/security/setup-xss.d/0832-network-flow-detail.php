<?php

/**
 * Issue #832, lot 2 : protocole applicatif et chiffrement pieges sur le flux piege du lot 1
 * (valeurs hors liste, ecrites sans passer par le formulaire). Fragment inclus par
 * tests/security/setup.php xss, apres 0832-network-flow-vpn.php.
 */

$insert('networkflowdetails', [
    'plugin_grcmanager_networkflows_id' => $out['flow_vpn'], 'app_protocol' => mb_substr($canary, 0, 32),
    'is_encrypted' => mb_substr($canary, 0, 8),
]);
