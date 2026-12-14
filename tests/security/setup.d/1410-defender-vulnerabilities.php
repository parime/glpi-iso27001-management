<?php

/**
 * Issue #1410 : une vulnerabilite signalee par Defender for Endpoint sur l'ordinateur A et une sur
 * l'ordinateur B, suivies dans Parc > Securite du parc > Vulnerabilites du parc (meme table que
 * SentinelOne, source « defender », gravite sans score CVSS). Fragment inclus par
 * tests/security/setup.php, apres 0839 (lecture de Defender cochee) et 1206.
 */

$defenderVuln = static fn (string $key, string $cve): int => $insertOnce(
    'glpi_plugin_grcmanager_endpointvulnerabilities',
    [
        'entities_id'     => $key === 'A' ? $a : $b,
        'computers_id'    => (int) $ids['computer_' . $key],
        'cve_id'          => $cve,
        'sources'         => 'defender',
        'applications'    => json_encode(['exemple produit_a 1.0']),
        'score'           => null,
        'severity'        => 'high',
        'level'           => 'high',
        'is_critical'     => 0,
        'date_first_seen' => '2026-01-05',
        'date_start'      => '2026-01-05',
        'date_last_seen'  => '2026-01-05',
        'date_level'      => '2026-01-05',
    ]
);
$ids['defender_vuln_A'] = $defenderVuln('A', 'CVE-2026-14101');
$ids['defender_vuln_B'] = $defenderVuln('B', 'CVE-2026-14102');
