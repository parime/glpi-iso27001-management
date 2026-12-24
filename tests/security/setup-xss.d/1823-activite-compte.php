<?php

/**
 * Issue #1823 : activité du compte glpi piégée (fragment inclus par tests/security/setup.php, jeu
 * XSS) : une ligne d'historique natif sur l'ordinateur piégé (nom piégé) avec des valeurs piégées,
 * un événement de connexion au message piégé, un compte technique exclu piégé (configuration).
 */

$DB->delete('glpi_logs', ['user_name' => 'xss1823 (2)']);
$DB->insert('glpi_logs', [
    'itemtype'      => 'Computer',
    'items_id'      => (int) $ids['computer_A'],
    'linked_action' => 0,
    'user_name'     => 'xss1823 (2)',
    'date_mod'      => date('Y-m-d H:i:s'),
    'old_value'     => $canary,
    'new_value'     => $canary,
]);
$DB->delete('glpi_events', ['message' => ['LIKE', 'glpi log in from IP xss1823%']]);
$DB->insert('glpi_events', [
    'items_id' => 0,
    'type'     => 'system',
    'date'     => date('Y-m-d H:i:s'),
    'service'  => 'login',
    'level'    => 3,
    'message'  => 'glpi log in from IP xss1823 ' . $canary,
]);
Config::setConfigurationValues('plugin:grcmanager', [
    'account_activity_excluded_accounts' => json_encode(['collecteur', $canary]),
]);
