<?php

/**
 * Issue #1442 : un projet Dependency-Track rattaché à l'application de A et un à celle de B, chacun
 * avec un constat ouvert et une violation de règle (valeurs fictives, comme lues par le connecteur).
 * Fragment inclus par tests/security/setup.php (jeu de données), après 869 (applications).
 * Le script est relancé par la CI : une ligne se retrouve par son identifiant Dependency-Track
 * (colonne unique), comme à l'import, puis se met à jour au lieu d'être insérée en double.
 */

$dtrackUpsert = static function (string $table, array $keys, array $row) use ($DB, &$reused): int {
    $found = $DB->request(['SELECT' => ['id'], 'FROM' => $table, 'WHERE' => $keys, 'LIMIT' => 1])->current();
    if ($found !== null) {
        $DB->update($table, $row, ['id' => (int) $found['id']]);
        $reused[$table][] = (int) $found['id'];
        return (int) $found['id'];
    }
    $DB->insert($table, $keys + $row);
    $id = (int) $DB->insertId();
    $reused[$table][] = $id;
    return $id;
};

foreach (['A', 'B'] as $suffix) {
    $uuid = $suffix === 'A' ? '1442aaaa-0000-4000-8000-00000000000a' : '1442bbbb-0000-4000-8000-00000000000b';
    $projects = 'glpi_plugin_grcmanager_dependencytrackprojects';
    $ids['dtrack_project_' . $suffix] = $dtrackUpsert($projects, ['uuid' => $uuid], [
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
    $ids['dtrack_finding_' . $suffix] = $dtrackUpsert('glpi_plugin_grcmanager_dependencytrackfindings', [
        'plugin_grcmanager_dependencytrackprojects_id' => $ids['dtrack_project_' . $suffix],
        'component_uuid'     => '1442cccc-0000-4000-8000-00000000000' . strtolower($suffix),
        'vulnerability_uuid' => '1442dddd-0000-4000-8000-00000000000' . strtolower($suffix),
    ], [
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
    $dtrackUpsert('glpi_plugin_grcmanager_dependencytrackviolations', [
        'uuid' => '1442eeee-0000-4000-8000-00000000000' . strtolower($suffix),
    ], [
        'plugin_grcmanager_dependencytrackprojects_id' => $ids['dtrack_project_' . $suffix],
        'type'            => 'SECURITY',
        'violation_state' => 'FAIL',
        'policy_name'     => 'Regle Dependency-Track ' . $suffix,
        'component_name'  => 'Composant Dependency-Track ' . $suffix,
        'date_mod'        => date('Y-m-d H:i:s'),
    ]);
}
