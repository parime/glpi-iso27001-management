<?php

/**
 * Issue #1414 : groupe piégé dont glpi est membre, informé d'une activité piégée : son nom paraît
 * dans le bloc « Mes responsabilités » de « Mon espace GRC ». Fragment inclus par
 * tests/security/setup.php xss.
 */

$DB->insert('glpi_groups', [
    'name' => mb_substr($canary, 0, 255), 'completename' => mb_substr($canary, 0, 255),
    'entities_id' => 0, 'is_recursive' => 1,
]);
$out['responsibility_group'] = (int) $DB->insertId();
$DB->insert('glpi_groups_users', ['groups_id' => $out['responsibility_group'], 'users_id' => 2]);
$out['responsibility_activity'] = $insert('responsibilityactivities', [
    'entities_id' => 0, 'is_recursive' => 1, 'name' => $canary,
]);
$insert('responsibilityassignments', [
    'plugin_grcmanager_responsibilityactivities_id' => $out['responsibility_activity'], 'itemtype' => 'Group',
    'items_id' => $out['responsibility_group'], 'role' => 'informed',
]);
