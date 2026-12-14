<?php

/**
 * Issue #933 : résultat Lynis fictif de l'ordinateur de chaque entité (conformité de configuration),
 * avec un avertissement (gravité haute) et une suggestion. Fragment inclus par tests/security/setup.php
 * (jeu de données) ; rejouable sans doublon.
 */

use GlpiPlugin\Grcmanager\Install\ConfigScanTables;

foreach (['A' => $a, 'B' => $b] as $suffix => $entity) {
    $lynis = [
        'computers_id' => (int) $ids['computer_' . $suffix],
        'hostname'     => 'pc-securite-' . strtolower($suffix) . '-lynis',
        'source'       => 'lynis',
    ];
    if (countElementsInTable(ConfigScanTables::REPORTS, $lynis) === 0) {
        $DB->insert(ConfigScanTables::REPORTS, $lynis + [
            'entities_id' => $entity, 'benchmark_id' => 'lynis', 'benchmark_title' => 'Lynis (Debian 12)',
            'profile_id' => 'lynis-audit-system', 'profile_title' => 'Lynis audit system',
            'scanner' => 'Lynis 3.1.8', 'scan_date' => date('Y-m-d H:i:s'), 'pass_count' => 8,
            'fail_count' => 2, 'high_fail_count' => 1, 'score' => 60, 'score_max' => 100,
            'file_name' => 'lynis-report.dat',
        ]);
        $report = (int) $DB->insertId();
        $DB->insert(ConfigScanTables::FAILURES, [
            ConfigScanTables::FK => $report, 'rule_id' => 'PKGS-7392',
            'title' => 'Avertissement Lynis securite ' . $suffix, 'severity' => 'high', 'result' => 'warning',
        ]);
        $DB->insert(ConfigScanTables::FAILURES, [
            ConfigScanTables::FK => $report, 'rule_id' => 'AUTH-9286',
            'title' => 'Suggestion Lynis securite ' . $suffix, 'severity' => 'low', 'result' => 'suggestion',
        ]);
    }
    $ids['configscan_lynis_' . $suffix] = (int) ($DB->request([
        'SELECT' => 'id', 'FROM' => ConfigScanTables::REPORTS, 'WHERE' => $lynis, 'LIMIT' => 1,
    ])->current()['id'] ?? 0);
}
