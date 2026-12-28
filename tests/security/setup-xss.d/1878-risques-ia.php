<?php

/**
 * Issue #1878 : risque piege relie a un systeme d'IA piege, et raison piegee d'un point ecarte. Fragment inclus
 * par tests/security/setup.php (mode xss).
 */

$out['aisystem_1878_xss'] = $insert('aisystems', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'org_role' => 'deployer', 'risk_category' => 'minimal',
    'status' => 'evaluation', 'review_months' => 0,
]);
$out['airisk_xss'] = $insert('risks', [
    'entities_id' => (int) $ids['a'], 'title' => $canary, 'category' => 'technical', 'status' => 'identified',
]);
$insert('aisystemrisks', [
    'plugin_grcmanager_aisystems_id' => (int) $out['aisystem_1878_xss'], 'topic' => 'B.4',
    'plugin_grcmanager_risks_id' => (int) $out['airisk_xss'],
]);
$insert('aisystemrisks', [
    'plugin_grcmanager_aisystems_id' => (int) $out['aisystem_1878_xss'], 'topic' => 'A.5', 'comment' => $canary,
]);
