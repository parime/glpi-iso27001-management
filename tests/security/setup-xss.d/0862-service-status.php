<?php

/**
 * Issue #862 : service affiché piégé (nom du processus et message d'état), ajouté à la liste des
 * services affichés. Objets propres à ce fragment. Fragment inclus par tests/security/setup.php xss.
 */

$out['servicestatus_process'] = $insert('businessprocesses', [
    'name' => $canary, 'entities_id' => $ids['a'], 'is_recursive' => 0,
]);
$insert('servicestatuses', [
    'plugin_grcmanager_businessprocesses_id' => $out['servicestatus_process'], 'entities_id' => $ids['a'],
    'status' => 'outage', 'message' => mb_substr($canary, 0, 255), 'date_status' => date('Y-m-d H:i:s'),
]);
$shownServices = json_decode((string) (\Config::getConfigurationValues(
    'plugin:grcmanager',
    ['service_status_processes']
)['service_status_processes'] ?? '[]'), true);
$shownServices = is_array($shownServices) ? $shownServices : [];
$shownServices[] = (int) $out['servicestatus_process'];
\Config::setConfigurationValues('plugin:grcmanager', [
    'service_status_enabled'   => '1',
    'service_status_processes' => json_encode($shownServices),
    // Issue #2022 : message de retour au vert.
    'service_status_back_message' => mb_substr($canary, 0, 255),
]);
