<?php

/**
 * Issue #1621 : exclusion d'une CVE du parc (faux positif) dans l'entité A et une dans l'entité B,
 * sur un produit du catalogue inexistant (aucun effet sur les chiffres de la page), lues par
 * access-matrix.d/1621-exclusion-cve.sh (cadrage par entité). Fragment inclus par
 * tests/security/setup.php.
 */

$parkCveExclusion = static fn (string $key): int => $insertOnce(
    \GlpiPlugin\Grcmanager\ParkCveExclusion::TABLE,
    [
        'plugin_grcmanager_canonicalproducts_id' => 999998,
        'entities_id'                            => $key === 'A' ? $a : $b,
        'is_recursive'                           => 0,
        'cve_id'                                 => $key === 'A' ? 'CVE-2026-16212' : 'CVE-2026-16213',
        'reason'                                 => 'false_positive_version',
        'comment'                                => 'Exclusion securite ' . $key,
        'users_id'                               => 2,
        'date_creation'                          => '2026-01-05 10:00:00',
    ]
);
$ids['park_cve_exclusion_A'] = $parkCveExclusion('A');
$ids['park_cve_exclusion_B'] = $parkCveExclusion('B');
