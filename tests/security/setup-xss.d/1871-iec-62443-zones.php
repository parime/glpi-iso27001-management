<?php

/**
 * Issue #1871 : zones et conduit piégés (nom, description, protections), liste, fiches et onglets. Fragment
 * inclus par tests/security/setup.php (jeu XSS).
 */

$out['iec62443_zone_xss'] = $insert('iec62443zones', [
    'entities_id' => (int) $ids['a'], 'kind' => 'zone', 'name' => $canary, 'comment' => $canary,
    'protections' => $canary, 'target_levels' => '4444444', 'achieved_levels' => '0123401',
]);
$out['iec62443_conduit_xss'] = $insert('iec62443zones', [
    'entities_id' => (int) $ids['a'], 'kind' => 'conduit', 'name' => $canary, 'comment' => $canary,
    'protections' => $canary, 'plugin_grcmanager_iec62443zones_id_first' => $out['iec62443_zone_xss'],
    'plugin_grcmanager_iec62443zones_id_second' => (int) $ids['iec62443_zone_A'],
]);
$insert('iec62443zones_items', [
    'plugin_grcmanager_iec62443zones_id' => $out['iec62443_zone_xss'], 'itemtype' => 'Computer',
    'items_id' => (int) $ids['computer_A'],
]);
$insert('risks_items', [
    'plugin_grcmanager_risks_id' => (int) $ids['risk'], 'itemtype' => 'GlpiPlugin\\Grcmanager\\Iec62443Zone',
    'items_id' => $out['iec62443_zone_xss'],
]);
