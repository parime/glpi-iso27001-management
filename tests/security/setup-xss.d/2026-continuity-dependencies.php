<?php

/**
 * Issue #2026 : dépendance piégée (nom d'un ordinateur) du plan de continuité piégé (fragment 1083).
 * Fragment inclus par tests/security/setup.php xss.
 */

$out['continuitydependency'] = $insert('continuityplans_dependencies', [
    'plugin_grcmanager_continuityplans_id' => $out['continuityplan'], 'itemtype' => 'Computer',
    'items_id' => (int) (new Computer())->add(['name' => $canary, 'entities_id' => (int) $ids['a']]),
    'recovery_order' => 1, 'date_creation' => date('Y-m-d H:i:s'),
]);
// Version piégée en attente de l'administrateur : affichée par front/continuityplanapproval.php.
$xssPending = $insert('continuityplanversions', [
    'plugin_grcmanager_continuityplans_id' => $out['continuityplan'], 'version' => '1.0', 'status' => 'pending',
    'snapshot' => (string) json_encode([
        'name' => $canary, 'type_label' => $canary, 'version' => '1.0', 'scope' => $canary,
    ]),
    'fingerprint' => str_repeat('b', 64), 'users_id' => 2, 'comment' => $canary,
    'date_creation' => date('Y-m-d H:i:s'),
]);
$insert('continuityplanversions_users', [
    'plugin_grcmanager_continuityplanversions_id' => $xssPending, 'users_id' => 2, 'status' => 'pending',
    'comment' => '',
]);
