<?php

/**
 * Issue #1823 : activité d'un compte. Ligne de l'historique et événement de connexion piégés, écrits
 * au nom du gestionnaire de A. Fragment inclus par tests/security/setup.php xss.
 */

$xssManager = (int) $ids['manager'];
$xssLogin = (string) $DB->request([
    'SELECT' => 'name', 'FROM' => 'glpi_users', 'WHERE' => ['id' => $xssManager],
])->current()['name'];
$DB->insert('glpi_logs', [
    'itemtype' => 'Computer', 'items_id' => (int) $ids['computer_A'], 'itemtype_link' => '',
    'linked_action' => 0, 'user_name' => $canary . ' (' . $xssManager . ') ' . $canary . ' (2)',
    'date_mod' => date('Y-m-d H:i:s'), 'id_search_option' => 1, 'old_value' => $canary,
    'new_value' => $canary,
]);
$DB->insert('glpi_events', [
    'items_id' => 0, 'type' => 'system', 'date' => date('Y-m-d H:i:s'), 'service' => 'login',
    'level' => 3, 'message' => $xssLogin . ' ' . $canary . ' 192.0.2.66',
]);
$out['activity_manager'] = $xssManager;
