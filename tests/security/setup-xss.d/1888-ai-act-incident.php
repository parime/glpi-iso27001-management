<?php

/**
 * Issue #1888 : incident de A signale comme incident grave de l'AI Act, lie a un systeme d'IA au nom
 * piege (liste et lien de la section « Notifications reglementaires »). Fragment inclus par
 * tests/security/setup.php xss ; le referentiel AI Act est active par setup.php.
 */

$out['ai_act_system'] = $insert('aisystems', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'org_role' => 'deployer',
    'risk_category' => 'high', 'status' => 'evaluation', 'review_months' => 12,
]);
$DB->update('glpi_plugin_grcmanager_securityincidents', [
    'ai_act_case' => 'general', 'ai_act_role' => 'deployer',
    'plugin_grcmanager_aisystems_id' => (int) $out['ai_act_system'],
], ['id' => (int) $ids['incident_A']]);
