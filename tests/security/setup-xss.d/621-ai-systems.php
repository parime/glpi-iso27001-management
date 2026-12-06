<?php

/**
 * Issue #621 : systeme d'IA piege (nom, finalite, justification, donnees, controle humain), lie a
 * l'application de A. Fragment inclus par tests/security/setup.php xss.
 */

$out['aisystem_xss'] = $insert('aisystems', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'purpose' => $canary, 'user_services' => $canary,
    'category_justification' => $canary, 'data_description' => $canary, 'human_oversight' => $canary,
    'comment' => $canary, 'org_role' => 'deployer', 'risk_category' => 'high', 'status' => 'evaluation',
    'appliances_id' => (int) $ids['appliance_A'], 'review_months' => 12,
]);
