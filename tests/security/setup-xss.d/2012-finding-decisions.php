<?php

/**
 * Issue #2012 : constat piégé avec un faux positif, un contre-test et une dérogation, sur l'entité de A.
 * Fragment inclus par tests/security/setup.php xss.
 */

$entity2012 = (int) ($DB->request([
    'SELECT' => 'entities_id', 'FROM' => 'glpi_computers', 'WHERE' => ['id' => (int) $ids['computer_A']],
])->current()['entities_id'] ?? 0);
$DB->insert('glpi_plugin_grcmanager_waivers', [
    'entities_id' => $entity2012, 'name' => mb_substr($canary, 0, 255), 'status' => 'requested',
    'date_begin' => date('Y-m-d'), 'date_end' => date('Y-m-d', strtotime('+30 days')), 'description' => $canary,
]);
$out['decision_waiver'] = (int) $DB->insertId();
foreach ([0 => (int) $out['decision_waiver'], 1 => 0] as $falsePositive2012 => $waiver2012) {
    $DB->insert('glpi_plugin_grcmanager_scannerfindings', [
        'entities_id' => $entity2012, 'scanner' => 'manual',
        'finding_key' => hash('sha256', 'xss2012' . $falsePositive2012 . uniqid()),
        'host' => mb_substr($canary, 0, 255), 'port' => '443/tcp', 'name' => mb_substr($canary, 0, 255),
        'severity' => 7.0, 'is_false_positive' => $falsePositive2012, 'false_positive_reason' => $canary,
        'false_positive_date' => date('Y-m-d H:i:s'), 'plugin_grcmanager_waivers_id' => $waiver2012,
        'first_seen' => date('Y-m-d H:i:s'), 'last_seen' => date('Y-m-d H:i:s'),
    ]);
    $DB->insert('glpi_plugin_grcmanager_scannerfindingretests', [
        'plugin_grcmanager_scannerfindings_id' => (int) $DB->insertId(), 'retest_date' => date('Y-m-d'),
        'result' => 'present', 'comment' => $canary,
    ]);
}
