<?php

/**
 * Issue #1442 : composant, titre, projet et règle piégés (valeurs lues dans Dependency-Track) sur le
 * projet rattaché à l'application de A. Fragment inclus par tests/security/setup.php xss.
 */

$update('dependencytrackfindings', [
    'component_name' => $canary,
    'title'          => $canary,
    'latest_version' => mb_substr($canary, 0, 100),
], (int) $ids['dtrack_finding_A']);
$update('dependencytrackprojects', ['name' => $canary, 'version' => $canary], (int) $ids['dtrack_project_A']);
$DB->update(
    'glpi_plugin_grcmanager_dependencytrackviolations',
    ['policy_name' => $canary, 'component_name' => $canary],
    ['plugin_grcmanager_dependencytrackprojects_id' => (int) $ids['dtrack_project_A']]
);
