<?php

/**
 * Issue #832, lot 2 : flux piege (nom, extremites) avec un protocole applicatif et un chiffrement
 * hors liste, ecrits sans passer par le formulaire. Objets propres a ce fragment. Fragment inclus
 * par tests/security/setup.php xss.
 */

$out['flow_detail'] = $insert('networkflows', [
    'name' => $canary, 'flow_type' => 'internal', 'source_label' => $canary,
    'destination_label' => $canary, 'protocol' => 'tcp', 'ports' => '23', 'is_active' => 1,
]);
$insert('networkflowdetails', [
    'plugin_grcmanager_networkflows_id' => $out['flow_detail'], 'app_protocol' => mb_substr($canary, 0, 32),
    'is_encrypted' => mb_substr($canary, 0, 8),
]);
