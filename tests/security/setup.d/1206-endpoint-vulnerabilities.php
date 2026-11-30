<?php

/**
 * Issue #1206 : une vulnerabilite SentinelOne suivie sur l'ordinateur A et une sur l'ordinateur B
 * (Parc > Securite du parc > Vulnerabilites du parc). Fragment inclus par tests/security/setup.php.
 */

$endpointVuln = static fn (string $key, string $cve): int => $insertOnce(
    'glpi_plugin_grcmanager_endpointvulnerabilities',
    [
        'entities_id'     => $key === 'A' ? $a : $b,
        'computers_id'    => (int) $ids['computer_' . $key],
        'cve_id'          => $cve,
        'sources'         => 'sentinelone',
        'applications'    => json_encode(['Application securite 1.0']),
        'score'           => 9.8,
        'severity'        => 'critical',
        'level'           => 'critical',
        'is_critical'     => 0,
        'date_first_seen' => '2026-01-05',
        'date_start'      => '2026-01-05',
        'date_last_seen'  => '2026-01-05',
        'date_level'      => '2026-01-05',
    ]
);
$ids['endpoint_vuln_A'] = $endpointVuln('A', 'CVE-2026-12061');
$ids['endpoint_vuln_B'] = $endpointVuln('B', 'CVE-2026-12062');
