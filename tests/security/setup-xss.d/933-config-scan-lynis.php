<?php

/**
 * Issue #933 : résultat Lynis piégé (outil, référentiel, nom d'hôte, constats) rattaché à
 * l'ordinateur de A, avec un avertissement piégé de gravité haute (liste filtrée de la carte du
 * tableau de bord). Fragment inclus par tests/security/setup.php xss.
 */

$xssEntity = (int) ($DB->request([
    'SELECT' => 'entities_id', 'FROM' => 'glpi_computers', 'WHERE' => ['id' => (int) $ids['computer_A']],
])->current()['entities_id'] ?? 0);
$out['configscan_lynis'] = $insert('configscanreports', [
    'entities_id' => $xssEntity, 'computers_id' => (int) $ids['computer_A'],
    'hostname' => mb_substr($canary, 0, 255), 'fqdn' => $canary, 'address' => $canary,
    'benchmark_id' => 'lynis', 'benchmark_title' => $canary, 'profile_id' => 'lynis-audit-system',
    'profile_title' => $canary, 'scanner' => $canary, 'source' => 'lynis', 'file_name' => $canary,
    'scan_date' => date('Y-m-d H:i:s', time() + 60), 'pass_count' => 1, 'fail_count' => 2,
    'high_fail_count' => 1,
]);
foreach (['warning' => 'high', 'suggestion' => 'low'] as $result => $severity) {
    $insert('configscanfailures', [
        'plugin_grcmanager_configscanreports_id' => $out['configscan_lynis'], 'rule_id' => $canary,
        'title' => $canary, 'severity' => $severity, 'result' => $result,
    ]);
}
