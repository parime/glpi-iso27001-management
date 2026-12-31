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
