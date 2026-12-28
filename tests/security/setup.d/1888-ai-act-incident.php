<?php

/**
 * Issue #1888 : incident de A signale comme incident grave de l'AI Act, lie par erreur au systeme d'IA
 * de B : son nom ne doit jamais etre montre aux profils de A. Fragment inclus par
 * tests/security/setup.php (jeu de donnees). Le systeme de B est cree par 621-ai-systems.php, charge
 * apres ce fichier : la fiche est creee ici sous un nom propre a ce test.
 */

$ids['aisystem_1888_B'] = $insertOnce('glpi_plugin_grcmanager_aisystems', [
    'name' => 'Systeme IA incident reserve B', 'entities_id' => $b, 'org_role' => 'provider',
    'risk_category' => 'high', 'status' => 'evaluation', 'review_months' => 12,
]);
$DB->update('glpi_plugin_grcmanager_securityincidents', [
    'ai_act_case' => 'general', 'ai_act_role' => 'provider',
    'plugin_grcmanager_aisystems_id' => (int) $ids['aisystem_1888_B'],
], ['id' => (int) $ids['incident_A']]);
