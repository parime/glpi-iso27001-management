<?php

/**
 * Issue #1891 : systeme d'IA, groupe, formation attendue et personne a former pieges, pour l'onglet
 * « Formation des utilisateurs », le registre et la preuve de la mesure A.6.3. Fragment inclus par
 * tests/security/setup.php xss.
 */

$out['aisystem_1891'] = $insert('aisystems', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'org_role' => 'deployer', 'risk_category' => 'minimal',
    'status' => 'approved', 'review_months' => 0,
]);
$DB->insert('glpi_groups', [
    'name' => $canary, 'completename' => $canary, 'entities_id' => (int) $ids['a'], 'is_recursive' => 0,
]);
$group1891 = (int) $DB->insertId();
$DB->insert('glpi_users', [
    'name' => 'xss-1891-' . $group1891, 'realname' => $canary, 'firstname' => $canary, 'is_active' => 1,
]);
$user1891 = (int) $DB->insertId();
$DB->insert('glpi_profiles_users', [
    'users_id' => $user1891, 'profiles_id' => 1, 'entities_id' => (int) $ids['a'], 'is_recursive' => 0,
]);
$DB->insert('glpi_groups_users', ['groups_id' => $group1891, 'users_id' => $user1891]);
$insert('aisystems_groups', [
    'plugin_grcmanager_aisystems_id' => $out['aisystem_1891'], 'groups_id' => $group1891, 'role' => 'user',
]);
$insert('aisystems_trainings', [
    'plugin_grcmanager_aisystems_id' => $out['aisystem_1891'],
    'plugin_grcmanager_trainings_id' => $insert('trainings', ['title' => $canary, 'entities_id' => (int) $ids['a']]),
]);
