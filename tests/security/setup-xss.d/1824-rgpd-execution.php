<?php

/**
 * Issue #1824 : demande RGPD piégée dont la personne concernée a un nom piégé, pour l'onglet
 * « Exécution dans GLPI » et la page d'aperçu de l'anonymisation. Fragment inclus par
 * tests/security/setup.php xss.
 */

$out['dsr_execution'] = $insert('datasubjectrequests', [
    'name' => $canary, 'requester' => $canary, 'entities_id' => $ids['a'], 'request_type' => 'erasure',
    'status' => 'received', 'date_received' => date('Y-m-d'), 'date_due' => date('Y-m-d', strtotime('+1 month')),
]);
$trappedUser = new User();
if (!$trappedUser->getFromDBbyName('iso-rgpd-xss')) {
    $trappedUser->add(['name' => 'iso-rgpd-xss', 'realname' => $canary, 'firstname' => $canary, '_profiles_id' => 0]);
}
$DB->delete('glpi_profiles_users', ['users_id' => (int) $trappedUser->getID()]);
$DB->insert('glpi_profiles_users', [
    'users_id' => (int) $trappedUser->getID(), 'profiles_id' => 1, 'entities_id' => $ids['a'], 'is_recursive' => 0,
    'is_dynamic' => 0, 'is_default_profile' => 1,
]);
$insert('datasubjectsubjects', [
    'plugin_grcmanager_datasubjectrequests_id' => $out['dsr_execution'], 'users_id' => (int) $trappedUser->getID(),
]);
