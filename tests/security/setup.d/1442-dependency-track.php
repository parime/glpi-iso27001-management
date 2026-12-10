<?php

/**
 * Issue #1442 : un projet Dependency-Track rattaché à l'application de A et un à celle de B, chacun
 * avec un constat ouvert et une violation de règle (valeurs fictives, comme lues par le connecteur).
 * Fragment inclus par tests/security/setup.php (jeu de données), après 869 (applications).
 */

foreach (['A', 'B'] as $suffix) {
    $uuid = $suffix === 'A' ? '1442aaaa-0000-4000-8000-00000000000a' : '1442bbbb-0000-4000-8000-00000000000b';
    $ids['dtrack_project_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_dependencytrackprojects', [
        'uuid'           => $uuid,
        'name'           => 'Projet Dependency-Track ' . $suffix,
        'version'        => '1.0',
        'classifier'     => 'APPLICATION',
        'has_metrics'    => 1,
        'critical'       => 1,
        'findings_total' => 1,
        'policy_fail'    => 1,
        'appliances_id'  => (int) $ids['appliance_' . $suffix],
        'date_mod'       => date('Y-m-d H:i:s'),
    ]);
    $ids['dtrack_finding_' . $suffix] = $insertOnce('glpi_plugin_grcmanager_dependencytrackfindings', [
        'plugin_grcmanager_dependencytrackprojects_id' => $ids['dtrack_project_' . $suffix],
        'component_uuid'     => '1442cccc-0000-4000-8000-00000000000' . strtolower($suffix),
        'vulnerability_uuid' => '1442dddd-0000-4000-8000-00000000000' . strtolower($suffix),
        'component_name'     => 'Composant Dependency-Track ' . $suffix,
        'component_version'  => '1.0',
        'vuln_id'            => 'CVE-2026-1442' . ($suffix === 'A' ? '1' : '2'),
        'cve_id'             => 'CVE-2026-1442' . ($suffix === 'A' ? '1' : '2'),
        'source'             => 'NVD',
        'title'              => 'Constat Dependency-Track ' . $suffix,
        'severity'           => 'CRITICAL',
        'analysis_state'     => 'NOT_SET',
        'date_mod'           => date('Y-m-d H:i:s'),
    ]);
    $insertOnce('glpi_plugin_grcmanager_dependencytrackviolations', [
        'plugin_grcmanager_dependencytrackprojects_id' => $ids['dtrack_project_' . $suffix],
        'uuid'            => '1442eeee-0000-4000-8000-00000000000' . strtolower($suffix),
        'type'            => 'SECURITY',
        'violation_state' => 'FAIL',
        'policy_name'     => 'Regle Dependency-Track ' . $suffix,
        'component_name'  => 'Composant Dependency-Track ' . $suffix,
        'date_mod'        => date('Y-m-d H:i:s'),
    ]);
}
