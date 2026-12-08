<?php

/**
 * Issue #547 : dossier d'homologation piege (nom, perimetre, qualite de l'autorite, reserves de la
 * decision, commentaire), lie a l'application de A. Fragment inclus par tests/security/setup.php xss.
 */

$out['accreditation_xss'] = $insert('accreditations', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'scope' => $canary, 'authority_title' => $canary,
    'decision_conditions' => $canary, 'comment' => $canary, 'framework' => 'rgs', 'status' => 'accredited',
    'appliances_id' => (int) $ids['appliance_A'], 'users_id_authority' => 2, 'users_id_decider' => 2,
    'decision_date' => '2099-01-15', 'validity_months' => 12, 'expiry_date' => '2100-01-15',
    'signature_method' => 'recorded',
]);
