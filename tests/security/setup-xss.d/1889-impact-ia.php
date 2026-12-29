<?php

/**
 * Issue #1889 : systeme d'IA, evaluation d'impact, note de notification, traitement et AIPD pieges, pour
 * l'onglet de la fiche. Fragment inclus par tests/security/setup.php xss.
 */

$activity1889 = $insert('processingactivities', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'purpose' => $canary, 'status' => 'active',
    'data_subjects' => '[]', 'data_categories' => '[]', 'sensitive_data' => '[]',
]);
$insert('dpias', [
    'plugin_grcmanager_processingactivities_id' => (int) $activity1889,
    'description'                               => $canary,
    'measures'                                  => $canary,
]);
$out['aisystem_1889'] = $insert('aisystems', [
    'entities_id' => (int) $ids['a'], 'name' => $canary, 'org_role' => 'deployer', 'risk_category' => 'high',
    'status' => 'evaluation', 'review_months' => 0, 'purpose' => $canary,
    'plugin_grcmanager_processingactivities_id' => (int) $activity1889,
]);
$impact1889 = $insert('aisystemimpacts', [
    'plugin_grcmanager_aisystems_id' => (int) $out['aisystem_1889'],
    'kind'                           => 'fria',
    'ground'                         => 'public_body',
    'ground_detail'                  => $canary,
    'answers'                        => (string) json_encode(['process' => $canary, 'harms' => $canary]),
    'consulted'                      => $canary,
    'conclusion_detail'              => $canary,
    'status'                         => 'approved',
]);
$insert('aisystemimpactversions', [
    'plugin_grcmanager_aisystemimpacts_id' => (int) $impact1889,
    'version'                              => 1,
    'date_notification'                    => '2026-01-02',
    'notification_note'                    => $canary,
    'sha256'                               => str_repeat('0', 64),
]);
