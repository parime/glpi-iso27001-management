<?php

/**
 * Issue #841 : constats piégés des scanners du commerce. Fragment inclus par tests/security/setup.php.
 */

// Deux constats de la même CVE sur l'ordinateur de A : l'un d'un outil au nom piégé, l'autre de
// Nessus, pour afficher le badge « Aussi vu par » ; origine du score piégée.
$entity841 = (int) ($DB->request([
    'SELECT' => 'entities_id', 'FROM' => 'glpi_computers', 'WHERE' => ['id' => (int) $ids['computer_A']],
])->current()['entities_id'] ?? 0);
foreach (['nessus' => 9.1, mb_substr($canary, 0, 32) => 5.0] as $scanner841 => $score841) {
    $DB->insert('glpi_plugin_grcmanager_scannerfindings', [
        'entities_id' => $entity841, 'scanner' => (string) $scanner841,
        'finding_key' => hash('sha256', 'xss841' . $scanner841 . uniqid()),
        'host' => '192.0.2.84', 'hostname' => mb_substr($canary, 0, 255), 'port' => '443/tcp',
        'test_id' => '841', 'name' => mb_substr($canary, 0, 255), 'family' => '', 'severity' => $score841,
        'score_source' => mb_substr($canary, 0, 16), 'cves' => 'CVE-2099-0841', 'solution' => $canary,
        'computers_id' => (int) $ids['computer_A'], 'first_seen' => date('Y-m-d H:i:s', strtotime('-3 days')),
        'last_seen' => date('Y-m-d H:i:s'),
    ]);
}
