<?php

/**
 * Issue #2012 : suites données aux constats. Fragment inclus par tests/security/setup.php (jeu de
 * données) : un faux positif motivé et un contre-test sur un constat de chaque entité.
 */

foreach (['A' => $a, 'B' => $b] as $suffix2012 => $entity2012) {
    $key2012 = hash('sha256', 'securite-2012-' . $suffix2012);
    $insertOnce('glpi_plugin_grcmanager_scannerfindings', [
        'entities_id' => $entity2012, 'scanner' => 'manual', 'finding_key' => $key2012,
        'host' => 'app-securite-2012.example.test', 'port' => '443/tcp', 'test_id' => 'securite-2012',
        'name' => 'Constat decision securite ' . $suffix2012, 'severity' => 7.5, 'is_false_positive' => 1,
        'false_positive_reason' => 'Motif securite ' . $suffix2012, 'false_positive_date' => '2026-01-05 10:00:00',
        'users_id_falsepositive' => 2, 'first_seen' => '2026-01-02 10:00:00', 'last_seen' => '2026-01-02 10:00:00',
    ]);
    $ids['decision_' . $suffix2012] = (int) ($DB->request([
        'SELECT' => 'id', 'FROM' => 'glpi_plugin_grcmanager_scannerfindings', 'WHERE' => ['finding_key' => $key2012],
    ])->current()['id'] ?? 0);
    $insertOnce('glpi_plugin_grcmanager_scannerfindingretests', [
        'plugin_grcmanager_scannerfindings_id' => (int) $ids['decision_' . $suffix2012],
        'retest_date' => '2026-01-04', 'result' => 'present', 'comment' => 'Contre-test securite ' . $suffix2012,
        'users_id' => 2,
    ]);
}
